<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\ActivityLog;
use App\Models\EmailQueue;
use App\Models\Master\Company;
use App\Models\Support\SupportTicket;
use App\Services\Support\SupportTicketNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Tickets raised from the app's right bar, across all companies: read, set status with a note, resend to Crisp, delete. */
class SupportTicketController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only(['q', 'status', 'type', 'company', 'from', 'to']);
        $status = $filters['status'] ?? null;

        $all = fn () => SupportTicket::withoutGlobalScopes();
        $stats = [
            'active' => $all()->whereIn('status', ['open', 'in_progress'])->count(),
            'open' => $all()->where('status', 'open')->count(),
            'in_progress' => $all()->where('status', 'in_progress')->count(),
            'resolved' => $all()->whereIn('status', ['resolved', 'closed'])->count(),
            'issue' => $all()->whereIn('status', ['open', 'in_progress'])->where('type', 'issue')->count(),
            'suggestion' => $all()->whereIn('status', ['open', 'in_progress'])->where('type', 'suggestion')->count(),
            'month' => $all()->whereYear('created_at', now()->year)->whereMonth('created_at', now()->month)->count(),
        ];

        $tickets = $all()
            ->with(['company:id,name', 'user:id,name,email'])
            // default list = still to do (open + in progress); resolved/closed only when asked for
            ->when(!$status, fn ($q) => $q->whereIn('status', ['open', 'in_progress']))
            ->when($status === 'resolved', fn ($q) => $q->whereIn('status', ['resolved', 'closed']))
            ->when(in_array($status, ['open', 'in_progress'], true), fn ($q) => $q->where('status', $status))
            ->when($status === 'month', fn ($q) => $q->whereYear('created_at', now()->year)->whereMonth('created_at', now()->month))
            ->when(isset(SupportTicket::TYPES[$filters['type'] ?? '']), fn ($q) => $q->where('type', $filters['type']))
            ->when($filters['company'] ?? null, fn ($q, $v) => $q->where('company_id', (int) $v))
            ->when(trim($filters['q'] ?? '') !== '', function ($q) use ($filters) {
                $raw = trim($filters['q']);
                $term = '%' . $raw . '%';
                $q->where(function ($w) use ($term, $raw) {
                    $w->where('title', 'like', $term)->orWhere('description', 'like', $term)->orWhere('page_url', 'like', $term);
                    // "T-000012" or "12" finds the ticket by number
                    if (preg_match('/^(?:T-?)?0*(\d+)$/i', $raw, $m)) {
                        $w->orWhere('id', (int) $m[1]);
                    }
                });
            })
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $companies = Company::withoutGlobalScopes()
            ->whereIn('id', SupportTicket::withoutGlobalScopes()->whereNotNull('company_id')->distinct()->pluck('company_id'))
            ->orderBy('name')->get(['id', 'name']);

        return view('admin.support-tickets.index', compact('tickets', 'stats', 'filters', 'companies'));
    }

    public function show(int $ticket)
    {
        $ticket = SupportTicket::withoutGlobalScopes()->with(['company:id,name,email,phone', 'user:id,name,email', 'resolver:id,name'])->findOrFail($ticket);
        $email = $ticket->email_queue_id ? EmailQueue::find($ticket->email_queue_id) : null;
        $others = SupportTicket::withoutGlobalScopes()->where('company_id', $ticket->company_id)->where('id', '!=', $ticket->id)
            ->latest()->limit(5)->get(['id', 'type', 'title', 'status', 'created_at']);

        return view('admin.support-tickets.show', compact('ticket', 'email', 'others'));
    }

    public function update(Request $request, int $ticket)
    {
        $ticket = SupportTicket::withoutGlobalScopes()->findOrFail($ticket);
        $data = $request->validate([
            'status' => 'required|in:' . implode(',', array_keys(SupportTicket::STATUSES)),
            'admin_note' => 'nullable|string|max:5000',
            'reply' => 'nullable|string|max:5000',
        ]);

        $done = in_array($data['status'], ['resolved', 'closed'], true);
        $ticket->fill([
            'status' => $data['status'],
            'admin_note' => $data['admin_note'] ?? null,
            'reply' => $data['reply'] ?? null,
            // the user sees when the reply last changed
            'replied_at' => trim((string) ($data['reply'] ?? '')) === '' ? null
                : (trim((string) $ticket->reply) === trim((string) $data['reply']) ? $ticket->replied_at : now()),
            // first time it is resolved/closed keeps who and when; reopening clears it
            'resolved_at' => $done ? ($ticket->resolved_at ?? now()) : null,
            'resolved_by' => $done ? ($ticket->resolved_by ?? auth()->id()) : null,
        ])->save();
        ActivityLog::log('updated', 'support_ticket', $ticket->id, $ticket->number . ' set to ' . SupportTicket::STATUSES[$ticket->status]);

        return back()->with('success', $ticket->number . ' saved as ' . SupportTicket::STATUSES[$ticket->status] . '.');
    }

    /** Try Crisp again (it was not set up, or failed when the ticket was raised). */
    public function crisp(int $ticket, SupportTicketNotifier $notifier)
    {
        $ticket = SupportTicket::withoutGlobalScopes()->with(['company:id,name', 'user:id,name,email'])->findOrFail($ticket);
        if ($ticket->crisp_status === 'sent') {
            return back()->with('error', 'Already in Crisp.');
        }
        $notifier->crisp($ticket, SupportTicketNotifier::contextFor($ticket));
        $ticket->refresh();

        return $ticket->crisp_status === 'sent'
            ? back()->with('success', 'Sent to Crisp.')
            : back()->with('error', 'Crisp: ' . ($ticket->crisp_error ?: $ticket->crisp_status));
    }

    /** Screenshot / image n (0 = first; the screenshot comes first when there is one). */
    public function screenshot(int $ticket, int $n = 0)
    {
        $path = SupportTicket::withoutGlobalScopes()->findOrFail($ticket)->imagePaths()[$n] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function destroy(int $ticket)
    {
        $ticket = SupportTicket::withoutGlobalScopes()->findOrFail($ticket);
        if ($paths = $ticket->imagePaths()) {
            Storage::disk('local')->delete($paths);
        }
        $ticket->delete();
        ActivityLog::log('deleted', 'support_ticket', $ticket->id, 'Deleted ticket ' . $ticket->number . ': ' . $ticket->title);

        return redirect()->route('admin.support-tickets.index')->with('success', 'Ticket ' . $ticket->number . ' deleted.');
    }
}

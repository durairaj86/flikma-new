<?php

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use App\Models\Support\SupportTicket;
use App\Services\Support\SupportTicketNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Right bar "Raise a ticket": saves the ticket, then emails support, posts to Slack and opens a Crisp conversation (Slack and Crisp after the response). */
class SupportTicketController extends Controller
{
    public function store(Request $request, SupportTicketNotifier $notifier)
    {
        $data = $request->validate([
            'type' => 'required|in:' . implode(',', array_keys(SupportTicket::TYPES)),
            'title' => 'required|string|max:150',
            'description' => 'required|string|max:5000',
            'page_url' => 'nullable|string|max:2000',
            'page_title' => 'nullable|string|max:255',
            'errors' => 'nullable|string|max:20000',
            'screenshot' => 'nullable|file|mimes:png,jpg,jpeg|max:6144',
            'images' => 'nullable|array|max:' . SupportTicket::MAX_IMAGES,
            'images.*' => 'file|mimes:png,jpg,jpeg,gif,webp|max:6144',
        ], [], [
            'images' => __('Images'),
            'images.*' => __('Image'),
            'title' => __('Title'),
            'description' => __('Details'),
            'type' => __('Type'),
        ]);

        $user = $request->user();
        $company = authUserCompany();
        $companyId = companyId() ?: $user->company_id;

        // The page sends what it caught (kind + message); keep a short, plain list.
        $errors = collect(json_decode($data['errors'] ?? '[]', true) ?: [])
            ->filter(fn ($e) => is_array($e) && !empty($e['message']))
            ->take(20)
            ->map(fn ($e) => ['kind' => mb_substr((string) ($e['kind'] ?? 'error'), 0, 30), 'message' => mb_substr((string) $e['message'], 0, 500), 'at' => mb_substr((string) ($e['at'] ?? ''), 0, 30)])
            ->values()->all();

        $ticket = SupportTicket::create([
            'company_id' => $companyId,
            'user_id' => $user->id,
            'type' => $data['type'],
            'title' => $data['title'],
            'description' => $data['description'],
            'page_url' => $data['page_url'] ?? null,
            'page_title' => $data['page_title'] ?? null,
            'error_details' => $errors ?: null,
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'status' => 'open',
        ]);

        if ($request->hasFile('screenshot')) {
            $path = $request->file('screenshot')->storeAs(
                'support-tickets/' . $companyId,
                $ticket->id . '-' . now()->format('YmdHis') . '.' . $request->file('screenshot')->extension(),
                'local'
            );
            $ticket->forceFill(['screenshot_path' => $path])->save();
        }
        $attachments = [];
        foreach ($request->file('images', []) as $i => $file) {
            $attachments[] = $file->storeAs(
                'support-tickets/' . $companyId,
                $ticket->id . '-image' . ($i + 1) . '-' . now()->format('YmdHis') . '.' . $file->extension(),
                'local'
            );
        }
        if ($attachments) {
            $ticket->forceFill(['attachments' => $attachments])->save();
        }

        $context = ['company' => $company?->name ?: ('#' . $companyId), 'user' => $user->name, 'email' => $user->email];
        $notifier->email($ticket, $context);
        $notifier->slack($ticket, $context);
        // Crisp is an outside call: done after the answer is sent, so a slow Crisp never keeps the user waiting.
        dispatch(fn () => $notifier->crisp($ticket, $context))->afterResponse();

        return response()->json([
            'success' => true,
            'number' => $ticket->number,
            // toast: greeting on the first line (title), message on the second
            'greeting' => __('Hi :name,', ['name' => $user->name]),
            'message' => __('Your ticket :no is registered successfully. Our support team will contact you soon.', ['no' => $ticket->number]),
        ]);
    }

    /** "My tickets" tab of the drawer: the user's own tickets (the company owner sees the whole company's), newest first. */
    public function mine(Request $request)
    {
        $tickets = SupportTicket::visibleTo($request->user())
            ->with('user:id,name')
            ->latest()
            ->limit(50)
            ->get(['id', 'user_id', 'type', 'title', 'status', 'reply', 'replied_at', 'created_at']);

        return view('partials.support-ticket-list', [
            'tickets' => $tickets,
            'showOwner' => isSuperUser($request->user()),
            'tz' => authUserCompany()?->timezone ?: config('app.timezone'),
        ]);
    }

    public function showMine(Request $request, int $ticket)
    {
        $ticket = SupportTicket::visibleTo($request->user())->with('user:id,name')->findOrFail($ticket);

        return view('partials.support-ticket-detail', [
            'ticket' => $ticket,
            'tz' => authUserCompany()?->timezone ?: config('app.timezone'),
        ]);
    }

    /** Screenshot / image n of one of "My tickets" (signed-in, same visibility as the list). */
    public function mineImage(Request $request, int $ticket, int $n = 0)
    {
        $path = SupportTicket::visibleTo($request->user())->findOrFail($ticket)->imagePaths()[$n] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    /** Screenshot / image n (0 = first), for the signed links in the support email, Slack and Crisp (support staff have no login here). */
    public function screenshot(int $ticket, int $n = 0)
    {
        $path = SupportTicket::withoutGlobalScopes()->findOrFail($ticket)->imagePaths()[$n] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}

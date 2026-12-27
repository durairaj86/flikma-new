<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\ActivityLog;
use App\Models\Master\Company;
use App\Models\Support\ErrorLog;
use App\Models\Support\ErrorLogOccurrence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Server errors filed by ErrorLogRecorder: one ticket per issue with its history (count, times, companies). */
class ErrorLogController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only(['q', 'status', 'kind', 'company', 'from', 'to']);
        $status = $filters['status'] ?? null;

        $stats = [
            'active' => ErrorLog::whereIn('status', ['open', 'in_progress'])->count(),
            'open' => ErrorLog::where('status', 'open')->count(),
            'recurred' => ErrorLog::whereIn('status', ['open', 'in_progress'])->where('recurred_count', '>', 0)->count(),
            'today' => ErrorLogOccurrence::where('occurred_at', '>=', today())->count(),
            'resolved' => ErrorLog::where('status', 'resolved')->count(),
            'ignored' => ErrorLog::where('status', 'ignored')->count(),
            'slow' => ErrorLog::whereIn('status', ['open', 'in_progress'])->where('level', 'slow')->count(),
        ];

        $companyFilter = (int) ($filters['company'] ?? 0);
        $logs = ErrorLog::query()
            ->select('error_logs.*')
            ->selectSub(ErrorLogOccurrence::selectRaw('count(distinct company_id)')->whereColumn('error_log_id', 'error_logs.id'), 'companies_count')
            ->when(!$status, fn ($q) => $q->whereIn('status', ['open', 'in_progress']))
            ->when($status === 'recurred', fn ($q) => $q->whereIn('status', ['open', 'in_progress'])->where('recurred_count', '>', 0))
            ->when($status === 'all', fn ($q) => $q)
            ->when(isset(ErrorLog::STATUSES[$status ?? '']), fn ($q) => $q->where('status', $status))
            ->when(($filters['kind'] ?? '') === 'slow', fn ($q) => $q->where('level', 'slow'))
            ->when(($filters['kind'] ?? '') === 'errors', fn ($q) => $q->where('level', '!=', 'slow'))
            ->when($companyFilter, fn ($q) => $q->whereExists(fn ($w) => $w->from('error_log_occurrences')
                ->whereColumn('error_log_id', 'error_logs.id')->where('company_id', $companyFilter)))
            ->when(trim($filters['q'] ?? '') !== '', function ($q) use ($filters) {
                $raw = trim($filters['q']);
                $term = '%' . $raw . '%';
                $q->where(function ($w) use ($term, $raw) {
                    $w->where('message', 'like', $term)->orWhere('exception_class', 'like', $term)->orWhere('file', 'like', $term);
                    if (preg_match('/^(?:E-?)?0*(\d+)$/i', $raw, $m)) {
                        $w->orWhere('id', (int) $m[1]);
                    }
                });
            })
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('last_seen_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('last_seen_at', '<=', $v))
            ->orderByDesc('last_seen_at')
            ->paginate(25)
            ->withQueryString();

        // latest company per issue on this page, for the row's "who" column
        $lastCompany = ErrorLogOccurrence::query()
            ->whereIn('id', ErrorLogOccurrence::selectRaw('max(id)')->whereIn('error_log_id', $logs->pluck('id'))->whereNotNull('company_id')->groupBy('error_log_id'))
            ->with('company:id,name')
            ->get(['id', 'error_log_id', 'company_id'])
            ->keyBy('error_log_id');

        $companies = Company::withoutGlobalScopes()
            ->whereIn('id', ErrorLogOccurrence::whereNotNull('company_id')->distinct()->pluck('company_id'))
            ->orderBy('name')->get(['id', 'name']);

        return view('admin.error-logs.index', compact('logs', 'stats', 'filters', 'companies', 'lastCompany'));
    }

    public function show(Request $request, int $log)
    {
        $log = ErrorLog::with('resolver:id,name')->findOrFail($log);

        $companyFilter = (int) $request->query('company', 0);
        $history = $log->history()
            ->with(['company:id,name', 'user:id,name,email'])
            ->when($companyFilter, fn ($q) => $q->where('company_id', $companyFilter))
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        // which companies it hit, how often, and when last
        $byCompany = $log->history()
            ->select('company_id', DB::raw('count(*) as hits'), DB::raw('min(occurred_at) as first_at'), DB::raw('max(occurred_at) as last_at'))
            ->groupBy('company_id')
            ->orderByDesc('hits')
            ->with('company:id,name')
            ->get();

        return view('admin.error-logs.show', compact('log', 'history', 'byCompany', 'companyFilter'));
    }

    public function update(Request $request, int $log)
    {
        $log = ErrorLog::findOrFail($log);
        $data = $request->validate([
            'status' => 'required|in:' . implode(',', array_keys(ErrorLog::STATUSES)),
            'admin_note' => 'nullable|string|max:5000',
        ]);

        $done = $data['status'] === 'resolved';
        $log->fill([
            'status' => $data['status'],
            'admin_note' => $data['admin_note'] ?? null,
            'resolved_at' => $done ? ($log->resolved_at ?? now()) : null,
            'resolved_by' => $done ? ($log->resolved_by ?? auth()->id()) : null,
        ])->save();
        ActivityLog::log('updated', 'error_log', $log->id, $log->number . ' set to ' . ErrorLog::STATUSES[$log->status]);

        return back()->with('success', $log->number . ' saved as ' . ErrorLog::STATUSES[$log->status] . '.');
    }

    public function destroy(int $log)
    {
        $log = ErrorLog::findOrFail($log);
        DB::transaction(function () use ($log) {
            $log->history()->delete();
            $log->delete();
        });
        ActivityLog::log('deleted', 'error_log', $log->id, 'Deleted error ' . $log->number . ': ' . mb_substr($log->message, 0, 150));

        return redirect()->route('admin.error-logs.index')->with('success', 'Error ' . $log->number . ' and its history deleted.');
    }
}

<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Finance\ProvisionalCost;
use App\Models\Job\Job;
use App\Models\Supplier\Supplier;
use App\Services\DocumentNumber;
use App\Services\Job\JobInvoiceSummary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/** Provisional costs: the expected supplier cost of a job before the supplier's invoice arrives. Replaced by itself when that invoice is approved. */
class ProvisionalCostController extends Controller
{
    private function base(): string
    {
        return strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');
    }

    public function index()
    {
        return view('modules.finance.provisional-cost.list');
    }

    private function statusOf(string $tab): ?int
    {
        return ['waiting' => ProvisionalCost::WAITING, 'replaced' => ProvisionalCost::REPLACED, 'cancelled' => ProvisionalCost::CANCELLED][$tab] ?? null;
    }

    public function data(Request $request)
    {
        $tab = $request->tab ?: 'waiting';
        $filter = $request->filterData ?? [];
        // the panel's filters (date, suppliers, job); the tiles and counts below ignore them, so "waiting" is always the whole picture
        $applyFilters = function ($query) use ($filter) {
            $query->when(!empty($filter['filter-from-date']), fn ($w) => $w->whereDate('posted_at', '>=', \Illuminate\Support\Carbon::parse($filter['filter-from-date'])->toDateString()))
                ->when(!empty($filter['filter-to-date']), fn ($w) => $w->whereDate('posted_at', '<=', \Illuminate\Support\Carbon::parse($filter['filter-to-date'])->toDateString()))
                ->when(!empty($filter['suppliers']), fn ($w) => $w->whereIn('supplier_id', decodeIds($filter['suppliers'])))
                ->when(!empty($filter['filter-job']), fn ($w) => $w->where('job_id', (int) $filter['filter-job']));
        };
        $q = ProvisionalCost::with(['job:id,row_no,customer_id', 'job.customer:id,name_en', 'supplier:id,name_en'])->where('status', $this->statusOf($tab) ?? ProvisionalCost::WAITING)->tap($applyFilters)->orderByDesc('id');
        if ($s = trim((string) $request->customSearch)) {
            $q->where(fn ($w) => $w->where('row_no', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")
                ->orWhereHas('job', fn ($j) => $j->where('row_no', 'like', "%{$s}%"))
                ->orWhereHas('supplier', fn ($j) => $j->where('name_en', 'like', "%{$s}%")));
        }

        $all = ProvisionalCost::query();
        $waiting = (clone $all)->where('status', ProvisionalCost::WAITING);
        $oldest = (clone $waiting)->orderBy('posted_at')->first();
        $cards = [
            'waiting_count' => (clone $waiting)->count(),
            'waiting_amount' => round((float) (clone $waiting)->sum('base_amount'), 2),
            'oldest_days' => $oldest?->posted_at ? (int) $oldest->posted_at->diffInDays(today()) : null,
            'oldest_job' => $oldest?->job?->row_no,
            'replaced_month' => (clone $all)->where('status', ProvisionalCost::REPLACED)->where('replaced_at', '>=', now()->startOfMonth())->count(),
            'currency' => $this->base(),
        ];
        $counts = [
            'waiting' => (clone $all)->where('status', ProvisionalCost::WAITING)->count(),
            'replaced' => (clone $all)->where('status', ProvisionalCost::REPLACED)->count(),
            'cancelled' => (clone $all)->where('status', ProvisionalCost::CANCELLED)->count(),
        ];

        return DataTables::eloquent($q)
            ->addIndexColumn()
            ->setRowAttr(['data-id' => fn ($m) => $m->id, 'class' => 'row-item'])
            ->addColumn('job_no', fn ($m) => $m->job?->row_no)
            ->addColumn('customer', fn ($m) => $m->job?->customer?->name_en)
            ->addColumn('supplier_name', fn ($m) => $m->supplier?->name_en)
            ->addColumn('amount_f', fn ($m) => number_format((float) $m->amount, 2))
            ->addColumn('date_f', fn ($m) => $m->posted_at?->format('d-m-Y'))
            ->addColumn('days', fn ($m) => $m->posted_at ? (int) $m->posted_at->diffInDays(today()) : 0)
            ->addColumn('replaced_f', fn ($m) => $m->replaced_at?->format('d-m-Y'))
            ->with(['cards' => $cards, 'counts' => $counts])
            ->toJson();
    }

    public function form($id = null)
    {
        $pc = $id ? ProvisionalCost::findOrFail($id) : new ProvisionalCost(['currency' => $this->base(), 'currency_rate' => 1, 'posted_at' => today()]);
        $jobs = Job::with('customer:id,name_en')->whereNotIn('status', [3, 4])->orderByDesc('id')->limit(500)->get(['id', 'row_no', 'customer_id']);
        $suppliers = Supplier::orderBy('name_en')->get(['id', 'name_en']);
        $currencies = DB::table('currencies')->orderBy('code')->pluck('code')->unique()->values();

        return view('modules.finance.provisional-cost.form', ['pc' => $pc, 'jobs' => $jobs, 'suppliers' => $suppliers, 'currencies' => $currencies, 'base' => $this->base()]);
    }

    public function save(Request $request, $id = null)
    {
        $v = $request->validate([
            'job_id' => 'required|exists:jobs,id',
            'supplier_id' => 'required|company_exists:suppliers,id',
            'description' => 'nullable|string|max:191',
            'amount' => 'required|numeric|gt:0',
            'currency' => 'required|string|max:10',
            'currency_rate' => 'nullable|numeric|min:0',
            'posted_at' => 'nullable|date_format:d-m-Y',
            'note' => 'nullable|string|max:255',
        ]);
        $cur = strtoupper($v['currency']);
        $rate = $cur === $this->base() ? 1.0 : (float) ($v['currency_rate'] ?? 0);
        if ($rate <= 0 || ($cur !== $this->base() && $rate == 1.0)) {
            $msg = __('Enter the exchange rate for :cur.', ['cur' => $cur]);

            return response()->json(['message' => $msg, 'errors' => ['currency_rate' => [$msg]]], 422);
        }

        $pc = $id ? ProvisionalCost::findOrFail($id) : new ProvisionalCost();
        if ($pc->exists && (int) $pc->status !== ProvisionalCost::WAITING) {
            return response()->json(['message' => __('Only a waiting provisional cost can be changed.')], 422);
        }
        $oldJob = $pc->job_id;
        DB::transaction(function () use ($pc, $v, $cur, $rate) {
            if (!$pc->exists) {
                $prefix = 'PC/' . now()->format('y') . '/';
                $pc->unique_row_no = DocumentNumber::next(ProvisionalCost::class, $prefix);
                $pc->row_no = $prefix . sprintf('%04d', $pc->unique_row_no);
                $pc->company_id = companyId();
                $pc->user_id = auth()->id();
                $pc->status = ProvisionalCost::WAITING;
            }
            $pc->fill([
                'job_id' => $v['job_id'], 'supplier_id' => $v['supplier_id'], 'description' => $v['description'] ?? null,
                'currency' => $cur, 'currency_rate' => $rate, 'amount' => round((float) $v['amount'], 2), 'base_amount' => round((float) $v['amount'] * $rate, 2),
                'posted_at' => !empty($v['posted_at']) ? \Carbon\Carbon::createFromFormat('d-m-Y', $v['posted_at'])->toDateString() : today()->toDateString(),
                'note' => $v['note'] ?? null,
            ])->save();
        });
        JobInvoiceSummary::refresh((int) $pc->job_id);
        if ($oldJob && (int) $oldJob !== (int) $pc->job_id) {
            JobInvoiceSummary::refresh((int) $oldJob);
        }

        return response()->json(['status' => 'success', 'message' => __('Provisional cost saved.'), 'row_no' => $pc->row_no]);
    }

    public function cancel($id)
    {
        $pc = ProvisionalCost::findOrFail($id);
        if ((int) $pc->status !== ProvisionalCost::WAITING) {
            return response()->json(['message' => __('Only a waiting provisional cost can be cancelled.')], 422);
        }
        $pc->update(['status' => ProvisionalCost::CANCELLED]);
        JobInvoiceSummary::refresh((int) $pc->job_id);

        return response()->json(['status' => 'success', 'message' => __('Provisional cost cancelled.')]);
    }

    /** Who created it, who changed what and when (created, updated, cancelled, replaced, deleted, restored), from the change log. */
    public function history($id)
    {
        $pc = ProvisionalCost::withTrashed()->with(['job:id,row_no', 'supplier:id,name_en'])->findOrFail($id);
        $labels = ['job_id' => __('Job'), 'supplier_id' => __('Supplier'), 'description' => __('Description'), 'amount' => __('Expected amount'), 'base_amount' => __('Amount (Local)'),
            'currency' => __('Currency'), 'currency_rate' => __('Ex.Rate'), 'posted_at' => __('Date'), 'note' => __('Note'), 'replaced_by_no' => __('Replaced by'), 'replaced_at' => __('Replaced on')];
        $values = [
            'job_id' => fn ($v) => Job::withoutGlobalScopes()->whereKey($v)->value('row_no'),
            'supplier_id' => fn ($v) => Supplier::withoutGlobalScopes()->whereKey($v)->value('name_en'),
            'status' => fn ($v) => [1 => __('Waiting'), 2 => __('Replaced'), 3 => __('Cancelled')][(int) $v] ?? $v,
        ];
        [$activity, $history] = \App\Services\Log\RecordHistory::build($pc, $labels, $values, ['posted_at', 'replaced_at'], ['amount', 'base_amount', 'currency_rate'],
            fn ($s) => [1 => __('Back to waiting'), 2 => __('Replaced by a supplier invoice'), 3 => __('Cancelled')][(int) $s] ?? null,
            ['replaced_by_id', 'deleted_at']);
        $extra = [];

        return view('modules.finance.provisional-cost.history', compact('pc', 'activity', 'history', 'extra'));
    }
}

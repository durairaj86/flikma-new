<?php

namespace App\Http\Controllers\Job;

use App\Enums\JobEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Invoice\CustomerInvoiceController;
use App\Models\Finance\CustomerInvoice\CustomerInvoice;
use App\Models\Job\CostSheet;
use App\Models\Job\Job;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The job's cost sheet (Settings › Finance › Cost sheet on): the same Sale | Cost | GP grid as the customer invoice, with a
 * "Bill to customer" tick per line. "Create final invoice" makes the customer invoice from the ticked lines and locks the sheet.
 * Rights: finances.cost-sheets (Invoices › Cost Sheet); creating the invoice also needs Customer Invoice create.
 */
class CostSheetController extends Controller
{
    public const TABS = ['all' => 'All', 'open' => 'Open', 'invoiced' => 'Invoiced'];

    /** Invoices › Cost Sheet: every job's cost sheet, the invoice number under the sheet once it is invoiced. */
    public function index(Request $request)
    {
        abort_unless(CostSheet::enabled(), 404);
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'all';
        $q = trim((string) $request->query('q', ''));
        // the filter panel (date range of the cost sheet, customer, job, margin)
        $filters = [
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
            'customer' => (int) $request->query('customer', 0) ?: '',
            'job' => (int) $request->query('job', 0) ?: '',
            'margin' => in_array($request->query('margin'), ['profit', 'loss'], true) ? $request->query('margin') : '',
        ];
        $from = $filters['from'] !== '' ? $this->parseDate($filters['from']) : null;
        $to = $filters['to'] !== '' ? $this->parseDate($filters['to']) : null;
        $base = fn () => CostSheet::query()->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('row_no', 'like', "%$q%")
            ->orWhereHas('job', fn ($j) => $j->where('row_no', 'like', "%$q%")->orWhereHas('customer', fn ($c) => $c->where('name_en', 'like', "%$q%")))
            ->orWhereHas('invoice', fn ($i) => $i->where('row_no', 'like', "%$q%"))))
            ->when($from, fn ($w) => $w->whereDate('cost_sheet_date', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('cost_sheet_date', '<=', $to))
            ->when($filters['job'], fn ($w) => $w->where('job_id', $filters['job']))
            ->when($filters['customer'], fn ($w) => $w->whereHas('job', fn ($j) => $j->where('customer_id', $filters['customer'])))
            ->when($filters['margin'] === 'loss', fn ($w) => $w->whereRaw('sale_total - cost_total < 0'))
            ->when($filters['margin'] === 'profit', fn ($w) => $w->whereRaw('sale_total - cost_total >= 0'));
        $sheets = $base()->with(['job:id,row_no,customer_id,status,job_date,posted_at', 'job.customer:id,name_en,row_no', 'invoice:id,row_no,status'])
            ->when($tab === 'open', fn ($w) => $w->where('status', CostSheet::OPEN))
            ->when($tab === 'invoiced', fn ($w) => $w->where('status', CostSheet::INVOICED))
            ->orderByDesc('id')->limit(500)->get();
        $counts = [
            'all' => $base()->count(),
            'open' => $base()->where('status', CostSheet::OPEN)->count(),
            'invoiced' => $base()->where('status', CostSheet::INVOICED)->count(),
        ];

        // figures for the cards above the list (all tabs, with the search applied)
        $sum = $base()->selectRaw('COALESCE(SUM(sale_total), 0) AS sale, COALESCE(SUM(cost_total), 0) AS cost, COALESCE(SUM(CASE WHEN status = ? THEN sale_total ELSE 0 END), 0) AS open_sale, COALESCE(SUM(CASE WHEN status = ? THEN cost_total ELSE 0 END), 0) AS open_cost', [CostSheet::OPEN, CostSheet::OPEN])->first();
        $totals = [
            'sale' => (float) $sum->sale, 'cost' => (float) $sum->cost, 'margin' => (float) $sum->sale - (float) $sum->cost,
            'open_sale' => (float) $sum->open_sale, 'open_cost' => (float) $sum->open_cost,
        ];

        // choices of the panel: only customers and jobs that have a cost sheet
        $sheetJobs = CostSheet::query()->pluck('job_id');
        $jobs = Job::whereIn('id', $sheetJobs)->orderByDesc('id')->get(['id', 'row_no', 'customer_id']);
        $customers = \App\Models\Customer\Customer::whereIn('id', $jobs->pluck('customer_id')->filter()->unique())->orderBy('name_en')->get(['id', 'name_en']);
        $activeFilters = count(array_filter($filters, fn ($v) => $v !== ''));

        return view('modules.finance.cost_sheet.list', compact('sheets', 'counts', 'tab', 'q', 'totals', 'filters', 'jobs', 'customers', 'activeFilters'));
    }

    /** A date typed in the filter panel (d-m-Y, or already Y-m-d); null when it is not a date. */
    private function parseDate(string $value): ?string
    {
        foreach (['d-m-Y', 'Y-m-d'] as $format) {
            $d = \DateTime::createFromFormat('!' . $format, $value);
            if ($d && $d->format($format) === $value) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    /** New Cost Sheet: the sheet itself, with the job chosen in its Job box (open or completed jobs that have no cost sheet yet). */
    public function create(Request $request)
    {
        abort_unless(CostSheet::enabled(), 404);
        $data = app(CustomerInvoiceController::class)->gpFormData($request);
        $data['jobs'] = Job::select('id', 'row_no', 'customer_id')->with('customer:id,name_en,currency,allow_multi_currency')
            ->whereIn('status', [JobEnum::PENDING->value, JobEnum::COMPLETED->value])
            ->whereNotIn('id', CostSheet::query()->select('job_id'))
            ->orderByDesc('id')->get();
        $data['selectedJob'] = null;

        return view('modules.finance.customer-invoice._gp-form', $data + [
            'inModal' => true, 'costSheet' => new CostSheet(['status' => CostSheet::OPEN, 'currency' => 'SAR', 'currency_rate' => 1]),
            'editLines' => [], 'otherInvoices' => [],
            'canEdit' => userCan('finances.cost-sheets', 'create'), 'canInvoice' => userCan('finances.customer-invoices', 'create'),
        ]);
    }

    /** Read-only preview in the side drawer (from the cost sheet number under a customer invoice). */
    public function overview($id)
    {
        abort_unless(CostSheet::enabled() || CostSheet::whereKey($id)->exists(), 404);
        $sheet = CostSheet::with(['subs', 'job:id,row_no,customer_id', 'job.customer:id,name_en', 'invoice:id,row_no'])->findOrFail($id);
        $descriptions = DB::table('descriptions')->whereIn('id', $sheet->subs->pluck('description_id'))
            ->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->pluck('description', 'id');
        $updatedBy = $sheet->updated_by ? DB::table('users')->where('id', $sheet->updated_by)->where('company_id', companyId())->value('name') : null;

        $units = DB::table('units')->whereIn('id', $sheet->subs->pluck('unit_id')->filter())
            ->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))
            ->get(['id', 'unit_symbol', 'unit_name'])->mapWithKeys(fn ($u) => [$u->id => $u->unit_symbol ?: $u->unit_name]);

        [$activity, $history] = $this->history($sheet);

        return view('modules.finance.cost_sheet.overview', compact('sheet', 'descriptions', 'updatedBy', 'units', 'activity', 'history'));
    }

    /** Printable cost sheet (A4): the drawer's Print button prints it through a hidden frame. */
    public function print($id)
    {
        $sheet = CostSheet::with(['subs', 'job:id,row_no,customer_id', 'job.customer:id,name_en,row_no', 'invoice:id,row_no'])->findOrFail($id);
        $descriptions = DB::table('descriptions')->whereIn('id', $sheet->subs->pluck('description_id'))
            ->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->pluck('description', 'id');
        $units = DB::table('units')->whereIn('id', $sheet->subs->pluck('unit_id')->filter())
            ->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))
            ->get(['id', 'unit_symbol', 'unit_name'])->mapWithKeys(fn ($u) => [$u->id => $u->unit_symbol ?: $u->unit_name]);
        [$activity] = $this->history($sheet);

        return view('modules.finance.cost_sheet.print', compact('sheet', 'descriptions', 'units', 'activity'));
    }

    /** Delete an open cost sheet (an invoiced one is locked: its invoice must be deleted or credited first). */
    public function destroy($id)
    {
        abort_unless(CostSheet::enabled(), 404);
        $sheet = CostSheet::findOrFail($id);
        if ($sheet->locked()) {
            return response()->json(['status' => 'error', 'message' => __('This cost sheet is invoiced and locked. Delete the draft invoice or raise a full credit note to change it.')], 422);
        }
        DB::transaction(function () use ($sheet) {
            $sheet->subs()->get()->each->delete();
            $sheet->delete();
        });

        return response()->json(['status' => 'success', 'message' => __('Cost sheet deleted')]);
    }

    private function job($id): Job
    {
        return Job::with('customer:id,name_en,currency,credit_days,allow_multi_currency')->findOrFail($id);
    }

    private function sheetFor(Job $job): CostSheet
    {
        return CostSheet::firstOrNew(['job_id' => $job->id], [
            'company_id' => companyId(), 'currency' => $job->customer?->currency ?: 'SAR', 'currency_rate' => 1, 'status' => CostSheet::OPEN,
        ]);
    }

    public function form(Request $request, $id)
    {
        abort_unless(CostSheet::enabled(), 404);
        $job = $this->job($id);
        $sheet = $this->sheetFor($job);
        $request->merge(['jobId' => encodeId($job->id)]);
        $data = app(CustomerInvoiceController::class)->gpFormData($request);
        if (!$data['jobs']->contains('id', $job->id)) {
            $data['jobs']->push($job);
        }
        $data['selectedJob'] = $job->id;
        $lines = collect($sheet->lines());
        $data['units'] = \App\Models\Master\Unit::units($lines->pluck('unit_id')->filter()->all());

        // invoices this job already has that were not made from the cost sheet (e.g. created while the cost sheet was off)
        $otherInvoices = CustomerInvoice::where('job_id', $job->id)->where('status', '!=', \App\Enums\CustomerInvoiceEnum::CANCELLED->value)
            ->when($sheet->customer_invoice_id, fn ($q) => $q->where('id', '!=', $sheet->customer_invoice_id))
            ->pluck('row_no')->filter()->values();

        return view('modules.finance.customer-invoice._gp-form', $data + [
            'inModal' => true, 'costSheet' => $sheet, 'editLines' => $lines->values(), 'otherInvoices' => $otherInvoices,
            // a new sheet needs the Create right, changing a saved one the Edit right
            // ?view=1 (opened from the Customer Invoice list): view only; changes are made on Invoices › Cost Sheet
            'canEdit' => !$request->boolean('view') && userCan('finances.cost-sheets', $sheet->exists ? 'edit' : 'create') && !$sheet->locked() && (int) $job->status !== JobEnum::CANCELLED->value,
            'viewOnly' => $request->boolean('view'),
            'canInvoice' => userCan('finances.customer-invoices', 'create'),
        ]);
    }

    /** Save: a new sheet posts to /create with job_id (Create right), a saved one to /job/{id} (Edit right). */
    public function save(Request $request, $id = null)
    {
        abort_unless(CostSheet::enabled(), 404);
        $job = $this->job($id ?? $request->input('job_id'));
        $sheet = $this->sheetFor($job);
        if ($sheet->exists && $id === null) {
            return response()->json(['status' => 'error', 'message' => __('This job already has a cost sheet.')], 422);
        }
        if (!$sheet->exists && $id !== null && !userCan('finances.cost-sheets', 'create')) {
            abort(403);
        }
        if ($sheet->locked()) {
            return response()->json(['status' => 'error', 'message' => __('This cost sheet is invoiced and locked. Delete the draft invoice or raise a full credit note to change it.')], 422);
        }
        if ((int) $job->status === JobEnum::CANCELLED->value) {
            return response()->json(['status' => 'error', 'message' => __('This job is cancelled.')], 422);
        }

        $data = $request->validate([
            'cost_sheet_date' => 'required|date',
            'currency' => 'required|exists:currencies,code',
            'currency_rate' => 'required|numeric|gt:0',
            'terms' => 'nullable|string|max:1000',
            'lines' => 'required|array|min:1|max:200',
            'lines.*.description_id' => ['required', 'integer', fn ($a, $v, $fail) => DB::table('descriptions')->where('id', $v)
                ->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->exists() ?: $fail(__('Choose a description from the list.'))],
            'lines.*.unit_id' => 'required|integer',
            'lines.*.comment' => 'nullable|string|max:500',
            'lines.*.bill' => 'required|boolean',
            'lines.*.s_qty' => 'nullable|numeric|min:0',
            'lines.*.s_price' => 'nullable|numeric|min:0',
            'lines.*.discount' => 'nullable|numeric|min:0',
            'lines.*.tax' => 'nullable|string|max:40',
            'lines.*.c_qty' => 'nullable|numeric|min:0',
            'lines.*.c_price' => 'nullable|numeric|min:0',
            'lines.*.c_tax' => 'nullable|string|max:40',
            'lines.*.source_type' => 'nullable|in:quotation,supplier_invoice',
            'lines.*.source_id' => 'nullable|integer',
            'lines.*.source_sub_id' => 'nullable|integer',
            'lines.*.source_label' => 'nullable|string|max:100',
            'lines.*.id' => 'nullable|integer',
        ], [], ['lines' => __('Lines'), 'cost_sheet_date' => __('Cost Sheet Date')]);

        $lines = [];
        foreach (array_values($data['lines']) as $n => $l) {
            $bill = (bool) $l['bill'];
            // a billed line needs its sale price and quantity; a cost-only line needs neither
            if ($bill && (!((float) ($l['s_price'] ?? 0) > 0) || !((float) ($l['s_qty'] ?? 0) > 0))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['lines' => __('Line :n: enter the sale quantity and price, or untick "Bill to customer".', ['n' => $n + 1])]);
            }
            // a discount comes off the sale line before VAT: never more than the line itself
            $disc = $bill ? round((float) ($l['discount'] ?? 0), 4) : 0.0;
            if ($disc > round((float) ($l['s_qty'] ?? 0) * (float) ($l['s_price'] ?? 0), 4) + 0.00005) {
                throw \Illuminate\Validation\ValidationException::withMessages(['lines' => __('Line :n: the discount cannot be more than the line amount.', ['n' => $n + 1])]);
            }
            if ($bill && vatNeedsExemption($l['tax'] ?? null)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['lines' => __('Line :n: choose the VAT exemption reason for this zero rated / exempt / out of scope line.', ['n' => $n + 1])]);
            }
            $lines[] = [
                'id' => !empty($l['id']) ? (int) $l['id'] : null,
                'description_id' => (int) $l['description_id'], 'unit_id' => (int) $l['unit_id'], 'comment' => $l['comment'] ?? null, 'bill' => $bill,
                's_qty' => (float) ($l['s_qty'] ?? 0), 's_price' => round((float) ($l['s_price'] ?? 0), 4), 'tax' => $l['tax'] ?? null,
                'discount' => $disc,
                'c_qty' => (float) ($l['c_qty'] ?? 0), 'c_price' => round((float) ($l['c_price'] ?? 0), 4), 'c_tax' => $l['c_tax'] ?? null,
                'source_type' => $l['source_type'] ?? null, 'source_id' => $l['source_id'] ?? null, 'source_sub_id' => $l['source_sub_id'] ?? null,
                'source_label' => $l['source_label'] ?? null,
            ];
        }
        $totals = CostSheet::totals($lines, (float) $data['currency_rate']);

        $sheet->fill([
            'company_id' => companyId(), 'cost_sheet_date' => \Carbon\Carbon::parse($data['cost_sheet_date'])->toDateString(),
            'currency' => $data['currency'], 'currency_rate' => $data['currency_rate'], 'terms' => $data['terms'] ?? null,
            'sale_total' => $totals['sale'], 'cost_total' => $totals['cost'], 'updated_by' => auth()->id(),
        ]);
        $sheet->created_by ??= auth()->id();
        $wasSaved = $sheet->exists;
        DB::transaction(function () use ($sheet, $lines, $wasSaved) {
            if (!$sheet->row_no) {
                $prefix = 'CS/' . date('y') . '/';
                $sheet->row_no = $prefix . sprintf('%04d', DocumentNumber::next(CostSheet::class, $prefix));
            }
            $sheet->save();

            // lines are updated in place (by id), so the history shows exactly what changed on which line (e.g. who unticked "Bill")
            $existing = $sheet->subs()->get()->keyBy('id');
            $kept = [];
            foreach ($lines as $i => $l) {
                $values = [
                    'company_id' => $sheet->company_id, 'sort' => $i, 'description_id' => $l['description_id'], 'comment' => $l['comment'], 'unit_id' => $l['unit_id'],
                    'bill' => $l['bill'], 'quantity' => $l['s_qty'], 'unit_price' => $l['s_price'], 'discount' => $l['discount'], 'tax_code' => $l['tax'],
                    'cost_quantity' => $l['c_qty'], 'cost_unit_price' => $l['c_price'], 'cost_tax_code' => $l['c_tax'],
                    'source_type' => $l['source_type'], 'source_id' => $l['source_id'], 'source_sub_id' => $l['source_sub_id'], 'source_label' => $l['source_label'],
                ];
                $sub = $l['id'] ? $existing->get($l['id']) : null;
                if ($sub) {
                    $sub->update($values);
                    $kept[] = $sub->id;
                } else {
                    $kept[] = $sheet->subs()->create($values)->id;
                    // a line added to a saved sheet is noted on the sheet itself (its own "created" entry has no details)
                    if ($wasSaved) {
                        $this->logLine($sheet, 'line added', ['new' => $this->lineSummary($values)]);
                    }
                }
            }
            // a removed line is noted on the sheet: once deleted, the line's own history can no longer be tied to the sheet
            foreach ($existing->except($kept) as $gone) {
                $this->logLine($sheet, 'line removed', ['old' => $this->lineSummary($gone->only(['description_id', 'bill', 'quantity', 'unit_price', 'cost_quantity', 'cost_unit_price']))]);
                $gone->delete();
            }
        });

        return response()->json(['status' => 'success', 'message' => __('Cost sheet saved'), 'id' => $sheet->id, 'row_no' => $sheet->row_no]);
    }

    /**
     * Who created / last changed / invoiced the sheet, and every change in plain words (newest first): the sheet's own log
     * entries plus those of its current lines (added / removed lines are logged on the sheet).
     */
    private function history(CostSheet $sheet): array
    {
        $subIds = $sheet->subs->pluck('id');
        $lineNo = $sheet->subs->values()->mapWithKeys(fn ($l, $i) => [$l->id => $i + 1]);
        $logs = \App\Models\Log\LogHistory::where('company_id', $sheet->company_id)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('loggable_type', CostSheet::class)->where('loggable_id', $sheet->id))
                ->orWhere(fn ($w) => $w->where('loggable_type', \App\Models\Job\CostSheetSub::class)->whereIn('loggable_id', $subIds)))
            ->orderByDesc('id')->limit(300)->get();

        $descIds = $sheet->subs->pluck('description_id');
        foreach ($logs as $log) {
            foreach (['old', 'new'] as $side) {
                if (isset($log->changes[$side]['description_id'])) $descIds->push($log->changes[$side]['description_id']);
            }
        }
        $desc = DB::table('descriptions')->whereIn('id', $descIds->filter()->unique())
            ->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->pluck('description', 'id');
        $invoices = DB::table('customer_invoices')->where('company_id', companyId())
            ->whereIn('id', $logs->flatMap(fn ($l) => [$l->changes['old']['customer_invoice_id'] ?? null, $l->changes['new']['customer_invoice_id'] ?? null])->filter()->unique())
            ->pluck('row_no', 'id');
        $userName = fn ($id) => $id ? DB::table('users')->where('id', $id)->where('company_id', companyId())->value('name') : null;

        $labels = [
            'status' => __('Status'), 'customer_invoice_id' => __('Customer Invoice'), 'cost_sheet_date' => __('Cost Sheet Date'), 'currency' => __('Currency'),
            'currency_rate' => __('Ex. Rate'), 'terms' => __('Terms & Conditions'), 'sale_total' => __('Expected Sale'), 'cost_total' => __('Expected Cost'),
            'description_id' => __('Description'), 'comment' => __('Comment'), 'unit_id' => __('Unit'), 'bill' => __('Bill to customer'),
            'quantity' => __('Sale qty'), 'unit_price' => __('Sale price'), 'discount' => __('Discount'), 'tax_code' => __('Sale tax'),
            'cost_quantity' => __('Cost qty'), 'cost_unit_price' => __('Cost price'), 'cost_tax_code' => __('Cost tax'),
        ];
        $skip = ['updated_at', 'updated_by', 'created_by', 'sort', 'company_id', 'invoiced_at', 'row_no', 'created_at', 'id', 'source_type', 'source_id', 'source_sub_id', 'source_label'];
        $value = function ($field, $v) use ($desc, $invoices) {
            if ($v === null || $v === '') return '—';
            return match ($field) {
                'status' => (int) $v === CostSheet::INVOICED ? __('Invoiced') : __('Open'),
                'customer_invoice_id' => $invoices[$v] ?? '#' . $v,
                'description_id' => $desc[$v] ?? '#' . $v,
                'bill' => $v ? __('Yes') : __('No'),
                'cost_sheet_date' => \Carbon\Carbon::parse($v)->format('d-m-Y'),
                'quantity', 'cost_quantity' => rtrim(rtrim(number_format((float) $v, 4), '0'), '.'),
                'unit_price', 'cost_unit_price', 'sale_total', 'cost_total', 'currency_rate' => number_format((float) $v, decimals()),
                default => (string) $v,
            };
        };
        $lineText = fn (array $l) => trim(($l['description'] ?? '') . ' · ' . __('Sale') . ' ' . number_format((float) ($l['sale'] ?? 0), decimals())
            . ' · ' . __('Cost') . ' ' . number_format((float) ($l['cost'] ?? 0), decimals()) . (empty($l['bill']) ? ' · ' . __('cost only') : ''));

        $history = [];
        $invoicedLog = null;
        foreach ($logs as $log) {
            $isSheet = $log->loggable_type === CostSheet::class;
            $line = $isSheet ? null : ($lineNo[$log->loggable_id] ?? null);
            $lineName = $isSheet ? null : ($desc[$sheet->subs->firstWhere('id', $log->loggable_id)?->description_id] ?? '');
            $old = $log->changes['old'] ?? [];
            $new = $log->changes['new'] ?? [];
            $items = [];
            if ($log->action === 'created') {
                $title = $isSheet ? __('Cost sheet created') : __('Line :n added', ['n' => $line]) . ($lineName ? ': ' . $lineName : '');
            } elseif ($log->action === 'line added') {
                $title = __('Line added') . ': ' . $lineText($new);
            } elseif ($log->action === 'line removed') {
                $title = __('Line removed') . ': ' . $lineText($old);
            } elseif ($log->action === 'deleted') {
                $title = __('Deleted');
            } else {
                if ($isSheet && (int) ($new['status'] ?? 0) === CostSheet::INVOICED) {
                    $invoicedLog ??= $log;
                    $title = __('Final invoice created') . ': ' . ($invoices[$new['customer_invoice_id'] ?? 0] ?? '');
                } elseif ($isSheet && array_key_exists('status', $new) && (int) $new['status'] === CostSheet::OPEN) {
                    $title = __('Opened again (invoice deleted, cancelled or fully credited)');
                } else {
                    $title = $isSheet ? __('Cost sheet updated') : __('Line :n changed', ['n' => $line]) . ($lineName ? ': ' . $lineName : '');
                }
                foreach ($new as $field => $nv) {
                    if (in_array($field, $skip, true) || ($isSheet && in_array($field, ['status', 'customer_invoice_id'], true))) continue;
                    $was = $value($field, $old[$field] ?? null);
                    $now = $value($field, $nv);
                    if ($was !== $now) {   // 1 vs "1.000000" is not a change
                        $items[] = ['field' => $labels[$field] ?? $field, 'old' => $was, 'new' => $now];
                    }
                }
                if (!$items && in_array($title, [__('Cost sheet updated')], true)) continue;   // nothing a person would call a change
                if (!$items && !$isSheet) continue;
            }
            $history[] = ['at' => $log->created_at, 'by' => $log->user_id['name'] ?? '—', 'title' => $title, 'items' => $items];
        }

        $activity = [
            'created' => [$sheet->created_at, $userName($sheet->created_by) ?? optional($logs->where('loggable_type', CostSheet::class)->firstWhere('action', 'created'))->user_id['name'] ?? null],
            'updated' => [$sheet->updated_at, $userName($sheet->updated_by)],
            'invoiced' => $sheet->locked() ? [$sheet->invoiced_at ?? $invoicedLog?->created_at, $invoicedLog?->user_id['name'] ?? $userName($sheet->updated_by)] : null,
        ];

        return [$activity, $history];
    }

    private function lineSummary(array $v): array
    {
        $name = DB::table('descriptions')->where('id', $v['description_id'] ?? 0)
            ->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->value('description');

        return ['description' => $name, 'bill' => (bool) ($v['bill'] ?? false), 'sale' => round((float) ($v['quantity'] ?? 0) * (float) ($v['unit_price'] ?? 0), 2),
            'cost' => round((float) ($v['cost_quantity'] ?? 0) * (float) ($v['cost_unit_price'] ?? 0), 2)];
    }

    private function logLine(CostSheet $sheet, string $action, array $changes): void
    {
        $user = auth()->user();
        \App\Models\Log\LogHistory::create([
            'company_id' => $sheet->company_id, 'loggable_type' => CostSheet::class, 'loggable_id' => $sheet->id, 'loggable_number' => $sheet->row_no,
            'user_id' => $user ? ['id' => $user->id, 'name' => $user->name] : ['id' => null, 'name' => 'System'], 'action' => $action, 'changes' => $changes,
        ]);
    }

    /** "Create final invoice": a draft customer invoice from the ticked lines, through the invoice's own save (same checks); then the sheet locks. */
    public function invoice($id)
    {
        abort_unless(CostSheet::enabled(), 404);
        abort_unless(userCan('finances.customer-invoices', 'create'), 403);
        $job = $this->job($id);
        $sheet = CostSheet::where('job_id', $job->id)->first();
        if (!$sheet) {
            return response()->json(['status' => 'error', 'message' => __('Save the cost sheet first.')], 422);
        }
        if ($sheet->locked()) {
            return response()->json(['status' => 'error', 'message' => __('This cost sheet is already invoiced.')], 422);
        }
        if (!$sheet->billableLines()) {
            return response()->json(['status' => 'error', 'message' => __('No line is ticked "Bill to customer".')], 422);
        }
        if (!$job->customer) {
            return response()->json(['status' => 'error', 'message' => __('This job has no customer.')], 422);
        }

        $payload = [
            'job_id' => $job->id, 'customer' => encodeId($job->customer->id),
            'invoice_date' => now()->format('d-m-Y'), 'due_date' => now()->addDays((int) ($job->customer->credit_days ?: 30))->format('d-m-Y'),
            'terms' => $sheet->terms,
        ] + $sheet->invoiceLines();

        $request = Request::create('/invoice/customer/create', 'POST', $payload);
        $request->attributes->set('cost_sheet_id', $sheet->id);   // set by the server only: the one way past "invoices come from the cost sheet"
        $request->setUserResolver(fn () => auth()->user());

        return DB::transaction(function () use ($request, $sheet) {
            $res = app(CustomerInvoiceController::class)->store($request);
            $body = $res->getData(true);
            if (($body['status'] ?? null) !== 'success' || empty($body['customer_id'])) {
                return $res;
            }
            $sheet->update(['status' => CostSheet::INVOICED, 'customer_invoice_id' => $body['customer_id'], 'invoiced_at' => now(), 'updated_by' => auth()->id()]);
            $invoice = CustomerInvoice::find($body['customer_id']);

            return response()->json(['status' => 'success', 'message' => __('Draft invoice :no created from the cost sheet.', ['no' => $invoice?->row_no]),
                'invoice_id' => $body['customer_id'], 'invoice_no' => $invoice?->row_no]);
        });
    }
}

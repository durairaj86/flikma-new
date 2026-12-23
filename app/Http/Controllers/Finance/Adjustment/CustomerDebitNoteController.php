<?php

namespace App\Http\Controllers\Finance\Adjustment;

use App\Enums\CustomerDebitNoteEnum;
use App\Http\Controllers\Controller;
use App\Models\Finance\Account\Account;
use App\Models\Finance\Adjustment\CustomerDebitNote;
use App\Models\Finance\Adjustment\CustomerDebitNoteSub;
use App\Models\Finance\CustomerInvoice\CustomerInvoice;
use App\Models\Finance\Finance;
use App\Models\Finance\FinanceSub;
use App\Models\Job\Job;
use App\Models\Master\Description;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * Debit note to a customer against one of their approved invoices (an extra charge that was missed): it raises the receivable.
 * Approval posts  DR Accounts Receivable / CR revenue (per line account) + CR Output VAT.
 * The note is its own open item: the invoice itself is not changed, collections settle the note (phase 2).
 */
class CustomerDebitNoteController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    private const AR_ACCOUNT = 5;          // 1130 Accounts Receivable
    private const OUTPUT_VAT_ACCOUNT = 20; // 2130 Output VAT Payable
    private const REVENUE_ACCOUNT = 38;    // 4160 Sales Revenue (a line without an account)

    /** Reason codes and their words (form, drawer, print). */
    public static function reasons(): array
    {
        return [
            'missed_charge' => __('Missed / Additional Charge'),
            'rate_difference' => __('Rate Difference (Undercharged)'),
            'extra_service' => __('Extra Service Provided'),
            'demurrage_detention' => __('Demurrage / Detention'),
            'vat_correction' => __('VAT Correction'),
            'manual_adjustment' => __('Manual Adjustment'),
        ];
    }

    private function formData(CustomerDebitNote $debitNote, bool $prefill = false): array
    {
        return [
            'debitNote' => $debitNote,
            'prefill' => $prefill,
            'parents' => Account::where('type', '!=', 'Equity')->where('is_active', 1)->orderBy('name')->get(),
            'subAccounts' => Account::where('type', '!=', 'Equity')->where('is_grouped', 0)->orderBy('name')->get(),
            'customerInvoices' => CustomerInvoice::where('status', 3)->with('customer:id,name_en')->orderByDesc('id')
                ->get(['id', 'row_no', 'customer_id', 'job_id', 'job_no', 'grand_total', 'currency']),
        ];
    }

    public function modal(Request $request)
    {
        $debitNote = new CustomerDebitNote();
        $debitNote->setRelation('customerDebitNoteSubs', collect([new CustomerDebitNoteSub()]));
        $debitNote->setRelation('documents', collect());
        // "Debit Note" button of a customer invoice: start from that (approved) invoice
        $prefill = false;
        if ($request->filled('invoiceId') && ($src = CustomerInvoice::where('status', 3)->find((int) $request->query('invoiceId')))) {
            $debitNote->invoice_id = $src->id;
            $debitNote->customer_id = $src->customer_id;
            $debitNote->job_id = $src->job_id;
            $debitNote->job_no = $src->job_no;
            $debitNote->currency = $src->currency;
            $debitNote->currency_rate = $src->currency_rate;
            $prefill = true;
        }

        return view('modules.finance.customer-debit-note.form', $this->formData($debitNote, $prefill));
    }

    public function edit($id)
    {
        $debitNote = CustomerDebitNote::with(['customerDebitNoteSubs', 'documents'])->findOrFail($id);

        return view('modules.finance.customer-debit-note.form', $this->formData($debitNote));
    }

    /** Shared list filters, so rows, tab counts and summary cards always agree. */
    private function applyFilters($query, array $filter)
    {
        return $query
            ->when(isset($filter['filter-from-date'], $filter['filter-to-date']), function ($q) use ($filter) {
                $q->where('posted_at', '>=', Carbon::parse($filter['filter-from-date'])->startOfDay())
                    ->where('posted_at', '<', Carbon::parse($filter['filter-to-date'])->addDay()->startOfDay());
            })
            ->when(!empty($filter['customers']), fn($q) => $q->whereIn('customer_id', decodeIds($filter['customers'])))
            ->when(!empty($filter['invoice']), fn($q) => $q->where('invoice_id', (int) $filter['invoice']))
            ->when(!empty($filter['customSearch']), function ($q) use ($filter) {
                $search = $filter['customSearch'];
                $q->where(function ($q) use ($search) {
                    $q->where('row_no', 'like', "%{$search}%")
                        ->orWhere('job_no', 'like', "%{$search}%")
                        ->orWhere('invoice_no', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn($s) => $s->where('name_en', 'like', "%{$search}%")->orWhere('name_ar', 'like', "%{$search}%"));
                });
            });
    }

    public function fetchAllRows(Request $request)
    {
        $filter = $request->filterData ?? [];

        $rows = CustomerDebitNote::select('id', 'row_no', 'posted_at', 'job_id', 'job_no', 'customer_id', 'invoice_id', 'invoice_no', 'currency',
            'sub_total', 'tax_total', 'grand_total', 'status', 'created_at', 'company_id')
            ->with(['customer:id,name_en,name_ar,row_no', 'job:id,shipment_mode'])
            ->when($request->tab && $request->tab !== 'all', fn($q) => $q->where('status', CustomerDebitNoteEnum::fromName($request->tab)))
            ->tap(fn($q) => $this->applyFilters($q, $filter))
            ->orderByDesc('id');

        $statusCounts = $this->applyFilters(CustomerDebitNote::select('status', DB::raw('COUNT(*) as total')), $filter)
            ->groupBy('status')->pluck('total', 'status')->toArray();
        $allCounts = [];
        foreach (CustomerDebitNoteEnum::cases() as $status) {
            $allCounts[$status->name] = $statusCounts[$status->value] ?? 0;
        }
        $allCounts['all'] = array_sum($allCounts);

        $d = CustomerDebitNoteEnum::DRAFT->value;
        $a = CustomerDebitNoteEnum::APPROVED->value;
        $c = CustomerDebitNoteEnum::CANCELLED->value;
        // company currency, so notes in different currencies add up; the total leaves out cancelled notes
        $summary = $this->applyFilters(CustomerDebitNote::select([
            DB::raw("SUM(CASE WHEN status != {$c} THEN base_grand_total ELSE 0 END) as overall_sales"),
            DB::raw("SUM(CASE WHEN status = {$d} THEN base_grand_total ELSE 0 END) as total_draft_grand"),
            DB::raw("SUM(CASE WHEN status = {$a} THEN base_grand_total ELSE 0 END) as total_approved_grand"),
            DB::raw("SUM(CASE WHEN status = {$c} THEN base_grand_total ELSE 0 END) as total_cancelled_grand"),
        ]), $filter)->first();

        $decimals = decimals();

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => fn($m) => $m->id,
                'data-name' => fn($m) => __('Customer Debit Note') . ' #' . htmlspecialchars($m->row_no ?? $m->id, ENT_QUOTES, 'UTF-8'),
                'class' => 'row-item',
                'id' => fn($m) => 'customer-debit-note-' . $m->id,
            ])
            ->editColumn('posted_at', fn($m) => $m->posted_at ? Carbon::parse($m->posted_at)->format('d-m-Y') : '')
            ->editColumn('currency', fn($m) => strtoupper((string) $m->currency))
            ->editColumn('invoice_no', fn($m) => $m->invoice_no ?: '-')
            ->editColumn('sub_total', fn($m) => number_format((float) $m->sub_total, $decimals))
            ->editColumn('tax_total', fn($m) => number_format((float) $m->tax_total, $decimals))
            ->editColumn('grand_total', fn($m) => number_format((float) $m->grand_total, $decimals))
            ->with(['statusCounts' => $allCounts, 'salesSummary' => $summary])
            ->toJson();
    }

    public function store(Request $request)
    {
        if ($request->has('unit_price')) {
            $request->merge(['unit_price' => collect($request->unit_price)->map(fn($v) => str_replace(',', '', (string) $v))->toArray()]);
        }

        $validated = $request->validate([
            // an approved invoice of this company (the scoped model, so another company's id is refused)
            'invoice_id' => ['required', 'integer', function ($attr, $value, $fail) {
                if (!CustomerInvoice::whereKey($value)->where('status', 3)->exists()) {
                    $fail(__('Choose an approved customer invoice.'));
                }
            }],
            'debit_note_date' => 'required|date',
            'reason' => ['required', \Illuminate\Validation\Rule::in(array_keys(self::reasons()))],
            'terms' => 'nullable|string|max:1000',
            'description_id' => 'required|array|min:1',
            'description_id.*' => 'required|string|max:255',
            'account.*' => 'required',
            'comment.*' => 'nullable|string|max:500',
            'unit_id.*' => 'required|numeric',
            'quantity.*' => 'required|numeric|min:0.01',
            'unit_price.*' => 'required|numeric|gt:0|regex:/^\d+(\.\d{1,4})?$/',
            'tax.*' => 'nullable|string',
        ], [
            'invoice_id.required' => __('Choose the customer invoice this debit note adds a charge to.'),
            'unit_price.*.gt' => __('The price must be more than zero.'),
        ]);

        $this->assertPeriodOpen($validated['debit_note_date'], 'debit_note_date');
        $this->assertLineAccounts($request->input('account', []));

        $invoice = CustomerInvoice::findOrFail($validated['invoice_id']);
        // a general invoice (no job): its debit note needs the same explicit right
        if (!$invoice->job_id && !userCanExplicit('finances.general-invoices', 'create')) {
            return response()->json(['status' => 'error', 'message' => __('This invoice has no job. A debit note on it needs the General Invoice (no job) right.')], 403);
        }

        if ($request->filled('data-id')) {
            $debitNote = CustomerDebitNote::findOrFail($request->input('data-id'));
            if ((int) $debitNote->status !== CustomerDebitNoteEnum::DRAFT->value) {
                return response()->json(['status' => 'error', 'message' => __('Only a draft debit note can be edited.')], 422);
            }
        } else {
            $debitNote = new CustomerDebitNote();
            $debitNote->row_no = 'DRCD' . date('ydis') . rand(100, 999);
            $this->setBaseColumns($debitNote);
        }

        // Totals: a line keeps 4 decimals, the summary is always 2
        $subTotal = 0;
        $taxTotal = 0;
        foreach ($request->quantity as $i => $qty) {
            $lineTotal = round($qty * ($request->unit_price[$i] ?? 0), 4);
            $subTotal += $lineTotal;
            $taxTotal += round($lineTotal * (vatPercent($request->tax[$i] ?? 0) / 100), 4);
        }
        $subTotal = round($subTotal, 2);
        $taxTotal = round($taxTotal, 2);
        $grandTotal = round($subTotal + $taxTotal, 2);

        // A charge can be bigger than the invoice, but ask first; same for a second note of the same amount.
        if (!$request->boolean('confirm_debit')) {
            $others = CustomerDebitNote::where('invoice_id', $invoice->id)->where('status', '!=', CustomerDebitNoteEnum::CANCELLED->value)
                ->when($debitNote->id, fn($q) => $q->where('id', '!=', $debitNote->id))->get(['row_no', 'grand_total']);
            $notes = [];
            if ($grandTotal > (float) $invoice->grand_total + 0.005) {
                $notes[] = __('This debit note (:amount) is more than the invoice itself (:invoice). Please check the amount.', [
                    'amount' => number_format($grandTotal, 2), 'invoice' => number_format((float) $invoice->grand_total, 2)]);
            }
            if ($same = $others->first(fn($o) => abs((float) $o->grand_total - $grandTotal) < 0.005)) {
                $notes[] = __('A debit note with the same amount (:no) already exists for this invoice.', ['no' => $same->row_no]);
            }
            if ($notes) {
                return response()->json(['status' => 'confirm', 'confirm_field' => 'confirm_debit', 'message' => implode("\n\n", $notes)]);
            }
        }

        // Customer, job and currency always come from the invoice it adds to.
        $debitNote->invoice_id = $invoice->id;
        $debitNote->invoice_no = $invoice->row_no;
        $debitNote->customer_id = $invoice->customer_id;
        $debitNote->job_id = $invoice->job_id;
        $debitNote->job_no = $invoice->job_id ? ($invoice->job_no ?: Job::whereKey($invoice->job_id)->value('row_no')) : null;
        $debitNote->posted_at = formDate($validated['debit_note_date']);
        $debitNote->reason = $validated['reason'];
        $debitNote->terms = $validated['terms'] ?? null;
        $debitNote->currency = $invoice->currency ?: 'SAR';
        // only the exchange rate may differ (today's rate); always 1 when the invoice is in the company's own currency
        $enteredRate = (float) $request->input('currency_rate');
        $debitNote->currency_rate = strtoupper((string) $debitNote->currency) === strtoupper((string) (authUserCompany()->currency ?? 'SAR'))
            ? 1
            : ($enteredRate > 0 ? $enteredRate : (float) ($invoice->currency_rate ?: 1));
        $debitNote->sub_total = $subTotal;
        $debitNote->tax_total = $taxTotal;
        $debitNote->grand_total = $grandTotal;
        $debitNote->base_sub_total = round($subTotal * $debitNote->currency_rate, 2);
        $debitNote->base_tax_total = round($taxTotal * $debitNote->currency_rate, 2);
        $debitNote->base_grand_total = $debitNote->base_sub_total + $debitNote->base_tax_total;
        $debitNote->status = CustomerDebitNoteEnum::DRAFT->value;

        DB::beginTransaction();
        try {
            $debitNote->save();
            $companyId = $debitNote->company_id;

            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                    $path = $file->storeAs('documents/' . $companyId . '/customer_debit_note/' . $debitNote->id, $name, 'public');
                    $debitNote->documents()->create([
                        'document_type' => CustomerDebitNote::class, 'file_path' => $path, 'file_name' => $file->getClientOriginalName(),
                        'title' => 'customer_debit_note', 'posted_date' => now(), 'user_id' => Auth::id(), 'company_id' => $companyId,
                    ]);
                }
            }

            $descriptions = Description::descriptions()->keyBy('id');
            $lines = [];
            foreach ($request->description_id as $i => $desc) {
                $qty = $request->quantity[$i] ?? 0;
                $price = $request->unit_price[$i] ?? 0;
                $taxRate = vatPercent($request->tax[$i] ?? 0);
                $lineTotal = round($qty * $price, 4);
                $lineTax = round($lineTotal * ($taxRate / 100), 4);
                $lines[] = [
                    'customer_debit_note_id' => $debitNote->id,
                    'company_id' => $companyId,
                    'account_id' => $request->account[$i],
                    'description_id' => $desc,
                    'description' => $descriptions[$desc]->description ?? null,
                    'comment' => $request->comment[$i] ?? null,
                    'unit_id' => $request->unit_id[$i],
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'line_total' => $lineTotal,
                    'tax_code' => $request->tax[$i] ?? null,
                    'tax_percent' => $taxRate,
                    'tax_amount' => $lineTax,
                    'total' => $lineTotal,
                    'total_with_tax' => $lineTotal + $lineTax,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            DB::table('customer_debit_note_subs')->where('customer_debit_note_id', $debitNote->id)->delete();
            DB::table('customer_debit_note_subs')->insert($lines);

            DB::commit();

            return response()->json(['status' => 'success', 'message' => __('Debit note saved successfully'), 'debit_note_id' => $debitNote->id]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json(['status' => 'error', 'message' => __('Error saving debit note: ') . $e->getMessage()], 500);
        }
    }

    public function actions($id)
    {
        $dn = CustomerDebitNote::select('id', 'row_no', 'status')->findOrFail($id);
        $menu = collect();
        $status = (int) $dn->status;
        $draft = $status === CustomerDebitNoteEnum::DRAFT->value;

        if ($draft) {
            $menu->push([
                'label' => __('Move to'), 'type' => 'submenu', 'separator' => 'after', 'icon' => 'move_to',
                'items' => [
                    ['label' => __('Approved'), 'code' => '01CSBK', 'id' => 'row_approved', 'data-id' => $dn->id, 'data-value' => CustomerDebitNoteEnum::APPROVED->value, 'icon' => 'confirmed'],
                    ['label' => __('Cancelled'), 'code' => '01CSRJ', 'id' => 'row_rejected', 'class' => 'row_rejected', 'data-id' => $dn->id, 'data-value' => CustomerDebitNoteEnum::CANCELLED->value, 'icon' => 'rejected'],
                ],
            ]);
        } elseif ($status === CustomerDebitNoteEnum::APPROVED->value) {
            // an approved note can be called off (its entry is removed) while nothing has been collected against it
            $menu->push([
                'label' => __('Move to'), 'type' => 'submenu', 'separator' => 'after', 'icon' => 'move_to',
                'items' => [
                    ['label' => __('Cancelled'), 'code' => '01CSRJ', 'id' => 'row_rejected', 'class' => 'row_rejected', 'data-id' => $dn->id, 'data-value' => CustomerDebitNoteEnum::CANCELLED->value, 'icon' => 'rejected'],
                ],
            ]);
        }
        $menu->push(['label' => __('View'), 'code' => '01CSVW', 'id' => 'row_view', 'class' => 'row_view', 'data-id' => $dn->id, 'type' => 'item', 'icon' => 'view']);
        $menu->push(['label' => __('Print'), 'code' => '01CSPR', 'id' => 'row_print', 'class' => 'row_print', 'data-id' => $dn->id, 'type' => 'item', 'icon' => 'print',
            'onclick' => 'CUSTOMER_DEBIT_NOTE.printPreview(' . $dn->id . ')', 'separator' => $draft ? 'after' : null]);
        if ($draft) {
            $menu->push(['label' => __('Edit'), 'code' => '01CSED', 'id' => 'row_edit', 'class' => 'row_edit', 'data-id' => $dn->id, 'type' => 'item', 'icon' => 'edit']);
            $menu->push(['label' => __('Delete'), 'code' => '01CSDL', 'id' => 'row_delete', 'class' => 'row_delete', 'data-id' => $dn->id, 'type' => 'item', 'icon' => 'delete']);
        }

        return response()->json($menu->values());
    }

    public function updateStatus($id, $status): \Illuminate\Http\JsonResponse
    {
        $dn = CustomerDebitNote::with('customerDebitNoteSubs')->findOrFail($id);
        $previous = (int) $dn->status;
        $status = (int) $status;
        if (!CustomerDebitNoteEnum::tryFrom($status) || $status === $previous) {
            return response()->json(['status' => 'error', 'message' => __('This status change is not allowed.')], 422);
        }
        if ($previous === CustomerDebitNoteEnum::CANCELLED->value) {
            return response()->json(['status' => 'error', 'message' => __('A cancelled debit note cannot be changed.')], 422);
        }
        // taking an approved note back removes its entry: not in a closed period, not once it is (partly) collected
        if ($locked = $this->refuseInClosedPeriod($dn->getRawOriginal('posted_at'), $previous, $status, CustomerDebitNoteEnum::APPROVED->value)) {
            return $locked;
        }
        if ($previous === CustomerDebitNoteEnum::APPROVED->value && (float) $dn->paid_amount > 0) {
            return response()->json(['status' => 'error', 'message' => __('This debit note is already (partly) collected. Move the collection back to draft first.')], 422);
        }

        DB::beginTransaction();
        try {
            if ($status === CustomerDebitNoteEnum::APPROVED->value) {
                if ($previous !== CustomerDebitNoteEnum::DRAFT->value) {
                    DB::rollBack();

                    return response()->json(['status' => 'error', 'message' => __('Only a draft debit note can be approved.')], 422);
                }
                // the invoice must still be approved: a note on a cancelled invoice would leave a charge with nothing behind it
                if (!CustomerInvoice::whereKey($dn->invoice_id)->where('status', 3)->exists()) {
                    DB::rollBack();

                    return response()->json(['status' => 'error', 'message' => __('The invoice of this debit note is no longer approved.')], 422);
                }
                $this->assertPeriodOpen($dn->posted_at, 'debit_note_date');

                $dn->status = CustomerDebitNoteEnum::APPROVED->value;
                $prefix = 'DR-' . Carbon::parse($dn->posted_at)->format('y') . '-';
                $dn->unique_row_no = DocumentNumber::next(CustomerDebitNote::class, $prefix);
                $dn->draft_no = $dn->row_no;
                $dn->row_no = $prefix . sprintf('%04d', $dn->unique_row_no);
                $dn->save();

                $this->postToLedger($dn);
            } else {
                $dn->status = $status;
                $dn->save();
                if ($previous === CustomerDebitNoteEnum::APPROVED->value) {
                    $this->removeFromLedger($dn);
                }
            }
            DB::commit();
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => __('Debit note status updated successfully!'),
            'data' => ['id' => $dn->id, 'status' => $dn->status],
        ]);
    }

    /** DR Accounts Receivable / CR revenue accounts (per line) + CR Output VAT. */
    private function postToLedger(CustomerDebitNote $dn): void
    {
        $this->removeFromLedger($dn);

        $rate = (float) ($dn->currency_rate ?: 1);
        $grand = (float) $dn->grand_total;
        // the note's own SAR totals (saved rounded), so the entry matches the document to the cent
        $baseSub = (float) ($dn->base_sub_total ?: round((float) $dn->sub_total * $rate, 2));
        $baseTax = (float) ($dn->base_tax_total ?: round((float) $dn->tax_total * $rate, 2));
        $baseGrand = round($baseSub + $baseTax, 2);

        $finance = new Finance();
        $finance->voucher_no = $dn->row_no;
        $finance->voucher_type = 'CDN';
        $finance->reference_no = $dn->row_no;
        $finance->reference_date = formDate($dn->posted_at);
        $finance->customer_id = $dn->customer_id;
        $finance->narration = 'Customer Debit Note: ' . $dn->row_no . ($dn->invoice_no ? ' against invoice ' . $dn->invoice_no : '');
        $finance->currency = $dn->currency ?? 'SAR';
        $finance->exchange_rate = $rate;
        $finance->total_debit = $grand;
        $finance->total_credit = $grand;
        $finance->base_currency = 'SAR';
        $finance->base_total_debit = $baseGrand;
        $finance->base_total_credit = $baseGrand;
        $finance->job_id = $dn->job_id;
        $finance->job_no = $dn->job_no ?? '';
        $finance->is_approved = 1;
        $finance->posted_at = now();
        $finance->linked_id = $dn->id;
        $finance->linked_type = CustomerDebitNote::class;
        // written here (not left to the hourly sync) so the supplier debit note's "linked_type LIKE %debitnote" lookup never picks it up
        $finance->source_type = 'customer_debit_note';
        $finance->source_id = $dn->id;
        $finance->company_id = $dn->company_id;
        $finance->user_id = Auth::id();
        $finance->save();

        $common = [
            'finance_id' => $finance->id, 'voucher_no' => $finance->voucher_no, 'voucher_type' => 'CDN',
            'reference_no' => $finance->reference_no, 'reference_date' => formDate($dn->posted_at),
            'currency' => $finance->currency, 'exchange_rate' => $rate, 'base_currency' => 'SAR',
            'customer_id' => $dn->customer_id, 'job_id' => $dn->job_id, 'job_no' => $dn->job_no ?? '',
            'company_id' => $dn->company_id, 'user_id' => Auth::id(), 'is_tax_line' => 0, 'is_auto_generated' => 1,
            'linked_id' => $dn->id, 'linked_type' => CustomerDebitNote::class,
            'source_type' => 'customer_debit_note', 'source_id' => $dn->id,
            'created_at' => now(), 'updated_at' => now(),
        ];

        $subs = [];
        // DR Accounts Receivable for the whole note: the customer's open item
        $subs[] = array_merge($common, [
            'account_id' => self::AR_ACCOUNT,
            'description' => 'Receivable - Customer Debit Note ' . $dn->row_no,
            'debit' => $grand, 'credit' => 0, 'base_debit' => $baseGrand, 'base_credit' => 0,
            'partner_type' => 'customer', 'partner_id' => $dn->customer_id, 'is_reconcilable' => 1,
        ]);
        // CR the revenue accounts; lines keep 4 decimals: fit them so they add up exactly to the subtotal (and to it in SAR)
        $lines = $dn->customerDebitNoteSubs->values();
        $amounts = \App\Services\Finance\Rounding::fit($lines->map(fn ($l) => (float) ($l->total ?? $l->line_total ?? 0))->all(), (float) $dn->sub_total);
        $bases = \App\Services\Finance\Rounding::fit($lines->map(fn ($l) => (float) ($l->total ?? $l->line_total ?? 0) * $rate)->all(), $baseSub);
        foreach ($lines as $i => $line) {
            $subs[] = array_merge($common, [
                'account_id' => $line->account_id ?: self::REVENUE_ACCOUNT,
                'description' => 'Customer Debit Note - ' . ($line->description ?? $dn->row_no),
                'debit' => 0, 'credit' => $amounts[$i], 'base_debit' => 0, 'base_credit' => $bases[$i],
                'partner_type' => null, 'partner_id' => null, 'is_reconcilable' => 0,
            ]);
        }
        // CR Output VAT
        if ((float) $dn->tax_total > 0) {
            $subs[] = array_merge($common, [
                'account_id' => self::OUTPUT_VAT_ACCOUNT,
                'description' => 'Output VAT - Customer Debit Note ' . $dn->row_no,
                'debit' => 0, 'credit' => (float) $dn->tax_total, 'base_debit' => 0, 'base_credit' => $baseTax,
                'is_tax_line' => 1, 'partner_type' => null, 'partner_id' => null, 'is_reconcilable' => 0,
            ]);
        }
        FinanceSub::insert($subs);
    }

    private function removeFromLedger(CustomerDebitNote $dn): void
    {
        foreach (Finance::where('linked_id', $dn->id)->where('linked_type', CustomerDebitNote::class)->get() as $finance) {
            FinanceSub::where('finance_id', $finance->id)->delete();
            $finance->delete();
        }
    }

    public function overview($id)
    {
        $debitNote = CustomerDebitNote::with(['customerDebitNoteSubs', 'customer', 'job', 'invoice', 'documents'])->findOrFail($id);
        $descriptions = Description::descriptions()->pluck('description', 'id')->toArray();
        [$origin, $timeline] = $this->timeline($debitNote);
        [$activity, $history] = \App\Services\Log\RecordHistory::build($debitNote,
            ['row_no' => __('Debit Note No.'), 'posted_at' => __('Date'), 'customer_id' => __('Customer'), 'invoice_id' => __('Invoice'),
             'job_id' => __('Job'), 'currency_rate' => __('Ex. Rate'), 'sub_total' => __('Subtotal'), 'tax_total' => __('VAT'), 'grand_total' => __('Total')],
            ['status' => fn ($v) => is_numeric($v) ? CustomerDebitNoteEnum::tryFrom((int) $v)?->label() : __(ucfirst((string) $v)),
             'customer_id' => fn ($v) => \App\Models\Customer\Customer::whereKey($v)->value('name_en'),
             'invoice_id' => fn ($v) => CustomerInvoice::whereKey($v)->value('row_no'),
             'job_id' => fn ($v) => Job::whereKey($v)->value('row_no')],
            ['posted_at', 'old_invoice_date'], ['sub_total', 'tax_total', 'grand_total', 'currency_rate'],
            fn ($v) => is_numeric($v) ? CustomerDebitNoteEnum::tryFrom((int) $v)?->label() : __(ucfirst((string) $v)),
            ['base_sub_total', 'base_tax_total', 'base_grand_total', 'job_no', 'invoice_no', 'draft_no', 'paid_amount', 'base_paid_amount', 'qr']);

        return view('modules.finance.customer-debit-note.view-overview', compact('debitNote', 'descriptions', 'origin', 'timeline', 'activity', 'history'));
    }

    /** Time frame: the job's origin (enquiry -> quotation -> job), the invoice the charge is added to, then the debit note's own life. */
    private function timeline(CustomerDebitNote $dn): array
    {
        $events = [];
        $rank = 0;
        $add = function ($label, $at, $icon, $module, $by = null, $meta = null, $link = null) use (&$events, &$rank) {
            if (!$at) return;
            $events[] = ['label' => $label, 'at' => $at, 'icon' => $icon, 'module' => $module, 'by' => $by, 'meta' => $meta, 'link' => $link,
                'rank' => $rank, 'key' => Carbon::parse($at)->timestamp, 'seq' => count($events)];
        };

        $inv = $dn->invoice;
        $job = $dn->job;
        $quotation = $job && $job->quotation_id ? \App\Models\Quotation\Quotation::find($job->quotation_id) : null;
        $enquiry = $quotation && $quotation->enquiry_id ? \App\Models\Enquiry\Enquiry::find($quotation->enquiry_id) : null;

        if ($enquiry) $add(__('Enquiry created') . ' · ' . $enquiry->row_no, $enquiry->created_at, 'bi-chat-left-text', 'enquiry', null, null, ['enquiry', $enquiry->id, $enquiry->row_no]);
        if ($quotation) $add(__('Quotation posted') . ' · ' . $quotation->row_no, $quotation->created_at, 'bi-file-earmark-text', 'quotation', null, null, ['quotation', $quotation->id, $quotation->row_no]);
        if ($job) $add(($quotation ? __('Converted to job') : __('Job created')) . ' · ' . $job->row_no, $job->created_at, 'bi-briefcase', 'job', null, null, ['job', $job->id, $job->row_no]);

        $rank = 1;
        $origin = $quotation
            ? ($enquiry ? __('Enquiry') . ' → ' : '') . __('Quotation') . ' → ' . __('Job') . ' → ' . __('Invoice') . ' → ' . __('Debit Note')
            : ($job ? __('Job') . ' → ' . __('Invoice') . ' → ' . __('Debit Note') : __('Invoice') . ' → ' . __('Debit Note'));

        if ($inv) {
            $add(__('Invoice created') . ' · ' . $inv->row_no, $inv->created_at, 'bi-receipt', 'invoice', null,
                number_format((float) $inv->grand_total, decimals()), ['invoice', $inv->id, $inv->row_no]);
        }

        $labels = [1 => __('Moved to Draft'), 2 => __('Approved'), 3 => __('Cancelled')];
        $ignore = ['status', 'updated_at', 'unique_row_no', 'draft_no', 'row_no'];
        $seen = false;
        $logs = \App\Models\Log\LogHistory::where('loggable_type', CustomerDebitNote::class)->where('loggable_id', $dn->id)
            ->where('created_at', '>=', $dn->created_at->copy()->subSeconds(5))->orderBy('id')->get();
        foreach ($logs as $log) {
            $by = $log->user_id['name'] ?? null;
            if ($log->action === 'created') {
                $seen = true;
                $add(__('Debit note created') . ' · ' . $dn->row_no, $log->created_at, 'bi-receipt-cutoff', 'customer_debit_note', $by, number_format((float) $dn->grand_total, decimals()));
            } elseif ($log->action === 'updated') {
                $new = $log->changes['new'] ?? [];
                if (isset($new['status'])) {
                    $st = (int) $new['status'];
                    $add($labels[$st] ?? __('Status changed'), $log->created_at, $st === 2 ? 'bi-check-circle' : ($st === 3 ? 'bi-x-circle' : 'bi-clock'), 'customer_debit_note', $by);
                } elseif (array_diff(array_keys($new), $ignore)) {
                    $add(__('Debit note updated'), $log->created_at, 'bi-pencil-square', 'customer_debit_note', $by);
                }
            }
        }
        if (!$seen) $add(__('Debit note created') . ' · ' . $dn->row_no, $dn->created_at, 'bi-receipt-cutoff', 'customer_debit_note', null, number_format((float) $dn->grand_total, decimals()));

        usort($events, fn($a, $b) => [$a['rank'], $a['rank'] ? $a['key'] : $a['seq'], $a['seq']] <=> [$b['rank'], $b['rank'] ? $b['key'] : $b['seq'], $b['seq']]);

        return [$origin, $events];
    }

    public function print($id)
    {
        $debitNote = CustomerDebitNote::with(['customerDebitNoteSubs', 'customer', 'job', 'invoice'])->findOrFail($id);

        return view('modules.finance.customer-debit-note.print', ['debitNote' => $debitNote, 'company' => authUserCompany()]);
    }

    public function delete($id)
    {
        $model = CustomerDebitNote::findOrFail($id);
        $guard = app(\App\Services\DeletionGuard::class);
        if ($why = $guard->blockers('customer_debit_note', (int) $id)) {
            return $guard->refusal(__('debit note'), $why);
        }

        DB::transaction(function () use ($model, $id) {
            DB::table('customer_debit_note_subs')->where('customer_debit_note_id', $id)->delete();
            $model->delete();
        });

        return response()->json(['status' => 'success', 'message' => __('Debit note deleted successfully')]);
    }

    /** Approve selected on the Draft tab (Concerns\BulkApproves). */
    protected function bulkApproveTarget(): array
    {
        return ['model' => CustomerDebitNote::class, 'draft' => [CustomerDebitNoteEnum::DRAFT->value], 'approved' => CustomerDebitNoteEnum::APPROVED->value, 'number' => 'row_no'];
    }
}

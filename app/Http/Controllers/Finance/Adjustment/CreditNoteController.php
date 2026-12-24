<?php

namespace App\Http\Controllers\Finance\Adjustment;

use App\Services\DocumentNumber;
use App\Enums\CreditNoteEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Zatca\ZatcaController;
use App\Models\Finance\Account\Account;
use App\Models\Finance\Adjustment\CreditNote;
use App\Models\Finance\Adjustment\CreditNoteSub;
use App\Models\Finance\CustomerInvoice\CustomerInvoice;
use App\Models\Finance\Finance;
use App\Models\Finance\FinanceSub;
use App\Models\Job\Job;
use App\Models\Master\Description;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mockery\Exception;
use Yajra\DataTables\Facades\DataTables;

class CreditNoteController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    public function modal(Request $request): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        $creditNote = new CreditNote();
        $creditNote->creditNoteSubs = [new CreditNoteSub()];
        // "Credit Note" button of a customer invoice: start from that (approved) invoice
        $prefill = false;
        if ($request->filled('invoiceId')) {
            $src = CustomerInvoice::where('status', 3)->find((int) $request->get('invoiceId'));
            if ($src) {
                $creditNote->invoice_id = $src->id;
                $creditNote->customer_id = $src->customer_id;
                $creditNote->job_id = $src->job_id;
                $prefill = true;
            }
        }
        $jobs = Job::select('id', 'row_no', 'customer_id')->with('customer:id,name_en')->get();
        $parents = Account::where('type', '!=', 'Equity')->where('is_active', 1)->orderBy('name')->get();//2=>Bank & Cash sub accounts

        $subAccounts = Account::where('type', '!=', 'Equity')->where('is_grouped', 0)->orderBy('name')->get();
        $customerInvoices = CustomerInvoice::where('status', 3)->with('customer:id,name_en')->get();
        return view('modules.finance.credit-note.credit-note-form', compact('creditNote', 'jobs', 'parents', 'subAccounts','customerInvoices', 'prefill'));
    }

    public function edit($id)
    {
        $creditNote = CreditNote::with(['creditNoteSubs', 'documents'])->findOrFail($id);
        $jobs = Job::select('id', 'row_no', 'customer_id')->with('customer:id,name_en')->get();
        //$accounts = Account::where('type', '!=', 'Equity')->get();
        $parents = Account::where('type', '!=', 'Equity')->where('is_active', 1)->orderBy('name')->get();//2=>Bank & Cash sub accounts

        $subAccounts = Account::where('type', '!=', 'Equity')->where('is_grouped', 0)->orderBy('name')->get();
        $customerInvoices = CustomerInvoice::where('status', 3)->with('customer:id,name_en')->get();
        return view('modules.finance.credit-note.credit-note-form', compact('creditNote', 'jobs', 'parents', 'subAccounts', 'customerInvoices'));
    }

    public function listBasedOnJob($job_id)
    {
        $job = Job::select('row_no')->findOrFail(decodeId($job_id));
        $job_no = $job->row_no;
        return view('modules.finance.credit-note.list', compact('job_id', 'job_no'));
    }

    public function fetchAllRows(Request $request, $job_id = 'list'): \Illuminate\Http\JsonResponse
    {
        if ($job_id != 'list') {
            $job_id = decodeId($job_id);
        }
        $filter = $request->filterData ?? [];

        // Base query for Credit Notes
        $rows = CreditNote::select(
            'credit_notes.row_no as row_no',
            'credit_notes.id as id',
            'posted_at',
            'job_id',
            'job_no',
            'customer_id',
            'invoice_id',
            'credit_notes.currency as currency',
            'sub_total',
            'tax_total',
            'grand_total',
            'credit_notes.status as status',
            'credit_notes.created_at as created_at',
            'credit_notes.company_id as company_id',
        )
            ->with(['customer:id,name_en,name_ar,row_no'])
            ->with(['job:id,shipment_mode'])
            ->with(['invoice:id,row_no'])
            ->when($request->tab && $request->tab !== 'all', function ($q) use ($request) {
                $q->where('credit_notes.status', CreditNoteEnum::fromName($request->tab));
            })
            ->when($job_id != 'list', function ($query) use ($job_id) {
                $query->where('job_id', $job_id);
            })
            ->when(isset($filter['filter-from-date'], $filter['filter-to-date']),
                function ($query) use ($filter) {
                    $from = Carbon::parse($filter['filter-from-date'])->startOfDay();
                    $to   = Carbon::parse($filter['filter-to-date'])->addDay()->startOfDay();

                    $query->where('posted_at', '>=', $from)
                        ->where('posted_at', '<',  $to);
                }
            )
            ->when(isset($filter['customSearch']) && !empty($filter['customSearch']), function ($query) use ($filter) {
                $search = $filter['customSearch'];
                $query->where(function ($q) use ($search) {
                    $q->where('credit_notes.row_no', 'like', "%{$search}%")
                        ->orWhere('job_no', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($q) use ($search) {
                            $q->where('name_en', 'like', "%{$search}%")
                                ->orWhere('name_ar', 'like', "%{$search}%");
                        })
                        ->orWhereHas('invoice', function ($q) use ($search) {
                            $q->where('row_no', 'like', "%{$search}%");
                        });
                });
            })
            ->when(isset($filter['customers']) && !empty($filter['customers']), function ($query) use ($filter) {
                $query->whereIn('customer_id', decodeIds($filter['customers']));
            })
            ->when(isset($filter['invoice']) && !empty($filter['invoice']), function ($query) use ($filter) {
                $query->where('invoice_id', decodeId($filter['invoice']));
            })
            ->orderBy('credit_notes.id', 'desc');

        // ✅ Get counts per status
        $statusCounts = CreditNote::select('status', DB::raw('COUNT(*) as total'))
            ->when($job_id != 'list', function ($query) use ($job_id) {
                $query->where('job_id', $job_id);
            })
            ->when(isset($filter['filter-from-date'], $filter['filter-to-date']),
                function ($query) use ($filter) {
                    $from = Carbon::parse($filter['filter-from-date'])->startOfDay();
                    $to   = Carbon::parse($filter['filter-to-date'])->addDay()->startOfDay();

                    $query->where('posted_at', '>=', $from)
                        ->where('posted_at', '<',  $to);
                }
            )
            ->when(isset($filter['customers']) && !empty($filter['customers']), function ($query) use ($filter) {
                $query->whereIn('customer_id', decodeIds($filter['customers']));
            })
            ->when(isset($filter['invoice']) && !empty($filter['invoice']), function ($query) use ($filter) {
                $query->where('invoice_id', decodeId($filter['invoice']));
            })
            ->when(isset($filter['customSearch']) && !empty($filter['customSearch']), function ($query) use ($filter) {
                $search = $filter['customSearch'];
                $query->where(function ($q) use ($search) {
                    $q->where('credit_notes.row_no', 'like', "%{$search}%")
                        ->orWhere('job_no', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($q) use ($search) {
                            $q->where('name_en', 'like', "%{$search}%")
                                ->orWhere('name_ar', 'like', "%{$search}%");
                        })
                        ->orWhereHas('invoice', function ($q) use ($search) {
                            $q->where('row_no', 'like', "%{$search}%");
                        });
                });
            })
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        // ✅ Calculate sales summary
        $salesSummary = CreditNote::select([
            // Overall Totals
            DB::raw('SUM(grand_total) as overall_sales'),

            // Draft Totals (status = 1)
            DB::raw('SUM(CASE WHEN status = 1 THEN grand_total ELSE 0 END) as total_draft_grand'),
            DB::raw('SUM(CASE WHEN status = 1 THEN sub_total ELSE 0 END) as total_draft_sub'),
            DB::raw('SUM(CASE WHEN status = 1 THEN tax_total ELSE 0 END) as total_draft_tax'),

            // Approved Totals (status = 2; 3 is Cancelled)
            DB::raw('SUM(CASE WHEN status = 2 THEN grand_total ELSE 0 END) as total_approved_grand'),
            DB::raw('SUM(CASE WHEN status = 2 THEN sub_total ELSE 0 END) as total_approved_sub'),
            DB::raw('SUM(CASE WHEN status = 2 THEN tax_total ELSE 0 END) as total_approved_tax'),
        ])
            ->when($job_id != 'list', function ($query) use ($job_id) {
                $query->where('job_id', $job_id);
            })
            ->when(isset($filter['filter-from-date'], $filter['filter-to-date']),
                function ($query) use ($filter) {
                    $from = Carbon::parse($filter['filter-from-date'])->startOfDay();
                    $to   = Carbon::parse($filter['filter-to-date'])->addDay()->startOfDay();

                    $query->where('posted_at', '>=', $from)
                        ->where('posted_at', '<',  $to);
                }
            )
            ->when(isset($filter['customers']) && !empty($filter['customers']), function ($query) use ($filter) {
                $query->whereIn('customer_id', decodeIds($filter['customers']));
            })
            ->when(isset($filter['invoice']) && !empty($filter['invoice']), function ($query) use ($filter) {
                $query->where('invoice_id', decodeId($filter['invoice']));
            })
            ->when(isset($filter['customSearch']) && !empty($filter['customSearch']), function ($query) use ($filter) {
                $search = $filter['customSearch'];
                $query->where(function ($q) use ($search) {
                    $q->where('credit_notes.row_no', 'like', "%{$search}%")
                        ->orWhere('job_no', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($q) use ($search) {
                            $q->where('name_en', 'like', "%{$search}%")
                                ->orWhere('name_ar', 'like', "%{$search}%");
                        })
                        ->orWhereHas('invoice', function ($q) use ($search) {
                            $q->where('row_no', 'like', "%{$search}%");
                        });
                });
            })
            ->first();

        // ✅ Normalize counts for all statuses
        $allCounts = [];
        foreach (CreditNoteEnum::cases() as $status) {
            $allCounts[$status->name] = $statusCounts[$status->value] ?? 0;
        }
        $allCounts['all'] = array_sum($allCounts);
        $decimals = decimals();

        // ✅ Return formatted DataTable
        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'data-name' => fn($model) => 'Credit Note #' . htmlspecialchars($model->row_no, ENT_QUOTES, 'UTF-8'),
                'class' => 'row-item',
                'id' => fn($model) => 'credit-note-' . strtolower($model->row_no ?? $model->id),
            ])
            ->editColumn('posted_at', fn($model) => \Carbon\Carbon::parse($model->posted_at)->format('d-m-Y'))
            ->editColumn('currency', fn($model) => strtoupper($model->currency))
            ->addColumn('customer_name', fn($model) => $model->customer?->name_en ? truncateName($model->customer?->name_en, 15) : '-')
            ->addColumn('invoice_no', fn($model) => $model->invoice?->row_no ?? '-')
            ->editColumn('sub_total', fn($model) => number_format($model->sub_total, $decimals))
            ->editColumn('tax_total', fn($model) => number_format($model->tax_total, $decimals))
            ->editColumn('grand_total', fn($model) => number_format($model->grand_total, $decimals))
            ->with([
                'statusCounts' => $allCounts,
                'salesSummary' => $salesSummary,
            ])
            ->toJson();
    }

    public function store(Request $request)
    {
        // Remove commas from all unit prices
        if ($request->has('unit_price')) {
            $request->merge([
                'unit_price' => collect($request->unit_price)
                    ->map(fn($v) => str_replace(',', '', $v))
                    ->toArray()
            ]);
        }
        $request->merge(['customer' => decodeId($request->input('customer'))]);

        $validated = $request->validate([
            'credit_note_type' => 'required',
            'invoice_id' => 'required|exists:customer_invoices,id',
            // the credited invoice must be this customer's: otherwise one customer's note settles another's invoice
            'customer' => ['required', 'company_exists:customers,id', function ($attr, $value, $fail) use ($request) {
                $owner = CustomerInvoice::whereKey($request->input('invoice_id'))->value('customer_id');
                if ($owner && (int) $owner !== (int) $value) {
                    $fail(__('The selected invoice belongs to another customer.'));
                }
            }],
            'credit_note_date' => 'required|date',
            // a credit note on a general invoice (no job) has no job either
            'job_id' => [\Illuminate\Validation\Rule::requiredIf(fn () => !CustomerInvoice::whereKey($request->input('invoice_id'))->whereNull('job_id')->exists()),
                'nullable', \Illuminate\Validation\Rule::exists('jobs', 'id')->where('company_id', companyId())],
            'reason' => 'required',
            //'currency_rate' => 'required',
            //'currency' => 'required|exists:currencies,code',
            'terms' => 'nullable|string|max:1000',

            'description_id.*' => 'required|string|max:255',
            'comment.*' => 'nullable|string|max:500',
            'unit_id.*' => 'required|numeric',
            'quantity.*' => 'required|numeric|min:1',
            'unit_price.*' => 'required|min:0|regex:/^\d+(\.\d{1,4})?$/',
            'discount.*' => 'nullable|numeric|min:0',
            'tax.*' => 'nullable|string',
        ]);

        $this->assertPeriodOpen($validated['credit_note_date'], 'credit_note_date');
        $this->assertLineAccounts($request->input('account', []));

        //$userId = Auth::id();
        $companyId = companyId();

        // 🔹 Fetch or create new
        if ($request->filled('data-id')) {
            $creditNote = CreditNote::findOrFail($request->input('data-id'));
            if ((int) $creditNote->getRawOriginal('status') !== CreditNoteEnum::DRAFT->value) {
                return response()->json(['status' => 'error', 'message' => __('Only a draft credit note can be edited.')], 422);
            }
        } else {
            $creditNote = new CreditNote();
            /*$cNYear = Carbon::parse($request->credit_note_date)->format('Y');
            $lastNo = Job::whereYear('posted_at', $cNYear)->max('unique_row_no') ?? 0;
            $creditNote->unique_row_no = $lastNo + 1;*/
            $creditNote->row_no = 'DRC' . date('ydis') . rand(100, 999);

            $job = Job::select('row_no')->find($request->input('job_id'));
            if ($job) {
                $creditNote->job_no = $job->row_no;
            }

            $this->setBaseColumns($creditNote);
        }

        // 🔹 Calculate totals
        $subTotal = 0;
        $taxTotal = 0;

        foreach ($request->quantity as $i => $qty) {
            $price = $request->unit_price[$i] ?? 0;
            $taxRate = vatPercent($request->tax[$i] ?? 0);

            $discount = min(round((float) ($request->discount[$i] ?? 0), 4), round($qty * $price, 4));   // the invoice line's discount, before VAT
            $lineTotal = round($qty * $price - $discount, 4);   // a line keeps up to 4 decimals; only the summary is rounded to 2
            $lineTax = round($lineTotal * ($taxRate / 100), 4);   // VAT per line to 4 decimals

            $subTotal += $lineTotal;
            $taxTotal += $lineTax;
        }

        // the summary is always 2 decimals
        $subTotal = round($subTotal, 2);
        $taxTotal = round($taxTotal, 2);
        $grandTotal = round($subTotal + $taxTotal, 2);

        // 🔹 Assign totals
        $creditNote->invoice_id = $validated['invoice_id'] ?? null;
        $creditNote->credit_note_type = $validated['credit_note_type'];
        $creditNote->job_id = $validated['job_id'] ?? null;
        $creditNote->customer_id = $validated['customer'] ?? null;
        $creditNote->posted_at = formDate($validated['credit_note_date']);
        $creditNote->reason = $validated['reason'];

        // A credit note only ever makes sense in the currency of the invoice
        // it's crediting — it must never be entered independently, or the AR
        // reversal posts at the wrong rate against a foreign-currency
        // invoice. Always derive it from the linked invoice, never the form.
        $linkedInvoice = CustomerInvoice::find($creditNote->invoice_id);
        $creditNote->currency = $linkedInvoice->currency ?? 'SAR';
        // The currency is the invoice's and cannot be changed; only the exchange rate may differ (today's rate), and
        // it is always 1 when the invoice is already in the company's own currency.
        $enteredRate = (float) $request->input('currency_rate');
        $creditNote->currency_rate = strtoupper((string) $creditNote->currency) === strtoupper((string) (authUserCompany()->currency ?? 'SAR'))
            ? 1
            : ($enteredRate > 0 ? $enteredRate : (float) ($linkedInvoice->currency_rate ?: 1));

        $creditNote->terms = $validated['terms'] ?? null;
        $creditNote->base_sub_total = round($creditNote->currency_rate * $subTotal, 2);
        $creditNote->base_tax_total = round($creditNote->currency_rate * $taxTotal, 2);
        $creditNote->sub_total = $subTotal;
        $creditNote->tax_total = $taxTotal;
        $creditNote->grand_total = $grandTotal;
        $creditNote->base_grand_total = $creditNote->base_sub_total + $creditNote->base_tax_total;
        $creditNote->status = 1;

        // Guard against crediting an invoice twice, or more than it was ever worth.
        if ($linkedInvoice) {
            $others = CreditNote::where('invoice_id', $linkedInvoice->id)->where('status', '!=', 3)
                ->when($creditNote->id, fn ($q) => $q->where('id', '!=', $creditNote->id))->get(['row_no', 'grand_total']);
            $alreadyCredited = (float) $others->sum('grand_total');
            if ($alreadyCredited + $grandTotal > (float) $linkedInvoice->grand_total + 0.005) {
                // never more than the invoice itself
                throw \Illuminate\Validation\ValidationException::withMessages(['grand_total' => __('Credit notes for this invoice would total :total, more than the invoice amount of :invoice.', [
                    'total' => number_format($alreadyCredited + $grandTotal, 2), 'invoice' => number_format((float) $linkedInvoice->grand_total, 2)])]);
            }
            if (!$request->boolean('confirm_credit')) {
                $notes = [];
                $stillOwed = (float) $linkedInvoice->grand_total - (float) ($linkedInvoice->paid_amount ?? 0);
                if ($grandTotal > $stillOwed + 0.005) {
                    $notes[] = __('This credit note (:amount) is more than the invoice still owes (:owed). The difference (:diff) will stay as a credit balance for the customer.', [
                        'amount' => number_format($grandTotal, 2), 'owed' => number_format(max(0, $stillOwed), 2), 'diff' => number_format($grandTotal - max(0, $stillOwed), 2)]);
                }
                $same = $others->first(fn ($o) => abs((float) $o->grand_total - $grandTotal) < 0.005);
                if ($same) {
                    $notes[] = __('A credit note with the same amount (:no) already exists for this invoice.', ['no' => $same->row_no]);
                }
                if ($notes) {
                    return response()->json(['status' => 'confirm', 'confirm_field' => 'confirm_credit', 'message' => implode("\n\n", $notes)]);
                }
            }
        }

        DB::beginTransaction();
        try {

        $creditNote->save();
        if ($request->hasFile('attachments') && count($request->file('attachments'))) {
            $userId = Auth::id();

            foreach ($request->file('attachments') as $file) {
                $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME); // file name without extension
                $extension = $file->getClientOriginalExtension(); // file extension
                $uniqueName = $originalName . '_' . uniqid() . '.' . $extension; // append unique ID

                // Store file using unique name
                $path = $file->storeAs(
                    'documents/' . $companyId . '/credit_note/' . $creditNote->id,
                    $uniqueName,
                    'public'
                );

                // Save record in DB
                $creditNote->documents()->create([
                    'document_type' => CreditNote::class,
                    'file_path' => $path,
                    'file_name' => $file->getClientOriginalName(), // keep original name for display
                    'title' => 'credit_note',
                    'posted_date' => now(),
                    'user_id' => $userId,
                    'company_id' => $companyId,
                ]);
            }
        }


        // 🔹 Prepare items
        $creditNoteSub = [];
        $descriptions = Description::descriptions()->keyBy('id');
        foreach ($request->description_id as $i => $desc) {
            $qty = $request->quantity[$i] ?? 0;
            $price = $request->unit_price[$i] ?? 0;
            $taxRate = vatPercent($request->tax[$i] ?? 0);
            $discount = min(round((float) ($request->discount[$i] ?? 0), 4), round($qty * $price, 4));   // the invoice line's discount, before VAT
            $lineTotal = round($qty * $price - $discount, 4);   // a line keeps up to 4 decimals; only the summary is rounded to 2
            $lineTax = round($lineTotal * ($taxRate / 100), 4);   // VAT per line to 4 decimals
            $netAmount = $lineTotal + $lineTax;

            $creditNoteSub[] = [
                'credit_note_id' => $creditNote->id,
                'account_id' => $request->account[$i],
                'company_id' => $companyId,
                'description_id' => $desc,
                'description' => $descriptions[$desc]->description,
                'comment' => $request->comment[$i] ?? null,
                'unit_id' => $request->unit_id[$i],
                'quantity' => $qty,
                'unit_price' => $price,
                'discount' => $discount,
                'tax_code' => $request->tax[$i] ?? null,
                'tax_percent' => $taxRate,
                'tax_amount' => $lineTax,
                'total' => $lineTotal,
                'total_with_tax' => $netAmount,
            ];
        }

        DB::table('credit_note_subs')
            ->where('credit_note_id', $creditNote->id)
            ->delete();

        if (!empty($creditNoteSub)) {
            DB::table('credit_note_subs')->insert($creditNoteSub);
        }

        DB::commit();

        // Finance entry
        //$this->storeCustomerInvoiceFinance($customer, $customerSub);  // For invoice

        //$this->storecustomerAdvanceFinance($advance);                 // For advance

        //$this->storecustomerAdvanceAdjustmentFinance($adjustment);    // For adjustment


        return response()->json([
            'status' => 'success',
            'message' => __('Credit note created successfully'),
            'credit_note_id' => $creditNote->id,
        ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => __('Error saving credit note: ') . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * The approved invoice picked on the credit note form: its customer, job and every line, so the
     * credit note can start as a copy of the invoice (the user then trims quantities or prices).
     */
    public function invoiceLines($invoice): \Illuminate\Http\JsonResponse
    {
        $inv = CustomerInvoice::with('customerInvoiceSubs')->findOrFail($invoice);

        // What earlier (non-cancelled) credit notes already took back, so the form only offers what is still creditable.
        $notes = CreditNote::where('invoice_id', $inv->id)->where('status', '!=', 3)->get(['id', 'grand_total']);
        $alreadyCredited = (float) $notes->sum('grand_total');
        $creditedQty = [];
        if ($notes->isNotEmpty()) {
            foreach (\Illuminate\Support\Facades\DB::table('credit_note_subs')->whereIn('credit_note_id', $notes->pluck('id'))->whereNull('deleted_at')->get(['description_id', 'quantity']) as $c) {
                $creditedQty[$c->description_id] = ($creditedQty[$c->description_id] ?? 0) + (float) $c->quantity;
            }
        }

        $lines = [];
        foreach ($inv->customerInvoiceSubs as $l) {
            $qty = (float) $l->quantity;
            $left = $qty;
            if (isset($creditedQty[$l->description_id])) {
                $take = min($left, $creditedQty[$l->description_id]);
                $left -= $take;
                $creditedQty[$l->description_id] -= $take;
            }
            if ($left <= 0.0001) {
                continue; // fully credited already
            }
            $lines[] = [
                'description_id' => $l->description_id,
                'account_id' => $l->account_id,
                'unit_id' => $l->unit_id,
                'tax_code' => $l->tax_code,
                'quantity' => $left,
                'unit_price' => $l->unit_price,
                // the invoice line's discount (before VAT), per unit: the credit note line takes its share for the quantity credited
                'discount_per_unit' => $qty > 0 ? round((float) $l->discount / $qty, 8) : 0,
                'comment' => $l->comment,
            ];
        }

        return response()->json([
            'customer_id' => $inv->customer_id,
            // the customer dropdown's option values are encoded ids
            'customer_code' => $inv->customer_id ? encodeId($inv->customer_id) : null,
            'job_id' => $inv->job_id,
            'currency' => $inv->currency ?? 'SAR',
            'invoice_total' => round((float) $inv->grand_total, 2),
            'already_credited' => round($alreadyCredited, 2),
            'creditable' => round(max(0, (float) $inv->grand_total - $alreadyCredited), 2),
            'lines' => $lines,
        ]);
    }

    public function actions($id)
    {
        $creditNote = CreditNote::select(
            'id',
            'row_no',
            'status'
        )->findOrFail($id);
        $contextMenu = collect([]);
        $edit = $delete = [];
        if ((int) $creditNote->status === CreditNoteEnum::DRAFT->value) {
            $contextMenu->push([
                'label' => __('Move to'),
                'type' => 'submenu',
                'separator' => 'after',
                'icon' => 'move_to',
                'items' => [
                    [
                        'label' => __('Approved'),
                        'code' => '01CSBK',
                        'id' => 'row_approved',
                        'data-id' => $creditNote->id,
                        'data-value' => CreditNoteEnum::APPROVED->value,
                        'icon' => 'confirmed'
                    ],
                    [
                        'label' => __('Cancelled'),
                        'code' => '01CSRJ',
                        'id' => 'row_rejected',
                        'class' => 'row_rejected',
                        'data-id' => $creditNote->id,
                        'data-value' => CreditNoteEnum::CANCELLED->value,
                        'icon' => 'rejected'
                    ]
                ]
            ]);
        }

        $contextMenu->push([
            'label' => __('Print'),
            'code' => '01CSVW',
            'id' => 'row_print',
            'class' => 'row_print',
            'data-id' => $creditNote->id,
            'type' => 'item',
            'icon' => 'print',
            'onclick' => 'CREDIT_NOTE.printPreview(' . $creditNote->id . ')',
            //'separator' => 'before',
        ]);
        $contextMenu->push([
            'label' => __('View'),
            'code' => '01CSVW',
            'id' => 'row_view',
            'class' => 'row_view',
            'data-id' => $creditNote->id,
            'type' => 'item',
            'icon' => 'view',
            'separator' => 'after',
        ]);
        $contextMenu->push([
            'label' => __('Send Email'),
            'code' => '01CSEM',
            'id' => 'row_email',
            'data-id' => $creditNote->id,
            'type' => 'item',
            'icon' => 'email',
            //'separator' => 'after',
        ]);
        if ((int) $creditNote->status === CreditNoteEnum::DRAFT->value) {
            $edit = [
                'label' => __('Edit'),
                'code' => '01CSED',
                'id' => 'row_edit',
                'class' => 'row_edit',
                'data-id' => $creditNote->id,
                'type' => 'item',
                'icon' => 'edit'
            ];
            $delete = [
                'label' => __('Delete'),
                'code' => '01CSED',
                'id' => 'row_delete',
                'class' => 'row_delete',
                'data-id' => $creditNote->id,
                'type' => 'item',
                'icon' => 'delete'
            ];
            $contextMenu->push([
                'label' => __('Actions'),
                'type' => 'submenu',
                'icon' => 'action',
                'items' => [$edit, $delete]
            ]);
        }
        return response()->json($contextMenu->values());
    }

    public function updateStatus($id, $status): \Illuminate\Http\JsonResponse
    {
        $creditNote = CreditNote::findOrFail($id);
        $previousStatus = $creditNote->status;
        $message = 'Credit note status updated successfully!';
        if ($locked = $this->refuseInClosedPeriod($creditNote->getRawOriginal('posted_at'), $previousStatus, $status, CreditNoteEnum::APPROVED->value)) {
            return $locked;
        }
        // taking back an approved credit note whose customer credit was already used on another invoice would leave that invoice paid
        // with credit that no longer exists: the collection using it must be undone first
        if ((int) $previousStatus === CreditNoteEnum::APPROVED->value && (int) $status !== CreditNoteEnum::APPROVED->value
            && ($used = $this->creditUsedElsewhere($creditNote))) {
            return response()->json(['status' => 'error', 'message' => __('The customer credit from this credit note was already used on :list. Undo that collection first.', ['list' => $used])], 422);
        }

        DB::beginTransaction();
        try {
            if ($status == CreditNoteEnum::APPROVED->value) {

                // checking zatca registered or not
                $zatca = zatcaDateCheck($creditNote);

                if ($zatca['zatcaRegister'] && $zatca['message']) {
                    return errorResponse($zatca['message']);
                }

                $postingDate = $creditNote->posted_at;
                if ($zatca['zatcaRegister']) {
                    $postingDate = date('Y-m-d');
                }

                $creditNote->status = CreditNoteEnum::APPROVED->value;

                $prefix = 'CR-' . date('y') . '-';
                $creditNote->unique_row_no = DocumentNumber::next(CreditNote::class, $prefix);
                $creditNote->draft_no = $creditNote->row_no;
                $creditNote->old_invoice_date = formDate($creditNote->posted_at);
                $creditNote->posted_at = $postingDate;
                $creditNote->row_no = $prefix . sprintf('%04d', $creditNote->unique_row_no);
                $creditNote->save();

                // Post the credit note to the general ledger
                $this->createCreditNoteFinanceEntries($creditNote);

                $data = [];
                if ($zatca['zatcaRegister']) {
                    $creditNote->load(['customer']);
                    $zatca = new ZatcaController();
                    $z = $zatca->submitTax($creditNote, 'credit-note');
                    $approveMessage = __("Zatca Approved", ['module' => '', 'status' => $z['title']]);

                    if ($z['type'] == 'error') {
                        return errorResponse([$z['message'], 'ZATCA Status - ' . $z['title']]);
                    } elseif ($z['type'] == 'warning') {
                        $data['type'] = 'warning';
                        $message = [
                            $approveMessage . ' with warning:' . $z['message'],
                            __($creditNote->title) . ' ' . $creditNote->row_no
                        ];
                    } else {
                        $message = [
                            $approveMessage,
                            __($creditNote->title) . ' ' . $creditNote->row_no
                        ];
                    }

                }

            } else {
                $creditNote->status = $status;
                $creditNote->save();

                // Remove GL entries when the credit note leaves APPROVED
                if ($previousStatus == CreditNoteEnum::APPROVED->value) {
                    $this->deleteCreditNoteFinanceEntries($creditNote->id);
                }
            }
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            return errorResponse($e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => [
                'id' => $creditNote->id,
                'status' => $creditNote->status,
            ],
        ]);
    }

    /**
     * Post an approved credit note to the general ledger:
     * DR revenue (per line account) + DR Output VAT / CR Accounts Receivable.
     * Mirrors the customer-invoice posting in reverse.
     */
    private function createCreditNoteFinanceEntries(CreditNote $creditNote): void
    {
        $this->deleteCreditNoteFinanceEntries($creditNote->id);

        $currencyRate = $creditNote->currency_rate ?? 1;
        $grandTotal = $creditNote->grand_total ?? 0;
        // the note's own SAR totals (saved rounded), so the entry matches the document to the cent
        $baseSubTotal = (float) ($creditNote->base_sub_total ?: round((float) $creditNote->sub_total * $currencyRate, 2));
        $baseTaxTotal = (float) ($creditNote->base_tax_total ?: round((float) $creditNote->tax_total * $currencyRate, 2));
        $baseGrandTotal = round($baseSubTotal + $baseTaxTotal, 2);

        $finance = new Finance();
        $finance->voucher_no = $creditNote->row_no;
        $finance->voucher_type = 'CN';
        $finance->reference_no = $creditNote->row_no;
        $finance->reference_date = formDate($creditNote->posted_at);
        $finance->customer_id = $creditNote->customer_id;
        $finance->narration = 'Credit Note: ' . $creditNote->row_no
            . ($creditNote->invoice_no ? ' against invoice ' . $creditNote->invoice_no : '');
        $finance->currency = $creditNote->currency ?? 'SAR';
        $finance->exchange_rate = $currencyRate;
        // the entry's total includes the Sales Discount credit when the discount is posted on its own line (see below)
        $discAcc = \App\Models\Finance\Account\Account::salesDiscountAccountId();
        $headDisc = $discAcc > 0 ? round((float) $creditNote->creditNoteSubs->sum('discount'), 2) : 0.0;
        $finance->total_debit = round((float) $grandTotal + $headDisc, 2);
        $finance->total_credit = $finance->total_debit;
        $finance->base_currency = 'SAR';
        $finance->base_total_debit = round($baseGrandTotal + round($headDisc * (float) $currencyRate, 2), 2);
        $finance->base_total_credit = $finance->base_total_debit;
        $finance->job_id = $creditNote->job_id;
        $finance->job_no = $creditNote->job_no ?? '';
        $finance->is_approved = 1;
        $finance->posted_at = now();
        $finance->linked_id = $creditNote->id;
        $finance->linked_type = CreditNote::class;
        $finance->company_id = $creditNote->company_id;
        $finance->user_id = Auth::id();
        $finance->save();

        $commonData = [
            'finance_id' => $finance->id,
            'voucher_no' => $finance->voucher_no,
            'voucher_type' => $finance->voucher_type,
            'reference_no' => $finance->reference_no,
            'reference_date' => formDate($creditNote->posted_at),
            'currency' => $finance->currency,
            'exchange_rate' => $currencyRate,
            'base_currency' => 'SAR',
            'customer_id' => $creditNote->customer_id,
            'job_id' => $creditNote->job_id,
            'job_no' => $creditNote->job_no ?? '',
            'company_id' => $creditNote->company_id,
            'user_id' => Auth::id(),
            'is_tax_line' => 0,
            'is_auto_generated' => 1,
            'linked_id' => $creditNote->id,
            'linked_type' => CreditNote::class,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $financeSubs = [];

        // DR revenue reversal per line (uses each line's account)
        // lines keep 4 decimals: round them so they add up exactly to the subtotal (and to it in SAR)
        // A line discount (copied from the invoice line): the revenue reversal is at its full amount and the discount goes back
        // to 4190 Sales Discount (a credit), the reverse of the invoice. Without that account it is netted, as before.
        $discountAccount = \App\Models\Finance\Account\Account::salesDiscountAccountId();
        $subs = $creditNote->creditNoteSubs->values();
        $discTotal = $discountAccount > 0 ? round((float) $subs->sum('discount'), 2) : 0.0;
        $baseDiscTotal = round($discTotal * (float) $currencyRate, 2);
        $gross = fn ($l) => (float) ($l->total ?? $l->line_total ?? 0) + ($discTotal > 0 ? (float) $l->discount : 0.0);
        $lineAmounts = \App\Services\Finance\Rounding::fit($subs->map($gross)->all(), round((float) $creditNote->sub_total + $discTotal, 2));
        $lineBase = \App\Services\Finance\Rounding::fit($subs->map(fn ($l) => $gross($l) * $currencyRate)->all(), round($baseSubTotal + $baseDiscTotal, 2));
        foreach ($subs as $i => $sub) {
            $financeSubs[] = array_merge($commonData, [
                'account_id' => $sub->account_id ?? 38, // fall back to 4160 Sales Revenue
                'description' => 'Credit Note - ' . ($sub->description ?? $creditNote->row_no),
                'debit' => $lineAmounts[$i],
                'credit' => 0,
                'base_debit' => $lineBase[$i],
                'base_credit' => 0,
            ]);
        }

        if ($discTotal > 0) {
            $financeSubs[] = array_merge($commonData, [
                'account_id' => $discountAccount,
                'description' => 'Sales Discount reversal - Credit Note ' . $creditNote->row_no,
                'debit' => 0,
                'credit' => $discTotal,
                'base_debit' => 0,
                'base_credit' => $baseDiscTotal,
            ]);
        }

        // DR Output VAT reversal
        if (($creditNote->tax_total ?? 0) > 0) {
            $financeSubs[] = array_merge($commonData, [
                'account_id' => 20, // 2130 Output VAT Payable
                'description' => 'Output VAT reversal - Credit Note ' . $creditNote->row_no,
                'debit' => $creditNote->tax_total,
                'credit' => 0,
                'base_debit' => $baseTaxTotal,
                'base_credit' => 0,
                'is_tax_line' => 1,
            ]);
        }

        // CR Accounts Receivable for the full credit amount
        $financeSubs[] = array_merge($commonData, [
            'account_id' => 5, // 1130 Accounts Receivable
            'description' => 'Receivable reduction - Credit Note ' . $creditNote->row_no,
            'debit' => 0,
            'credit' => $grandTotal,
            'base_debit' => 0,
            'base_credit' => $baseGrandTotal,
        ]);

        FinanceSub::insert($financeSubs);

        // Reflect the credit against the linked invoice's settled amount so
        // the collection screen no longer offers the credited balance.
        if ($creditNote->invoice_id) {
            $invoice = CustomerInvoice::find($creditNote->invoice_id);
            if ($invoice) {
                $invoice->paid_amount = ($invoice->paid_amount ?? 0) + $grandTotal;
                $invoice->base_paid_amount = ($invoice->base_paid_amount ?? 0) + $baseGrandTotal;
                $invoice->save();
            }
        }
    }

    /**
     * Remove the GL entries of a credit note (used on re-post / un-approve)
     * and revert the settled amount on the linked invoice.
     */
    private function deleteCreditNoteFinanceEntries($creditNoteId): void
    {
        $financeEntries = Finance::where('linked_id', $creditNoteId)
            ->where('linked_type', CreditNote::class)
            ->get();

        if ($financeEntries->isEmpty()) {
            return;
        }

        $creditNote = CreditNote::find($creditNoteId);
        if ($creditNote && $creditNote->invoice_id) {
            $invoice = CustomerInvoice::find($creditNote->invoice_id);
            if ($invoice) {
                $invoice->paid_amount = max(0, ($invoice->paid_amount ?? 0) - ($creditNote->grand_total ?? 0));
                $invoice->base_paid_amount = max(0, ($invoice->base_paid_amount ?? 0) - (($creditNote->grand_total ?? 0) * ($creditNote->currency_rate ?? 1)));
                $invoice->save();
            }
        }

        foreach ($financeEntries as $finance) {
            FinanceSub::where('finance_id', $finance->id)->delete();
            $finance->delete();
        }
    }

    public function overview($id)
    {
        $creditNote = CreditNote::with(['creditNoteSubs', 'customer', 'job', 'invoice', 'documents'])->findOrFail($id);
        $descriptions = Description::descriptions()->pluck('description', 'id')->toArray();
        [$origin, $timeline] = $this->creditNoteTimeline($creditNote);
        [$activity, $history] = \App\Services\Log\RecordHistory::build($creditNote,
            ['row_no' => __('Credit Note No.'), 'posted_at' => __('Date'), 'customer_id' => __('Customer'), 'invoice_id' => __('Invoice'),
             'job_id' => __('Job'), 'currency_rate' => __('Ex. Rate'), 'sub_total' => __('Subtotal'), 'tax_total' => __('VAT'), 'grand_total' => __('Total')],
            ['status' => fn ($v) => CreditNoteEnum::tryFrom((int) $v)?->label(),
             'customer_id' => fn ($v) => \App\Models\Customer\Customer::whereKey($v)->value('name_en'),
             'invoice_id' => fn ($v) => \App\Models\Finance\CustomerInvoice\CustomerInvoice::whereKey($v)->value('row_no'),
             'job_id' => fn ($v) => \App\Models\Job\Job::whereKey($v)->value('row_no')],
            ['posted_at', 'old_invoice_date'], ['sub_total', 'tax_total', 'grand_total', 'currency_rate'],
            fn ($v) => CreditNoteEnum::tryFrom((int) $v)?->label(),
            ['base_sub_total', 'base_tax_total', 'base_grand_total', 'job_no', 'invoice_no', 'draft_no']);
        return view('modules.finance.credit-note.view-overview', compact('creditNote', 'descriptions', 'origin', 'timeline', 'activity', 'history'));
    }

    /**
     * Time frame for the credit note drawer: how the invoice it adjusts came
     * to exist (enquiry -> quotation -> job -> invoice), then the credit
     * note's own life (created / updated / approved / cancelled).
     */
    private function creditNoteTimeline(CreditNote $cn): array
    {
        $inv = $cn->invoice_id ? \App\Models\Finance\CustomerInvoice\CustomerInvoice::find($cn->invoice_id) : null;
        $jobId = $cn->job_id ?: $inv?->job_id;

        $events = [];
        $rank = 0;
        $add = function ($label, $at, $icon, $module, $by = null, $meta = null, $link = null) use (&$events, &$rank) {
            if (!$at) return;
            $events[] = ['label' => $label, 'at' => $at, 'icon' => $icon, 'module' => $module, 'by' => $by, 'meta' => $meta, 'link' => $link,
                'rank' => $rank, 'key' => \Illuminate\Support\Carbon::parse($at)->timestamp, 'seq' => count($events)];
        };

        $job = $jobId ? \App\Models\Job\Job::find($jobId) : null;
        $quotation = $job && $job->quotation_id ? \App\Models\Quotation\Quotation::find($job->quotation_id) : null;
        $enquiry = $quotation && $quotation->enquiry_id ? \App\Models\Enquiry\Enquiry::find($quotation->enquiry_id) : null;

        if ($enquiry) $add(__('Enquiry created') . ' · ' . $enquiry->row_no, $enquiry->created_at, 'bi-chat-left-text', 'enquiry', null, null, ['enquiry', $enquiry->id, $enquiry->row_no]);
        if ($quotation) $add(__('Quotation posted') . ' · ' . $quotation->row_no, $quotation->created_at, 'bi-file-earmark-text', 'quotation', null, null, ['quotation', $quotation->id, $quotation->row_no]);
        if ($job) $add(($quotation ? __('Converted to job') : __('Job created')) . ' · ' . $job->row_no, $job->created_at, 'bi-briefcase', 'job', null, null, ['job', $job->id, $job->row_no]);

        $rank = 1;
        $origin = $quotation
            ? ($enquiry ? __('Enquiry') . ' → ' : '') . __('Quotation') . ' → ' . __('Job') . ' → ' . __('Invoice') . ' → ' . __('Credit Note')
            : ($job ? __('Job') . ' → ' . __('Invoice') . ' → ' . __('Credit Note') : ($inv ? __('Invoice') . ' → ' . __('Credit Note') : __('Credit note created directly')));

        if ($inv) {
            $add(__('Invoice created') . ' · ' . $inv->row_no, $inv->created_at, 'bi-receipt', 'invoice', null, number_format((float) $inv->grand_total, decimals()), ['invoice', $inv->id, $inv->row_no]);
            $logs = \App\Models\Log\LogHistory::where('loggable_type', \App\Models\Finance\CustomerInvoice\CustomerInvoice::class)
                ->where('loggable_id', $inv->id)->where('created_at', '>=', $inv->created_at->copy()->subSeconds(5))->orderBy('id')->get();
            foreach ($logs as $log) {
                $st = (int) ($log->changes['new']['status'] ?? 0);
                if ($log->action === 'updated' && $st === \App\Enums\CustomerInvoiceEnum::APPROVED->value) {
                    $add(__('Invoice approved') . ' · ' . $inv->row_no, $log->created_at, 'bi-check-circle', 'invoice', $log->user_id['name'] ?? null, null, ['invoice', $inv->id, $inv->row_no]);
                    break;
                }
            }
        }

        $statusLabels = [1 => __('Draft'), 2 => __('Approved'), 3 => __('Cancelled')];
        $grand = $inv ? (float) $inv->grand_total : 0;
        $kind = $grand > 0 && (float) $cn->grand_total >= $grand - 0.005 ? __('Full credit note') : __('Partial credit note');
        $logs = \App\Models\Log\LogHistory::where('loggable_type', CreditNote::class)
            ->where('loggable_id', $cn->id)->where('created_at', '>=', $cn->created_at->copy()->subSeconds(5))->orderBy('id')->get();
        $ignore = ['status', 'updated_at', 'posted_at'];
        $seenCreate = false;
        foreach ($logs as $log) {
            $by = $log->user_id['name'] ?? null;
            if ($log->action === 'created') {
                $seenCreate = true;
                $add($kind . ' ' . __('created') . ' · ' . $cn->row_no, $log->created_at, 'bi-receipt-cutoff', 'credit_note', $by, number_format((float) $cn->grand_total, decimals()));
            } elseif ($log->action === 'updated') {
                $new = $log->changes['new'] ?? [];
                if (isset($new['status'])) {
                    $st = (int) $new['status'];
                    $add($statusLabels[$st] ?? __('Status changed'), $log->created_at,
                        $st === 2 ? 'bi-check-circle' : ($st === 3 ? 'bi-x-circle' : 'bi-clock'), 'credit_note', $by);
                } elseif (array_diff(array_keys($new), $ignore)) {
                    $add(__('Credit note updated'), $log->created_at, 'bi-pencil-square', 'credit_note', $by);
                }
            }
        }
        if (!$seenCreate) $add($kind . ' ' . __('created') . ' · ' . $cn->row_no, $cn->created_at, 'bi-receipt-cutoff', 'credit_note', null, number_format((float) $cn->grand_total, decimals()));

        usort($events, fn($a, $b) => [$a['rank'], $a['rank'] ? $a['key'] : $a['seq'], $a['seq']] <=> [$b['rank'], $b['rank'] ? $b['key'] : $b['seq'], $b['seq']]);

        return [$origin, $events];
    }

    /**
     * Printed in the invoice layout chosen in Invoice Settings (same theme, colour, header and footer as the customer invoice):
     * the credit note is handed to that layout as an unsaved invoice, with its own title, number / date labels and the invoice it credits.
     */
    public function print($id)
    {
        $creditNote = $this->allPrint($id);
        $original = $creditNote->invoice_id ? CustomerInvoice::select('id', 'row_no', 'invoice_date')->find($creditNote->invoice_id) : null;
        $raw = $creditNote->status instanceof \BackedEnum ? $creditNote->status->value : $creditNote->status;
        $status = [CreditNoteEnum::DRAFT->value => 1, CreditNoteEnum::APPROVED->value => 3, CreditNoteEnum::CANCELLED->value => 4][(int) $raw] ?? 1;

        $doc = new CustomerInvoice();
        $doc->forceFill([
            'row_no' => $creditNote->row_no, 'draft_no' => $creditNote->draft_no, 'status' => $status,
            'customer_id' => $creditNote->customer_id, 'job_id' => $creditNote->job_id, 'job_no' => $creditNote->job_no,
            'currency' => $creditNote->currency ?: 'SAR', 'currency_rate' => $creditNote->currency_rate ?: 1,
            'sub_total' => $creditNote->sub_total, 'tax_total' => $creditNote->tax_total, 'grand_total' => $creditNote->grand_total, 'discount_total' => round((float) $creditNote->creditNoteSubs->sum('discount'), 2),
            'base_sub_total' => $creditNote->base_sub_total, 'base_tax_total' => $creditNote->base_tax_total, 'base_grand_total' => $creditNote->base_grand_total,
            'total_amount' => $creditNote->sub_total, 'total_tax_amount' => $creditNote->tax_total,
            'invoice_date' => $creditNote->getRawOriginal('posted_at'), 'due_date' => null,
            'notes' => $creditNote->notes, 'terms' => $creditNote->terms, 'qr' => $creditNote->qr, 'created_at' => $creditNote->created_at,
        ]);
        $doc->setRelation('customer', $creditNote->customer);
        $doc->setRelation('job', $creditNote->job);
        $doc->setRelation('customerInvoiceSubs', $creditNote->creditNoteSubs->map(fn ($l) => (new \App\Models\Finance\CustomerInvoice\CustomerInvoiceSub())->forceFill([
            'description_id' => $l->description_id, 'description' => $l->description, 'comment' => $l->comment, 'unit_id' => $l->unit_id,
            'quantity' => $l->quantity, 'unit_price' => $l->unit_price, 'total' => $l->total ?? $l->line_total, 'line_total' => $l->line_total,
            'tax_code' => $l->tax_code, 'tax_percent' => $l->tax_percent, 'tax_amount' => $l->tax_amount, 'total_with_tax' => $l->total_with_tax,
            'discount' => (float) $l->discount, 'account_id' => $l->account_id,
        ])));
        $doc->setRelation('jobContainers', $creditNote->job_id ? \App\Models\Job\JobContainer::where('job_id', $creditNote->job_id)->get() : collect());
        $doc->setRelation('jobPackages', $creditNote->job_id ? \App\Models\Job\JobPackage::where('job_id', $creditNote->job_id)->get() : collect());

        [$template, $data] = app(\App\Http\Controllers\Finance\Invoice\CustomerInvoiceController::class)
            ->buildPrintViewData($doc, \App\Models\Settings\InvoiceSettings::invoiceSettings());
        $data['printDoc'] = [
            'title' => [1 => 'DRAFT CREDIT NOTE', 3 => 'CREDIT NOTE', 4 => 'CANCELLED CREDIT NOTE'],
            'title_ar' => [1 => 'إشعار دائن (مسودة)', 3 => 'إشعار دائن', 4 => 'إشعار دائن ملغى'],
            'no' => ['Credit Note No.', 'رقم الإشعار الدائن'],
            'date' => ['Credit Note Date', 'تاريخ الإشعار'],
            'ref' => ['Original Invoice', 'الفاتورة الأصلية', $original?->row_no ?: ($creditNote->invoice_no ?: '-')],
            'doc' => 'credit note',
        ];

        return view($template, $data);
    }

    public function allPrint($id)
    {
        return CreditNote::with('creditNoteSubs', 'customer', 'job')->findOrFail($id);
    }

    /**
     * Collections (numbers) that use customer credit drawn from this credit note's invoice, chosen or approved; empty when none.
     * Credit is drawn per invoice, so any use of that invoice's credit blocks taking the note back.
     */
    private function creditUsedElsewhere(CreditNote $creditNote): string
    {
        if (!$creditNote->invoice_id) {
            return '';
        }
        $collectionIds = DB::table('customer_credit_applications')->where('company_id', companyId())->where('from_invoice_id', $creditNote->invoice_id)
            ->whereIn('status', [0, 1])->pluck('collection_id')->unique();

        return \App\Models\Finance\Collection\Collection::whereIn('id', $collectionIds)->pluck('row_no')->implode(', ');
    }

    /** Delete is allowed only when nothing else points at this record (see DeletionGuard). */
    public function delete($id)
    {
        $model = CreditNote::findOrFail($id);
        $guard = app(\App\Services\DeletionGuard::class);
        $why = $guard->blockers('credit_note', (int) $id);
        if ($why) {
            return $guard->refusal(__('credit note'), $why);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($model, $id) {
            \Illuminate\Support\Facades\DB::table('credit_note_subs')->where('credit_note_id', $id)->delete();
            $model->delete();
        });

        return response()->json(['status' => 'success', 'message' => __('Credit note deleted successfully')]);
    }

    /** Approve selected on the Draft tab (Concerns\BulkApproves). */
    protected function bulkApproveTarget(): array
    {
        return ['model' => CreditNote::class, 'draft' => [CreditNoteEnum::DRAFT->value], 'approved' => CreditNoteEnum::APPROVED->value, 'number' => 'row_no'];
    }
}

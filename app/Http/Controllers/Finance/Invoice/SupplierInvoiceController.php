<?php

namespace App\Http\Controllers\Finance\Invoice;

use App\Services\DocumentNumber;
use App\Enums\JobEnum;
use App\Enums\SupplierInvoiceEnum;
use App\Http\Controllers\Controller;
use App\Models\Finance\Account\Account;
use App\Models\Finance\SupplierInvoice\CustomerInvoice;
use App\Models\Finance\SupplierInvoice\SupplierInvoice;
use App\Models\Finance\SupplierInvoice\SupplierInvoiceSub;
use App\Models\Job\Job;
use App\Models\Master\Description;
use App\Models\Master\LogisticActivity;
use App\Traits\Finance\SupplierFinanceOperation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class SupplierInvoiceController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    use SupplierFinanceOperation;

    public function modal(Request $request): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        $supplier = new SupplierInvoice();
        $supplier->supplierInvoiceSubs = [new SupplierInvoiceSub()];
        $job_id = null;
        if ($request->get('jobId') == 'list') {//from job list
            $jobs = Job::select('id', 'row_no', 'customer_id')->with('customer:id,name_en')->whereIn('status', [JobEnum::COMPLETED, JobEnum::PENDING])->get();
        } else {
            $jobs = Job::select('id', 'row_no', 'customer_id')->with('customer:id,name_en')->findOrFail(decodeId($request->get('jobId')));
            $job_id = $jobs->id;
            $jobs = [$jobs];
        }

        $parents = Account::where('type', '!=', 'Equity')->where('is_active', 1)->orderBy('name')->get();//2=>Bank & Cash sub accounts

        $subAccounts = Account::where('type', '!=', 'Equity')->where('is_grouped', 0)->orderBy('name')->get();
        $canGeneral = userCanExplicit('finances.general-invoices', 'create');   // "General (no job)" tick on the form
        return view('modules.finance.supplier-invoice.supplier-invoice-form', compact('supplier', 'jobs', 'parents', 'subAccounts', 'job_id', 'canGeneral'));
    }

    public function edit($id)
    {
        $job_id = null;
        $supplier = SupplierInvoice::with(['supplierInvoiceSubs', 'documents'])->findOrFail($id);
        $jobs = Job::select('id', 'row_no', 'customer_id')->with('customer:id,name_en')->get();
        $parents = Account::where('type', '!=', 'Equity')->where('is_active', 1)->orderBy('name')->get();//2=>Bank & Cash sub accounts

        $subAccounts = Account::where('type', '!=', 'Equity')->where('is_grouped', 0)->orderBy('name')->get();

        $canGeneral = userCanExplicit('finances.general-invoices', 'create');   // "General (no job)" tick on the form
        return view('modules.finance.supplier-invoice.supplier-invoice-form', compact('supplier', 'jobs', 'parents', 'subAccounts', 'job_id', 'canGeneral'));
    }

    public function listBasedOnJob($job_id)
    {
        $job = Job::select('row_no')->find(decodeId($job_id));
        $job_no = $job->row_no;
        return view('modules.finance.supplier-invoice.list', compact('job_id', 'job_no'));
    }

    public function fetchAllRows(Request $request, $job_id): \Illuminate\Http\JsonResponse
    {
        if ($job_id != 'list') {
            $job_id = decodeId($job_id);
        }
        $filter = $request->filterData ?? [];

        // "all" is the sentinel value for the "All Payment" dropdown option,
        // meaning no filter should be applied — not a literal status to match.
        $paymentStatusFilter = array_filter((array) ($filter['filter-payment-status'] ?? []), fn($v) => $v !== 'all' && $v !== '');

        // Shared filters so the tab counts and summary cards always match
        // the visible list (company scoping is applied globally on the
        // SupplierInvoice model).
        $applyFilters = function ($query) use ($filter, $job_id, $paymentStatusFilter) {
            $query->when($job_id != 'list', function ($query) use ($job_id) {
                $query->where('job_id', $job_id);
            })
            ->when(isset($filter['filter-from-date'], $filter['filter-to-date']),
                function ($query) use ($filter) {
                    $from = Carbon::parse($filter['filter-from-date'])->startOfDay();
                    $to   = Carbon::parse($filter['filter-to-date'])->addDay()->startOfDay();

                    $query->where('invoice_date', '>=', $from)
                        ->where('invoice_date', '<',  $to);
                }
            )
            ->when(isset($filter['suppliers']) && !empty($filter['suppliers']), function ($query) use ($filter) {
                $query->whereIn('supplier_id', decodeIds($filter['suppliers']));
            })
            ->when(!empty($paymentStatusFilter), function ($query) use ($paymentStatusFilter) {
                $query->where(function ($group) use ($paymentStatusFilter) {
                    foreach ($paymentStatusFilter as $status) {
                        $group->orWhere(function ($sub) use ($status) {
                            if ($status === 'paid') {
                                $sub->where('grand_total', '>', 0)->whereColumn('paid_amount', '>=', 'grand_total');
                            } elseif ($status === 'partial') {
                                $sub->where('paid_amount', '>', 0)->whereColumn('paid_amount', '<', 'grand_total');
                            } elseif ($status === 'unpaid') {
                                $sub->where(function ($u) {
                                    $u->whereNull('paid_amount')->orWhere('paid_amount', '<=', 0);
                                });
                            }
                        });
                    }
                });
            })
            ->when(($filter['filter-overdue'] ?? 'all') === 'overdue', function ($query) {
                $query->where('due_at', '<', now())->whereColumn('paid_amount', '<', 'grand_total');
            })
            ->when(($filter['filter-overdue'] ?? 'all') === 'non_due', function ($query) {
                $query->where('due_at', '>=', now())->whereColumn('paid_amount', '<', 'grand_total');
            });
        };

        $rows = SupplierInvoice::select(
            'row_no',
            'supplier_invoices.id as id',
            'invoice_number',
            'due_at',
            'invoice_date',
            'job_id',
            'job_no',
            'supplier_id',
            'supplier_invoices.currency as currency',
            'currency_rate',
            'base_sub_total',
            'sub_total',
            'base_tax_total',
            'tax_total',
            'grand_total',
            'paid_amount',
            'supplier_invoices.status as status',
            'supplier_invoices.created_at as created_at',
            'supplier_invoices.company_id as company_id',
        )
            ->with(['supplier:id,name_en,name_ar,row_no'])
            ->with(['job:id,shipment_mode,activity_id'])
            ->when($request->tab, function ($q) use ($request) {
                $q->where('supplier_invoices.status', SupplierInvoiceEnum::fromName($request->tab));
            })
            ->tap($applyFilters)
            ->orderBy('supplier_invoices.id', 'desc');

        // Counts per status using the same filters as the list
        $statusCounts = SupplierInvoice::select('status', DB::raw('COUNT(*) as total'))
            ->tap($applyFilters)
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        // ✅ Normalize counts for all statuses
        $allCounts = [];
        foreach (SupplierInvoiceEnum::cases() as $status) {
            $allCounts[$status->name] = $statusCounts[$status->value] ?? 0;
        }
        $allCounts['all'] = array_sum($allCounts);

        // Summary card totals (Draft/Approved), same shape as the customer
        // invoice list so the same card + JS pattern can be reused.
        // Use base_* (company-currency) columns, not the invoice's own
        // currency columns — mixing a USD invoice's grand_total with a SAR
        // invoice's grand_total would sum unlike currencies together.
        $salesSummary = SupplierInvoice::select([
            DB::raw('SUM(base_grand_total) as overall_sales'),
            DB::raw('SUM(CASE WHEN status = 1 THEN base_grand_total ELSE 0 END) as total_draft_grand'),
            DB::raw('SUM(CASE WHEN status = 1 THEN base_sub_total ELSE 0 END) as total_draft_sub'),
            DB::raw('SUM(CASE WHEN status = 1 THEN base_tax_total ELSE 0 END) as total_draft_tax'),
            DB::raw('SUM(CASE WHEN status = 3 THEN base_grand_total ELSE 0 END) as total_approved_grand'),
            DB::raw('SUM(CASE WHEN status = 3 THEN base_sub_total ELSE 0 END) as total_approved_sub'),
            DB::raw('SUM(CASE WHEN status = 3 THEN base_tax_total ELSE 0 END) as total_approved_tax'),
        ])
            ->tap($applyFilters)
            ->first();

        $decimals = decimals();
        $activity = LogisticActivity::activities();
        $baseCurrency = optional(authUserCompany())->base_currency ?: 'SAR';
        // ✅ Return formatted DataTable
        return DataTables::eloquent($rows)
            ->addIndexColumn()
            // company currency code: the list shows an invoice in a different currency with its company-currency amount beside it
            // amount already entered on draft payments (not approved yet): the Payment form takes it off what is still owed
            ->addColumn('draft_paid', function ($model) use ($decimals) {
                $draft = (float) DB::table('payment_invoices as pi')
                    ->join('payments as p', 'p.id', '=', 'pi.payment_id')
                    ->where('pi.supplier_invoice_id', $model->id)->whereNull('p.deleted_at')
                    ->where('p.status', \App\Enums\PaymentEnum::DRAFT->value)->sum('pi.amount');
                return $draft > 0 ? number_format($draft, $decimals) : null;
            })
            ->addColumn('base_currency', fn() => strtoupper($baseCurrency))
            ->addColumn('job_activity', fn($model) => $model->job ? ($activity->where('id', $model->job->activity_id)->pluck('name')->first() ?? '-') : '-')
            // FCY Amount — only shown for invoices not already in the
            // company's own currency; SAR (or whatever the base is) rows
            // have nothing extra to show since Excl.VAT/Tax/Balance are
            // already in that currency.
            ->addColumn('fcy_amount', function ($model) use ($baseCurrency, $decimals) {
                if (!$model->currency || strtoupper($model->currency) === strtoupper($baseCurrency)) {
                    return '<span class="text-muted">—</span>';
                }

                return '<div class="cell-primary">' . strtoupper($model->currency) . ' ' . number_format($model->grand_total, $decimals) . '</div>'
                    . '<div class="cell-secondary">' . $baseCurrency . ' ' . number_format($model->currency_rate, 4) . '</div>';
            })
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'data-name' => fn($model) => 'Supplier #' . htmlspecialchars($model->invoice_no ?? '', ENT_QUOTES, 'UTF-8'),
                'class' => 'row-item',
                'id' => fn($model) => 'supplier-' . strtolower($model->invoice_no ?? $model->id),
            ])
            ->editColumn('invoice_date', fn($model) => Carbon::parse($model->invoice_date)->translatedFormat('d-M-Y'))
            ->editColumn('currency', fn($model) => strtoupper($model->currency))
            ->editColumn('base_total', fn($model) => number_format($model->base_tax_total + $model->base_sub_total, $decimals))
            ->editColumn('grand_total', fn($model) => number_format($model->grand_total, $decimals))
            ->editColumn('due_at', fn($model) => Carbon::parse($model->due_at)->translatedFormat('d-M-Y'))
            ->addColumn('due_days', function ($model) {
                $now = now()->startOfDay();
                $dueAt = Carbon::parse($model->due_at)->startOfDay();

                $diff = $now->diffInDays($dueAt, false);
                $class = 'bg-danger-subtle text-danger border border-danger';
                if ($diff < 0) {
                    $mess = __('OVERDUE: :n DAYS', ['n' => abs($diff)]);
                } elseif ($diff == 0) {
                    $mess = __('DUE: TODAY');
                } elseif ($diff == 1) {
                    $mess = __('DUE: TOMORROW');
                } else {
                    $mess = __('OPEN: :n DAYS LEFT', ['n' => $diff]);
                    $class = 'bg-primary-subtle text-primary border-primary';
                }
                return [
                    'label' => $mess,
                    'class' => $class
                ];
            })
            ->addColumn('balance', function($model) use ($decimals) {
                $balance = $model->grand_total - ($model->paid_amount ?? 0);
                return number_format($balance, $decimals);
            })
            /*->editColumn('created_at', fn($model) => \Carbon\Carbon::parse($model->created_at)->format('d-m-Y'))*/
            ->rawColumns(['fcy_amount'])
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
        $request->merge(['supplier' => decodeId($request->input('supplier'))]);

        // General invoice: no job (office rent, a bill not tied to a shipment), only for users given "General Invoice (no job)"
        $general = $request->boolean('general') || ($request->filled('data-id') && SupplierInvoice::whereKey($request->input('data-id'))->whereNull('job_id')->exists());
        if ($general) {
            if (!userCanExplicit('finances.general-invoices', 'create')) {
                return response()->json(['status' => 'error', 'message' => __('You do not have the right to create an invoice without a job.')], 403);
            }
            $request->merge(['job_id' => null]);
        }

        $validated = $request->validate([
            'job_id' => $general ? 'nullable' : ['required', Rule::exists('jobs', 'id')->where('company_id', companyId())],
            'supplier' => ['required', Rule::exists('suppliers', 'id')->where('company_id', companyId())],
            'invoice_date' => 'required|date',
            'invoice_number' => [
                'required',
                'min:3',
                Rule::unique('supplier_invoices', 'invoice_number')->where(function ($query) use ($request) {
                    return $query->where('supplier_id', $request->supplier);
                })->ignore($request['data-id']),
            ],
            //'posting_date' => 'required|date',
            'due_date' => 'required|date',
            'currency_rate' => 'required',
            'currency' => 'required|exists:currencies,code',
            'terms' => 'nullable|string|max:1000',

            'description_id.*' => 'required|string|max:255',
            'comment.*' => 'nullable|string|max:500',
            'quantity.*' => 'required|numeric|min:1',
            'unit_price.*' => 'required|min:0|regex:/^\d+(\.\d{1,4})?$/',
            'tax.*' => 'nullable|string',
            'unit_id.*' => 'required|numeric',
        ]);

        $this->assertPeriodOpen($validated['invoice_date'], 'invoice_date');
        $this->assertLineAccounts($request->input('account', []));
        $this->assertPartyCurrency(\App\Models\Supplier\Supplier::class, $validated['supplier'], $validated['currency']);
        // a zero rated / exempt / out of scope line must carry its VAT exemption reason code (VATEX-SA-...)
        foreach ((array) $request->input('tax', []) as $n => $taxCode) {
            if (vatNeedsExemption($taxCode)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['tax' => __('Line :n: choose the VAT exemption reason for this zero rated / exempt / out of scope line.', ['n' => $n + 1])]);
            }
        }

        //$userId = Auth::id();
        $companyId = companyId();

        // 🔹 Fetch or create new
        if ($request->filled('data-id')) {
            $supplier = SupplierInvoice::findOrFail($request->input('data-id'));
            // an approved bill is in the books: saving it here would turn it back into a draft and leave its entry behind
            if ((int) $supplier->getRawOriginal('status') !== SupplierInvoiceEnum::DRAFT->value) {
                return response()->json(['status' => 'error', 'message' => __('Only a draft invoice can be edited.')], 422);
            }
            if ($linked = app(\App\Services\Finance\SupplierInvoiceLinks::class)->refusal($supplier->id)) {
                return $linked;   // billed in a customer invoice: no edit until that invoice is deleted
            }
        } else {
            $supplier = new SupplierInvoice();

            $prefix = 'SI' . date('y') . '-';
            $supplier->unique_row_no = DocumentNumber::next(SupplierInvoice::class, $prefix);
            $supplier->row_no = $prefix . sprintf('%04d', $supplier->unique_row_no);

            $job = Job::select('row_no')->find($request->input('job_id'));
            if ($job) {
                $supplier->job_no = $job->row_no;
            }

            $this->setBaseColumns($supplier);
        }

        // a supplier with "Allow other currencies": the invoice is in the company currency and each line has its own currency and rate
        $baseCode = strtoupper(authUserCompany()->base_currency ?: 'SAR');
        $rowMode = strtoupper($validated['currency']) === $baseCode && $request->has('row_currency')
            && \App\Models\Supplier\Supplier::whereKey($validated['supplier'])->value('allow_multi_currency');
        $rowFx = [];   // line index => [currency, rate to the company currency]
        foreach ($request->quantity as $i => $qty) {
            $code = $rowMode ? strtoupper(trim((string) ($request->row_currency[$i] ?? ''))) : '';
            $code = $code !== '' ? $code : $baseCode;
            $rate = $code === $baseCode ? 1.0 : (float) str_replace(',', '', (string) ($request->row_rate[$i] ?? 0));
            if (!isset(currencies()[$code])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['row_currency' => __('Line :n: choose a valid currency.', ['n' => $i + 1])]);
            }
            if ($rate <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['row_rate' => __('Line :n: enter the exchange rate.', ['n' => $i + 1])]);
            }
            $rowFx[$i] = [$code, $rate];
        }
        if ($rowMode) {
            $validated['currency_rate'] = 1;
            $request->merge(['currency_rate' => 1]);
        }

        // 🔹 Calculate totals
        $subTotal = 0;
        $taxTotal = 0;

        foreach ($request->quantity as $i => $qty) {
            $price = $request->unit_price[$i] ?? 0;
            $taxRate = vatPercent($request->tax[$i] ?? 0);

            $fcyTotal = round($qty * $price, 4);   // as billed, in the line's own currency
            $lineTotal = round($fcyTotal * $rowFx[$i][1], 4);   // a line keeps up to 4 decimals; only the invoice summary is rounded to 2
            $lineTax = round($lineTotal * ($taxRate / 100), 4);   // VAT per line to 4 decimals

            $subTotal += $lineTotal;
            $taxTotal += $lineTax;
        }

        // the invoice summary is always 2 decimals
        $subTotal = round($subTotal, 2);
        $taxTotal = round($taxTotal, 2);
        $grandTotal = round($subTotal + $taxTotal, 2);

        // 🔹 Assign totals
        $supplier->job_id = $validated['job_id'] ?? null;
        $supplier->supplier_id = $validated['supplier'] ?? null;
        $supplier->invoice_number = $validated['invoice_number'];
        //$supplier->posted_at = $validated['posting_date'];
        $supplier->invoice_date = $validated['invoice_date'];
        $supplier->due_at = $validated['due_date'];
        $supplier->currency = $validated['currency'];
        $supplier->currency_rate = $validated['currency_rate'];
        $supplier->terms = $validated['terms'] ?? null;
        $supplier->base_sub_total = round($supplier->currency_rate * $subTotal, 2);
        $supplier->base_tax_total = round($supplier->currency_rate * $taxTotal, 2);
        $supplier->sub_total = $subTotal;
        $supplier->tax_total = $taxTotal;
        $supplier->grand_total = $grandTotal;
        $supplier->base_grand_total = round($supplier->base_sub_total + $supplier->base_tax_total, 2);   // the SAR parts add up to the SAR total, as on the customer invoice
        $supplier->status = 1;

        DB::beginTransaction();
        try {

        $supplier->save();
        if ($request->hasFile('attachments') && count($request->file('attachments'))) {
            $userId = Auth::id();

            foreach ($request->file('attachments') as $file) {
                $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME); // file name without extension
                $extension = $file->getClientOriginalExtension(); // file extension
                $uniqueName = $originalName . '_' . uniqid() . '.' . $extension; // append unique ID

                // Store file using unique name
                $path = $file->storeAs(
                    'documents/' . $companyId . '/supplier_invoice/' . $supplier->id,
                    $uniqueName,
                    'public'
                );

                // Save record in DB
                $supplier->documents()->create([
                    'document_type' => SupplierInvoice::class,
                    'file_path' => $path,
                    'file_name' => $file->getClientOriginalName(), // keep original name for display
                    'title' => 'supplier_invoice',
                    'posted_date' => now(),
                    'user_id' => $userId,
                    'company_id' => $companyId,
                ]);
            }
        }


        // 🔹 Prepare items
        $supplierSub = [];
        $descriptions = Description::descriptions()->keyBy("id");
        foreach ($request->description_id as $i => $desc) {
            $qty = $request->quantity[$i] ?? 0;
            $price = $request->unit_price[$i] ?? 0;
            $taxRate = vatPercent($request->tax[$i] ?? 0);
            $fcyTotal = round($qty * $price, 4);
            $lineTotal = round($fcyTotal * ($rowFx[$i][1] ?? 1), 4);   // a line keeps up to 4 decimals; only the invoice summary is rounded to 2
            $lineTax = round($lineTotal * ($taxRate / 100), 4);   // VAT per line to 4 decimals
            $netAmount = $lineTotal + $lineTax;

            $supplierSub[] = [
                'supplier_invoice_id' => $supplier->id,
                'account_id' => $request->account[$i],
                'company_id' => $companyId,
                'description_id' => $desc,
                'description' => $descriptions[$desc]->description ?? '',
                'comment' => $request->comment[$i] ?? null,
                'unit_id' => $request->unit_id[$i],
                'quantity' => $qty,
                'unit_price' => round($price * ($rowFx[$i][1] ?? 1), 4),   // company currency; the price as billed is kept in fcy_unit_price
                'base_unit_price' => round($supplier->currency_rate * $price * ($rowFx[$i][1] ?? 1), 4),
                'currency' => $rowMode ? $rowFx[$i][0] : null,
                'currency_rate' => $rowMode ? $rowFx[$i][1] : null,
                'fcy_unit_price' => $rowMode ? $price : null,
                'fcy_total' => $rowMode ? $fcyTotal : null,
                'tax_code' => $request->tax[$i] ?? null,
                'exemption_code' => vatExemption($request->tax[$i] ?? null)['code'] ?? null,        // e.g. VATEX-SA-32 (zero rated / exempt / out of scope lines)
                'exemption_code_text' => vatExemption($request->tax[$i] ?? null)['text_en'] ?? null,    // its reason text, e.g. Export of goods
                'tax_percent' => $taxRate,
                'tax_amount' => $lineTax,
                'base_tax_amount' => round($supplier->currency_rate * $lineTax, 4),
                'total' => $lineTotal,
                'base_total' => round($supplier->currency_rate * $lineTotal, 4),
                'total_with_tax' => $netAmount,
                'base_total_with_tax' => round($supplier->currency_rate * $netAmount, 4),
            ];
        }

        DB::table('supplier_invoice_subs')
            ->where('supplier_invoice_id', $supplier->id)
            ->delete();

        if (!empty($supplierSub)) {
            DB::table('supplier_invoice_subs')->insert($supplierSub);
        }

            DB::commit();

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => __('Error saving Supplier Invoice: ') . $e->getMessage(),
            ], 500);
        }

        // Finance entries are created only on APPROVAL (in updateStatus), not on draft save

        return response()->json([
            'status' => 'success',
            'message' => __('Supplier invoice created successfully'),
            'customer_id' => $supplier->id,
        ]);
    }

    public function destroy($id)
    {
        $supplier = SupplierInvoice::findOrFail($id);
        // deleting an approved bill takes its entry out of the books: not in a closed period
        if ($locked = $this->refuseInClosedPeriod($supplier->getRawOriginal('invoice_date'), SupplierInvoiceEnum::DRAFT->value, (int) $supplier->getRawOriginal('status'), SupplierInvoiceEnum::APPROVED->value)) {
            return $locked;
        }
        if ($linked = app(\App\Services\Finance\SupplierInvoiceLinks::class)->refusal($supplier->id)) {
            return $linked;
        }
        $this->deleteSupplierInvoiceFinance($supplier->id);
        $supplier->delete();

        return response()->json(['status' => 'success', 'message' => __('Deleted successfully')]);
    }

    public function actions($id)
    {
        $supplier = SupplierInvoice::select(
            'id',
            'row_no',
            'status'
        )->findOrFail($id);
        $contextMenu = collect([]);
        $edit = $delete = [];
        // billed in a customer invoice: no move / edit / delete until that invoice is deleted
        $linkedTo = app(\App\Services\Finance\SupplierInvoiceLinks::class)->blockers($supplier->id);
        if ($linkedTo) {
            $contextMenu->push([
                'label' => __('Billed in :no', ['no' => implode(', ', $linkedTo)]),
                'code' => '01CSLK',
                'id' => 'row_linked',
                'type' => 'item',
                'icon' => 'view',
                'separator' => 'after',
            ]);
        }
        if ($linkedTo) {
            // no status change while linked
        } elseif ($supplier->status === SupplierInvoiceEnum::DRAFT->value) {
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
                        'data-id' => $supplier->id,
                        'data-value' => SupplierInvoiceEnum::APPROVED->value,
                        'icon' => 'approved'
                    ],
                    [
                        'label' => __('Cancelled'),
                        'code' => '01CSRJ',
                        'id' => 'row_rejected',
                        'class' => 'row_rejected',
                        'data-id' => $supplier->id,
                        'data-value' => SupplierInvoiceEnum::CANCELLED->value,
                        'icon' => 'rejected'
                    ]
                ]
            ]);
        } elseif ($supplier->status === SupplierInvoiceEnum::fromName('approved')) {
            $contextMenu->push([
                'label' => __('Move to'),
                'type' => 'submenu',
                'separator' => 'after',
                'icon' => 'move_to',
                'items' => [
                    [
                        'label' => __('Convert To Invoice'),
                        'code' => '01CSEM',
                        'id' => 'row_converted',
                        'data-id' => $supplier->id,
                        'data-value' => SupplierInvoiceEnum::CONVERTED->value,
                        'icon' => 'converted',
                        'separator' => 'after',
                    ],
                    [
                        'label' => __('Move To Draft'),
                        'code' => '01CSBK',
                        'id' => 'row_pending',
                        'data-id' => $supplier->id,
                        'data-value' => SupplierInvoiceEnum::DRAFT->value,
                        'icon' => 'pending'
                    ]
                ]
            ]);
        }

        if (!$linkedTo && $supplier->status === SupplierInvoiceEnum::DRAFT->value) {
            $edit = [
                'label' => __('Edit'),
                'code' => '01CSED',
                'id' => 'row_edit',
                'class' => 'row_edit',
                'data-id' => $supplier->id,
                'type' => 'item',
                'icon' => 'edit'
            ];
            $delete = [
                'label' => __('Delete'),
                'code' => '01CSED',
                'id' => 'row_delete',
                'class' => 'row_delete',
                'data-id' => $supplier->id,
                'type' => 'item',
                'icon' => 'delete'
            ];
        }

        $contextMenu->push([
            'label' => __('Send Email'),
            'code' => '01CSEM',
            'id' => 'row_email',
            'data-id' => $supplier->id,
            'type' => 'item',
            'icon' => 'email',
            'separator' => 'after',
        ]);

        $contextMenu->push([
            'label' => __('Print'),
            'code' => '01CSVW',
            'id' => 'row_print',
            'class' => 'row_print',
            'data-id' => $supplier->id,
            'type' => 'item',
            'icon' => 'print',
            'onclick' => 'SUPPLIER_INVOICE.printPreview(' . $supplier->id . ')',
            //'separator' => 'before',
        ]);
        $contextMenu->push([
            'label' => __('View'),
            'code' => '01CSVW',
            'id' => 'row_view',
            'class' => 'row_view',
            'data-id' => $supplier->id,
            'type' => 'item',
            'icon' => 'view',
            //'separator' => 'before',
        ]);
        if (!$linkedTo && $supplier->status === SupplierInvoiceEnum::DRAFT->value) {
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
        $supplier = SupplierInvoice::findOrFail($id);
        if ($linked = app(\App\Services\Finance\SupplierInvoiceLinks::class)->refusal($supplier->id)) {
            return $linked;   // billed in a customer invoice: it cannot go back to draft or change status
        }
        $previousStatus = $supplier->status;
        if ($locked = $this->refuseInClosedPeriod($supplier->getRawOriginal('invoice_date'), $previousStatus, $status, SupplierInvoiceEnum::APPROVED->value)) {
            return $locked;
        }
        // leaving Approved removes the payable: not while payments / debit notes still settle it
        if ((int) $previousStatus === SupplierInvoiceEnum::APPROVED->value && (int) $status !== SupplierInvoiceEnum::APPROVED->value) {
            $docs = DB::table('payment_invoices as pi')->join('payments as p', 'p.id', '=', 'pi.payment_id')->where('pi.supplier_invoice_id', $supplier->id)
                ->where('p.status', \App\Enums\PaymentEnum::APPROVED->value)->whereNull('p.deleted_at')->pluck('p.row_no')
                ->merge(\App\Models\Finance\Adjustment\DebitNote::where('invoice_id', $supplier->id)->where('status', \App\Enums\DebitNoteEnum::APPROVED->value)->pluck('row_no'))
                ->filter()->unique()->values()->all();
            if ($docs) {
                return response()->json(['status' => 'error', 'message' => __('This invoice is settled by :docs. Move those back to draft first.', ['docs' => implode(', ', $docs)])], 422);
            }
        }

        DB::beginTransaction();
        try {
            $supplier->status = $status;
            $supplier->save();

            // Create finance entries when invoice is approved
            if ($status == SupplierInvoiceEnum::APPROVED->value) {
                // Get the invoice sub items for finance entries
                $supplierSubs = $supplier->supplierInvoiceSubs->map(function ($sub) {
                    return [
                        'account_id' => $sub->account_id,
                        'description' => $sub->description,
                        'total' => $sub->total,
                    ];
                })->toArray();

                $this->storeSupplierInvoiceFinance($supplier, $supplierSubs);
            }

            // Delete finance entries when invoice is moved from APPROVED to another status
            if ($previousStatus == SupplierInvoiceEnum::APPROVED->value && $status != SupplierInvoiceEnum::APPROVED->value) {
                $this->deleteSupplierInvoiceFinance($supplier->id);
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => __('Supplier invoice status updated successfully!'),
                'data' => [
                    'id' => $supplier->id,
                    'status' => $supplier->status,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => __('Error updating supplier invoice status: ') . $e->getMessage(),
            ], 500);
        }
    }

    public function overview($id)
    {
        $supplierInvoice = SupplierInvoice::with('supplierInvoiceSubs', 'supplier')->findOrFail($id);
        $descriptions = Description::descriptions()->pluck('description', 'id')->toArray();
        return view('modules.finance.supplier-invoice.view-overview', compact('supplierInvoice', 'descriptions'));
    }

    public function overviewDrawer($id)
    {
        $supplierInvoice = SupplierInvoice::with('supplierInvoiceSubs', 'supplier')->findOrFail($id);
        $descriptions = Description::descriptions()->pluck('description', 'id')->toArray();
        [$origin, $timeline] = $this->invoiceTimeline($supplierInvoice);
        $transactions = $this->invoiceTransactions($id);
        $audit = $this->invoiceAudit($supplierInvoice);
        [$activity, $history] = \App\Services\Log\RecordHistory::build($supplierInvoice,
            ['row_no' => __('Invoice No.'), 'invoice_number' => __('Supplier Invoice No.'), 'invoice_date' => __('Invoice Date'), 'due_at' => __('Due Date'),
             'supplier_id' => __('Supplier'), 'job_id' => __('Job'), 'currency_rate' => __('Ex. Rate'), 'sub_total' => __('Subtotal'), 'tax_total' => __('VAT'), 'grand_total' => __('Total')],
            ['status' => fn ($v) => \App\Enums\SupplierInvoiceEnum::tryFrom((int) $v)?->label(),
             'supplier_id' => fn ($v) => \App\Models\Supplier\Supplier::whereKey($v)->value('name_en'),
             'job_id' => fn ($v) => Job::whereKey($v)->value('row_no')],
            ['invoice_date', 'due_at'], ['sub_total', 'tax_total', 'grand_total', 'currency_rate', 'discount_total'],
            fn ($v) => \App\Enums\SupplierInvoiceEnum::tryFrom((int) $v)?->label(),
            ['base_sub_total', 'base_tax_total', 'base_grand_total', 'base_discount_total', 'job_no', 'draft_no']);

        return view('modules.finance.supplier-invoice.view-overview-drawer', compact('supplierInvoice', 'descriptions', 'origin', 'timeline', 'transactions', 'audit', 'activity', 'history'));
    }

    /**
     * Who created the invoice and who approved it, and when. The table keeps no approver columns, so both come from the change log
     * (the "created" entry, and the entry that moved the status to Approved while it is still approved).
     */
    private function invoiceAudit(SupplierInvoice $inv): array
    {
        $logs = \App\Models\Log\LogHistory::where('loggable_type', SupplierInvoice::class)->where('loggable_id', $inv->id)->orderBy('id')->get();
        $fmt = fn ($d) => $d ? Carbon::parse($d)->format('d-m-Y H:i') : null;
        $created = $logs->firstWhere('action', 'created');
        $approved = (int) ($inv->status instanceof \BackedEnum ? $inv->status->value : $inv->status) === 3
            ? $logs->where('action', 'updated')->filter(fn ($l) => (int) ($l->changes['new']['status'] ?? 0) === 3)->last()
            : null;
        $creatorName = $created->user_id['name'] ?? ($inv->user_id ? \App\Models\User::withoutGlobalScopes()->where('id', $inv->user_id)->value('name') : null);

        return [
            'created_by' => $creatorName,
            'created_at' => $fmt($created->created_at ?? $inv->created_at),
            'approved_by' => $approved->user_id['name'] ?? null,
            'approved_at' => $fmt($approved->created_at ?? null),
        ];
    }

    /**
     * Payments and debit notes recorded against this supplier invoice, newest first (the supplier-side twin of the customer
     * invoice's Transactions tab): who created / approved each one, where the money came from, and its status.
     */
    private function invoiceTransactions($id): \Illuminate\Support\Collection
    {
        $labels = [1 => ['Draft', 'secondary'], 2 => ['Approved', 'success'], 3 => ['Cancelled', 'danger']];
        $fmt = fn ($d) => $d ? Carbon::parse($d)->format('d-m-Y H:i') : null;

        $paymentRows = \App\Models\Finance\Payment\PaymentInvoice::where('supplier_invoice_id', $id)
            ->with('payment:id,row_no,payment_date,account,status,created_by,created_at,approved_by,approved_at')->get();
        $debitNotes = \App\Models\Finance\Adjustment\DebitNote::where('invoice_id', $id)->get();

        $userIds = $paymentRows->flatMap(fn ($r) => [$r->payment->created_by ?? null, $r->payment->approved_by ?? null])
            ->merge($debitNotes->pluck('user_id'))->filter()->unique()->values();
        $names = $userIds->isEmpty() ? collect() : \App\Models\User::withoutGlobalScopes()->whereIn('id', $userIds)->pluck('name', 'id');
        $accountIds = $paymentRows->map(fn ($r) => $r->payment->account ?? null)->filter()->unique()->values();
        $accounts = $accountIds->isEmpty() ? collect() : DB::table('accounts')->whereIn('id', $accountIds)->pluck('name', 'id');

        $tx = collect();
        foreach ($paymentRows as $r) {
            $pay = $r->payment;
            $label = $labels[(int) ($pay->status ?? 0)] ?? ['Unknown', 'secondary'];
            $tx->push([
                'type' => 'Payment', 'kind' => 'payment', 'id' => $r->payment_id, 'type_color' => 'primary',
                'reference' => $pay->row_no ?? '—', 'url' => null,
                'date' => $pay->payment_date ?? null, 'amount' => $r->amount,
                'note' => ($accounts[$pay->account ?? 0] ?? null) ? __('Paid from') . ' ' . $accounts[$pay->account] : null, 'note_color' => 'success',
                'by' => $names[$pay->created_by ?? 0] ?? null, 'created_on' => $fmt($pay->created_at ?? $pay->payment_date ?? null),
                'approved_by' => $names[$pay->approved_by ?? 0] ?? null, 'approved_on' => $fmt($pay->approved_at ?? null),
                'status_label' => $label[0], 'status_color' => $label[1],
            ]);
        }
        foreach ($debitNotes as $dn) {
            $label = $labels[(int) $dn->status] ?? ['Unknown', 'secondary'];
            $tx->push([
                'type' => 'Debit Note', 'kind' => 'debit_note', 'id' => $dn->id, 'type_color' => 'info',
                'reference' => $dn->row_no ?? '—', 'url' => null,
                'date' => $dn->created_at, 'amount' => $dn->grand_total,
                'note' => __('Applied to this invoice') . ($dn->reason ? ' · ' . \Illuminate\Support\Str::headline($dn->reason) : ''), 'note_color' => 'info',
                'by' => $names[$dn->user_id ?? 0] ?? null, 'created_on' => $fmt($dn->created_at),
                'approved_by' => null, 'approved_on' => null,
                'status_label' => $label[0], 'status_color' => $label[1],
            ]);
        }

        return $tx->sortByDesc(fn ($t) => $t['date'])->values();
    }

    /**
     * Time frame for the supplier invoice drawer: where the job came from
     * (enquiry -> quotation -> job), the invoice's own life, the customer
     * invoice(s) raised on the same job (re-billing) and payments to the
     * supplier, oldest first.
     */
    private function invoiceTimeline(SupplierInvoice $inv): array
    {
        $events = [];
        $rank = 0; // origin chain always first, in order
        $add = function ($label, $at, $icon, $module, $by = null, $meta = null) use (&$events, &$rank) {
            if (!$at) return;
            $ts = Carbon::parse($at);
            // Date-only values carry no time: treat as end of day so they follow same-day invoice events.
            $key = $ts->format('H:i:s') === '00:00:00' ? $ts->copy()->endOfDay()->timestamp : $ts->timestamp;
            $events[] = ['label' => $label, 'at' => $at, 'icon' => $icon, 'module' => $module, 'by' => $by, 'meta' => $meta,
                'rank' => $rank, 'key' => $key, 'seq' => count($events)];
        };

        $job = $inv->job_id ? \App\Models\Job\Job::find($inv->job_id) : null;
        $quotation = $job && $job->quotation_id ? \App\Models\Quotation\Quotation::find($job->quotation_id) : null;
        $enquiry = $quotation && $quotation->enquiry_id ? \App\Models\Enquiry\Enquiry::find($quotation->enquiry_id) : null;

        if ($enquiry) $add(__('Enquiry created') . ' · ' . $enquiry->row_no, $enquiry->created_at, 'bi-chat-left-text', 'enquiry');
        if ($quotation) $add(__('Quotation posted') . ' · ' . $quotation->row_no, $quotation->created_at, 'bi-file-earmark-text', 'quotation');
        if ($job) $add(($quotation ? __('Converted to job') : __('Job created')) . ' · ' . $job->row_no, $job->created_at, 'bi-briefcase', 'job');

        $rank = 1;
        $origin = $quotation
            ? ($enquiry ? __('Enquiry') . ' → ' : '') . __('Quotation') . ' → ' . __('Job') . ' → ' . __('Supplier Invoice')
            : ($job ? __('Job') . ' → ' . __('Supplier Invoice') : __('Supplier invoice created directly'));

        $logs = \App\Models\Log\LogHistory::where('loggable_type', SupplierInvoice::class)
            ->where('loggable_id', $inv->id)->where('created_at', '>=', $inv->created_at->copy()->subSeconds(5))->orderBy('id')->get();
        $ignore = ['status', 'paid_amount', 'base_paid_amount', 'updated_at', 'posted_at', 'tax_submit_status', 'tax_submitted_at'];
        $seenCreate = false;
        foreach ($logs as $log) {
            $by = $log->user_id['name'] ?? null;
            if ($log->action === 'created') {
                $seenCreate = true;
                $add(__('Supplier invoice created') . ' · ' . $inv->row_no, $log->created_at, 'bi-receipt', 'invoice', $by);
            } elseif ($log->action === 'updated') {
                $new = $log->changes['new'] ?? [];
                if (isset($new['status'])) {
                    $st = (int) $new['status'];
                    $label = SupplierInvoiceEnum::tryFrom($st)?->label() ?? __('Status changed');
                    $icon = $st === SupplierInvoiceEnum::APPROVED->value ? 'bi-check-circle'
                        : ($st === SupplierInvoiceEnum::CANCELLED->value ? 'bi-x-circle' : 'bi-clock');
                    $add(__($label), $log->created_at, $icon, 'invoice', $by);
                } elseif (array_diff(array_keys($new), $ignore)) {
                    $add(__('Invoice updated'), $log->created_at, 'bi-pencil-square', 'invoice', $by);
                }
            }
        }
        if (!$seenCreate) $add(__('Supplier invoice created') . ' · ' . $inv->row_no, $inv->created_at, 'bi-receipt', 'invoice');

        $dec = decimals();
        // Customer invoice(s) raised on the same job = this cost re-billed to the customer.
        if ($inv->job_id) {
            foreach (\App\Models\Finance\CustomerInvoice\CustomerInvoice::where('job_id', $inv->job_id)->orderBy('id')->get() as $ci) {
                $add(__('Customer invoice') . ' · ' . $ci->row_no, $ci->created_at, 'bi-receipt-cutoff', 'customer_invoice', null,
                    number_format((float) $ci->grand_total, $dec) . ' ' . (\App\Enums\CustomerInvoiceEnum::tryFrom((int) $ci->status)?->label() ?? ''));
            }
        }

        $grand = (float) $inv->grand_total;
        $cumulative = 0.0;
        $pis = \App\Models\Finance\Payment\PaymentInvoice::where('supplier_invoice_id', $inv->id)
            ->with('payment:id,row_no,payment_date,status,created_at')->orderBy('id')->get();
        foreach ($pis as $pi) {
            if (($pi->payment->status ?? 0) == 3) continue; // cancelled
            $cumulative += (float) $pi->amount;
            $kind = $grand > 0 && $cumulative >= $grand - 0.005 ? __('Full payment') : __('Partial payment');
            $add($kind . ' · ' . ($pi->payment->row_no ?? ''), $pi->payment->created_at ?? $pi->created_at, 'bi-cash-coin', 'payment', null, number_format((float) $pi->amount, $dec));
        }

        usort($events, fn($a, $b) => [$a['rank'], $a['rank'] ? $a['key'] : $a['seq'], $a['seq']] <=> [$b['rank'], $b['rank'] ? $b['key'] : $b['seq'], $b['seq']]);

        return [$origin, $events];
    }

    public function print($id)
    {
        return view('modules.finance.supplier-invoice.print', $this->printData($this->allPrint($id)));
    }

    /** Everything the supplier invoice print shows (the quotation print's layout): supplier, invoice details, lines with VAT, totals. */
    public function printData(SupplierInvoice $supplierInvoice): array
    {
        $company = authUserCompany();
        $base = $company->base_currency ?: 'SAR';
        $subs = $supplierInvoice->supplierInvoiceSubs;
        $descriptions = Description::descriptions()->whereIn('id', $subs->pluck('description_id')->filter()->unique())->pluck('description', 'id');
        // the line's unit is kept as unit_id; the old "unit" text is mostly empty
        $units = DB::table('units')->whereIn('id', $subs->pluck('unit_id')->filter()->unique())->pluck('unit_name', 'id');

        // amounts in the invoice currency, as entered from the supplier's bill
        $lines = $subs->values()->map(function ($s) use ($descriptions, $units, $base) {
            $qty = (float) $s->quantity ?: 1;
            $beforeVat = round((float) ($s->total ?? $qty * (float) $s->unit_price), 2);

            return [
                'description' => $descriptions[$s->description_id] ?? $s->description,
                'unit' => $s->unit ?: (isset($units[$s->unit_id]) ? __($units[$s->unit_id]) : null),
                'qty' => $qty,
                'unit_price' => round((float) $s->unit_price, 2),
                'remarks' => $s->comment . ($s->currency && strtoupper($s->currency) !== strtoupper($base) && $s->fcy_total ? trim(' ' . '(' . $s->currency . ' ' . number_format((float) $s->fcy_total, 2) . ' @ ' . rtrim(rtrim(number_format((float) $s->currency_rate, 6, '.', ''), '0'), '.') . ')') : ''),
                'before_vat' => $beforeVat,
                'vat_pct' => (float) $s->tax_percent,
                'vat' => round((float) $s->tax_amount, 2),
            ];
        });

        $supplier = $supplierInvoice->supplier;
        $status = (int) $supplierInvoice->status;
        $currency = $supplierInvoice->currency ?: $base;
        $grand = (float) $supplierInvoice->grand_total;
        $paid = (float) $supplierInvoice->paid_amount;

        // under the grand total: the base-currency value of a foreign invoice, then what was paid and what is still owed
        $afterGrand = [];
        if (strtoupper($currency) !== strtoupper($base)) {
            $afterGrand[] = ["Total in $base", "الإجمالي بـ $base", printMoney($supplierInvoice->base_grand_total ?: $grand * (float) $supplierInvoice->currency_rate, $base)];
        }
        if ($paid > 0) {
            $afterGrand[] = ['Amount Paid', 'المبلغ المدفوع', round($paid, 2)];
            $afterGrand[] = ['Balance Due', 'المبلغ المتبقي', round($grand - $paid, 2)];
        }

        $terms = collect(preg_split('/\R+/u', trim(html_entity_decode(strip_tags(preg_replace('#<(br|/p|/li|/div)\s*/?>#i', "\n", (string) $supplierInvoice->terms))))))
            ->map(fn($t) => trim(ltrim(trim($t), '•-*·')))->filter()->values()->all();

        return [
            'supplierInvoice' => $supplierInvoice,
            'company' => $company,
            'currency' => $currency,
            'partyName' => $supplier->name_en ?? '',
            'partyCompany' => $supplier->name_ar ?? null,
            'partyAddress' => collect([$supplier->address1_en ?? null, $supplier->address ?? null, $supplier->city_en ?? null, $supplier->city ?? null])->filter()->unique()->implode(', '),
            'partyPhone' => $supplier->phone ?? null,
            'partyVat' => $supplier->vat_number ?? null,
            'lines' => $lines,
            'subTotal' => (float) $supplierInvoice->sub_total,
            'vatTotal' => (float) $supplierInvoice->tax_total,
            'grandTotal' => $grand,
            'afterGrand' => $afterGrand,
            'amountInWords' => amountInWords(round($grand, 2)) . ' ' . $currency,
            'statusLabel' => SupplierInvoiceEnum::tryFrom($status)?->label(),
            'watermark' => match ($status) {
                SupplierInvoiceEnum::DRAFT->value => __('DRAFT'),
                SupplierInvoiceEnum::REJECTED->value => __('REJECTED'),
                SupplierInvoiceEnum::CANCELLED->value => __('CANCELLED'),
                default => null,
            },
            'notes' => trim(strip_tags((string) $supplierInvoice->notes)),
            'terms' => $terms,
            'accentColor' => '#4338ca',
        ];
    }

    public function allPrint($id)
    {
        return SupplierInvoice::with('supplierInvoiceSubs', 'supplier')->findOrFail($id);
    }

    /** Delete is allowed only when nothing else points at this record (see DeletionGuard). */
    public function delete($id)
    {
        $model = SupplierInvoice::findOrFail($id);
        if ($linked = app(\App\Services\Finance\SupplierInvoiceLinks::class)->refusal($model->id)) {
            return $linked;
        }
        $guard = app(\App\Services\DeletionGuard::class);
        $why = $guard->blockers('supplier_invoice', (int) $id);
        if ($why) {
            return $guard->refusal(__('invoice'), $why);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($model, $id) {
            \Illuminate\Support\Facades\DB::table('supplier_invoice_subs')->where('supplier_invoice_id', $id)->delete();
            $model->delete();
        });

        return response()->json(['status' => 'success', 'message' => __('Invoice deleted successfully')]);
    }

    /** Approve selected on the Draft tab (Concerns\BulkApproves). */
    protected function bulkApproveTarget(): array
    {
        return ['model' => SupplierInvoice::class, 'draft' => [SupplierInvoiceEnum::DRAFT->value], 'approved' => SupplierInvoiceEnum::APPROVED->value, 'number' => 'row_no'];
    }
}

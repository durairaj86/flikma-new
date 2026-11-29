<?php

namespace App\Http\Controllers\Finance\Expense;

use App\Enums\ExpenseEnum;
use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Document;
use App\Models\Finance\Account\Account;
use App\Models\Finance\Expense\Expense;
use App\Models\Finance\Expense\ExpenseSub;
use App\Models\Finance\Finance;
use App\Models\Finance\FinanceSub;
use App\Models\Master\Description;
use App\Models\Master\Unit;
use App\Models\Supplier\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class ExpenseController extends Controller
{
    use \App\Http\Controllers\Concerns\BulkApproves;

    public function fetchAllRows(Request $request)
    {
        $filter = $request->filterData ?? [];
        $rows = Expense::with(['vendor:id,name_en,name_ar,row_no', 'customer:id,name_en,name_ar,row_no'])
            ->with(['job:id,shipment_mode'])// eager load customer
            ->when($request->tab, function ($q) use ($request) {
                $q->where('expenses.status', ExpenseEnum::fromName($request->tab));
            })
            ->when(isset($filter['filter-from-date']) && isset($filter['filter-to-date']), function ($query) use ($filter) {
                $query->whereBetween('posted_at', [formDate($filter['filter-from-date']), formDate($filter['filter-to-date'])]);
            })
            ->when(isset($filter['customers']) && !empty($filter['customers']), function ($query) use ($filter) {
                $query->whereIn('customer_id', decodeIds($filter['customers']));
            })
            ->when(isset($filter['suppliers']) && !empty($filter['suppliers']), function ($query) use ($filter) {
                $query->whereIn('vendor_id', decodeIds($filter['suppliers']));
            })
            ->orderBy('expenses.id', 'desc');

        // ✅ Get counts per status
        $statusCounts = Expense::select('status', DB::raw('COUNT(*) as total'))
            ->when(isset($filter['filter-from-date']) && isset($filter['filter-to-date']), function ($query) use ($filter) {
                $query->whereBetween('posted_at', [formDate($filter['filter-from-date']), formDate($filter['filter-to-date'])]);
            })
            ->when(isset($filter['customers']) && !empty($filter['customers']), function ($query) use ($filter) {
                $query->whereIn('customer_id', decodeIds($filter['customers']));
            })
            ->when(isset($filter['suppliers']) && !empty($filter['suppliers']), function ($query) use ($filter) {
                $query->whereIn('vendor_id', decodeIds($filter['suppliers']));
            })
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        $allCounts = [];
        foreach (ExpenseEnum::cases() as $status) {
            $allCounts[$status->name] = $statusCounts[$status->value] ?? 0;
        }
        $allCounts['all'] = array_sum($allCounts);

        // Summary card totals (Pending / Approved) in company currency, same filters as the list.
        $pending = ExpenseEnum::PENDING->value;
        $approved = ExpenseEnum::APPROVED->value;
        $salesSummary = Expense::select([
            DB::raw("SUM(CASE WHEN status = {$pending} THEN base_sub_total + base_tax_total ELSE 0 END) as total_draft_grand"),
            DB::raw("SUM(CASE WHEN status = {$pending} THEN base_sub_total ELSE 0 END) as total_draft_sub"),
            DB::raw("SUM(CASE WHEN status = {$pending} THEN base_tax_total ELSE 0 END) as total_draft_tax"),
            DB::raw("SUM(CASE WHEN status = {$approved} THEN base_sub_total + base_tax_total ELSE 0 END) as total_approved_grand"),
            DB::raw("SUM(CASE WHEN status = {$approved} THEN base_sub_total ELSE 0 END) as total_approved_sub"),
            DB::raw("SUM(CASE WHEN status = {$approved} THEN base_tax_total ELSE 0 END) as total_approved_tax"),
        ])
            ->when(isset($filter['filter-from-date']) && isset($filter['filter-to-date']), function ($query) use ($filter) {
                $query->whereBetween('posted_at', [formDate($filter['filter-from-date']), formDate($filter['filter-to-date'])]);
            })
            ->when(isset($filter['customers']) && !empty($filter['customers']), function ($query) use ($filter) {
                $query->whereIn('customer_id', decodeIds($filter['customers']));
            })
            ->when(isset($filter['suppliers']) && !empty($filter['suppliers']), function ($query) use ($filter) {
                $query->whereIn('vendor_id', decodeIds($filter['suppliers']));
            })
            ->first();

        $decimals = decimals();
        // ✅ Return formatted DataTable
        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'data-name' => fn($model) => 'Expense #' . htmlspecialchars($model->row_no, ENT_QUOTES, 'UTF-8'),
                'class' => 'row-item',
                'id' => fn($model) => 'expense-' . strtolower($model->row_no ?? $model->id),
            ])
            ->editColumn('currency', fn($model) => strtoupper($model->currency))
            ->addColumn('customer_name', fn($model) => $model->customer?->name_en ?? '-')
            ->editColumn('base_total', fn($model) => number_format($model->base_tax_total + $model->base_sub_total, $decimals))
            ->editColumn('grand_total', fn($model) => number_format($model->grand_total, $decimals))
            ->with([
                'statusCounts' => $allCounts,
                'salesSummary' => $salesSummary,
            ])
            ->toJson();
    }

    public function modal(Request $request)
    {
        $expense = new Expense();
        $expense->expenseSubs = [new ExpenseSub()];
        //$accounts = Account::where('type', 'Expense')->get();
        $descriptions = Description::descriptions();
        $units = Unit::all();

        $parents = Account::where('type', 'Expense')->where('is_active', 1)->orderBy('name')->get();//2=>Bank & Cash sub accounts

        $subAccounts = Account::where('type', 'Expense')->where('is_grouped', 0)->orderBy('name')->get();

        $mainParents = Account::whereIn('id', [3, 4])->orderBy('name')->get();//2=>Bank & Cash sub accounts

        $mainSubAccounts = Account::whereIn('parent_id', [3, 4])->where('is_grouped', 0)->orderBy('name')->get();

        return view('modules.finance.expense.expense-form', compact(
            'expense', 'parents', 'subAccounts', 'descriptions', 'units', 'mainParents', 'mainSubAccounts'
        ));
    }

    public function edit(Request $request, $id)
    {
        $expense = Expense::with(['expenseSubs', 'documents'])->findOrFail($id);
        $suppliers = Supplier::where('status', 'active')->get();
        $customers = Customer::where('status', 'active')->get();
        //$accounts = Account::where('type', 'Expense')->get();
        $descriptions = Description::all();
        $units = Unit::all();

        $parents = Account::where('type', 'Expense')->where('is_active', 1)->orderBy('name')->get();//2=>Bank & Cash sub accounts

        $subAccounts = Account::where('type', 'Expense')->where('is_grouped', 0)->orderBy('name')->get();

        $mainParents = Account::whereIn('id', [3, 4])->orderBy('name')->get();//2=>Bank & Cash sub accounts

        $mainSubAccounts = Account::whereIn('parent_id', [3, 4])->where('is_grouped', 0)->orderBy('name')->get();

        return view('modules.finance.expense.expense-form', compact(
            'expense', 'parents', 'subAccounts', 'suppliers', 'customers', 'descriptions', 'units', 'mainParents', 'mainSubAccounts'
        ));
    }

    public function store(Request $request)
    {
        $id = $request->input('data-id');

        if ($request->has('unit_price')) {
            $request->merge([
                'unit_price' => collect($request->unit_price)
                    ->map(fn($v) => str_replace(',', '', $v))
                    ->toArray()
            ]);
        }
        $request->merge(['supplier' => decodeId($request->input('supplier'))]);
        $request->merge(['customer' => decodeId($request->input('customer'))]);
        $request->merge([
            'item_ids' => decodeIds($request->item_id)
        ]);
        $request->validate(['posted_at' => 'required|date']);
        // an expense posts on its date: never into a closed period (same rule as every other document)
        $this->assertPeriodOpen(formDate($request->input('posted_at')), 'posted_at');
        // paid from: a cash or bank posting account (a group such as 1120 Bank Accounts cannot take entries)
        if (!Account::query()->active()->posting()->cashOrBank()->whereKey($request->input('main_account'))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['main_account' => __('Paid From must be a cash or bank account.')]);
        }
        $this->assertLineAccounts($request->input('account', []));
        $previous = $id ? Expense::find($id) : null;
        // saving puts the expense back to Pending: an approved one leaves the books, so its own date must be open too
        if ($previous && (int) $previous->getRawOriginal('status') === ExpenseEnum::APPROVED->value) {
            $this->assertPeriodOpen($previous->getRawOriginal('posted_at'), 'posted_at');
        }
        $companyId = companyId();
        $branchId = 1;

        $subTotal = 0;
        $taxTotal = 0;

        foreach ($request->quantity as $i => $qty) {
            $price = $request->unit_price[$i] ?? 0;
            $taxRate = vatPercent($request->tax[$i] ?? 0);

            $lineTotal = round(amountToFloat($qty) * amountToFloat($price), 4);   // a line keeps up to 4 decimals; only the summary is rounded to 2
            $lineTax = round($lineTotal * ($taxRate / 100), 4);   // VAT per line to 4 decimals

            $subTotal += $lineTotal;
            $taxTotal += $lineTax;
        }

        // the summary is always 2 decimals
        $subTotal = round($subTotal, 2);
        $taxTotal = round($taxTotal, 2);
        $grandTotal = round($subTotal + $taxTotal, 2);

        // Expenses no longer expose a Currency field — they're always posted
        // in the company's base currency (SAR), at a 1:1 rate.
        $currency = $request->input('currency', 'SAR');
        $currencyRate = (float) $request->input('currency_rate', 1) ?: 1;

        DB::beginTransaction();
        try {
            $expenseData = [
                'posted_at' => $request->input('posted_at'),
                'vendor_id' => $request->input('supplier'),
                'customer_id' => $request->input('customer'),
                'job_id' => $request->input('job_id'),
                //'expense_category_id' => $request->input('expense_category_id'),
                'reference_number' => $request->input('reference_number'),
                'amount_excluding_vat' => $request->input('amount_excluding_vat', 0),
                /*'vat_rate' => $request->input('vat_rate', 0),
                'vat_amount' => $request->input('vat_amount', 0),*/
                'amount_including_vat' => $request->input('amount_including_vat', 0),
                'payment_status' => $request->input('payment_status', 'unpaid'),
                'payment_mode' => $request->input('main_account'),
                'paid_amount' => $request->input('paid_amount', 0),
                'is_billable' => $request->input('is_billable', 0),
                'status' => ExpenseEnum::PENDING->value,
                //'created_by' => $id ? Expense::find($id)->created_by : Auth::id(),
                'currency' => $currency,
                'currency_rate' => $currencyRate,
                'base_sub_total' => $currencyRate * $subTotal,
                'base_tax_total' => $currencyRate * $taxTotal,
                'grand_total' => $grandTotal,
            ];

            if ($id) {
                $expense = Expense::findOrFail($id);
                // it goes back to Pending, so the entry of its approval is taken out (approving again posts the new figures)
                if ((int) $expense->getRawOriginal('status') === ExpenseEnum::APPROVED->value) {
                    $this->deleteExpenseFinanceEntries($expense->id);
                }
                $expense->update($expenseData);
                $expense->expenseSubs()->delete(); // Remove old items
            } else {
                $lastNumber = Expense::where('company_id', $companyId)->max('unique_number');
                $row_number = ($lastNumber ?? 0) + 1;
                $expenseData = array_merge($expenseData, [
                    'unique_number' => $row_number,
                    'row_no' => 'EXP-' . str_pad($row_number, 5, '0', STR_PAD_LEFT),
                    'user_id' => Auth::id(),
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                ]);
                $expense = Expense::create($expenseData);
            }

            // Process expense items
            //$descriptionIds = $request->input('description_id', []);
            $employeeIds = $request->input('employee_id', []);
            $accounts = $request->input('account', []);
            $quantities = $request->input('quantity', []);
            $rates = $request->input('unit_price', []);
            $vatRates = $request->input('tax', []);
            $vatRates = $request->input('tax', []);

            foreach ($accounts as $index => $account) {
                if (!$account) continue;
                // The employee select's "no selection" option submits an
                // empty string, not an absent key — must be treated as null
                // too, or it gets coerced to 0 which violates the FK to users.
                $employee = $request->employee_id[$index] ?? null;
                $employee = $employee !== '' ? $employee : null;
                $quantity = $request->quantity[$index] ?? 0;
                $rate = $request->unit_price[$index] ?? 0;
                $taxRate = vatPercent($request->tax[$index] ?? 0);
                $lineTotal = round(amountToFloat($quantity) * amountToFloat($rate), 4);
                $lineTax = round($lineTotal * ($taxRate / 100), 4);   // VAT per line to 4 decimals
                $netAmount = $lineTotal + $lineTax;
                ExpenseSub::create([
                    'expense_id' => $expense->id,
                    //'description_id' => $descriptionId,
                    'employee_id' => $employee,
                    'account_id' => $account,
                    'comment' => $request->comment[$index] ?? null,
                    'quantity' => amountToFloat($quantity),
                    'unit_price' => amountToFloat($rate),
                    'line_total' => $lineTotal,
                    'tax_percent' => $taxRate,
                    'tax_code' => $request->tax[$index] ?? null,
                    'total' => $lineTotal,
                    'total_with_tax' => $netAmount,
                ]);
            }

            // Handle attachments
            /*if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $path = $file->store('documents/' . Auth::id() . '/expense/' . $expense->id, 'public');

                    Document::create([
                        'documentable_type' => Expense::class,
                        'documentable_id' => $expense->id,
                        'file_name' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'file_size' => $file->getSize(),
                        'file_type' => $file->getMimeType(),
                        'posted_date' => now(),
                        'posted_by' => Auth::id()
                    ]);
                }
            }*/

            if ($request->hasFile('attachments') && count($request->file('attachments'))) {
                $userId = Auth::id();

                foreach ($request->file('attachments') as $file) {
                    $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME); // file name without extension
                    $extension = $file->getClientOriginalExtension(); // file extension
                    $uniqueName = $originalName . '_' . uniqid() . '.' . $extension; // append unique ID

                    // Store file using unique name
                    $path = $file->storeAs(
                        'documents/' . $expense->company_id . '/expense/' . $expense->id,
                        $uniqueName,
                        'public'
                    );

                    // Save record in DB
                    $expense->documents()->create([
                        'document_type' => Expense::class,
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(), // keep original name for display
                        'title' => 'expense',
                        'posted_date' => now(),
                        'user_id' => $userId,
                        'company_id' => $expense->company_id,
                    ]);
                }
            }

            DB::commit();
            return response()->json([
                'status' => 'success',
                'message' => __('Expense created successfully'),
                'customer_id' => $expense->id,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => __('Error: ') . $e->getMessage()], 500);
        }
    }

    public function actions($id)
    {
        $expense = Expense::select(
            'id',
            'row_no',
            'status'
        )->findOrFail($id);
        $contextMenu = collect([]);
        $edit = $delete = [];

        $actions = [];

        if ($expense->status === ExpenseEnum::PENDING->value) {
            $contextMenu->push([
                'label' => __('Move to'),
                'type' => 'submenu',
                'separator' => 'after',
                'icon' => 'move_to',
                'items' => [
                    [
                        'label' => __('Approve'),
                        'code' => '01CSED',
                        'id' => 'row_approved',
                        'class' => 'row_approved',
                        'data-id' => $expense->id,
                        'type' => 'item',
                        'data-value' => 2,
                        'icon' => 'confirmed'
                    ],
                    [
                        'label' => __('Cancel'),
                        'code' => '01CSED',
                        'id' => 'row_rejected',
                        'class' => 'row_rejected',
                        'data-id' => $expense->id,
                        'type' => 'item',
                        'data-value' => 3,
                        'icon' => 'rejected'
                    ]
                ]
            ]);
        } elseif ($expense->status === ExpenseEnum::APPROVED->value) {
            $contextMenu->push([
                'label' => __('Move to'),
                'type' => 'submenu',
                'separator' => 'after',
                'icon' => 'move_to',
                'items' => [
                    [
                        'label' => __('Draft'),
                        'code' => '01CSED',
                        'id' => 'row_draft',
                        'class' => 'row_draft',
                        'data-id' => $expense->id,
                        'type' => 'item',
                        'data-value' => 1,
                        'icon' => 'pending'
                    ],
                ]
            ]);
        }

        $contextMenu->push([
            'label' => __('Print'),
            'code' => '01CSVW',
            'id' => 'row_print',
            'class' => 'row_print',
            'data-id' => $expense->id,
            'type' => 'item',
            'icon' => 'print',
            'onclick' => 'EXPENSE.printPreview(' . $expense->id . ')',
            //'separator' => 'before',
        ]);
        $contextMenu->push([
            'label' => __('View'),
            'code' => '01CSVW',
            'id' => 'row_view',
            'class' => 'row_view',
            'data-id' => $expense->id,
            'type' => 'item',
            'icon' => 'view',
            'separator' => $expense->status == ExpenseEnum::CANCELLED->value ? 'none' : 'after',
        ]);

        if ($expense->status !== ExpenseEnum::CANCELLED->value) {
            $edit = [
                'label' => __('Edit'),
                'code' => '01CSED',
                'id' => 'row_edit',
                'class' => 'row_edit',
                'data-id' => $expense->id,
                'type' => 'item',
                'icon' => 'edit'
            ];
            $delete = [
                'label' => __('Delete'),
                'code' => '01CSED',
                'id' => 'row_delete',
                'class' => 'row_delete',
                'data-id' => $expense->id,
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

    public function updateStatus(Request $request, $id, $status)
    {
        $expense = Expense::findOrFail($id);
        $previousStatus = $expense->status;
        if ($locked = $this->refuseInClosedPeriod($expense->getRawOriginal('posted_at'), $previousStatus, $status, ExpenseEnum::APPROVED->value)) {
            return $locked;
        }

        DB::beginTransaction();
        try {
            $expense->status = $status;
            $expense->save();

            // Create finance entries when expense is approved
            if ($status == ExpenseEnum::APPROVED->value) {
                $this->createExpenseFinanceEntries($expense);
            }

            // Delete finance entries when expense is moved from APPROVED to another status
            if ($previousStatus == ExpenseEnum::APPROVED->value && $status != ExpenseEnum::APPROVED->value) {
                $this->deleteExpenseFinanceEntries($expense->id);
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => __('Expense status updated successfully!'),
                'data' => [
                    'id' => $expense->id,
                    'status' => $expense->status,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => __('Error updating expense status: ') . $e->getMessage(),
            ], 500);
        }
    }

    public function overview($id)
    {
        $expense = Expense::with(['vendor', 'customer', 'job', /*'branch', 'expenseCategory',*/ 'expenseSubs.account', 'documents'])
            ->findOrFail($id);

        return view('modules.finance.expense.view-overview', compact('expense'));
    }

    public function overviewDrawer($id)
    {
        $expense = Expense::with(['vendor', 'customer', 'job', 'expenseSubs.account', 'documents'])
            ->findOrFail($id);

        $employees = \App\Models\User::pluck('name', 'id')->toArray();
        [$origin, $timeline] = $this->expenseTimeline($expense);

        return view('modules.finance.expense.view-overview-drawer', compact('expense', 'employees', 'origin', 'timeline'));
    }

    /**
     * Time frame for the expense drawer: how the job it belongs to came about
     * (enquiry -> quotation -> job), then the expense's own life
     * (created / updated / approved / cancelled), oldest first.
     */
    private function expenseTimeline(Expense $expense): array
    {
        $events = [];
        $rank = 0;
        $add = function ($label, $at, $icon, $module, $by = null, $meta = null, $link = null) use (&$events, &$rank) {
            if (!$at) return;
            $events[] = ['label' => $label, 'at' => $at, 'icon' => $icon, 'module' => $module, 'by' => $by, 'meta' => $meta, 'link' => $link,
                'rank' => $rank, 'key' => \Illuminate\Support\Carbon::parse($at)->timestamp, 'seq' => count($events)];
        };

        $job = $expense->job_id ? \App\Models\Job\Job::find($expense->job_id) : null;
        $quotation = $job && $job->quotation_id ? \App\Models\Quotation\Quotation::find($job->quotation_id) : null;
        $enquiry = $quotation && $quotation->enquiry_id ? \App\Models\Enquiry\Enquiry::find($quotation->enquiry_id) : null;

        if ($enquiry) $add(__('Enquiry created') . ' · ' . $enquiry->row_no, $enquiry->created_at, 'bi-chat-left-text', 'enquiry', null, null, ['enquiry', $enquiry->id, $enquiry->row_no]);
        if ($quotation) $add(__('Quotation posted') . ' · ' . $quotation->row_no, $quotation->created_at, 'bi-file-earmark-text', 'quotation', null, null, ['quotation', $quotation->id, $quotation->row_no]);
        if ($job) $add(($quotation ? __('Converted to job') : __('Job created')) . ' · ' . $job->row_no, $job->created_at, 'bi-briefcase', 'job', null, null, ['job', $job->id, $job->row_no]);

        $rank = 1;
        $origin = $quotation
            ? ($enquiry ? __('Enquiry') . ' → ' : '') . __('Quotation') . ' → ' . __('Job') . ' → ' . __('Expense')
            : ($job ? __('Job') . ' → ' . __('Expense') : __('Expense created directly'));

        $labels = [ExpenseEnum::PENDING->value => __('Moved to Pending'), ExpenseEnum::APPROVED->value => __('Approved'), ExpenseEnum::CANCELLED->value => __('Cancelled')];
        $ignore = ['status', 'paid_amount', 'payment_status', 'updated_at', 'approved_by', 'approved_at'];
        $seenCreate = false;
        $logs = \App\Models\Log\LogHistory::where('loggable_type', Expense::class)
            ->where('loggable_id', $expense->id)->where('created_at', '>=', $expense->created_at->copy()->subSeconds(5))->orderBy('id')->get();
        foreach ($logs as $log) {
            $by = $log->user_id['name'] ?? null;
            if ($log->action === 'created') {
                $seenCreate = true;
                $add(__('Expense created') . ' · ' . $expense->row_no, $log->created_at, 'bi-wallet2', 'expense', $by, number_format((float) $expense->grand_total, decimals()));
            } elseif ($log->action === 'updated') {
                $new = $log->changes['new'] ?? [];
                if (isset($new['status'])) {
                    $st = (int) $new['status'];
                    $add($labels[$st] ?? __('Status changed'), $log->created_at,
                        $st === ExpenseEnum::APPROVED->value ? 'bi-check-circle' : ($st === ExpenseEnum::CANCELLED->value ? 'bi-x-circle' : 'bi-clock'), 'expense', $by);
                } elseif (array_diff(array_keys($new), $ignore)) {
                    $add(__('Expense updated'), $log->created_at, 'bi-pencil-square', 'expense', $by);
                }
            }
        }
        if (!$seenCreate) $add(__('Expense created') . ' · ' . $expense->row_no, $expense->created_at, 'bi-wallet2', 'expense', null, number_format((float) $expense->grand_total, decimals()));

        usort($events, fn($a, $b) => [$a['rank'], $a['rank'] ? $a['key'] : $a['seq'], $a['seq']] <=> [$b['rank'], $b['rank'] ? $b['key'] : $b['seq'], $b['seq']]);

        return [$origin, $events];
    }

    public function print($id)
    {
        $expense = Expense::with(['vendor', 'customer', 'job', /*'branch', 'expenseCategory', */ 'expenseSubs.account'])
            ->findOrFail($id);

        return view('modules.finance.expense.expense-print', compact('expense'));
    }

    public function destroy($id)
    {
        try {
            $expense = Expense::findOrFail($id);
            if ($locked = $this->refuseInClosedPeriod($expense->getRawOriginal('posted_at'), ExpenseEnum::PENDING->value, (int) $expense->getRawOriginal('status'), ExpenseEnum::APPROVED->value)) {
                return $locked;
            }
            $guard = app(\App\Services\DeletionGuard::class);
            $why = $guard->blockers('expense', (int) $id);
            if ($why) {
                return $guard->refusal(__('expense'), $why);
            }

            // Delete related documents
            foreach ($expense->documents as $document) {
                if (Storage::disk('public')->exists($document->file_path)) {
                    Storage::disk('public')->delete($document->file_path);
                }
                $document->delete();
            }

            // Delete expense items
            $expense->expenseSubs()->delete();

            // Delete the expense
            $expense->delete();

            return response()->json(['success' => true, 'message' => __('Expense deleted successfully')]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => __('Error: ') . $e->getMessage()], 500);
        }
    }

    /**
     * Create finance entries for an expense.
     *
     * @param Expense $expense
     * @return void
     */
    private function createExpenseFinanceEntries(Expense $expense)
    {
        try {
            // Delete any existing finance entries for this expense
            $this->deleteExpenseFinanceEntries($expense->id);

            // Get expense subs
            $expenseSubs = $expense->expenseSubs;

            // Compute the posting amounts directly from the line items rather
            // than trusting the Expense header's stored totals, so the credit
            // side is guaranteed to match the debit side by construction —
            // this is what previously went out of balance (the header
            // grand_total dropped the subtotal and Input VAT was never posted).
            // Note: ExpenseSub has no `tax_amount` column (it's silently
            // dropped on create() since it isn't in $fillable), so tax must
            // be derived from total_with_tax - total instead.
            // lines keep 4 decimals, the entry 2: the totals are rounded once (as on the expense) and the lines fitted to them
            $exchangeRate = $expense->currency_rate ?? 1;
            $lineDebitTotal = round($expenseSubs->sum('total'), 2);
            $taxTotal = round($expenseSubs->sum('total_with_tax') - $expenseSubs->sum('total'), 2);
            $creditTotal = round($lineDebitTotal + $taxTotal, 2);
            $baseLineTotal = round($lineDebitTotal * $exchangeRate, 2);
            $baseTaxTotal = round($taxTotal * $exchangeRate, 2);
            $baseCreditTotal = round($baseLineTotal + $baseTaxTotal, 2);
            $lineAmounts = \App\Services\Finance\Rounding::fit($expenseSubs->mapWithKeys(fn ($l) => [$l->id => (float) $l->total])->all(), $lineDebitTotal);
            $lineBase = \App\Services\Finance\Rounding::fit($expenseSubs->mapWithKeys(fn ($l) => [$l->id => (float) $l->total * $exchangeRate])->all(), $baseLineTotal);

            // Create a new finance entry
            $finance = new Finance();
            $finance->voucher_no = $expense->row_no;
            $finance->voucher_type = 'EV'; // Expense Voucher
            $finance->reference_no = $expense->reference_no ?? $expense->row_no;
            $finance->reference_date = $expense->posted_at;
            $finance->supplier_id = $expense->vendor_id;
            $finance->customer_id = $expense->customer_id;
            $finance->narration = 'Expense: ' . $expense->row_no;
            $finance->currency = $expense->currency ?? 'SAR';
            $finance->exchange_rate = $exchangeRate;
            $finance->total_debit = $creditTotal;
            $finance->total_credit = $creditTotal;
            $finance->base_currency = 'SAR'; // Assuming SAR is the base currency
            $finance->base_total_debit = $baseCreditTotal;
            $finance->base_total_credit = $baseCreditTotal;
            $finance->job_id = $expense->job_id;
            $finance->job_no = $expense->job_no ?? '';
            $finance->is_approved = 1; // Approved
            $finance->posted_at = now();
            $finance->linked_id = $expense->id;
            $finance->linked_type = Expense::class;
            $finance->company_id = $expense->company_id;
            $finance->user_id = Auth::id();
            $finance->save();

            // Create finance sub entries
            $financeSubs = [];

            // Credit entry for the bank/cash account
            $financeSubs[] = [
                'finance_id' => $finance->id,
                'voucher_no' => $finance->voucher_no,
                'voucher_type' => $finance->voucher_type,
                'reference_no' => $finance->reference_no,
                'supplier_id' => $expense->vendor_id,
                'customer_id' => $expense->customer_id,
                // payment_mode stores the specific bank/cash sub-account id the
                // user picked (e.g. Petty Cash, Visa/Mastercard Undeposited) —
                // account ids 3/4 are group/header accounts and can't be posted
                // to directly, so crediting them was a separate bug.
                'account_id' => $expense->payment_mode,
                'reference_date' => formDate($expense->posted_at),
                'description' => 'Payment for Expense ' . $expense->row_no,
                'debit' => 0,
                'credit' => $creditTotal,
                'currency' => $expense->currency ?? 'SAR',
                'base_debit' => 0,
                'base_credit' => $baseCreditTotal,
                'base_currency' => 'SAR',
                'exchange_rate' => $exchangeRate,
                'job_id' => $expense->job_id ?? null,
                'job_no' => $expense->job_no ?? '',
                'cost_center_id' => null,
                'is_tax_line' => 0,
                'is_auto_generated' => 1,
                'linked_id' => $expense->id,
                'linked_type' => Expense::class,
                'user_id' => Auth::id(),
                'company_id' => $expense->company_id,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            // Debit entries for each expense sub (excl. VAT — the tax portion
            // is posted separately below to Input VAT, not to the expense account)
            foreach ($expenseSubs as $expenseSub) {
                $financeSubs[] = [
                    'finance_id' => $finance->id,
                    'voucher_no' => $finance->voucher_no,
                    'voucher_type' => $finance->voucher_type,
                    'reference_no' => $finance->reference_no,
                    'supplier_id' => $expense->vendor_id,
                    'customer_id' => $expense->customer_id,
                    'account_id' => $expenseSub->account_id,
                    'reference_date' => formDate($expense->posted_at),
                    'description' => $expenseSub->description ?? 'Expense Item',
                    'debit' => $lineAmounts[$expenseSub->id],
                    'credit' => 0,
                    'currency' => $expense->currency ?? 'SAR',
                    'base_debit' => $lineBase[$expenseSub->id],
                    'base_credit' => 0,
                    'base_currency' => 'SAR',
                    'exchange_rate' => $exchangeRate,
                    'job_id' => $expense->job_id ?? null,
                    'job_no' => $expense->job_no ?? '',
                    'cost_center_id' => null,
                    'is_tax_line' => 0,
                    'is_auto_generated' => 1,
                    'linked_id' => $expenseSub->id,
                    'linked_type' => ExpenseSub::class,
                    'user_id' => Auth::id(),
                    'company_id' => $expense->company_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            // Input VAT debit line for the combined tax portion (previously
            // never posted at all, which was the other half of the imbalance).
            if ($taxTotal > 0) {
                $financeSubs[] = [
                    'finance_id' => $finance->id,
                    'voucher_no' => $finance->voucher_no,
                    'voucher_type' => $finance->voucher_type,
                    'reference_no' => $finance->reference_no,
                    'supplier_id' => $expense->vendor_id,
                    'customer_id' => $expense->customer_id,
                    'account_id' => 7, // Input VAT
                    'reference_date' => formDate($expense->posted_at),
                    'description' => 'Input VAT',
                    'debit' => $taxTotal,
                    'credit' => 0,
                    'currency' => $expense->currency ?? 'SAR',
                    'base_debit' => $baseTaxTotal,
                    'base_credit' => 0,
                    'base_currency' => 'SAR',
                    'exchange_rate' => $exchangeRate,
                    'job_id' => $expense->job_id ?? null,
                    'job_no' => $expense->job_no ?? '',
                    'cost_center_id' => null,
                    'is_tax_line' => 1,
                    'is_auto_generated' => 1,
                    'linked_id' => $expense->id,
                    'linked_type' => Expense::class,
                    'user_id' => Auth::id(),
                    'company_id' => $expense->company_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            // Calculate and add currency exchange difference if any
            if ($expense->currency !== 'SAR' && $expense->currency_rate > 0) {
                // Get the original exchange rate (if this is an update, it might have changed)
                $originalRate = $expense->getOriginal('currency_rate') ?? $expense->currency_rate;
                $currentRate = $expense->currency_rate;

                // Skip if rates are the same
                if (abs($originalRate - $currentRate) > 0.0001) {
                    // Calculate the exchange difference
                    $amountInForeignCurrency = $expense->grand_total;
                    $originalAmountInBase = $amountInForeignCurrency * $originalRate;
                    $currentAmountInBase = $amountInForeignCurrency * $currentRate;
                    $exchangeDifference = $currentAmountInBase - $originalAmountInBase;

                    // Skip if difference is negligible
                    if (abs($exchangeDifference) > 0.01) {
                        // Add entry for currency exchange difference
                        // 4180 Exchange Gain / Loss (id 60 is the VAT Clearing Account and must never take this)
                        $financeSubs[] = [
                            'finance_id' => $finance->id,
                            'voucher_no' => $finance->voucher_no,
                            'voucher_type' => $finance->voucher_type,
                            'reference_no' => $finance->reference_no,
                            'supplier_id' => $expense->vendor_id,
                            'customer_id' => $expense->customer_id,
                            'account_id' => \App\Models\Finance\Account\Account::exchangeAccountId(),
                            'reference_date' => formDate($expense->posted_at),
                            'description' => 'Currency exchange difference for expense ' . $expense->row_no,
                            'debit' => $exchangeDifference > 0 ? $exchangeDifference : 0,
                            'credit' => $exchangeDifference < 0 ? abs($exchangeDifference) : 0,
                            'currency' => 'SAR', // Always in base currency
                            'base_debit' => $exchangeDifference > 0 ? $exchangeDifference : 0,
                            'base_credit' => $exchangeDifference < 0 ? abs($exchangeDifference) : 0,
                            'base_currency' => 'SAR',
                            'exchange_rate' => 1, // Base currency to base currency
                            'job_id' => $expense->job_id ?? null,
                            'job_no' => $expense->job_no ?? '',
                            'cost_center_id' => null,
                            'is_tax_line' => 0,
                            'is_auto_generated' => 1,
                            'linked_id' => $expense->id,
                            'linked_type' => Expense::class,
                            'user_id' => Auth::id(),
                            'company_id' => $expense->company_id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                }
            }

            // Insert all finance sub entries
            FinanceSub::insert($financeSubs);
        } catch (\Exception $e) {
            Log::error('Error creating finance entries for expense: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Delete finance entries for an expense.
     *
     * @param int $expenseId
     * @return void
     */
    private function deleteExpenseFinanceEntries($expenseId)
    {
        try {
            // Find all finance entries linked to this expense
            $financeEntries = Finance::where('linked_id', $expenseId)
                ->where('linked_type', Expense::class)
                ->get();

            // Delete each finance entry and its sub entries
            foreach ($financeEntries as $finance) {
                // Delete finance sub entries first
                FinanceSub::where('finance_id', $finance->id)->delete();

                // Then delete the finance entry
                $finance->delete();
            }
        } catch (\Exception $e) {
            Log::error('Error deleting finance entries for expense: ' . $e->getMessage());
            throw $e;
        }
    }

    /** Approve selected on the Draft tab (Concerns\BulkApproves). */
    protected function bulkApproveTarget(): array
    {
        return ['model' => Expense::class, 'draft' => [ExpenseEnum::PENDING->value], 'approved' => ExpenseEnum::APPROVED->value, 'number' => 'row_no'];
    }
}

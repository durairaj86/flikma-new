<?php

namespace App\Http\Controllers\Customer;

use App\Enums\CustomerStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Documents\Documents;
use App\Models\Finance\FinanceSub;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Yajra\DataTables\Facades\DataTables;

class CustomerController extends Controller
{
    private static $cache = 'confirmCustomers:';

    public function fetchAllRows(Request $request): \Illuminate\Http\JsonResponse
    {
        // Outstanding balance across this customer's approved, unsettled invoices,
        // plus how many of those are overdue — shown as the "Due" column. Uses a
        // raw subquery (not the CustomerInvoice model), so company scoping and the
        // soft-delete filter are applied explicitly here instead of relying on the
        // model's global scopes.
        $dueInvoiceQuery = function ($query) {
            $query->from('customer_invoices')
                ->whereColumn('customer_invoices.customer_id', 'customers.id')
                ->where('status', \App\Enums\CustomerInvoiceEnum::APPROVED->value)
                ->whereColumn('paid_amount', '<', 'grand_total')
                ->whereNull('deleted_at')
                ->where('company_id', companyId());
        };

        $rows = Customer::select(
            'id',
            'row_no',
            'name_en',
            'name_ar',
            'email',
            'contact_person',
            'currency',
            'business_type',
            'city_en',
            'city_ar',
            'country',
            'phone',
            'vat_number',
            'credit_limit',
            'credit_days',
            'salesperson_id',
            'created_at',
            'company_id'
        )->with('salesperson:id,name')
            ->selectSub(function ($query) use ($dueInvoiceQuery) {
                $dueInvoiceQuery($query);
                // unpaid approved invoices + what is still owed on the opening balance
                $query->selectRaw('COALESCE(SUM(grand_total - paid_amount), 0) + ' . \App\Services\Finance\OpeningSettlement::outstandingSql('customer', 'customers'));
            }, 'due_amount')
            ->selectSub(function ($query) use ($dueInvoiceQuery) {
                $dueInvoiceQuery($query);
                $query->where('due_at', '<', now())->selectRaw('COUNT(*)');
            }, 'overdue_count');
        $this->unusedColumns($rows);
        $rows->orderBy('name_en');

        if (strtolower((string) $request->tab) === 'overdue') {
            // Confirmed customers holding at least one approved, unpaid invoice past its due date.
            $rows->where('status', CustomerStatusEnum::CONFIRMED->value)
                ->whereExists(function ($query) use ($dueInvoiceQuery) {
                    $dueInvoiceQuery($query);
                    $query->where('due_at', '<', now())->selectRaw('1');
                });
        } else {
            $rows->where('status', CustomerStatusEnum::fromName($request->tab));
        }

        if ($request->filled('salesperson_id')) {
            $rows->where('salesperson_id', (int) $request->salesperson_id);
        }
        if ($request->filled('joined_from')) {
            $rows->whereDate('created_at', '>=', formDate($request->joined_from));
        }
        if ($request->filled('joined_to')) {
            $rows->whereDate('created_at', '<=', formDate($request->joined_to));
        }

        // Get counts per status in one query
        $statusCounts = Customer::select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        // Normalize counts for all statuses (so missing ones appear as 0)
        $allCounts = [];
        foreach (CustomerStatusEnum::cases() as $status) {
            $allCounts[$status->name] = $statusCounts[$status->value] ?? 0;
        }

        $allCounts['overdue'] = Customer::where('status', CustomerStatusEnum::CONFIRMED->value)
            ->whereExists(function ($query) use ($dueInvoiceQuery) {
                $dueInvoiceQuery($query);
                $query->where('due_at', '<', now())->selectRaw('1');
            })->count();

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            // due_amount / overdue_count are computed subselect aliases, not real columns,
            // so they can't appear in the search WHERE clause.
            // the Location / Currency column: a search matches the city, the country or the currency
            ->filterColumn('country', fn($q, $k) => $q->where(fn($w) => $w->where('country', 'like', "%{$k}%")->orWhere('city_en', 'like', "%{$k}%")->orWhere('currency', 'like', "%{$k}%")))
            // the Customer / Contact columns show several fields each, so a search matches any of them
            ->filterColumn('name_en', fn($q, $k) => $q->where(fn($w) => $w->where('name_en', 'like', "%{$k}%")->orWhere('name_ar', 'like', "%{$k}%")->orWhere('row_no', 'like', "%{$k}%")))
            ->filterColumn('contact_person', fn($q, $k) => $q->where(fn($w) => $w->where('contact_person', 'like', "%{$k}%")->orWhere('email', 'like', "%{$k}%")->orWhere('phone', 'like', "%{$k}%")))
            ->filterColumn('due_amount', fn() => null)
            ->filterColumn('overdue_count', fn() => null)
            ->filterColumn('credit_amount', fn() => null)
            ->filterColumn('advance_amount', fn() => null)
            ->filterColumn('advance_held', fn() => null)
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'data-name' => fn($model) => htmlspecialchars($model->name_en, ENT_QUOTES, 'UTF-8'),
                'class' => 'row-item',
                'id' => fn($model) => 'customer-' . strtolower($model->row_no ?? $model->id),
            ])
            ->editColumn('business_type', fn($model) => $model->business_type == 'registered' ? ('Registered <br>' . $model->vat_number) : 'Un-registered')
            ->editColumn('created_at', fn($model) => Carbon::parse($model->created_at)->format('d-m-Y'))
            ->rawColumns(['business_type'])
            ->addColumn('is_registered', fn($model) => $model->business_type == 'registered')
            ->with([
                'statusCounts' => $allCounts,  // ✅ send to DataTables response
                'summary' => $this->summary(),
            ])
            ->toJson();
    }

    /**
     * Credit / advance columns of a customer query: money the customer is owed back, shown as "Unused" in the list
     * and summed in the list summary tiles.
     */
    private function unusedColumns($query): void
    {
        $query
            // Money the customer is owed back: on an approved invoice that was settled for more than it was worth, the
            // part that came from credit notes is "customer credit", the rest (cash received beyond the invoice) is "advance".
            ->selectSub(function ($query) {
                $query->from('customer_invoices as ci')
                    ->whereColumn('ci.customer_id', 'customers.id')
                    ->where('ci.status', \App\Enums\CustomerInvoiceEnum::APPROVED->value)
                    ->whereNull('ci.deleted_at')->where('ci.company_id', companyId())
                    ->selectRaw('COALESCE(SUM(LEAST(GREATEST(ci.paid_amount - ci.grand_total, 0), COALESCE((SELECT SUM(cn.grand_total) FROM credit_notes cn WHERE cn.invoice_id = ci.id AND cn.status = 2 AND cn.deleted_at IS NULL), 0))), 0)');
            }, 'credit_amount')
            ->selectSub(function ($query) {
                $query->from('customer_invoices as ci')
                    ->whereColumn('ci.customer_id', 'customers.id')
                    ->where('ci.status', \App\Enums\CustomerInvoiceEnum::APPROVED->value)
                    ->whereNull('ci.deleted_at')->where('ci.company_id', companyId())
                    ->selectRaw('COALESCE(SUM(GREATEST(ci.paid_amount - ci.grand_total, 0) - LEAST(GREATEST(ci.paid_amount - ci.grand_total, 0), COALESCE((SELECT SUM(cn.grand_total) FROM credit_notes cn WHERE cn.invoice_id = ci.id AND cn.status = 2 AND cn.deleted_at IS NULL), 0))), 0)');
            }, 'advance_amount')
            // advance kept from collections that received more than the ticked invoices (less what was used or refunded)
            ->selectSub(function ($query) {
                $query->from('collections as c')->whereColumn('c.customer_id', 'customers.id')->whereNull('c.deleted_at')
                    ->where('c.company_id', companyId())->where('c.status', \App\Enums\CollectionEnum::APPROVED->value)
                    ->selectRaw('GREATEST(COALESCE(SUM(c.advance_amount - c.advance_used), 0), 0)');
            }, 'advance_held');
    }

    /**
     * Totals for the tiles above the list, in the company base currency: what is owed, what is overdue and
     * what customers hold unused. Counts only active customers.
     */
    private function summary(): array
    {
        $company = (int) companyId();
        $active = CustomerStatusEnum::CONFIRMED->value;
        $open = fn() => DB::table('customer_invoices as i')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->where('i.company_id', $company)->where('c.company_id', $company)
            ->where('c.status', $active)->whereNull('c.deleted_at')->whereNull('i.deleted_at')
            ->where('i.status', \App\Enums\CustomerInvoiceEnum::APPROVED->value)
            ->whereColumn('i.paid_amount', '<', 'i.grand_total');

        // same test as the list rows (paid < total); the unpaid part is turned into base currency by the bill's own rate
        $unpaidBase = '(i.grand_total - i.paid_amount) * i.base_grand_total / NULLIF(i.grand_total, 0)';
        $opening = (float) Customer::where('status', $active)
            ->selectRaw('COALESCE(SUM(' . \App\Services\Finance\OpeningSettlement::outstandingSql('customer', 'customers') . '), 0) as t')
            ->value('t');
        $receivable = (float) $open()->sum(DB::raw($unpaidBase));
        $overdue = $open()->where('i.due_at', '<', now());

        $unusedQuery = Customer::query()->select('customers.id')->where('status', $active);
        $this->unusedColumns($unusedQuery);
        $unused = (float) DB::query()->fromSub($unusedQuery, 't')
            ->selectRaw('COALESCE(SUM(credit_amount + advance_amount + advance_held), 0) as u')->value('u');

        return [
            'receivable' => round($receivable + $opening, 2),
            'overdue' => round((float) (clone $overdue)->sum(DB::raw($unpaidBase)), 2),
            'overdue_customers' => (int) (clone $overdue)->distinct()->count('i.customer_id'),
            'unused' => round($unused, 2),
            'currency' => DB::table('companies')->where('id', $company)->value('base_currency') ?: 'SAR',
        ];
    }

    public function modal(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        $customer = new Customer();
        return view('modules.customer.customer-form')->with('customer', $customer);
    }

    public function quickModal(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        $customer = new Customer();
        return view('modules.customer.quick-customer-form')->with('customer', $customer);
    }

    public function quickStore(Request $request): \Illuminate\Http\JsonResponse
    {
        // Validation rules for quick customer form
        $rules = [
            'quick_customer_name' => 'required|string|max:255',
            'quick_customer_email' => 'required|email|max:255',
            'quick_customer_phone' => 'required|string|max:20',
            'quick_customer_address' => 'nullable|string|max:500',
        ];

        // Validate request
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => __('Validation failed'),
                'errors' => $validator->errors()
            ], 422);
        }

        // Create new customer
        $customer = new Customer();
        $customer->unique_row_no = sprintf("%03d", (Customer::withTrashed()->max('unique_row_no') ?? 0) + 1);
        $customer->row_no = 'CS' . $customer->unique_row_no;

        // Set base columns
        $this->setBaseColumns($customer);

        // Set customer data from quick form
        $customer->name_en = $request->input('quick_customer_name');
        $customer->name_ar = $request->input('quick_customer_name'); // Using same name for Arabic for quick form
        $customer->email = $request->input('quick_customer_email');
        $customer->phone = $request->input('quick_customer_phone');
        $customer->address1_en = $request->input('quick_customer_address');
        $customer->currency = 'SAR'; // Default currency
        $customer->country = 'SA'; // Default country
        $customer->business_type = 'unregistered'; // Default business type
        $customer->status = 3; // confirmed customer

        $customer->save();

        return response()->json([
            'status' => 'success',
            'message' => __('Customer created successfully'),
            'id' => encodeId($customer->id),
            'name' => $customer->name_en,
            'code' => $customer->row_no,
        ]);
    }

    public function edit($id)
    {
        $customer = Customer::with('documents')->findOrFail($id);
        return view('modules.customer.customer-form', compact('customer'));
    }

    public function store(Request $request)
    {
        if ($request->input('salesperson_id')) {
            $request->merge(['salesperson_id' => decodeId($request->input('salesperson_id'))]);
        }
        // phone numbers are typed with spaces / dashes / brackets: keep only digits and a leading +
        foreach (['phone', 'alt_phone'] as $f) {
            if (is_string($request->input($f))) {
                $request->merge([$f => preg_replace('/[\s\-().]/', '', $request->input($f))]);
            }
        }

        $rules = [
            'name_en' => 'required|string|max:255',
            'name_ar' => 'required|string|max:255',
            'currency' => 'required|string|max:10',

            // Business type validation (Defaults to nullable)
            'business_type' => 'required|in:registered,unregistered',
            'cr_number' => 'nullable|string|max:50',
            'vat_number' => 'nullable|string|max:50',

            // Credit settings
            'credit_limit' => 'nullable|numeric|min:0',
            'credit_days' => 'nullable|numeric|min:0',

            // Address fields (Defaults to nullable)
            'address1_en' => 'nullable|string|max:255',
            'address1_ar' => 'nullable|string|max:255',
            'address2_en' => 'nullable|string|max:255',
            'address2_ar' => 'nullable|string|max:255',
            'city_en' => 'nullable|string|max:100',
            'city_ar' => 'nullable|string|max:100',
            'building_number' => 'nullable|max:10',
            'plot_no' => 'nullable|max:10',
            'postal_code' => 'nullable|string|max:20',
            'country' => 'required|string|max:25',
            'salesperson_id' => ['nullable', 'integer', function ($attribute, $value, $fail) {
                if (!\App\Models\Master\Salesperson\Salesperson::whereKey($value)->exists()) {
                    $fail(__('Choose a salesperson from the list.'));
                }
            }],
            'rank' => 'nullable|in:' . implode(',', array_keys(\App\Services\Crm\CrmSettings::RANKS)),

            // Contact
            'contact_person' => 'nullable|string|max:100',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|min:10|max:16|regex:/^\+?[0-9]{10,15}$/',
            'alt_phone' => 'nullable|min:10|max:16',

            // Logistics
            'preferred_shipping' => 'nullable|string|max:50',
            'preferred_carrier' => 'nullable|string|max:100',
            'default_port' => 'nullable|string|max:100',
            'payment_method' => 'nullable|string|max:50',
            'iban' => 'nullable|string|max:34',
            'payment_terms' => 'nullable|string|max:500',
        ];

        if ($request->business_type === 'registered') {
            // Business Registration mandatory fields
            $rules['cr_number'] = 'required|string|max:50';
            $rules['vat_number'] = 'required|string|max:50';

            // Address mandatory fields when business_type is 'registered'
            $rules['address1_en'] = 'required|string|max:255';
            $rules['city_en'] = 'required|string|max:100';
            $rules['building_number'] = 'required|max:10';
            $rules['plot_no'] = 'required|max:10';
            $rules['postal_code'] = 'required|string|max:20';
        }

        // Validate request
        // a file the server refuses (too big for PHP's upload_max_filesize / post_max_size) used to be skipped silently
        $rules['document_file.*'] = 'nullable|file|max:2048';
        $validated = $request->validate($rules, [
            'document_file.*.uploaded' => __('A document could not be uploaded. Each attachment must be 2 MB or less.'),
            'document_file.*.max' => __('Each attachment must be 2 MB or less.'),
            'phone.regex' => __('The phone number must be 10 to 15 digits, with an optional + at the start (for example +966501234567).'),
            'phone.min' => __('The phone number must be at least 10 digits.'),
            'phone.max' => __('The phone number must be at most 15 digits, plus an optional +.'),
            'alt_phone.min' => __('The alternate phone number must be at least 10 digits.'),
            'alt_phone.max' => __('The alternate phone number must be at most 15 digits, plus an optional +.'),
        ]);

        if (isset($request['data-id']) and filled($request['data-id'])) {
            $customer = Customer::findOrFail($request->input('data-id'));

            // Once a finance entry references this customer, its currency is
            // locked — changing it after the fact would leave already-posted
            // invoices/collections in a currency that no longer matches the
            // customer record, silently corrupting statements and reports.
            if (strtoupper((string) $customer->currency) !== strtoupper((string) $validated['currency'])
                && $customer->hasFinanceTransactions()) {
                return response()->json([
                    'status' => 'error',
                    'message' => __('This customer\'s currency cannot be changed because financial transactions already exist for them.'),
                ], 422);
            }
        } else {
            $customer = new Customer();
            $customer->unique_row_no = sprintf("%03d", (Customer::withTrashed()->max('unique_row_no') ?? 0) + 1);
            $customer->row_no = 'CS' . $customer->unique_row_no;
            $customer->status = CustomerStatusEnum::CONFIRMED->value; // new customers are active straight away

            $this->setBaseColumns($customer);
        }

        $customer->name_en = $validated['name_en'];
        $customer->name_ar = $validated['name_ar'];
        $customer->currency = $validated['currency'];
        // "Allow other currencies" is no longer on the customer form: the saved value is left as it is (a new customer keeps the column default, 0)
        $customer->business_type = $validated['business_type'];
        $customer->cr_number = $validated['cr_number'] ?? null;
        $customer->vat_number = $validated['vat_number'] ?? null;
        // with credit control on (Settings › Finance), a change of the credit limit / days by someone who may not approve credit
        // does not go onto the customer: it becomes a request on Finances › Credit Approval
        $newLimit = $validated['credit_limit'] ?? null;
        $newDays = $validated['credit_days'] ?? null;
        $creditRequest = null;
        $creditChanged = round((float) $customer->credit_limit, 2) !== round((float) $newLimit, 2) || (int) $customer->credit_days !== (int) $newDays;
        if ($creditChanged && \App\Services\Finance\FinanceSettings::get('credit_check') !== 'off' && !userCan('finances.credit-approvals', 'approve')) {
            $creditRequest = [$newLimit, $newDays];
            $newLimit = $customer->credit_limit;
            $newDays = $customer->credit_days;
        }
        $customer->credit_limit = $newLimit;
        $customer->credit_days = $newDays;
        $customer->address1_en = $validated['address1_en'] ?? null;
        $customer->address1_ar = $validated['address1_ar'] ?? null;
        $customer->city_en = $validated['city_en'] ?? null;
        $customer->city_ar = $validated['city_ar'] ?? null;
        $customer->building_number = $validated['building_number'] ?? null;
        $customer->plot_no = $validated['plot_no'] ?? null;
        $customer->postal_code = $validated['postal_code'] ?? null;
        $customer->country = $validated['country'];
        $customer->contact_person = $validated['contact_person'] ?? null;
        $customer->email = $validated['email'];
        $customer->phone = $validated['phone'];
        $customer->alt_phone = $validated['alt_phone'] ?? null;
        $customer->default_port = $validated['default_port'] ?? null;
        $customer->preferred_shipping = $validated['preferred_shipping'] ?? null;
        $customer->payment_terms = $validated['payment_terms'] ?? null;
        $customer->salesperson_id = $validated['salesperson_id'] ?? null;
        $customer->rank = $validated['rank'] ?? null;
        $customer->save();

        $this->saveDocuments($customer, $request);
        if ($creditRequest) {
            \App\Http\Controllers\Finance\Credit\CreditApprovalController::raise($customer, $creditRequest[0], $creditRequest[1], __('Changed on the customer form'));
        }

        return response()->json([
            'status' => 'success',
            'message' => __('Customer created successfully') . ($creditRequest ? ' ' . __('The credit limit / days change was sent for approval (Finances › Credit Approval).') : ''),
            'customer_id' => $customer->id,
        ]);
    }

    private function saveDocuments(Customer $customer, Request $request): void
    {
        $titles = (array) $request->input('document_title', []);
        $files = (array) $request->file('document_file', []);

        foreach ($files as $index => $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }

            $path = $file->storeAs(
                'documents/' . $customer->company_id . '/customer/' . $customer->id,
                pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) . '_' . uniqid() . '.' . $file->getClientOriginalExtension(),
                'public'
            );

            $customer->documents()->create([
                'title' => $titles[$index] ?? $file->getClientOriginalName(),
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'posted_date' => now(),
                'user_id' => Auth::id(),
                'company_id' => $customer->company_id,
            ]);
        }
    }

    public function deleteDocument($id)
    {
        $document = Documents::where('documentable_type', Customer::class)->findOrFail($id);

        Storage::disk('public')->delete($document->file_path);
        $document->delete();

        return response()->json([
            'status' => 'success',
            'message' => __('Document deleted successfully'),
        ]);
    }

    public function updateStatus($id, $status)
    {
        $customer = Customer::findOrFail($id);
        // only the changes the menu offers: block (asks why) and unblock / make active
        $blocked = CustomerStatusEnum::BLOCKED->value;
        abort_unless(in_array((int) $status, [CustomerStatusEnum::CONFIRMED->value, $blocked], true), 422, __('This status change is not allowed.'));
        $reason = trim((string) request()->input('reason'));
        if ((int) $status === $blocked && $reason === '') {
            return response()->json(['status' => 'error', 'message' => __('Please give the reason for blocking.'), 'errors' => ['reason' => [__('Please give the reason for blocking.')]]], 422);
        }
        $customer->status = (int) $status;
        $customer->status_reason = (int) $status === $blocked ? mb_substr($reason, 0, 500) : null;   // unblocking clears it
        $customer->status_changed_at = now();
        $customer->status_changed_by = auth()->id();
        $customer->save();

        Cache::forget(self::$cache . cacheName());
        return response()->json([
            'status' => 'success',
            'message' => __('Customer status updated successfully!'),
            'data' => [
                'id' => $customer->id,
                'status' => $customer->status, // numeric (0,1,2..)
                'label' => \App\Enums\CustomerStatusEnum::from($customer->status)->label(), // "Confirmed"
                'color' => \App\Enums\CustomerStatusEnum::from($customer->status)->color(),
            ],
        ]);
    }

    public function actions($id)
    {
        $customer = Customer::select('id', 'row_no', 'name_en', 'name_ar', 'status')->findOrFail($id);
        $contextMenu = collect([]);
        $edit = $delete = [];
        if ($customer->status !== CustomerStatusEnum::fromName('rejected')) {
            $edit = [
                'label' => __('Edit'),
                'code' => '01CSED',
                'id' => 'row_edit',
                'class' => 'row_edit',
                'data-id' => $customer->id,
                'type' => 'item',
                'icon' => 'edit'
            ];
            $delete = [
                'label' => __('Delete'),
                'code' => '01CSDL',
                'id' => 'row_delete',
                'class' => 'row_delete',
                'data-id' => $customer->id,
                'type' => 'item',
                'icon' => 'delete'
            ];
        }
        $contextMenu->push([
            'label' => __('Send Email'),
            'code' => '01CSEM',
            'id' => 'row_email',
            'data-id' => $customer->id,
            'type' => 'item',
            'icon' => 'email',
        ]);
        if ($customer->status === CustomerStatusEnum::fromName('confirmed') || $customer->status === CustomerStatusEnum::fromName('blocked')) {
            $contextMenu->push([
                'label' => __('Statement'),
                'code' => '01INLI',
                'id' => 'row_statement',
                'data-id' => $customer->id,
                'type' => 'item',
                'icon' => 'statement',
                'separator' => 'before',
            ]);
            $contextMenu->push([
                'label' => __('Invoices'),
                'code' => '01INLI',
                'id' => 'row_search',
                'data-id' => $customer->id,
                'type' => 'item',
                'icon' => 'search',
            ]);
        }

        if ($customer->status === CustomerStatusEnum::fromName('confirmed')) {
            $contextMenu->push([
                'label' => __('Block Customer'),
                'code' => '01CSBK',
                'id' => 'row_blocked',
                'class' => 'row_blocked',
                'data-id' => $customer->id,
                'data-value' => CustomerStatusEnum::fromName('blocked'),
                'type' => 'item',
                'icon' => 'blocked',
                'separator' => 'before',
            ]);
        } elseif ($customer->status === CustomerStatusEnum::fromName('blocked')) {
            $contextMenu->push([
                'label' => __('Unblock Customer'),
                'code' => '01CSCN',
                'id' => 'row_confirm',
                'class' => 'row_confirm',
                'data-id' => $customer->id,
                'data-value' => CustomerStatusEnum::fromName('confirmed'),
                'type' => 'item',
                'icon' => 'confirmed',
                'separator' => 'before',
            ]);
        }

        $contextMenu->push([
            'label' => __('View'),
            'code' => '01CSVW',
            'id' => 'row_view',
            'class' => 'row_view',
            'data-id' => $customer->id,
            'type' => 'item',
            'icon' => 'view',
            'separator' => 'before',
        ]);
        $contextMenu->push([
            'label' => __('Actions'),
            'type' => 'submenu',
            'icon' => 'action',
            'items' => array_merge([$edit], [$delete])
        ]);

        // Direct menu items
        /*$contextMenu->push([
            'label' => __('Create Job'),
            'code' => '01CSJB',
            'id' => 'row_job',
            'class' => 'row_job',
            'data-id' => $customer->id,
            'type' => 'item'
        ]);

        $contextMenu->push([
            'label' => __('Create Quotation'),
            'code' => '01CSQT',
            'id' => 'row_quotation',
            'class' => 'row_quotation',
            'data-id' => $customer->id,
            'type' => 'item'
        ]);*/

        // Grouped "Actions" submenu
        /*$contextMenu->push([
            'label' => __('Actions'),
            'type' => 'submenu',
            'items' => [
                [
                    'label' => __('View'),
                    'code' => '01CSVW',
                    'id' => 'row_view',
                    'class' => 'row_view',
                    'data-id' => $customer->id,
                ],
                [
                    'label' => __('Edit'),
                    'code' => '01CSED',
                    'id' => 'row_edit',
                    'class' => 'row_edit',
                    'data-id' => $customer->id,
                ],
                [
                    'label' => __('Delete'),
                    'code' => '01CSDL',
                    'id' => 'row_delete',
                    'class' => 'row_delete',
                    'data-id' => $customer->id,
                ]
            ]
        ]);*/

        return response()->json($contextMenu->values());
    }

    public function overview($id)
    {
        $customer = Customer::with('salesperson:id,name')->findOrFail($id);
        // the same Due figure as the customer list (approved unpaid invoices + opening balance still owed)
        $due = $this->dueDetail($id)->getData(true);
        return view('modules.customer.view-overview', compact('customer', 'due'));
    }

    /** The approved invoices of this customer that are still unpaid (what the "Due" figure on the list adds up), for the side drawer. */
    public function dueDetail($id)
    {
        $customer = Customer::select('id', 'name_en', 'row_no', 'currency')->findOrFail($id);
        $rows = DB::table('customer_invoices')
            ->where('customer_id', $customer->id)->where('status', \App\Enums\CustomerInvoiceEnum::APPROVED->value)
            ->whereColumn('paid_amount', '<', 'grand_total')->whereNull('deleted_at')->where('company_id', companyId())
            ->orderBy('due_at')->get(['id', 'row_no', 'job_no', 'invoice_date', 'due_at', 'currency', 'grand_total', 'paid_amount']);
        $today = now()->startOfDay();
        $invoices = $rows->map(function ($r) use ($today) {
            $due = $r->due_at ? \Illuminate\Support\Carbon::parse($r->due_at)->startOfDay() : null;
            return [
                'id' => $r->id, 'row_no' => $r->row_no, 'job_no' => $r->job_no,
                'invoice_date' => $r->invoice_date ? \Illuminate\Support\Carbon::parse($r->invoice_date)->format('d-m-Y') : null,
                'due_at' => $due ? $due->format('d-m-Y') : null,
                'currency' => $r->currency, 'total' => round((float) $r->grand_total, 2), 'paid' => round((float) $r->paid_amount, 2),
                'balance' => round((float) $r->grand_total - (float) $r->paid_amount, 2),
                'overdue_days' => $due && $due->lt($today) ? $due->diffInDays($today) : 0,
            ];
        })->values();
        // the opening balance still owed is part of the Due figure too (it has no due date, so it is never "overdue")
        $ob = \App\Services\Finance\OpeningSettlement::outstanding('customer', (int) $customer->id);
        if ($ob > 0.004) {
            $invoices->push(['id' => null, 'row_no' => __('Opening Balance'), 'job_no' => null, 'invoice_date' => null, 'due_at' => null,
                'currency' => app(\App\Services\Finance\OpeningBalanceService::class)->baseCurrency(),
                'total' => round(\App\Services\Finance\OpeningSettlement::total('customer', (int) $customer->id), 2),
                'paid' => round(\App\Services\Finance\OpeningSettlement::amount('customer', (int) $customer->id), 2), 'balance' => $ob, 'overdue_days' => 0]);
        }
        return response()->json([
            'customer' => $customer->name_en, 'code' => $customer->row_no,
            'total_due' => round($invoices->sum('balance'), 2), 'overdue' => $invoices->where('overdue_days', '>', 0)->count(),
            // invoices can be in different currencies: the due is given per currency, never added across them
            'totals' => $invoices->groupBy('currency')->map(fn ($g, $cur) => ['currency' => $cur, 'balance' => round($g->sum('balance'), 2)])->sortByDesc('balance')->values(),
            'invoices' => $invoices,
        ]);
    }

    /**
     * What the customer is owed back ("unused amount" = advance + customer credit): approved invoices settled for more than
     * they were worth. The part that came from approved credit notes is customer credit, the rest is advance (cash beyond the invoice).
     */
    public function unusedDetail($id)
    {
        $customer = Customer::select('id', 'name_en', 'row_no')->findOrFail($id);
        $invoices = \App\Models\Finance\CustomerInvoice\CustomerInvoice::where('customer_id', $customer->id)
            ->where('status', \App\Enums\CustomerInvoiceEnum::APPROVED->value)->whereColumn('paid_amount', '>', 'grand_total')
            ->orderBy('id')->get(['id', 'row_no', 'invoice_date', 'currency', 'grand_total', 'paid_amount']);
        $notes = DB::table('credit_notes')->whereIn('invoice_id', $invoices->pluck('id'))->where('status', 2)->whereNull('deleted_at')
            ->get(['id', 'row_no', 'invoice_id', 'grand_total', 'reason'])->groupBy('invoice_id');
        $rows = $invoices->map(function ($i) use ($notes) {
            $excess = round((float) $i->paid_amount - (float) $i->grand_total, 2);
            $cn = $notes->get($i->id, collect());
            $credit = round(min($excess, (float) $cn->sum('grand_total')), 2);
            return [
                'id' => $i->id, 'row_no' => $i->row_no, 'invoice_date' => $i->invoice_date, 'currency' => $i->currency,
                'total' => round((float) $i->grand_total, 2), 'settled' => round((float) $i->paid_amount, 2),
                'unused' => $excess, 'credit' => $credit, 'advance' => round($excess - $credit, 2),
                'credit_notes' => $cn->map(fn ($n) => ['id' => $n->id, 'row_no' => $n->row_no, 'amount' => round((float) $n->grand_total, 2), 'reason' => $n->reason ? \Illuminate\Support\Str::headline($n->reason) : null])->values(),
            ];
        })->values();
        // what has already been used from it (applied on collections)
        $used = DB::table('customer_credit_applications as ca')
            ->join('collections as c', 'c.id', '=', 'ca.collection_id')
            ->leftJoin('customer_invoices as f', 'f.id', '=', 'ca.from_invoice_id')->leftJoin('customer_invoices as t', 't.id', '=', 'ca.to_invoice_id')
            ->where('ca.customer_id', $customer->id)->where('ca.status', 1)->orderByDesc('ca.id')
            ->get(['ca.amount', 'c.id as collection_id', 'c.row_no as collection_no', 'f.row_no as from_no', 't.row_no as to_no'])
            ->map(fn ($u) => ['collection_id' => $u->collection_id, 'collection_no' => $u->collection_no, 'from' => $u->from_no, 'to' => $u->to_no, 'amount' => round((float) $u->amount, 2)]);
        // advances received on collections (excess over the invoices), and what has been used from them or refunded
        $advDocs = DB::table('collections')->where('customer_id', $customer->id)->where('company_id', companyId())->whereNull('deleted_at')
            ->where('status', \App\Enums\CollectionEnum::APPROVED->value)->where(fn ($q) => $q->where('advance_amount', '>', 0)->orWhere('advance_used', '>', 0))
            ->orderBy('id')->get(['id', 'row_no', 'collection_date', 'currency', 'advance_amount', 'advance_used', 'doc_type']);
        foreach ($advDocs->where('advance_amount', '>', 0) as $d) {
            $rows->push(['id' => null, 'row_no' => $d->row_no, 'invoice_date' => $d->collection_date, 'currency' => $d->currency, 'total' => 0.0,
                'settled' => round((float) $d->advance_amount, 2), 'unused' => round((float) $d->advance_amount, 2), 'credit' => 0.0, 'advance' => round((float) $d->advance_amount, 2), 'credit_notes' => collect()]);
        }
        $used = $used->values()->concat($advDocs->where('advance_used', '>', 0)->map(fn ($d) => [
            'collection_id' => $d->id, 'collection_no' => $d->row_no, 'from' => __('Advance'), 'to' => $d->doc_type === 'refund' ? __('Refund') : __('Invoices'), 'amount' => round((float) $d->advance_used, 2),
        ]));
        return response()->json([
            'customer' => $customer->name_en, 'code' => $customer->row_no,
            'total' => round($rows->sum('unused') - $advDocs->sum('advance_used'), 2), 'credit' => round($rows->sum('credit'), 2), 'advance' => round($rows->sum('advance') - $advDocs->sum('advance_used'), 2),
            'invoices' => $rows, 'used' => $used->values(), 'used_total' => round($used->sum('amount'), 2),
        ]);
    }

    public function getAddress($id)
    {
        $customer = Customer::select('address1_en', 'address2_en', 'city_en', 'country')
            ->find(decodeId($id));

        if (!$customer) {
            return response()->json(['address' => '']);
        }

        $address = implode(', ', array_filter([
            $customer->address1_en,
            $customer->address2_en,
            $customer->city_en,
            $customer->country,
        ]));

        return response()->json(['address' => $address]);
    }

    /*public function invoices($id) {
        $invoices = Invoice::where('customer_id', $id)->paginate(5);
        return view('customers.ajax.invoices', compact('invoices'));
    }

    public function transactions($id) {
        $transactions = Transaction::where('customer_id', $id)->paginate(5);
        return view('customers.ajax.transactions', compact('transactions'));
    }*/

    /** Delete is allowed only when nothing else points at this record (see DeletionGuard). */
    public function delete($id)
    {
        $model = Customer::findOrFail($id);
        $guard = app(\App\Services\DeletionGuard::class);
        $why = $guard->blockers('customer', (int) $id);
        if ($why) {
            return $guard->refusal(__('customer'), $why);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($model, $id) {
            \Illuminate\Support\Facades\DB::table('prospects')->where('customer_id', $id)->update(['customer_id' => null]);
            $model->delete();
        });

        return response()->json(['status' => 'success', 'message' => __('Customer deleted successfully')]);
    }
}

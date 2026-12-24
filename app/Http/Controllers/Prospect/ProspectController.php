<?php

namespace App\Http\Controllers\Prospect;

use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Enquiry\Enquiry;
use App\Models\Prospect\Prospect;
use App\Models\Quotation\Quotation;
use App\Services\Crm\LostDeal;
use App\Services\DocumentNumber;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Yajra\DataTables\Facades\DataTables;

class ProspectController extends Controller
{
    /**
     * Open follow-ups (CRM activities with a follow-up date, not done) of a prospect and of the enquiries and quotations
     * made for it: the same ones the pipeline board shows. Raw SQL as a correlated subquery of the prospects list.
     */
    private function followUpScope(): string
    {
        $company = (int) companyId();

        return "crm_activities.company_id = $company AND crm_activities.deleted_at IS NULL AND crm_activities.follow_up_at IS NOT NULL "
            . "AND crm_activities.follow_up_done_at IS NULL AND ("
            . "(crm_activities.subject_type = 'prospect' AND crm_activities.subject_id = prospects.id) "
            . "OR (crm_activities.subject_type = 'enquiry' AND crm_activities.subject_id IN (SELECT e.id FROM enquiries e WHERE e.prospect_id = prospects.id AND e.deleted_at IS NULL)) "
            . "OR (crm_activities.subject_type = 'quotation' AND crm_activities.subject_id IN (SELECT q.id FROM quotations q WHERE q.prospect_id = prospects.id AND q.deleted_at IS NULL)))";
    }

    public function fetchAllRows(Request $request): \Illuminate\Http\JsonResponse
    {
        $company = (int) companyId();
        $scope = $this->followUpScope();

        $rows = Prospect::select(
            'id',
            'row_no',
            'name',
            'company_name',
            'contact_person',
            'email',
            'phone',
            'city',
            'country',
            'source',
            'status',
            'customer_id',
            'route',
            'service_id',
            'approx_volume',
            'incoterm',
            'lost_reason_id',
            'salesperson_id',
            'created_at',
            'company_id'
        )->with('salesperson:id,name')
            ->selectSub(fn ($q) => $q->from('enquiries')->whereColumn('enquiries.prospect_id', 'prospects.id')->whereNull('enquiries.deleted_at')->where('enquiries.company_id', $company)->selectRaw('COUNT(*)'), 'enquiries_count')
            ->selectSub(fn ($q) => $q->from('quotations')->whereColumn('quotations.prospect_id', 'prospects.id')->whereNull('quotations.deleted_at')->where('quotations.company_id', $company)->selectRaw('COUNT(*)'), 'quotations_count')
            ->selectSub(fn ($q) => $q->from('crm_activities')->whereRaw($scope)->selectRaw('MIN(crm_activities.follow_up_at)'), 'next_follow_up')
            ->selectSub(fn ($q) => $q->from('crm_activities')->whereRaw($scope)->orderBy('crm_activities.follow_up_at')->limit(1)->select('crm_activities.follow_up_note'), 'follow_up_note')
            ->orderByDesc('id');

        // the salesperson / created-date filters of the list
        $applyFilters = function ($q) use ($request) {
            if ($request->filled('salesperson_id')) {
                $q->where('salesperson_id', (int) $request->salesperson_id);
            }
            if ($request->filled('joined_from')) {
                $q->whereDate('created_at', '>=', formDate($request->joined_from));
            }
            if ($request->filled('joined_to')) {
                $q->whereDate('created_at', '<=', formDate($request->joined_to));
            }
        };
        $applyFilters($rows);

        // counts per status for the tabs
        $counts = Prospect::query()->tap($applyFilters)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $allCounts = ['all' => (int) $counts->sum()];
        foreach (['new', 'contacted', 'qualified', 'lost'] as $st) {
            $allCounts[$st] = (int) ($counts[$st] ?? 0);
        }

        $tab = strtolower((string) $request->tab);
        if (in_array($tab, ['new', 'contacted', 'qualified', 'lost'], true)) {
            $rows->where('status', $tab);
        }

        // tiles above the list
        $now = \App\Models\Crm\CrmActivity::localNowNaive();
        $followUps = Prospect::query()->selectSub(fn ($q) => $q->from('crm_activities')->whereRaw($scope)->selectRaw('MIN(crm_activities.follow_up_at)'), 'next_at')
            ->get()->pluck('next_at')->filter();
        $weekAgo = now()->subDays(7)->startOfDay();
        $summary = [
            'total' => Prospect::count(),
            'new_week' => Prospect::where('created_at', '>=', $weekAgo)->count(),
            'new_week_mail' => Prospect::where('created_at', '>=', $weekAgo)->where('source', 'Auto mail detect')->count(),
            'follow_ups' => $followUps->filter(fn ($d) => Carbon::parse($d)->lt($now->copy()->endOfDay()))->count(),
            'overdue' => $followUps->filter(fn ($d) => Carbon::parse($d)->lt($now->copy()->startOfDay()))->count(),
            'quoted' => Prospect::whereExists(fn ($q) => $q->from('quotations')->whereColumn('quotations.prospect_id', 'prospects.id')->whereNull('quotations.deleted_at'))->count(),
        ];

        $services = services();

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            // computed subselect aliases are not real columns, so they can't be in the search WHERE clause
            ->filterColumn('enquiries_count', fn () => null)
            ->filterColumn('quotations_count', fn () => null)
            ->filterColumn('next_follow_up', fn () => null)
            ->filterColumn('follow_up_note', fn () => null)
            // the Prospect / Contact columns show several fields each, so a search matches any of them
            ->filterColumn('name', fn ($q, $k) => $q->where(fn ($w) => $w->where('name', 'like', "%{$k}%")->orWhere('company_name', 'like', "%{$k}%")->orWhere('row_no', 'like', "%{$k}%")))
            ->filterColumn('email', fn ($q, $k) => $q->where(fn ($w) => $w->where('email', 'like', "%{$k}%")->orWhere('phone', 'like', "%{$k}%")->orWhere('contact_person', 'like', "%{$k}%")))
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'data-name' => fn($model) => htmlspecialchars($model->name, ENT_QUOTES, 'UTF-8'),
                'class' => 'row-item',
                'id' => fn($model) => 'prospect-' . strtolower($model->row_no ?? $model->id),
            ])
            ->addColumn('service_name', fn ($m) => $m->service_id ? __($services[$m->service_id] ?? '') : '')
            ->addColumn('age_days', fn ($m) => (int) Carbon::parse($m->created_at)->startOfDay()->diffInDays(now()->startOfDay()))
            ->addColumn('follow_up_state', function ($m) use ($now) {
                if (!$m->next_follow_up) {
                    return null;
                }
                $d = Carbon::parse($m->next_follow_up);

                return $d->lt($now->copy()->startOfDay()) ? 'overdue' : ($d->isToday() ? 'today' : 'later');
            })
            ->editColumn('next_follow_up', fn ($m) => $m->next_follow_up ? Carbon::parse($m->next_follow_up)->format('d-m-Y H:i') : null)
            ->editColumn('created_at', fn($model) => Carbon::parse($model->created_at)->format('d-m-Y'))
            ->with([
                'statusCounts' => $allCounts,  // ✅ send to DataTables response
                'summary' => $summary,
            ])
            ->toJson();
    }

    public function modal()
    {
        $prospect = new Prospect();
        return view('modules.prospect.prospect-form', compact('prospect'));
    }

    public function edit($id)
    {
        $prospect = Prospect::findOrFail($id);
        return view('modules.prospect.prospect-form', compact('prospect'));
    }

    public function quickModal(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        return view('modules.prospect.quick-prospect-form');
    }

    public function quickStore(Request $request): \Illuminate\Http\JsonResponse
    {
        if ($request->input('salesperson_id')) {
            $request->merge(['salesperson_id' => decodeId($request->input('salesperson_id'))]);
        }
        // Validation rules for quick prospect form
        $rules = [
            'quick_prospect_name' => 'required|string|max:255',
            'quick_prospect_email' => 'required|email|max:255',
            'quick_prospect_phone' => 'required|string|max:20',
            'quick_prospect_address' => 'nullable|string|max:500',
            // the salesperson owns the lead: without one it shows on nobody's pipeline (only under "All Salesmen")
            'salesperson_id' => ['required', 'integer', function ($attribute, $value, $fail) {
                if (!\App\Models\Master\Salesperson\Salesperson::whereKey($value)->exists()) {
                    $fail(__('Choose a salesperson from the list.'));
                }
            }],
            'contact_person' => 'nullable|string|max:100',
            'rank' => 'nullable|in:' . implode(',', array_keys(\App\Services\Crm\CrmSettings::RANKS)),
            'city' => 'nullable|string|max:255',
            'route' => 'nullable|string|max:150',
            'service_id' => 'nullable|in:' . implode(',', array_keys(services())),
            'approx_volume' => 'nullable|string|max:100',
            'incoterm' => 'nullable|string|max:10',
            'approx_cost' => 'nullable|numeric|min:0|max:9999999999',
            'approx_selling' => 'nullable|numeric|min:0|max:9999999999',
        ];

        // Validate request
        $validator = Validator::make($request->all(), $rules, [], ['salesperson_id' => __('Salesperson'), 'rank' => __('Rank'), 'service_id' => __('Service Type'),
            'approx_cost' => __('Approx Cost'), 'approx_selling' => __('Approx Selling'), 'approx_volume' => __('Approx Volume'), 'route' => __('Sector / Route')]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => __('Validation failed'),
                'errors' => $validator->errors()
            ], 422);
        }

        if (isset($request['data-id']) and filled($request['data-id'])) {
            $prospect = Prospect::findOrFail($request->input('data-id'));
        } else {
            // Create new customer
            $prospect = new Prospect();
            // read from the PS numbers themselves, deleted prospects included, so a number never comes back
            $prospect->unique_row_no = sprintf("%03d", DocumentNumber::next(Prospect::class, 'PS'));
            $prospect->row_no = 'PS' . $prospect->unique_row_no;

            $this->setBaseColumns($prospect);
        }

        // Set prospect data from quick form
        $prospect->name = $request->input('quick_prospect_name');
        $prospect->email = $request->input('quick_prospect_email');
        $prospect->phone = $request->input('quick_prospect_phone');
        $prospect->address = $request->input('quick_prospect_address');
        $prospect->salesperson_id = $request->input('salesperson_id');
        // lead details come from the full prospect form only (the quick form from an enquiry / quotation has none)
        if ($request->boolean('lead_details')) {
            $num = fn($v) => ($v === null || $v === '') ? null : (float) str_replace(',', '', $v);
            $prospect->contact_person = $request->input('contact_person') ?: null;
            $prospect->rank = $request->input('rank') ?: null;
            $prospect->city = $request->input('city') ?: null;
            $prospect->route = $request->input('route') ?: null;
            $prospect->service_id = $request->input('service_id') ?: null;
            $prospect->approx_volume = $request->input('approx_volume') ?: null;
            $prospect->incoterm = $request->input('incoterm') ?: null;
            $prospect->approx_cost = $num($request->input('approx_cost'));
            $prospect->approx_selling = $num($request->input('approx_selling'));
        }

        $prospect->save();

        return response()->json([
            'status' => 'success',
            'message' => $prospect->wasRecentlyCreated ? __('Prospect created successfully') : __('Prospect saved successfully'),
            'id' => encodeId($prospect->id),
            'name' => $prospect->name,
            'code' => $prospect->row_no,
        ]);
    }

    public function actions($id)
    {
        $prospect = Prospect::select('id')->findOrFail($id);
        $contextMenu = collect([]);
        $edit = $delete = [];
        $contextMenu->push([
            'label' => __('Log Activity'),
            'code' => '01CSVW',
            'id' => 'row_log_activity',
            'data-id' => $prospect->id,
            'type' => 'item',
            'icon' => 'comments',
        ], [
            'label' => __('Edit'),
            'code' => '01CSED',
            'id' => 'row_edit',
            'class' => 'row_edit',
            'data-id' => $prospect->id,
            'type' => 'item',
            'icon' => 'edit'
        ], [
            'label' => __('Delete'),
            'code' => '01CSED',
            'id' => 'row_delete',
            'class' => 'row_delete',
            'data-id' => $prospect->id,
            'type' => 'item',
            'icon' => 'delete'
        ]);
        return response()->json($contextMenu->values());
    }

    /** Move a prospect along the pipeline: new → contacted → qualified, or lost (with a reason). "converted" is set only by the quotation. */
    public function updateStatus(Request $request, $id, $status): \Illuminate\Http\JsonResponse
    {
        $prospect = Prospect::findOrFail($id);
        if ($prospect->customer_id) {
            return response()->json(['status' => 'error', 'message' => __('This prospect is already a customer.')], 422);
        }
        if ($status === 'lost') {
            LostDeal::apply($prospect, $request);
        } else {
            LostDeal::clear($prospect);
        }
        $prospect->status = $status;
        $prospect->save();

        return response()->json([
            'status' => 'success',
            'message' => __('Prospect status updated successfully!'),
        ]);
    }

    public function delete($id)
    {
        $prospect = Prospect::findOrFail($id);
        $guard = app(\App\Services\DeletionGuard::class);
        $why = $guard->blockers('prospect', (int) $id);
        if ($why) {
            return $guard->refusal(__('prospect'), $why);
        }

        $prospect->delete();

        return response()->json([
            'status' => 'success',
            'message' => __('Prospect deleted successfully.'),
        ]);

    }
}

<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sales\Agent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

/** Sales › Agents: the agents / partners an enquiry's rate request is emailed to. */
class AgentController extends Controller
{
    public function fetchAllRows(Request $request)
    {
        $companyId = companyId();
        $rates = fn () => DB::table('enquiry_carrier_rates as r')->whereColumn('r.agent_id', 'agents.id')->whereNull('r.deleted_at');
        $rows = Agent::select('agents.id', 'name', 'contact_person', 'email', 'phone', 'country', 'city', 'is_active', 'needs_review', 'source', 'agents.company_id')
            // what happened with each agent: the enquiries we emailed them (rate requests actually sent), the rates they sent back
            // (on how many of those enquiries), and how many of their rates were confirmed / chosen for a quotation
            ->addSelect([
                'enquiries_sent' => DB::table('email_queues as q')->selectRaw('COUNT(DISTINCT q.related_id)')
                    ->where('q.company_id', $companyId)->where('q.type', 'enquiry-rate-request')->where('q.related_type', 'enquiry')
                    ->whereNotNull('q.sent_at')->whereColumn(DB::raw('LOWER(q.`to`)'), 'agents.live_email'),
                'rates_received' => $rates()->selectRaw('COUNT(*)'),
                'enquiries_answered' => $rates()->selectRaw('COUNT(DISTINCT r.enquiry_id)'),
                'rates_confirmed' => $rates()->selectRaw('COUNT(*)')->where('r.status', \App\Models\Enquiry\EnquiryCarrierRate::CONFIRMED),
                'rates_chosen' => $rates()->selectRaw('COUNT(*)')->where('r.is_selected', 1),
            ])
            ->when($request->input('tab') === 'review', fn ($q) => $q->where('needs_review', true));

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'class' => 'row-item',
            ])
            ->filterColumn('name', fn($q, $k) => $q->where(fn($w) => $w->where('name', 'like', "%{$k}%")
                ->orWhere('email', 'like', "%{$k}%")->orWhere('contact_person', 'like', "%{$k}%")
                ->orWhere('country', 'like', "%{$k}%")->orWhere('city', 'like', "%{$k}%")))
            ->addColumn('status_label', fn($row) => $row->needs_review ? __('To review') : ($row->is_active ? __('Active') : __('Inactive')))
            ->with('reviewCount', Agent::where('needs_review', true)->count())
            ->toJson();
    }

    public function modal()
    {
        $agent = new Agent();
        $agent->is_active = true;

        return view('modules.agent.agent-form', compact('agent'));
    }

    public function edit($id)
    {
        $agent = Agent::findOrFail($id);

        return view('modules.agent.agent-form', compact('agent'));
    }

    public function store(Request $request)
    {
        $id = $request->input('data-id') ?: null;
        if ($id) {
            Agent::findOrFail($id);   // another company's id is a 404, never an update
        }

        $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191',
                Rule::unique('agents', 'email')->where('company_id', companyId())->whereNull('deleted_at')->ignore($id)],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'country' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
            'trust_rating' => ['nullable', 'integer', 'between:1,5'],
            'service_rating' => ['nullable', 'integer', 'between:1,5'],
        ], [], ['name' => __('Agent name'), 'email' => __('Email'), 'contact_person' => __('Contact person'), 'phone' => __('Phone'),
            'country' => __('Country'), 'city' => __('City'), 'notes' => __('Notes'), 'trust_rating' => __('Trust'), 'service_rating' => __('Service')]);

        if ($id) {
            $agent = Agent::findOrFail($id);
        } else {
            $agent = new Agent();
            $this->setBaseColumns($agent);
        }
        $agent->name = trim($request->input('name'));
        $agent->email = strtolower(trim($request->input('email')));
        $agent->contact_person = trim((string) $request->input('contact_person')) ?: null;
        $agent->phone = trim((string) $request->input('phone')) ?: null;
        $agent->country = trim((string) $request->input('country')) ?: null;
        $agent->city = trim((string) $request->input('city')) ?: null;
        $agent->notes = trim((string) $request->input('notes')) ?: null;
        $agent->trust_rating = $request->filled('trust_rating') ? (int) $request->input('trust_rating') : null;
        $agent->service_rating = $request->filled('service_rating') ? (int) $request->input('service_rating') : null;
        $agent->is_active = $request->boolean('is_active');
        // an agent created from an email is confirmed by the person who checks and saves it
        if ($agent->needs_review) {
            $agent->needs_review = false;
            $agent->reviewed_by = auth()->id();
            $agent->reviewed_at = now();
        }
        try {
            $agent->save();
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // the same email saved a moment ago (another user, or an agent created from an email)
            throw \Illuminate\Validation\ValidationException::withMessages(['email' => __('This email is already used by another agent.')]);
        }

        return response()->json([
            'status' => 'success',
            'message' => __('Agent saved successfully'),
            'module_id' => $agent->id,
        ]);
    }

    public function actions($id)
    {
        $agent = Agent::select('id', 'is_active', 'needs_review')->findOrFail($id);

        $contextMenu = collect($agent->needs_review ? [[
            'label' => __('Confirm agent'),
            'code' => '01CSED',
            'id' => 'row_review',
            'class' => 'row_review',
            'data-id' => $agent->id,
            'type' => 'item',
            'icon' => 'confirmed',
        ]] : [])->concat([[
            'label' => __('Edit'),
            'code' => '01CSED',
            'id' => 'row_edit',
            'class' => 'row_edit',
            'data-id' => $agent->id,
            'type' => 'item',
            'icon' => 'edit',
        ], $agent->is_active ? [
            'label' => __('In-Active'),
            'code' => '01CSED',
            'id' => 'row_inactive',
            'class' => 'row_inactive',
            'data-id' => $agent->id,
            'data-value' => '0',
            'type' => 'item',
            'icon' => 'blocked',
        ] : [
            'label' => __('Active'),
            'code' => '01CSED',
            'id' => 'row_active',
            'class' => 'row_active',
            'data-id' => $agent->id,
            'data-value' => '1',
            'type' => 'item',
            'icon' => 'confirmed',
        ], [
            'label' => __('Delete'),
            'code' => '01CSDL',
            'id' => 'row_delete',
            'class' => 'row_delete',
            'data-id' => $agent->id,
            'type' => 'item',
            'icon' => 'delete',
        ]]);

        return response()->json($contextMenu->values());
    }

    public function updateStatus($id, $status)
    {
        $agent = Agent::findOrFail($id);
        $agent->is_active = (bool) $status;
        $agent->save();

        return response()->json([
            'status' => 'success',
            'message' => __('Agent status updated successfully!'),
        ]);
    }

    /** "Confirm agent": an agent created from an email is checked by a person; from now on it is offered in the enquiry email's To list. */
    public function review($id)
    {
        $agent = Agent::findOrFail($id);
        $agent->needs_review = false;
        $agent->reviewed_by = auth()->id();
        $agent->reviewed_at = now();
        $agent->save();

        return response()->json([
            'status' => 'success',
            'message' => __('Agent confirmed'),
        ]);
    }

    public function destroy($id)
    {
        Agent::findOrFail($id)->delete();

        return response()->json([
            'status' => 'success',
            'message' => __('Agent deleted successfully'),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sales\Agent;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

/** Sales › Agents: the agents / partners an enquiry's rate request is emailed to. */
class AgentController extends Controller
{
    public function fetchAllRows()
    {
        $rows = Agent::select('id', 'name', 'contact_person', 'email', 'phone', 'country', 'city', 'is_active', 'company_id');

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'class' => 'row-item',
            ])
            ->filterColumn('name', fn($q, $k) => $q->where(fn($w) => $w->where('name', 'like', "%{$k}%")
                ->orWhere('email', 'like', "%{$k}%")->orWhere('contact_person', 'like', "%{$k}%")
                ->orWhere('country', 'like', "%{$k}%")->orWhere('city', 'like', "%{$k}%")))
            ->editColumn('is_active', fn($row) => $row->is_active ? __('Active') : __('Inactive'))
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
        $agent->save();

        return response()->json([
            'status' => 'success',
            'message' => __('Agent saved successfully'),
            'module_id' => $agent->id,
        ]);
    }

    public function actions($id)
    {
        $agent = Agent::select('id', 'is_active')->findOrFail($id);

        $contextMenu = collect([[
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

    public function destroy($id)
    {
        Agent::findOrFail($id)->delete();

        return response()->json([
            'status' => 'success',
            'message' => __('Agent deleted successfully'),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Master\TransportDirectory;

use App\Http\Controllers\Controller;
use App\Models\Master\TransportDirectory\Airport;
use App\Models\Master\TransportDirectory\Port;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class AirportController extends Controller
{
    public function fetchAllRows()
    {
        $rows = Airport::select('id', 'code', 'name', 'country_name','company_id');
        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => function ($model) {
                    return $model->id;
                    //return encryptId($model->id);
                },
                'class' => 'row-item',
            ])
            ->toJson();
    }
    public function modal(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        $airport = new Airport();
        return view('modules.master.transport-directory.airport.airport-form')->with('airport', $airport);
    }

    public function edit($id)
    {
        $airport = Airport::findOrFail($id);
        return view('modules.master.transport-directory.airport.airport-form')->with('airport', $airport);
    }

    public function store(Request $request)
    {
        // Common validation rules
        $rules = [
            'port_name' => 'required|string|max:128',
            'port_code' => [
                'required',
                'string',
                'max:5',
                // unique within this company and the shared list, not across other companies
                Rule::unique('airports', 'code')->where(fn ($q) => $q->where(fn ($w) => $w->where('company_id', companyId())->orWhereNull('company_id')))->ignore($request['data-id']),
            ],
            'country' => 'required|string|max:32',
        ];

        // Validate request
        $validated = $request->validate($rules);


        // Save customer
        if (isset($request['data-id']) and filled($request['data-id'])) {
            $airport = Airport::findOrFail($request->input('data-id'));
        } else {
            $airport = new Airport();
            $airport->company_id = companyId();
        }
        if ($shared = $this->refuseShared($airport)) {
            return $shared;
        }

        $airport->name = $request->input('port_name');
        $airport->code = $request->input('port_code');
        $airport->country_name = $request->input('country');
        $airport->save();

        return response()->json([
            'status' => 'success',
            'message' => __('Port saved successfully'),
            'module_id' => $airport->id,
        ]);
    }

    public function actions($id)
    {
        $airport = Airport::select('id', 'company_id')->findOrFail($id);

        // the shared list (company_id NULL) is used by every company: only the company's own entries can be edited
        $contextMenu = collect([[
            'label' => __('Edit'),
            'code' => '01CSED',
            'id' => 'row_edit',
            'class' => 'row_edit',
            'data-id' => $airport->id,
            'type' => 'item',
            'icon' => 'edit',
            'disabled' => $airport->company_id === null,
        ]]);

        return response()->json($contextMenu->values());
    }
}

<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Master\PackageCode;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class PackageCodeController extends Controller
{
    public function fetchAllRows()
    {
        $rows = PackageCode::select('id', 'name', 'description', 'status','company_id');
        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => function ($model) {
                    return $model->id;
                    //return encryptId($model->id);170719911113
                },
                'class' => 'row-item',
                'id' => function ($model) {
                    return 'package-code-' . strtolower((string) $model->row_no);
                }
            ])
            ->toJson();
    }

    public function modal(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        $packageCode = new PackageCode();
        return view('modules.master.package-code.package-code-form')->with('packageCode', $packageCode);
    }

    public function edit($id)
    {
        $packageCode = PackageCode::findOrFail($id);
        return view('modules.master.package-code.package-code-form')->with('packageCode', $packageCode);
    }

    public function store(Request $request)
    {
        // Common validation rules
        $rules = [
            'package_name' => [
                'required',
                'string',
                'max:255',
                // Unique rule, ignore current record if editing
                Rule::unique('package_codes', 'name')->where(fn ($q) => $q->where(fn ($w) => $w->where('company_id', companyId())->orWhereNull('company_id')))->ignore($request->input('data-id')),
            ],
            'description' => 'nullable|string|max:255',
        ];

// Validate request
        $validated = $request->validate($rules);

// Save customer
        if (filled($request->input('data-id'))) {
            $packageCode = PackageCode::findOrFail($request->input('data-id'));
        } else {
            $packageCode = new PackageCode();
            $this->setBaseColumns($packageCode);
        }
        if ($shared = $this->refuseShared($packageCode)) {
            return $shared;
        }

        $packageCode->name = $request->input('package_name');
        $packageCode->description = $request->input('description');
        $packageCode->save();

        return response()->json([
            'status' => 'success',
            'message' => __('Package code saved successfully'),
            'module_id' => $packageCode->id,
        ]);
    }

    public function actions($id)
    {
        $packageCode = PackageCode::select('id', 'company_id')->findOrFail($id);

        // the shared list (company_id NULL) is used by every company: only the company's own entries can be edited (there is no delete)
        $contextMenu = collect([[
            'label' => __('Edit'),
            'code' => '01CSED',
            'id' => 'row_edit',
            'class' => 'row_edit',
            'data-id' => $packageCode->id,
            'type' => 'item',
            'icon' => 'edit',
            'disabled' => $packageCode->company_id === null,
        ]]);

        return response()->json($contextMenu->values());
    }
}

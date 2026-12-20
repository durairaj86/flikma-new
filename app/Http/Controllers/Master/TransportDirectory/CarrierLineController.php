<?php

namespace App\Http\Controllers\Master\TransportDirectory;

use App\Http\Controllers\Controller;
use App\Models\Master\CarrierLine;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

/**
 * Shipping lines (mode Sea) and airlines (mode Air) of the Transport Directory. One controller for both:
 * the route passes the mode. Seeded lines are global (company_id NULL) and read-only; a company edits only its own lines.
 */
class CarrierLineController extends Controller
{
    private const PAGES = [
        'Sea' => ['url' => 'masters/transport/directories/shipping-line'],
        'Air' => ['url' => 'masters/transport/directories/airline'],
    ];

    public function index()
    {
        $mode = $this->mode();
        return view('modules.master.transport-directory.carrier-line.list', [
            'mode' => $mode,
            'baseUrl' => self::PAGES[$mode]['url'],
        ]);
    }

    public function fetchAllRows()
    {
        $mode = $this->mode();
        $rows = CarrierLine::select('id', 'code', 'name', 'is_active', 'company_id')->where('mode', $mode);

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'class' => 'row-item',
            ])
            ->editColumn('is_active', fn($row) => $row->is_active ? __('Active') : __('Inactive'))
            ->addColumn('owner', fn($row) => $row->company_id ? __('Company') : __('Standard'))
            ->toJson();
    }

    public function modal()
    {
        $mode = $this->mode();
        $carrier = new CarrierLine(['mode' => $mode, 'is_active' => 1]);

        return view('modules.master.transport-directory.carrier-line.carrier-line-form', compact('carrier', 'mode'));
    }

    public function edit($id)
    {
        $mode = $this->mode();
        $carrier = $this->ownLine($mode, $id);

        return view('modules.master.transport-directory.carrier-line.carrier-line-form', compact('carrier', 'mode'));
    }

    public function store(Request $request)
    {
        $mode = $this->mode();
        $id = $request->input('data-id') ?: null;

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:10'],
            'is_active' => ['required', 'boolean'],
        ], [], ['name' => __('Name'), 'code' => __('Code')]);

        $code = strtoupper(trim((string) $request->input('code'))) ?: null;
        // unique among the lines this company sees (its own + the standard ones) of the same mode
        if ($code && CarrierLine::where('mode', $mode)->where('code', $code)->when($id, fn($q) => $q->whereKeyNot($id))->exists()) {
            throw ValidationException::withMessages(['code' => __('This code is already used.')]);
        }

        if ($id) {
            $carrier = $this->ownLine($mode, $id);
        } else {
            $carrier = new CarrierLine();
            $carrier->mode = $mode;
            $carrier->company_id = companyId();
        }

        $carrier->name = trim($request->input('name'));
        $carrier->code = $code;
        $carrier->is_active = (int) $request->boolean('is_active');
        $carrier->save();

        return response()->json([
            'status' => 'success',
            'message' => $mode === 'Sea' ? __('Shipping line saved successfully') : __('Airline saved successfully'),
            'module_id' => $carrier->id,
        ]);
    }

    public function actions($id)
    {
        $mode = $this->mode();
        $carrier = CarrierLine::select('id', 'company_id')->where('mode', $mode)->findOrFail($id);

        $contextMenu = collect([]);
        // standard (global) lines are shared by every company: they cannot be changed from here
        if ($carrier->company_id) {
            $contextMenu->push([
                'label' => __('Edit'),
                'code' => '01CSED',
                'id' => 'row_edit',
                'class' => 'row_edit',
                'data-id' => $carrier->id,
                'type' => 'item',
                'icon' => 'edit'
            ]);
        }

        return response()->json($contextMenu->values());
    }

    /** Sea or Air, set by the route (shipping-line… / airline… URLs). */
    private function mode(): string
    {
        $mode = request()->route('mode');
        abort_unless(isset(self::PAGES[$mode]), 404);

        return $mode;
    }

    /** A line of the current company; standard lines and other companies' lines are a 404. */
    private function ownLine(string $mode, $id): CarrierLine
    {
        return CarrierLine::where('mode', $mode)->where('company_id', companyId())->findOrFail($id);
    }
}

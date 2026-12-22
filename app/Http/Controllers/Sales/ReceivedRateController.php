<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Enquiry\EnquiryCarrierRate;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

/**
 * Sales › Agent Rates: every carrier / agent rate the company received, on every enquiry, kept for future reference: when it came,
 * from whom, the route and price, whether it was confirmed (by whom, when) and whether it was the one chosen. Read only; the rates
 * themselves are added, confirmed and chosen on the enquiry's Carrier rates tab.
 */
class ReceivedRateController extends Controller
{
    public const TABS = ['all', 'confirmed', 'pending', 'selected', 'expired', 'deleted'];

    public function fetchAllRows(Request $request)
    {
        $tab = in_array($request->input('tab'), self::TABS, true) ? $request->input('tab') : 'all';
        $base = strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');

        $rows = EnquiryCarrierRate::query()
            ->with(['enquiry' => fn ($q) => $q->withoutGlobalScope(\Illuminate\Database\Eloquent\SoftDeletingScope::class)
                ->select('id', 'company_id', 'row_no', 'reference_no', 'customer_id', 'prospect_id')
                ->with(['customer:id,name_en', 'prospect:id,name'])])
            ->with('agent:id,name,country')
            ->select('enquiry_carrier_rates.*');
        match ($tab) {
            'confirmed' => $rows->where('status', EnquiryCarrierRate::CONFIRMED),
            'pending' => $rows->where('status', EnquiryCarrierRate::PENDING),
            'selected' => $rows->where('is_selected', true),
            'expired' => $rows->whereNotNull('valid_until')->whereDate('valid_until', '<', today()),
            'deleted' => $rows->onlyTrashed(),
            default => null,
        };
        if ($request->filled('from')) {
            $rows->whereDate('enquiry_carrier_rates.created_at', '>=', \Carbon\Carbon::createFromFormat('d-m-Y', $request->input('from'))->toDateString());
        }
        if ($request->filled('to')) {
            $rows->whereDate('enquiry_carrier_rates.created_at', '<=', \Carbon\Carbon::createFromFormat('d-m-Y', $request->input('to'))->toDateString());
        }
        $users = \App\Models\User::whereIn('id', (clone $rows)->pluck('confirmed_by')->filter()->unique())->pluck('name', 'id');
        $fmt = fn ($v) => number_format((float) $v, decimals());

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr(['data-id' => fn ($r) => $r->id, 'data-enquiry' => fn ($r) => $r->enquiry_id, 'class' => 'row-item'])
            ->filterColumn('carrier', fn ($q, $k) => $q->where(fn ($w) => $w->where('carrier', 'like', "%{$k}%")->orWhere('contact', 'like', "%{$k}%")
                ->orWhere('origin', 'like', "%{$k}%")->orWhere('destination', 'like', "%{$k}%")->orWhere('equipment', 'like', "%{$k}%")
                ->orWhereHas('enquiry', fn ($e) => $e->where('row_no', 'like', "%{$k}%")->orWhere('reference_no', 'like', "%{$k}%"))
                ->orWhereHas('agent', fn ($a) => $a->where('name', 'like', "%{$k}%"))))
            ->editColumn('created_at', fn ($r) => $r->created_at?->format('d-m-Y H:i'))
            ->addColumn('enquiry_no', fn ($r) => $r->enquiry?->row_no)
            ->addColumn('enquiry_ref', fn ($r) => $r->enquiry?->reference_no)
            ->addColumn('party', fn ($r) => $r->enquiry?->customer?->name_en ?? $r->enquiry?->prospect?->name)
            ->addColumn('agent_name', fn ($r) => $r->agent ? trim($r->agent->name . ($r->agent->country ? ' · ' . $r->agent->country : '')) : null)
            ->addColumn('route', fn ($r) => trim(\Illuminate\Support\Str::before($r->origin ?: '—', ' - ') . ' → ' . \Illuminate\Support\Str::before($r->destination ?: '—', ' - ')))
            ->addColumn('mode_label', fn ($r) => $r->mode ? strtoupper(__(ucfirst($r->mode))) : null)
            ->addColumn('quoted', fn ($r) => collect($r->receivedByCurrency($base))->map(fn ($a, $c) => $c . ' ' . $fmt($a))->implode(' + '))
            ->addColumn('cost_base', fn ($r) => $r->needsExchangeRate($base) ? null : $base . ' ' . $fmt($r->cost_total))
            ->editColumn('valid_until', fn ($r) => $r->valid_until?->format('d-m-Y'))
            ->addColumn('expired', fn ($r) => $r->isExpired())
            ->addColumn('state', fn ($r) => $r->trashed() ? 'deleted' : ($r->isPending() ? 'pending' : 'confirmed'))
            ->addColumn('confirmed_info', fn ($r) => $r->confirmed_at ? trim(($users[$r->confirmed_by] ?? '') . ' · ' . $r->confirmed_at->format('d-m-Y H:i'), ' ·') : null)
            ->addColumn('source_label', fn ($r) => $r->source === 'Email' ? __('Email') : ($r->source ?: __('Entered by staff')))
            ->toJson();
    }
}

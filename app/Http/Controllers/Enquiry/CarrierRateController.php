<?php

namespace App\Http\Controllers\Enquiry;

use App\Http\Controllers\Controller;
use App\Models\Enquiry\Enquiry;
use App\Models\Enquiry\EnquiryCarrierRate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Carrier rates on an enquiry: internal buying costs compared before the quotation; the selected one feeds the quotation. */
class CarrierRateController extends Controller
{
    public function index($enquiryId)
    {
        $enquiry = Enquiry::findOrFail($enquiryId);
        // rates read from an agent's email wait on top until a person confirms them; only confirmed rates are compared
        $rates = EnquiryCarrierRate::where('enquiry_id', $enquiry->id)->get();
        $cur = strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');
        // a foreign line saved without a real exchange rate is shown at today's rate (nothing is saved), as Best rate does
        foreach ($rates as $r) {
            if ($r->needsExchangeRate($cur) && ($today = $r->withTodaysRates($cur))) {
                [$conv, $freight, $other] = $today;
                $r->setRawAttributes(array_merge($r->getAttributes(), ['lines' => json_encode($conv), 'freight_total' => $freight, 'other_total' => $other, 'cost_total' => round($freight + $other, 2)]));
                $r->fx_today = true;
            }
        }
        $rates = $rates->sortBy(fn ($r) => [$r->isPending() ? 0 : 1, $r->is_selected ? 0 : 1, (float) $r->cost_total])->values();
        // a rate in doubt (per-kg price saved as the total, no freight among offers with freight), or one still in another currency
        // with no rate, is never "Lowest"
        $cargo = \App\Services\Mail\AutoMailDetector::cargoOf((int) $enquiry->id);
        $freight = $rates->contains(fn ($r) => $r->hasFreightLine());
        $doubt = $rates->mapWithKeys(fn ($r) => [$r->id => $r->doubtReason($cargo['mode'], $cargo['chargeable_kg'], $freight)]);
        $confirmed = $rates->reject->isPending();
        $valid = $confirmed->reject->isExpired()->reject(fn ($r) => $doubt[$r->id] || $r->needsExchangeRate($cur));
        $summary = [
            'count' => $confirmed->count(),
            'pending' => $rates->count() - $confirmed->count(),
            'lowest' => $valid->sortBy('cost_total')->first(),
            'fastest' => $valid->whereNotNull('transit_days')->sortBy('transit_days')->first(),
            'selected' => $confirmed->firstWhere('is_selected', true),
            'currency' => optional(authUserCompany())->base_currency ?: 'SAR',
            'selling' => (float) ($enquiry->approx_selling ?? 0),
            // Best rate is offered as soon as there is more than one rate, whatever its state (confirmed, read from email, expired)
            'comparable' => $rates->count(),
        ];
        // the quotation made from this enquiry (a confirmed one keeps its own price), if any
        $locked = \App\Models\Quotation\Quotation::where('enquiry_id', $enquiry->id)
            ->whereIn('status', [\App\Enums\QuotationEnum::ACCEPTED->value, \App\Enums\QuotationEnum::CONVERTED->value])->exists();

        // who changed what on these rates (the change log), newest first
        $labels = ['carrier' => __('Carrier'), 'cost_total' => __('Cost'), 'is_selected' => __('Selected'), 'status' => __('Status'), 'valid_until' => __('Valid until'),
            'transit_days' => __('Transit'), 'mode' => __('Mode'), 'origin' => __('Origin'), 'destination' => __('Destination'), 'note' => __('Note')];
        $history = \App\Models\Log\LogHistory::where('loggable_type', EnquiryCarrierRate::class)
            ->whereIn('loggable_id', EnquiryCarrierRate::withTrashed()->where('enquiry_id', $enquiry->id)->pluck('id'))
            ->orderByDesc('id')->limit(30)->get()->map(function ($log) use ($labels) {
                $changes = collect($log->changes['new'] ?? [])->only(array_keys($labels))->map(function ($new, $key) use ($log, $labels) {
                    $old = $log->changes['old'][$key] ?? null;
                    $fmt = fn ($v) => $key === 'is_selected' ? ($v ? __('Yes') : __('No')) : ((string) $v === '' ? '—' : ($key === 'cost_total' ? number_format((float) $v, 2) : (string) $v));

                    return $labels[$key] . ': ' . $fmt($old) . ' → ' . $fmt($new);
                })->values()->implode('; ');

                return ['at' => $log->created_at, 'by' => $log->user_id['name'] ?? '', 'action' => $log->action, 'carrier' => $log->loggable_name, 'changes' => $changes];
            });

        return view('modules.enquiry.carrier-rates', compact('enquiry', 'rates', 'summary', 'locked', 'history', 'doubt', 'cargo'));
    }

    public function show($enquiryId, $id = null)
    {
        $enquiry = Enquiry::findOrFail($enquiryId);
        $rate = $id ? EnquiryCarrierRate::where('enquiry_id', $enquiry->id)->findOrFail($id) : new EnquiryCarrierRate([
            'mode' => $enquiry->shipment_mode, 'origin' => $enquiry->pol, 'destination' => $enquiry->pod,
        ]);

        return view('modules.enquiry.carrier-rate-form', compact('enquiry', 'rate'));
    }

    public function store(Request $request, $enquiryId, $id = null)
    {
        $enquiry = Enquiry::findOrFail($enquiryId);
        $data = $request->validate([
            'carrier' => 'required|string|max:100',
            'agent_id' => 'nullable|integer',
            'contact' => 'nullable|string|max:100',
            'mode' => 'nullable|in:sea,air,land',
            'origin' => 'nullable|string|max:150',
            'destination' => 'nullable|string|max:150',
            'equipment' => 'nullable|string|max:100',
            'transit_days' => 'nullable|integer|min:0|max:999',
            'frequency' => 'nullable|string|max:50',
            'valid_until' => 'nullable|date_format:d-m-Y',
            'source' => 'nullable|string|max:50',
            'note' => 'nullable|string|max:40000',
            'lines' => 'required|array|min:1',
            'lines.*.description' => 'nullable|string|max:100',
            'lines.*.currency' => 'nullable|string|max:3',
            'lines.*.ex_rate' => 'nullable|numeric|min:0',
            'lines.*.rate' => 'nullable|numeric|min:0',
            'lines.*.qty' => 'nullable|numeric|min:0',
        ], ['lines.required' => __('Add at least one charge line.')]);

        $base = strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');
        // a line in another currency needs its real exchange rate: 1 (or none) would count that currency as the company currency
        foreach ($data['lines'] as $i => $l) {
            $filled = trim((string) ($l['description'] ?? '')) !== '' || (float) ($l['rate'] ?? 0) != 0.0;
            $cur = strtoupper($l['currency'] ?? $base);
            if ($filled && $cur !== $base && ((float) ($l['ex_rate'] ?? 0) <= 0 || (float) $l['ex_rate'] == 1.0)) {
                $msg = __('Enter the exchange rate for :cur (line :n).', ['cur' => $cur, 'n' => $i + 1]);

                return response()->json(['message' => $msg, 'errors' => ['lines' => [$msg]]], 422);
            }
        }
        [$lines, $freight, $other] = EnquiryCarrierRate::totalLines($data['lines'], $base);
        if (!$lines) {
            return response()->json(['message' => __('Add at least one charge line.'), 'errors' => ['lines' => [__('Add at least one charge line.')]]], 422);
        }

        $rate = $id ? EnquiryCarrierRate::where('enquiry_id', $enquiry->id)->findOrFail($id) : new EnquiryCarrierRate(['enquiry_id' => $enquiry->id, 'created_by' => auth()->id()]);
        if (!$rate->exists) {
            $rate->company_id = companyId();
        }
        $rate->fill([
            'carrier' => $data['carrier'], 'agent_id' => !empty($data['agent_id']) ? \App\Models\Sales\Agent::findOrFail($data['agent_id'])->id : null, 'contact' => $data['contact'] ?? null, 'mode' => $data['mode'] ?? null,
            'origin' => $data['origin'] ?? null, 'destination' => $data['destination'] ?? null, 'equipment' => $data['equipment'] ?? null,
            'transit_days' => $data['transit_days'] ?? null, 'frequency' => $data['frequency'] ?? null,
            'valid_until' => !empty($data['valid_until']) ? \Carbon\Carbon::createFromFormat('d-m-Y', $data['valid_until'])->toDateString() : null,
            'source' => $data['source'] ?? null, 'note' => $data['note'] ?? null,
            'lines' => $lines, 'freight_total' => $freight, 'other_total' => $other, 'cost_total' => round($freight + $other, 2),
        ]);
        $rate->save();

        return response()->json(['status' => 'success', 'message' => __('Carrier rate saved.')]);
    }

    /** Best rate: the confirmed, unexpired rates side by side with a 0-100 score each, the best marked. Shown in the linked sub drawer. */
    public function compare($enquiryId)
    {
        $enquiry = Enquiry::findOrFail($enquiryId);
        $cur = strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');
        // every rate, confirmed or still waiting for confirmation, expired ones too (shown, not selectable). A line in another currency
        // that has no real exchange rate yet (often a rate read from email) is converted at today's rate for the comparison only:
        // nothing is saved, and the card says so. Only a rate whose currency has no rate at all is left out (and named).
        $all = EnquiryCarrierRate::where('enquiry_id', $enquiry->id)->get();
        foreach ($all as $r) {
            if (!$r->needsExchangeRate($cur) || !($today = $r->withTodaysRates($cur))) {
                continue;   // already converted, or a currency with no rate today (stays left out)
            }
            [$conv, $freight, $other] = $today;
            $r->setRawAttributes(array_merge($r->getAttributes(), ['lines' => json_encode($conv), 'freight_total' => $freight, 'other_total' => $other, 'cost_total' => round($freight + $other, 2)]));
            $r->fx_today = true;   // shown on the card; never saved (this collection is only read)
        }
        $skipped = $all->filter(fn ($r) => $r->needsExchangeRate($cur))->values();
        $rates = $all->reject(fn ($r) => $r->needsExchangeRate($cur))->values();
        $locked = \App\Models\Quotation\Quotation::where('enquiry_id', $enquiry->id)
            ->whereIn('status', [\App\Enums\QuotationEnum::ACCEPTED->value, \App\Enums\QuotationEnum::CONVERTED->value])->exists();

        $rows = $rates->count() >= 2 ? \App\Services\Sales\CarrierRateScorer::rank($rates, $enquiry->id) : [];

        // every charge side by side: one row per charge (same name = same row), one column per rate in the cards' order
        $charges = [];
        foreach ($rows as $row) {
            foreach ($row['rate']->lines ?? [] as $l) {
                $label = trim((string) ($l['description'] ?? '')) ?: __('Other charge');
                $k = mb_strtolower(preg_replace('/\s+/', ' ', $label));
                $charges[$k]['label'] ??= $label;
                $cell = &$charges[$k]['cells'][$row['rate']->id];
                $amount = (float) ($l['rate'] ?? 0) * (float) ($l['qty'] ?? 1);
                $lc = strtoupper($l['currency'] ?? $cur);
                $cell['quoted'][$lc] = ($cell['quoted'][$lc] ?? 0) + $amount;
                $cell['local'] = ($cell['local'] ?? 0) + (float) ($l['local'] ?? 0);
                unset($cell);
            }
        }
        // freight first, then the rest by name
        uasort($charges, fn ($a, $b) => [!preg_match('/freight/i', $a['label']), $a['label']] <=> [!preg_match('/freight/i', $b['label']), $b['label']]);

        return view('modules.enquiry.carrier-rate-compare', [
            'enquiry' => $enquiry,
            'charges' => $charges,
            'rows' => $rows,
            'why' => $rows ? \App\Services\Sales\CarrierRateScorer::explain($rows, $cur) : null,
            'skipped' => $skipped,
            'weights' => \App\Services\Sales\CarrierRateScorer::WEIGHTS,
            'cur' => strtoupper(optional(authUserCompany())->base_currency ?: 'SAR'),
            'locked' => $locked,
        ]);
    }

    /** The email a rate was read from (its saved note): subject / sender lines on top, the text below. Shown in the linked sub drawer. */
    public function email($id)
    {
        $rate = EnquiryCarrierRate::findOrFail($id);
        $text = trim(str_replace("\r", '', (string) $rate->note));
        $cut = preg_match('/\n\s*\n/', $text, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : null;
        $head = array_filter(explode("\n", $cut === null ? $text : substr($text, 0, $cut)), fn ($l) => trim($l) !== '');
        $body = $cut === null ? '' : trim(substr($text, $cut));

        // the agent's answer, and the earlier emails it quotes underneath (Outlook "From: ... Sent:", "Original Message", "On ... wrote:")
        $quoted = '';
        if (preg_match('/^\s*(?:-{2,}\s*Original Message|_{8,}|From:\s.+\n\s*(?:Sent|Date):|On\s.{4,120}wrote:|من:\s)/miu', $body, $q, PREG_OFFSET_CAPTURE)) {
            $quoted = trim(substr($body, $q[0][1]));
            $body = trim(substr($body, 0, $q[0][1]));
        }

        // the rate request(s) Flikma sent to this agent for this enquiry: by the agent's address and the sender of the reply
        $senders = collect($head)->map(fn ($l) => preg_match('/<([^>]+@[^>]+)>/', $l, $mm) ? strtolower(trim($mm[1])) : null)->filter();
        if ($rate->agent_id && ($agentEmail = \App\Models\Sales\Agent::withTrashed()->whereKey($rate->agent_id)->value('email'))) {
            $senders->push(strtolower($agentEmail));
        }
        $senders = $senders->unique()->values();
        $rowNo = (string) \App\Models\Enquiry\Enquiry::whereKey($rate->enquiry_id)->value('row_no');
        $sent = $senders->isEmpty() ? collect() : \App\Models\EmailQueue::where('company_id', companyId())->where('type', 'enquiry-rate-request')
            ->where(fn ($q) => $q->where(fn ($r) => $r->where('related_type', 'enquiry')->where('related_id', $rate->enquiry_id))
                ->orWhere(fn ($r) => $r->whereNull('related_id')->where('subject', 'like', '%' . $rowNo . '%')))
            ->whereIn(\Illuminate\Support\Facades\DB::raw('lower(`to`)'), $senders->all())
            ->orderByDesc('id')->get(['id', 'to', 'cc', 'from_address', 'subject', 'data_json', 'status', 'attempts', 'sent_at', 'created_at', 'created_by']);
        $users = \App\Models\User::whereIn('id', $sent->pluck('created_by')->filter()->unique())->pluck('name', 'id');

        // the important parts of the answer: amounts, dates, days, surcharges and questions, highlighted and listed on top
        $highlight = \App\Services\Sales\RateEmailHighlighter::analyse($body);

        return view('modules.enquiry.carrier-rate-email', compact('rate', 'head', 'body', 'quoted', 'sent', 'users', 'highlight'));
    }

    /** Mark this rate as the one the quotation uses (only one per enquiry); expired rates cannot be selected. */
    public function select($id)
    {
        $rate = EnquiryCarrierRate::findOrFail($id);
        if ($rate->isPending()) {
            return response()->json(['status' => 'error', 'message' => __('Confirm this rate first: it was read from an email.')], 422);
        }
        if ($rate->isExpired()) {
            return response()->json(['status' => 'error', 'message' => __('This rate has expired. Update its validity first.')], 422);
        }
        // the quotation takes this cost: a foreign line still without its exchange rate gets today's rate saved first
        $base = strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');
        if ($rate->needsExchangeRate($base)) {
            if (!($today = $rate->withTodaysRates($base))) {
                return response()->json(['status' => 'error', 'message' => __('Enter the exchange rate of this rate first: no rate was found for its currency today.')], 422);
            }
            [$lines, $freight, $other] = $today;
            $rate->update(['lines' => $lines, 'freight_total' => $freight, 'other_total' => $other, 'cost_total' => round($freight + $other, 2)]);
        }
        DB::transaction(function () use ($rate) {
            // one by one, so each change is written to the change log
            EnquiryCarrierRate::where('enquiry_id', $rate->enquiry_id)->where('is_selected', true)->get()->each->update(['is_selected' => false]);
            $rate->update(['is_selected' => true]);
        });

        return response()->json(['status' => 'success', 'message' => __('Carrier selected.')]);
    }

    /**
     * Once per login: the agent rates read from emails that nobody has confirmed yet, grouped by enquiry, for the "you received ..."
     * window. The first call of a session answers and remembers it, so the window never comes back until the next login.
     */
    public function loginSummary()
    {
        if (session()->has('agent_rates_summary_shown')) {
            return response()->json(['count' => 0]);
        }
        session(['agent_rates_summary_shown' => true]);

        $rates = EnquiryCarrierRate::where('status', EnquiryCarrierRate::PENDING)->get(['id', 'enquiry_id', 'carrier', 'cost_total']);
        $enquiries = Enquiry::whereIn('id', $rates->pluck('enquiry_id')->unique())
            ->with(['customer:id,name_en', 'prospect:id,name'])->get(['id', 'row_no', 'customer_id', 'prospect_id'])->keyBy('id');
        $rates = $rates->filter(fn ($r) => $enquiries->has($r->enquiry_id));   // rates of a deleted enquiry are not counted
        if ($rates->isEmpty()) {
            return response()->json(['count' => 0]);
        }

        $cur = optional(authUserCompany())->base_currency ?: 'SAR';
        $lines = $rates->groupBy('enquiry_id')->map(function ($group, $enquiryId) use ($enquiries, $cur) {
            $e = $enquiries[$enquiryId];

            return [
                'id' => $e->id,
                'no' => $e->row_no,
                'customer' => $e->customer?->name_en ?: $e->prospect?->name,
                'text' => trans_choice(':n rate|:n rates', $group->count(), ['n' => $group->count()]) . ': ' . $group->pluck('carrier')->unique()->take(3)->implode(', '),
                'lowest' => __('Lowest') . ' ' . number_format((float) $group->min('cost_total'), decimals()) . ' ' . $cur,
            ];
        })->values();

        return response()->json([
            'count' => $rates->count(),
            'title' => __('New agent rates'),
            'message' => __('You received :rates for :enquiries.', ['rates' => trans_choice(':n agent rate|:n agent rates', $rates->count(), ['n' => $rates->count()]), 'enquiries' => trans_choice(':m enquiry|:m enquiries', $lines->count(), ['m' => $lines->count()])]),
            'hint' => __('Read from the agents\' emails. Check and confirm them in the Carrier rates tab before they are compared.'),
            'review' => __('Review'),
            'later' => __('Later'),
            'lines' => $lines,
        ]);
    }

    /** A person checked a rate read from an email: from now on it is a normal rate (compared, selectable). */
    /** Read the agent's email of this rate again and add the offers that are missing (another airline / routing ...). */
    public function reread($id)
    {
        $rate = EnquiryCarrierRate::findOrFail($id);
        $result = app(\App\Services\Mail\AutoMailDetector::class)->rereadRate($rate);

        return response()->json(['status' => $result['ok'] ? 'success' : 'error', 'message' => $result['message'], 'added' => $result['added']], $result['ok'] ? 200 : 422);
    }

    public function confirm($id)
    {
        $rate = EnquiryCarrierRate::findOrFail($id);
        if ($rate->isPending()) {
            $rate->update(['status' => EnquiryCarrierRate::CONFIRMED, 'confirmed_by' => auth()->id(), 'confirmed_at' => now()]);
        }

        return response()->json(['status' => 'success', 'message' => __('Carrier rate confirmed.')]);
    }

    public function destroy($id)
    {
        $rate = EnquiryCarrierRate::findOrFail($id);
        if (\App\Models\Quotation\Quotation::where('carrier_rate_id', $rate->id)->exists()) {
            return response()->json(['status' => 'error', 'message' => __('A quotation was made from this rate, so it cannot be deleted.')], 422);
        }
        $rate->delete();

        return response()->json(['status' => 'success', 'message' => __('Carrier rate deleted.')]);
    }
}

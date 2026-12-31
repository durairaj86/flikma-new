<?php

namespace App\Http\Controllers\Quotation;

use App\Services\Crm\LostDeal;
use App\Services\DocumentNumber;
use App\Enums\EnquiryEnum;
use App\Enums\QuotationEnum;
use App\Http\Controllers\Controller;
use App\Models\Enquiry\Enquiry;
use App\Models\Customer\Customer;
use App\Models\Job\Job;
use App\Models\Master\Description;
use App\Models\Master\LogisticActivity;
use App\Models\Master\TransportDirectory\Airport;
use App\Models\Master\TransportDirectory\Port;
use App\Models\Prospect\Prospect;
use App\Models\Quotation\Quotation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Mockery\Exception;
use Yajra\DataTables\Facades\DataTables;

class QuotationController extends Controller
{
    public function modal(Request $request): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        $request = $request->all();

        $quotation = new Quotation();
        $quotation->posted_at = Carbon::today()->format('d-m-Y');
        $quotation->valid_until = Carbon::today()->addDays(29)->format('d-m-Y');
        $enquiryData = null;

        $polPod = preloadPOLAndPOD();

        if (isset($request['enquiryId'])) {
            $enquiryController = new \App\Http\Controllers\Enquiry\EnquiryController();
            $enquiry = $enquiryController->getEnquiryData($request['enquiryId'])->getData();

            //$quotation->id = $enquiry->enquiry_id;
            $quotation->customer_id = $enquiry->customer_id ?? null;
            $quotation->prospect_id = $enquiry->prospect_id ?? null;
            $quotation->salesperson_id = $enquiry->salesperson_id ?? null;
            $quotation->activity_id = $enquiry->activity_id ?? null;
            $quotation->services = $enquiry->services ?? null;
            $quotation->origin = $enquiry->origin ?? null;
            $quotation->destination = $enquiry->destination ?? null;
            $quotation->pol = $enquiry->pol ?? null;
            $quotation->pod = $enquiry->pod ?? null;
            $quotation->shipper = $enquiry->shipper ?? null;
            $quotation->place_of_receipt = $enquiry->place_of_receipt ?? null;
            $quotation->incoterm = $enquiry->incoterm ?? null;
            $quotation->volume = $enquiry->volume ?? null;
            $quotation->pickup_date = $enquiry->pickup_date ?? null;
            $quotation->enquiry_id = $enquiry->enquiry_id ?? null;

            $enquiryData = $quotation->enquiry_id;

            // the carrier selected on the enquiry (Carrier rates tab): its cost lines fill the charges, to be marked up here
            // it becomes Option 1 (carrier + transit); more carriers are added on the Charges tab with "Pick from carrier rates"
            $rate = \App\Models\Enquiry\EnquiryCarrierRate::where('enquiry_id', $quotation->enquiry_id)->where('is_selected', true)->first();
            if ($rate && !$rate->isExpired()) {
                $quotation->carrier = $rate->carrier;
                $quotation->carrier_rate_id = $rate->id;
                $quotation->cost_total = $rate->cost_total;
                $quotation->setRelation('options', collect([new \App\Models\Quotation\QuotationOption([
                    'option_no' => 1, 'carrier' => $rate->carrier, 'carrier_rate_id' => $rate->id, 'is_primary' => true,
                    'transit_time' => $rate->transit_days ? $rate->transit_days . ' days approx.' : null,
                ])]));
                $quotation->setRelation('charges', collect($rate->lines ?? [])->map(fn ($l) => (new \App\Models\Quotation\QuotationCharge([
                    'charge_description' => $l['description'], 'qty' => max(1, (int) round($l['qty'])), 'currency' => $l['currency'],
                    'ex_rate' => $l['ex_rate'], 'amount_per_qty' => $l['rate'], 'fcy_amount' => round($l['rate'] * max(1, (int) round($l['qty'])), 4),
                    'local_amount' => round($l['rate'] * max(1, (int) round($l['qty'])) * $l['ex_rate'], 4), 'basis' => 'fixed',
                ]))->setAttribute('option_no', 1)));
                $chargeDescriptions = Description::pickable([], $quotation->charges->pluck('charge_description')->all());
            }
        }
        $chargeDescriptions ??= Description::pickable();
        return view('modules.quotation.quotation-form', compact('polPod', 'quotation', 'enquiryData', 'chargeDescriptions'));
    }

    public function createFromEnquiry(Request $request, $enquiry_id)
    {
        $request->merge(['enquiryId' => $enquiry_id]);

        return $this->modal($request);
    }

    /** The enquiry's confirmed carrier rates for "Pick from carrier rates" on the quotation form: each one can become an option with its lines. */
    public function carrierRates($enquiryId): \Illuminate\Http\JsonResponse
    {
        $enquiry = Enquiry::findOrFail($enquiryId);
        $rates = \App\Models\Enquiry\EnquiryCarrierRate::where('enquiry_id', $enquiry->id)->orderByDesc('is_selected')->orderBy('cost_total')->get()
            ->reject->isPending()->values()->map(fn($r) => [
                'id' => $r->id, 'carrier' => $r->carrier, 'origin' => $r->origin, 'destination' => $r->destination, 'equipment' => $r->equipment,
                'transit_days' => $r->transit_days, 'valid_until' => $r->valid_until?->format('d-m-Y'), 'expired' => $r->isExpired(),
                'selected' => (bool) $r->is_selected, 'cost_total' => round((float) $r->cost_total, 2), 'note' => $r->note,
                'lines' => collect($r->lines ?? [])->map(fn($l) => ['description' => $l['description'] ?? '', 'currency' => $l['currency'] ?? 'SAR',
                    'ex_rate' => (float) ($l['ex_rate'] ?? 1), 'rate' => (float) ($l['rate'] ?? 0), 'qty' => max(1, (int) round((float) ($l['qty'] ?? 1)))])->values(),
            ]);

        return response()->json(['rates' => $rates, 'currency' => optional(authUserCompany())->base_currency ?: 'SAR']);
    }

    public function edit($id)
    {
        $quotation = Quotation::with('containers', 'packages', 'charges', 'options')->findOrFail($id);
        $polPod = preloadPOLAndPOD($quotation->shipment_type);
        $chargeDescriptions = Description::pickable([], $quotation->charges->pluck('charge_description')->all());
        return view('modules.quotation.quotation-form', compact('polPod', 'quotation', 'chargeDescriptions'));
    }

    public function store(Request $request)
    {
        // a value that is not an id (the "+ Add New" option __new__, a stale hash) becomes -1: the rules below then answer
        // "invalid" (422) instead of decodeId()'s 404
        foreach (['customer', 'prospect', 'salesperson_id'] as $key) {
            try {
                $request->merge([$key => decodeId($request->input($key))]);
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException|\InvalidArgumentException) {
                $request->merge([$key => -1]);
            }
        }
        $validated = $request->validate([
            // Quotation
            'customer' => 'nullable|required_without:prospect|company_exists:customers,id',
            // Prospect (required when customer is NOT selected)
            'prospect' => 'nullable|required_without:customer|company_exists:prospects,id',
            'posted_at' => 'required|date',
            'valid_until' => 'required|date|after_or_equal:posted_at',
            // an activity this company can use (its own or a shared one): it gives the quotation its mode
            'activity_id' => ['required', 'string', 'max:50', function ($attribute, $value, $fail) {
                if (!LogisticActivity::whereKey((int) $value)->whereNotNull('mode')->exists()) {
                    $fail(__('Choose an activity from the list.'));
                }
            }],
            //'shipment_mode' => 'required|string|max:50',
            'shipment_category' => 'nullable|string|max:50',
            'incoterm' => 'nullable|string|max:20',
            'pol' => 'nullable|string|max:100',
            'pod' => 'nullable|string|max:100',
            'place_of_receipt' => 'nullable|string|max:100',
            'place_of_delivery' => 'nullable|string|max:100',
            'final_destination' => 'nullable|string|max:100',
            'carrier' => 'nullable|string|max:100',
            'prepared_by' => 'nullable|string|max:50',
            'salesperson_id' => ['nullable', 'integer', function ($attribute, $value, $fail) {
                if (!\App\Models\Master\Salesperson\Salesperson::whereKey($value)->exists()) {
                    $fail(__('Choose a salesperson from the list.'));
                }
            }],
            'terms' => 'nullable|string|max:20000',
            'subject' => 'nullable|string|max:255',
            'customer_ref' => 'nullable|string|max:100',
            'stackable' => 'nullable|in:0,1',
            'cargo_type' => 'nullable|in:' . implode(',', array_keys(Quotation::CARGO_TYPES)),
            'weight_class' => 'nullable|in:' . implode(',', array_keys(Quotation::WEIGHT_CLASSES)),
            'cargo_summary' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
            'term_title.*' => 'nullable|string|max:150',
            'term_body.*' => 'nullable|string|max:10000',

            // Carrier options (Option 1, 2 ...): same lane, different carriers; charges point at them by option number
            'opt_no.*' => 'nullable|integer|min:1|max:99',
            'opt_carrier.*' => 'nullable|string|max:100',
            'opt_pol.*' => 'nullable|string|max:100',
            'opt_pod.*' => 'nullable|string|max:100',
            'opt_transit.*' => 'nullable|string|max:50',
            'opt_free_time.*' => 'nullable|string|max:50',
            'opt_etd.*' => 'nullable|string|max:50',
            'opt_routing.*' => 'nullable|string|max:100',
            'opt_truck.*' => 'nullable|string|max:50',
            'opt_remarks.*' => 'nullable|string|max:500',
            'opt_rate_id.*' => 'nullable|integer',
            'opt_primary' => 'nullable|integer',
            'shipper' => 'nullable|string|max:100',
            //'volume' => 'nullable|numeric|min:0|max:999999.99',
            'pickup_date' => 'nullable|date',
            'enquiry_id' => 'nullable|integer|company_exists:enquiries,id',

            // Containers (array) — same field set as Job's Container tab
            'container_size.*' => 'nullable|string|max:50',
            'container_type.*' => 'nullable|string',
            'container_no.*' => 'nullable|string|max:50',
            'seal_no.*' => 'nullable|string|max:50',
            'gross.*' => 'nullable|numeric|min:0',
            'net.*' => 'nullable|numeric|min:0',
            'vol.*' => 'nullable|numeric|min:0',
            'haz.*' => 'nullable|in:0,1',
            'container_qty.*' => 'nullable|numeric|min:0',
            'container_uom.*' => 'nullable|string|max:10',
            'container_remark.*' => 'nullable|string|max:255',

            // Packages (array) — same field set as Job's Package tab
            'package_type.*' => 'nullable|string|max:50',
            'description_goods.*' => 'nullable|string|max:255',
            'quantity.*' => 'nullable|numeric|min:0',
            'length.*' => 'nullable|numeric|min:0',
            'width.*' => 'nullable|numeric|min:0',
            'height.*' => 'nullable|numeric|min:0',
            'package_weight.*' => 'nullable|numeric|min:0',
            'package_volume.*' => 'nullable|numeric|min:0',
            'total_weight.*' => 'nullable|numeric|min:0',
            'chargeable_weight.*' => 'nullable|numeric|min:0',

            // Charges (array) — all nullable; charge tab is optional
            'chg_description.*' => 'nullable|string|max:255',
            'chg_unit.*' => 'nullable|string|max:100',
            'chg_qty.*' => 'nullable|integer|min:1|max:99999',
            'chg_currency.*' => 'nullable|string|max:10',
            'chg_ex_rate.*' => 'nullable|numeric|min:0|max:99999.999999',
            'chg_amt_qty.*' => 'nullable|numeric|min:0|max:999999999.99',
            'chg_tax_group.*' => 'nullable|string|max:50',
            'chg_remarks.*' => 'nullable|string|max:500',
            'chg_option.*' => 'nullable|integer|min:0|max:99',
            'chg_basis.*' => 'nullable|in:' . implode(',', array_keys(\App\Models\Quotation\QuotationCharge::BASES)),
        ], [], [
            'opt_carrier.*' => __('Option carrier'), 'opt_transit.*' => __('Transit time'), 'opt_free_time.*' => __('Free time'),
            'opt_etd.*' => __('Tentative ETD'), 'opt_routing.*' => __('Routing'), 'term_body.*' => __('Term section'), 'chg_option.*' => __('Option'), 'chg_basis.*' => __('Basis'),
        ]);
        $this->assertPartyNotBlocked('customer', $request->input('customer'));   // no new quotation for a blocked customer

        // the options that will be kept (a row with nothing in it is dropped), numbered 1, 2 ... in the order on the form
        $optionRows = $this->optionRows($request);
        $optionNos = array_column($optionRows, 'option_no');
        foreach ((array) $request->input('chg_option', []) as $i => $no) {
            if ((int) $no > 0 && filled($request->chg_description[$i] ?? null) && !in_array((int) $no, $optionNos, true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['chg_option.' . $i => __('Line :n points at Option :o, which has no carrier details.', ['n' => $i + 1, 'o' => (int) $no])]);
            }
        }

        if (isset($request['data-id']) and filled($request['data-id'])) {
            $quotation = Quotation::findOrFail($request->input('data-id'));
        } else {
            $quotationYear = Carbon::parse($request->posted_at)->format('Y');
            $quotation = new Quotation();
            $prefix = 'QTN/' . date('Y') . '/';
            $quotation->unique_row_no = sprintf("%03d", DocumentNumber::next(Quotation::class, $prefix));
            $quotation->row_no = $prefix . $quotation->unique_row_no;
            $quotation->row_created_year = $quotationYear;
            $quotation->status = QuotationEnum::PENDING->value;
            $quotation->user_id = Auth::id();
            $quotation->company_id = companyId();
        }

        // A quotation is the point where a prospect becomes a real customer.
        $customerId = $request->customer ?: null;
        if (!$customerId && $request->prospect) {
            $customerId = $this->convertProspectToCustomer((int) $request->prospect)->id;
        }

        $services = $request->services;
        $quotation->customer_id = $customerId;
        $quotation->prospect_id = $request->prospect;
        $quotation->posted_at = $request->posted_at;
        $quotation->valid_until = $request->valid_until;
        // a new validity date gets its own "expires soon" follow-up
        if ($quotation->exists && $quotation->isDirty('valid_until')) {
            $quotation->expiry_reminded_at = null;
        }
        $quotation->services = $services;
        $quotation->activity_id = $request->activity_id;
        $quotation->shipment_mode = LogisticActivity::activities($request->activity_id)->pluck('mode')->first();
        $quotation->shipment_category = $request->shipment_category;
        $quotation->incoterm = $request->incoterm;
        $quotation->pol = $request->pol;
        $quotation->pod = $request->pod;
        $quotation->place_of_receipt = $request->place_of_receipt;
        $quotation->place_of_delivery = $request->place_of_delivery;
        $quotation->final_destination = $request->final_destination;
        $quotation->carrier = $request->carrier;
        $quotation->prepared_by = $request->prepared_by;
        $quotation->salesperson_id = $request->salesperson_id;
        // term sections (Terms & Conditions, Documents Required, General Notes ...); terms keeps them as one text for the email and portal
        $sections = [];
        foreach ((array) $request->input('term_body', []) as $i => $body) {
            if (trim((string) $body) === '') continue;
            $sections[] = ['title' => trim((string) ($request->term_title[$i] ?? '')), 'body' => rtrim((string) $body)];
        }
        if ($request->has('term_body')) {
            $quotation->term_sections = $sections ?: null;
            $quotation->terms = collect($sections)->map(fn($sec) => trim(($sec['title'] ? $sec['title'] . "\n" : '') . $sec['body']))->implode("\n\n") ?: null;
        } else {
            $quotation->terms = $request->terms;
        }
        $quotation->subject = $request->subject;
        $quotation->customer_ref = $request->customer_ref;
        $quotation->stackable = $request->filled('stackable') ? (bool) $request->stackable : null;
        $quotation->cargo_type = $request->cargo_type ?: null;
        $quotation->weight_class = $request->weight_class ?: null;
        $quotation->cargo_summary = $request->cargo_summary;
        $quotation->notes = $request->notes;
        $quotation->shipper = $request->shipper;
        $quotation->commodity = $request->commodity;
        $quotation->pickup_date = $request->pickup_date;
        $quotation->pickup_address = $request->pickup_address;
        // the carrier rate this quotation was priced from (its cost is read from the rate, not from the form): the primary option's, else the one picked on the enquiry
        $primaryRow = collect($optionRows)->firstWhere('is_primary', true);
        $rateId = $primaryRow['carrier_rate_id'] ?? null ?: ($request->filled('carrier_rate_id') ? (int) $request->carrier_rate_id : null);
        $carrierRate = $rateId ? \App\Models\Enquiry\EnquiryCarrierRate::find($rateId) : null;
        if ($carrierRate) {
            $quotation->carrier_rate_id = $carrierRate->id;
            $quotation->cost_total = $carrierRate->cost_total;
        }
        if ($request->filled('enquiry_id')) {
            $quotation->enquiry_id = $request->enquiry_id;
        }

        $quotation->save();

        // Enquiries raised for the converted prospect now belong to the new customer.
        if ($customerId && $request->prospect) {
            Enquiry::where('prospect_id', $request->prospect)->whereNull('customer_id')->update(['customer_id' => $customerId]);
        }

        // Mark the source enquiry as converted to quotation
        if ($quotation->enquiry_id) {
            // via the model (not a bulk query) so the change lands in the enquiry's time frame
            $sourceEnquiry = Enquiry::find($quotation->enquiry_id);
            if ($sourceEnquiry && (int) $sourceEnquiry->status !== EnquiryEnum::QUOTATION->value) {
                $sourceEnquiry->status = EnquiryEnum::QUOTATION->value;
                $sourceEnquiry->save();
            }
        }

        // ✅ Insert containers (same field set as Job's Container tab)
        if ($request->has('container_size')) {
            $containers = [];
            foreach ($request->container_size as $index => $size) {
                if (!$size) continue;
                $containers[] = [
                    'quotation_id' => $quotation->id,
                    'container_size' => $size,
                    'container_number' => $request->container_no[$index] ?? null,
                    'seal_number' => $request->seal_no[$index] ?? null,
                    'gross_weight' => $request->gross[$index] ?? null,
                    'net_weight' => $request->net[$index] ?? null,
                    'volume' => $request->vol[$index] ?? null,
                    'hazardous' => $request->haz[$index] ?? 0,
                    'qty' => $request->container_qty[$index] ?? null,
                    'uom' => $request->container_uom[$index] ?? null,
                    'remarks' => $request->container_remark[$index] ?? null,
                    'container_type' => $request->container_type[$index] ?? 'dry',
                ];
            }
            DB::table('quotation_containers')->where('quotation_id', $quotation->id)->delete();
            if (!empty($containers)) {
                DB::table('quotation_containers')->insert($containers);
            }
        }

        // ✅ Insert packages (same field set as Job's Package tab)
        if ($request->has('package_type')) {
            $packages = [];
            foreach ($request->package_type as $index => $package_type) {
                if (!$package_type && !$request->description_goods[$index]) continue;
                $packages[] = [
                    'quotation_id' => $quotation->id,
                    'package_type' => $package_type,
                    'description_goods' => $request->description_goods[$index] ?? null,
                    'quantity' => $request->quantity[$index] ?? null,
                    'length' => $request->length[$index] ?? null,
                    'width' => $request->width[$index] ?? null,
                    'height' => $request->height[$index] ?? null,
                    'package_weight' => $request->package_weight[$index] ?? null,
                    'total_weight' => $request->total_weight[$index] ?? null,
                    'chargeable_weight' => $request->chargeable_weight[$index] ?? null,
                    'volume' => $request->package_volume[$index] ?? null,
                ];
            }
            DB::table('quotation_packages')->where('quotation_id', $quotation->id)->delete();
            if (!empty($packages)) {
                DB::table('quotation_packages')->insert($packages);
            }
        }

        // ✅ Options, then the charges (a line belongs to an option by its number, or to every option with none)
        DB::transaction(function () use ($request, $quotation, $optionRows) {
            if ($request->has('opt_no')) {
                \App\Models\Quotation\QuotationOption::where('quotation_id', $quotation->id)->delete();
            }
            $optionIds = [];
            foreach ($request->has('opt_no') ? $optionRows : [] as $row) {
                $optionIds[$row['option_no']] = \App\Models\Quotation\QuotationOption::create($row + ['quotation_id' => $quotation->id])->id;
            }
            if (!$request->has('opt_no')) {
                $optionIds = \App\Models\Quotation\QuotationOption::where('quotation_id', $quotation->id)->pluck('id', 'option_no')->all();
            }

            $descriptions = $request->chg_description ?? [];
            if ($request->has('chg_description')) {
                $charges = [];
                foreach ($descriptions as $index => $desc) {
                    if (!filled($desc)) continue;
                    $qty = (int)($request->chg_qty[$index] ?? 1) ?: 1;
                    $exRate = (float)($request->chg_ex_rate[$index] ?? 1);
                    $basis = $request->chg_basis[$index] ?? 'fixed';
                    // "as per actual" has no amount; approx keeps its amount to print it but is not counted
                    $amtQty = $basis === 'actual' ? 0 : (float)($request->chg_amt_qty[$index] ?? 0);
                    // a charge line keeps up to 4 decimals; only the quotation totals are rounded to 2
                    $fcy = $amtQty ? round($qty * $amtQty, 4) : null;
                    $local = $fcy ? round($fcy * $exRate, 4) : null;
                    $optionNo = (int) ($request->chg_option[$index] ?? 0);
                    $charges[] = [
                        'quotation_id' => $quotation->id,
                        'option_id' => $optionNo ? ($optionIds[$optionNo] ?? null) : null,
                        'basis' => $basis,
                        'in_total' => $basis === 'fixed',
                        'line_no' => count($charges) + 1,
                        'charge_description' => $desc,
                        'unit' => $request->chg_unit[$index] ?? null,
                        'qty' => $qty,
                        'currency' => $request->chg_currency[$index] ?? 'SAR',
                        'ex_rate' => $exRate,
                        'amount_per_qty' => $amtQty ?: null,
                        'fcy_amount' => $fcy,
                        'local_amount' => $local,
                        'tax_group_code' => $request->chg_tax_group[$index] ?? null,
                        'remarks' => $request->chg_remarks[$index] ?? null,
                        'sort_order' => $index,
                    ];
                }
                DB::table('quotation_charges')->where('quotation_id', $quotation->id)->delete();
                if ($charges) {
                    DB::table('quotation_charges')->insert($charges);
                }
            }
            $quotation->refreshOptionTotals(isset($optionIds[(int) $request->opt_primary]) ? $optionIds[(int) $request->opt_primary] : null);
        });

        return response()->json([
            'status' => 'success',
            'message' => $quotation->wasRecentlyCreated ? __('Quotation created successfully') : __('Quotation updated successfully'),
            'quotation_id' => $quotation->id,
        ]);
    }

    /** The carrier option rows posted with the form (opt_* arrays, numbered 1, 2 ... by the form); a row with no carrier and no details is left out. */
    private function optionRows(Request $request): array
    {
        $rows = [];
        foreach ((array) $request->input('opt_no', []) as $i => $no) {
            $get = fn($k) => trim((string) ($request->input($k)[$i] ?? '')) ?: null;
            $row = [
                'carrier' => $get('opt_carrier'), 'pol' => $get('opt_pol'), 'pod' => $get('opt_pod'), 'transit_time' => $get('opt_transit'),
                'free_time' => $get('opt_free_time'), 'etd' => $get('opt_etd'), 'routing' => $get('opt_routing'), 'truck_type' => $get('opt_truck'),
                'remarks' => $get('opt_remarks'),
            ];
            if (!array_filter($row)) continue;
            $rateId = (int) ($request->input('opt_rate_id')[$i] ?? 0);
            $rows[] = $row + ['option_no' => (int) $no, 'carrier_rate_id' => $rateId && \App\Models\Enquiry\EnquiryCarrierRate::whereKey($rateId)->exists() ? $rateId : null,
                'is_primary' => (int) $request->input('opt_primary') === (int) $no];
        }
        return $rows;
    }

    public function fetchAllRows(Request $request): \Illuminate\Http\JsonResponse
    {
        $filter = $request->filterData ?? [];

        // Pending quotations past their validity move to Expired now, not at the next hourly run (at most every 5 minutes)
        \Illuminate\Support\Facades\Cache::remember('quotations-expiry-run', 300, fn () => \Illuminate\Support\Facades\Artisan::call('quotations:expiry'));

        // Shared filters so the tab counts always match the visible list
        // (company scoping is applied globally on the Quotation model).
        $applyFilters = function ($query) use ($filter) {
            $query->when(!empty($filter['filter-from-date']) && !empty($filter['filter-to-date']),
                function ($query) use ($filter) {
                    // posted_at is stored as a Y-m-d string, so compare plain
                    // date strings — comparing against a datetime would drop
                    // rows that fall exactly on the from-date.
                    $from = Carbon::parse($filter['filter-from-date'])->toDateString();
                    $to = Carbon::parse($filter['filter-to-date'])->addDay()->toDateString();
                    $query->where('quotations.posted_at', '>=', $from)
                        ->where('quotations.posted_at', '<', $to);
                }
            )
                ->when(isset($filter['customers']) && !empty($filter['customers']), function ($query) use ($filter) {
                    $query->whereIn('quotations.customer_id', decodeIds($filter['customers']));
                })
                ->when(isset($filter['filter-pol']) && !empty($filter['filter-pol']), function ($query) use ($filter) {
                    $query->where('quotations.pol', 'like', "%{$filter['filter-pol']}%");
                })
                ->when(isset($filter['filter-pod']) && !empty($filter['filter-pod']), function ($query) use ($filter) {
                    $query->where('quotations.pod', 'like', "%{$filter['filter-pod']}%");
                })
                ->when(isset($filter['activity_id']) && !empty($filter['activity_id']), function ($query) use ($filter) {
                    $query->where('quotations.activity_id', $filter['activity_id']);
                });
        };

        $hasPendingReplies = fn ($q) => $q->whereExists(fn ($sub) => $sub->select(DB::raw(1))->from('quotation_replies as qr')
            ->whereColumn('qr.quotation_id', 'quotations.id')->whereColumn('qr.company_id', 'quotations.company_id')->where('qr.status', 'pending'));

        $rows = Quotation::select(
            'quotations.id',
            'quotations.row_no',
            'quotations.posted_at',
            'quotations.valid_until',
            'quotations.services',
            'quotations.shipment_mode',
            'quotations.shipment_category',
            'quotations.incoterm',
            'quotations.pol',
            'quotations.pod',
            'quotations.place_of_receipt',
            'quotations.place_of_delivery',
            'quotations.final_destination',
            'quotations.carrier',
            'quotations.status',
            'quotations.company_id',
            'quotations.created_at',
            'quotations.shipper',
            'quotations.commodity',
            'quotations.pickup_date',
            'quotations.pickup_address',
            'quotations.notes',
            'quotations.terms',
            'quotations.prepared_by',
            'quotations.revision_count',
            'quotations.customer_status',
            'quotations.customer_id',
            'quotations.prospect_id',
            'quotations.cost_total',
            'quotations.volume',
            'quotations.gross_weight',
            'quotations.weight_unit',
            'quotations.volume_unit',
            'quotations.no_of_containers',
            'quotations.container_type',
            'quotations.no_of_pcs',
            'quotations.vessel_name',
            'quotations.voyage_no',
            DB::raw('customers.row_no AS client_code'),
            DB::raw('parent_q.row_no AS parent_no'),
            DB::raw('(SELECT MIN(a.follow_up_at) FROM crm_activities a WHERE a.subject_type = \'quotation\' AND a.subject_id = quotations.id AND a.company_id = quotations.company_id AND a.follow_up_at IS NOT NULL AND a.follow_up_done_at IS NULL) AS next_follow_up'),
            DB::raw('COALESCE(customers.name_en, prospects.name) AS client_name'),
            DB::raw('logistic_activities.name AS activity_name'),
            DB::raw('sales_persons.name AS salesperson_name'),
            DB::raw('jobs.row_no AS linked_job_no'),
            // customer email replies read by Auto Mail Detect that nobody has applied or dismissed yet (and the newest one's decision)
            DB::raw("(SELECT COUNT(*) FROM quotation_replies qr WHERE qr.quotation_id = quotations.id AND qr.company_id = quotations.company_id AND qr.status = 'pending') AS pending_replies"),
            DB::raw("(SELECT qr.decision FROM quotation_replies qr WHERE qr.quotation_id = quotations.id AND qr.company_id = quotations.company_id AND qr.status = 'pending' ORDER BY qr.id DESC LIMIT 1) AS reply_decision"),
            DB::raw('source_enquiries.row_no AS linked_enquiry_no'),
        )
            ->leftJoin('customers', 'customers.id', '=', 'quotations.customer_id')
            ->leftJoin('prospects', 'prospects.id', '=', 'quotations.prospect_id')
            ->leftJoin('logistic_activities', 'logistic_activities.id', '=', 'quotations.activity_id')
            ->leftJoin('sales_persons', 'sales_persons.id', '=', 'quotations.salesperson_id')
            ->leftJoin('jobs', 'jobs.id', '=', 'quotations.job_id')
            ->leftJoin('enquiries as source_enquiries', 'source_enquiries.id', '=', 'quotations.enquiry_id')
            ->leftJoin('quotations as parent_q', fn ($j) => $j->on('parent_q.id', '=', 'quotations.parent_quotation_id')->on('parent_q.company_id', '=', 'quotations.company_id'))
            ->withSum('valueCharges as charges_total', 'local_amount')
            // the "Cancelled / Expired" tab also holds expired quotations and versions replaced by a revision
            // "Email Replies" tab: quotations of any status with a customer email reply waiting
            ->when($request->tab === 'replies', fn ($q) => $q->tap($hasPendingReplies), fn ($q) => $q->whereIn('quotations.status', $request->tab === 'cancelled'
                ? [QuotationEnum::CANCELLED->value, QuotationEnum::EXPIRED->value, QuotationEnum::REVISED->value]
                : [QuotationEnum::fromName((string) $request->tab)]))
            ->tap($applyFilters)
            ->orderByDesc('quotations.id');

        // Counts per status using the same filters as the list
        $statusCounts = Quotation::select('quotations.status', DB::raw('COUNT(*) as total'))
            ->tap($applyFilters)
            ->groupBy('quotations.status')
            ->pluck('total', 'status')
            ->toArray();

        // Normalize counts for all statuses
        $allCounts = [];
        foreach (QuotationEnum::cases() as $status) {
            $allCounts[$status->name] = $statusCounts[$status->value] ?? 0;
        }
        // the "Cancelled / Expired" tab counts what it lists
        $allCounts[QuotationEnum::CANCELLED->name] += $allCounts[QuotationEnum::EXPIRED->name] + $allCounts[QuotationEnum::REVISED->name];
        $allCounts['REPLIES'] = Quotation::query()->tap($hasPendingReplies)->tap($applyFilters)->count();

        // tiles: what is open, what it is worth, what is about to lapse (same filters as the list)
        $open = Quotation::query()->tap($applyFilters)->where('quotations.status', QuotationEnum::PENDING->value);
        $openIds = (clone $open)->pluck('quotations.id');
        $summary = [
            'open_count' => $openIds->count(),
            'open_value' => round((float) DB::table('quotation_charges')->whereIn('quotation_id', $openIds)->where('in_total', true)->sum('local_amount'), 2),
            'expiring' => (clone $open)->whereNotNull('quotations.valid_until')
                ->where('quotations.valid_until', '>=', Carbon::today()->toDateString())
                ->where('quotations.valid_until', '<=', Carbon::today()->addDays(7)->toDateString())->count(),
            'accepted_count' => $allCounts[QuotationEnum::ACCEPTED->name] ?? 0,
            'converted_count' => $allCounts[QuotationEnum::CONVERTED->name] ?? 0,
            'currency' => optional(authUserCompany())->base_currency ?: 'SAR',
        ];

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            // client_name / activity_name / salesperson_name are select aliases over joined tables,
            // so a search has to target the real columns behind them.
            ->filterColumn('client_name', fn ($q, $kw) => $q->whereRaw('LOWER(COALESCE(customers.name_en, prospects.name)) like ?', ['%' . strtolower($kw) . '%']))
            ->filterColumn('activity_name', fn ($q, $kw) => $q->whereRaw('LOWER(logistic_activities.name) like ?', ['%' . strtolower($kw) . '%']))
            ->filterColumn('salesperson_name', fn ($q, $kw) => $q->whereRaw('LOWER(sales_persons.name) like ?', ['%' . strtolower($kw) . '%']))
            ->filterColumn('linked_job_no', fn ($q, $kw) => $q->whereRaw('LOWER(jobs.row_no) like ?', ['%' . strtolower($kw) . '%']))
            ->filterColumn('linked_enquiry_no', fn ($q, $kw) => $q->whereRaw('LOWER(source_enquiries.row_no) like ?', ['%' . strtolower($kw) . '%']))
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'data-name' => fn($model) => $model->row_no,
                'class' => 'row-item',
                'id' => fn($model) => 'quotation-' . strtolower($model->row_no ?? $model->id),
            ])
            ->editColumn('services', fn($model) => getSelectedServices($model->services, true))
            ->addColumn('amount', fn ($m) => (float) $m->charges_total)
            ->addColumn('client_type', fn ($m) => $m->customer_id ? 'customer' : ($m->prospect_id ? 'prospect' : ''))
            ->addColumn('days_left', fn ($m) => $m->valid_until ? (int) Carbon::today()->diffInDays(Carbon::parse($m->valid_until), false) : null)
            ->addColumn('follow_up_overdue', fn ($m) => $m->next_follow_up && Carbon::parse($m->next_follow_up)->lt(now()))
            ->rawColumns(['services'])
            ->with(['statusCounts' => $allCounts, 'summary' => $summary])
            ->toJson();
    }

    public function updateStatus(Request $request, $id, $status)
    {
        $quotation = Quotation::findOrFail($id);
        // only a status the quotation knows (a made-up number from the URL is refused before anything is saved)
        abort_unless(is_numeric($status) && QuotationEnum::tryFrom((int) $status), 422, __('Unknown status.'));
        DB::beginTransaction();
        try {
            // a cancelled quotation is a lost deal: it must say why
            if ($status == QuotationEnum::CANCELLED->value) {
                LostDeal::apply($quotation, $request);
            } else {
                LostDeal::clear($quotation);
            }
            // with two carrier options or more, accepting or converting says which one the customer confirmed: it becomes the
            // primary option (quotation value, carrier) and the job takes its carrier and route
            if (in_array((int) $status, [QuotationEnum::ACCEPTED->value, QuotationEnum::CONVERTED->value], true)) {
                $options = \App\Models\Quotation\QuotationOption::where('quotation_id', $quotation->id)->pluck('id');
                if ($options->count() > 1) {
                    $optionId = (int) $request->input('option_id');
                    if (!$options->contains($optionId)) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['option_id' => __('Choose the carrier option the customer confirmed.')]);
                    }
                    $quotation->refreshOptionTotals($optionId);
                }
            }
            $quotation->status = $status;
            $quotation->save();
            if ($status == QuotationEnum::CONVERTED->value) {
                $this->convertToJob($quotation);
            }
            DB::commit();
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => __('Validation failed.'),
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }


        return response()->json([
            'status' => 'success',
            'message' => __('Quotation status updated successfully!'),
            'data' => [
                'id' => $quotation->id,
                'status' => $quotation->status,
            ],
        ]);
    }

    /**
     * The carrier options of a quotation for the "which option did the customer confirm?" choice before Accepted / Convert To Job:
     * each with its carrier, route, transit and value (common fixed lines + its own), and which one is primary now and whether the
     * customer picked it online.
     */
    public function carrierOptions($id)
    {
        $quotation = Quotation::select('id', 'customer_status')->findOrFail($id);
        $options = \App\Models\Quotation\QuotationOption::where('quotation_id', $quotation->id)->orderBy('option_no')->get();
        $fixed = \App\Models\Quotation\QuotationCharge::where('quotation_id', $quotation->id)->where('basis', 'fixed')
            ->selectRaw('option_id, SUM(local_amount) AS total')->groupBy('option_id')->pluck('total', 'option_id');
        $common = (float) $fixed->filter(fn ($v, $k) => $k === '' || $k === null || (int) $k === 0)->sum();
        $customerChose = (int) $quotation->customer_status === Quotation::CUSTOMER_ACCEPTED;

        return response()->json([
            'currency' => strtoupper(optional(authUserCompany())->base_currency ?: 'SAR'),
            'options' => $options->map(fn ($o) => [
                'id' => $o->id, 'no' => (int) $o->option_no, 'carrier' => $o->carrier,
                'route' => trim(($o->pol ?: '') . ($o->pod ? ' → ' . $o->pod : ''), ' →'),
                'transit' => $o->transit_time, 'total' => round($common + (float) ($fixed[$o->id] ?? 0), 2),
                'primary' => (bool) $o->is_primary, 'customer' => $customerChose && $o->is_primary,
            ])->values(),
        ]);
    }

    public function convertToJob(Quotation $quotation)
    {
        // Load relations
        $quotation->load(['containers', 'packages']);

        // New Job
        $job = new Job();

        // Copy only matching fields
        foreach (Job::$mapFromQuotation as $field) {
            if (isset($quotation->$field)) {
                if ($field == "customer_id" && $quotation->customer_id == null) {
                    continue;
                } elseif ($field == "prospect_id" && $quotation->prospect_id != null) {
                    // The prospect already became a customer when the quotation was saved; legacy
                    // quotations that still only have a prospect are converted now.
                    if (!$quotation->customer_id) {
                        $quotation->customer_id = $this->convertProspectToCustomer((int) $quotation->prospect_id)->id;
                        $quotation->save();
                    }
                    $job->customer_id = $quotation->customer_id;
                    $job->prospect_id = $quotation->prospect_id;
                } elseif (in_array($field, ['pol', 'pod'])) {
                    // Quotation (and Enquiry, which it's often copied from) stores
                    // pol/pod as a raw port id, but Job::pol_name/pol_code expect
                    // the "CODE-Name" format the job form saves. Resolve the id to
                    // that format here instead of copying the raw id across.
                    $value = $quotation->$field;
                    if ($value !== null && $value !== '' && is_numeric($value)) {
                        $portModel = strtolower($quotation->shipment_mode ?? '') === 'air' ? Airport::class : Port::class;
                        $port = $portModel::find($value);
                        $value = $port ? $port->code . '-' . $port->name : $value;
                    }
                    $job->$field = $value;
                } else {
                    $job->$field = $quotation->$field;
                }
            }
        }

        // the chosen carrier option: its carrier, and its own POL / POD when it goes to another port than the quotation's route
        $chosen = \App\Models\Quotation\QuotationOption::where('quotation_id', $quotation->id)->where('is_primary', true)->first();
        if ($chosen) {
            $job->carrier = $chosen->carrier ?: $job->carrier;
            foreach (['pol', 'pod'] as $field) {
                if (filled($chosen->$field)) {
                    $job->$field = $chosen->$field;
                }
            }
        }

        // Set extra job fields if needed
        $job->quotation_id = $quotation->id;
        $job->posted_at = Carbon::today()->format('Y-m-d');
        $job->status = 1;

        $prefix = 'JOB-' . date('y') . '-';
        $job->unique_row_no = DocumentNumber::next(Job::class, $prefix);
        $job->row_no = $prefix . sprintf('%04d', $job->unique_row_no);
        $this->setBaseColumns($job);
        $job->save();
        $quotation->job_id = $job->id;
        $quotation->save();

        // Attach containers
        $jobContainerColumns = \Schema::getColumnListing('job_containers');
        foreach ($quotation->containers as $c) {
            $attributes = collect($c->getAttributes())
                ->only($jobContainerColumns)
                ->except(['id', 'created_at', 'updated_at'])
                ->all();
            $job->containers()->create($attributes);
        }

        // Attach packages
        $jobPackageColumns = \Schema::getColumnListing('job_packages');
        foreach ($quotation->packages as $p) {
            $attributes = collect($p->getAttributes())
                ->only($jobPackageColumns)
                ->except(['id', 'created_at', 'updated_at'])
                ->all();
            $job->packages()->create($attributes);
        }

        return $job->load(['containers', 'packages']);
    }


    public function actions($id)
    {
        $quotation = Quotation::select(
            'id',
            'row_no',
            'customer_id',
            'posted_at',
            'valid_until',
            'shipment_mode',
            'shipment_category',
            'incoterm',
            'pol',
            'pod',
            'place_of_receipt',
            'place_of_delivery',
            'final_destination',
            'carrier',
            'salesperson_id',
            'status',
            'created_at'
        )->findOrFail($id);
        $contextMenu = collect([]);
        $edit = $delete = $cancelled = [];
        if ($quotation->status === QuotationEnum::PENDING->value) {
            $contextMenu->push([
                'label' => __('Accepted'),
                'code' => '01CSBK',
                'id' => 'row_accepted',
                'data-id' => $quotation->id,
                'data-value' => QuotationEnum::ACCEPTED->value,
                'type' => 'item',
                'icon' => 'convert',
            ]);
            $cancelled = [
                'label' => __('Cancelled'),
                'code' => '01CSRJ',
                'id' => 'row_rejected',
                'class' => 'row_rejected',
                'data-id' => $quotation->id,
                'data-value' => QuotationEnum::CANCELLED->value,
                'type' => 'item',
                'icon' => 'rejected'
            ];
            /*$contextMenu->push([
                'label' => __('Move to'),
                'type' => 'submenu',
                'separator' => 'after',
                'icon' => 'move_to',
                'items' => [
                    [
                        'label' => __('Accepted'),
                        'code' => '01CSBK',
                        'id' => 'row_accepted',
                        'data-id' => $quotation->id,
                        'data-value' => QuotationEnum::ACCEPTED->value,
                        'icon' => 'confirmed'
                    ],
                    [
                        'label' => __('Cancelled'),
                        'code' => '01CSRJ',
                        'id' => 'row_rejected',
                        'class' => 'row_rejected',
                        'data-id' => $quotation->id,
                        'data-value' => QuotationEnum::CANCELLED->value,
                        'icon' => 'rejected'
                    ]
                ]
            ]);*/
        } elseif ($quotation->status === QuotationEnum::fromName('accepted')) {
            /*$contextMenu->push([
                'label' => __('Move to'),
                'type' => 'submenu',
                'separator' => 'after',
                'icon' => 'move_to',
                'items' => [
                    [
                        'label' => __('Pending'),
                        'code' => '01CSRJ',
                        'id' => 'row_pending',
                        'class' => 'row_pending',
                        'data-id' => $quotation->id,
                        'data-value' => QuotationEnum::PENDING->value,
                        'icon' => 'pending'
                    ],
                    [
                        'label' => __('Cancelled'),
                        'code' => '01CSRJ',
                        'id' => 'row_rejected',
                        'class' => 'row_rejected',
                        'data-id' => $quotation->id,
                        'data-value' => QuotationEnum::CANCELLED->value,
                        'icon' => 'rejected'
                    ]
                ]
            ]);*/
            $contextMenu->push([
                'label' => __('Move to Pending'),
                'code' => '01CSRJ',
                'id' => 'row_pending',
                'class' => 'row_pending',
                'data-id' => $quotation->id,
                'data-value' => QuotationEnum::PENDING->value,
                'type' => 'item',
                'icon' => 'pending',
            ]);
            $contextMenu->push([
                'label' => __('Convert To Job'),
                'code' => '01INLI',
                'id' => 'row_convert_to_job',
                'data-id' => $quotation->id,
                'data-value' => QuotationEnum::CONVERTED->value,
                'type' => 'item',
                'icon' => 'convert',
            ]);
        }

        if ($quotation->status === QuotationEnum::PENDING->value) {
            $edit = [
                'label' => __('Edit'),
                'code' => '01CSED',
                'id' => 'row_edit',
                'class' => 'row_edit',
                'data-id' => $quotation->id,
                'type' => 'item',
                'icon' => 'edit'
            ];

            $contextMenu->push([
                'label' => __('Send Email'),
                'code' => '01CSEM',
                'id' => 'row_email',
                'data-id' => $quotation->id,
                'type' => 'item',
                'icon' => 'email',
                'separator' => 'after',
            ]);
        }

        $contextMenu->push([
            'label' => __('Print'),
            'code' => '01CSVW',
            'id' => 'row_print',
            'class' => 'row_print',
            'data-id' => $quotation->id,
            'type' => 'item',
            'icon' => 'print',
            'onclick' => 'QUOTATION.printPreview(' . $quotation->id . ')',
            //'separator' => 'before',
        ]);
        $contextMenu->push([
            'label' => __('View'),
            'code' => '01CSVW',
            'id' => 'row_view',
            'class' => 'row_view',
            'data-id' => $quotation->id,
            'type' => 'item',
            'icon' => 'view',
            //'separator' => 'before',
        ]);
        if (in_array((int) $quotation->status, \App\Services\Crm\QuotationRevision::REVISABLE, true)) {
            $contextMenu->push([
                'label' => __('Revise'),
                'code' => '01CSED',
                'id' => 'row_revise',
                'data-id' => $quotation->id,
                'type' => 'item',
                'icon' => 'refresh',
            ]);
        }
        $contextMenu->push([
            'label' => __('Log Activity'),
            'code' => '01CSVW',
            'id' => 'row_log_activity',
            'data-id' => $quotation->id,
            'type' => 'item',
            'icon' => 'comments',
        ]);
        if ($quotation->status === QuotationEnum::PENDING->value) {
            $contextMenu->push([
                'label' => __('Actions'),
                'type' => 'submenu',
                'icon' => 'action',
                'items' => [$edit,$cancelled]
            ]);
        }
        return response()->json($contextMenu->values());
    }

    public function overview($id)
    {
        $quotation = Quotation::with(['containers', 'packages', 'customer', 'prospect'])->findOrFail($id);
        $quotation->party = $quotation->customer_id ? $quotation->customer : $quotation->prospect;
        return view('modules.quotation.view-overview', compact('quotation'));
    }

    public function overviewDrawer($id)
    {
        $quotation = Quotation::with(['containers', 'packages', 'charges', 'customer', 'prospect', 'activity'])->findOrFail($id);
        $quotation->party = $quotation->customer_id ? $quotation->customer : $quotation->prospect;

        // Linked document numbers shown at the top of the drawer.
        $enquiryNo = $quotation->enquiry_id ? \App\Models\Enquiry\Enquiry::whereKey($quotation->enquiry_id)->value('row_no') : null;
        $jobNo = $quotation->job_id ? \App\Models\Job\Job::whereKey($quotation->job_id)->value('row_no') : null;

        // Time frame: who posted it, and when each status change happened (from the change log).
        $statusLabels = [
            QuotationEnum::PENDING->value => __('Moved to Pending'),
            QuotationEnum::ACCEPTED->value => __('Accepted'),
            QuotationEnum::CANCELLED->value => __('Cancelled'),
            QuotationEnum::EXPIRED->value => __('Expired'),
            QuotationEnum::CONVERTED->value => __('Converted to Job'),
            QuotationEnum::REVISED->value => __('Revised'),
        ];
        $timeline = [];
        $logs = \App\Models\Log\LogHistory::where('loggable_type', Quotation::class)
            ->where('loggable_id', $quotation->id)->orderBy('id')->get();
        foreach ($logs as $log) {
            $by = $log->user_id['name'] ?? null;
            if ($log->action === 'created') {
                $timeline[] = ['label' => __('Posted'), 'at' => $log->created_at, 'by' => $by, 'icon' => 'bi-send'];
            } elseif ($log->action === 'updated' && isset($log->changes['new']['status'])) {
                $st = (int) $log->changes['new']['status'];
                if (isset($statusLabels[$st])) {
                    $timeline[] = ['label' => $statusLabels[$st], 'at' => $log->created_at, 'by' => $by,
                        'icon' => $st === QuotationEnum::ACCEPTED->value ? 'bi-check-circle' : ($st === QuotationEnum::CONVERTED->value ? 'bi-arrow-repeat' : ($st === QuotationEnum::CANCELLED->value ? 'bi-x-circle' : 'bi-clock'))];
                }
            }
        }
        if (!$timeline) {
            $timeline[] = ['label' => __('Posted'), 'at' => $quotation->created_at, 'by' => null, 'icon' => 'bi-send'];
        }

        // all versions of this quotation (shown when there is more than one), and the customer's answer from the email link
        $revisions = $quotation->revisionChain();
        if ($revisions->count() < 2) {
            $revisions = collect();
        }

        $users = fn ($id) => \Illuminate\Support\Facades\DB::table('users')->where('company_id', companyId())->where('id', $id)->value('name');
        [$activity, $history] = \App\Services\Log\RecordHistory::build($quotation,
            ['posted_at' => __('Quotation Date'), 'valid_until' => __('Valid Until'), 'pol' => __('POL'), 'pod' => __('POD'), 'row_no' => __('Quote No'),
             'customer_id' => __('Customer'), 'prospect_id' => __('Prospect'), 'activity_id' => __('Department'), 'salesperson_id' => __('Salesperson')],
            ['status' => fn ($v) => QuotationEnum::tryFrom((int) $v)?->label(),
             'customer_id' => fn ($v) => \App\Models\Customer\Customer::whereKey($v)->value('name_en'),
             'prospect_id' => fn ($v) => \Illuminate\Support\Facades\DB::table('prospects')->where('company_id', companyId())->where('id', $v)->value('name'),
             'activity_id' => fn ($v) => \Illuminate\Support\Facades\DB::table('logistic_activities')->where('id', $v)->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->value('name'),
             'salesperson_id' => $users, 'customer_status' => fn ($v) => match ((int) $v) { Quotation::CUSTOMER_ACCEPTED => __('Accepted by customer'), Quotation::CUSTOMER_NO_ANSWER => __('No answer'), default => __('Rejected by customer') }],
            ['posted_at', 'valid_until', 'pickup_date', 'quotation_date', 'submitted_at', 'customer_response_at'],
            ['sub_total', 'tax_total', 'discount_total', 'grand_total', 'currency_rate'],
            fn ($v) => QuotationEnum::tryFrom((int) $v)?->label(),
            ['base_sub_total', 'base_tax_total', 'base_discount_total', 'base_grand_total', 'customer_action_at', 'revision_count', 'parent_quotation_id']);

        // customer email replies read by Auto Mail Detect (pending first, then the handled ones)
        $replies = \App\Models\Quotation\QuotationReply::where('quotation_id', $quotation->id)
            ->orderByRaw("status = 'pending' desc")->orderByDesc('id')->get();

        return view('modules.quotation.view-overview-drawer', compact('quotation', 'enquiryNo', 'jobNo', 'timeline', 'revisions', 'activity', 'history', 'replies'));
    }

    /** The quotation as a printable page (FastFatoora quotation layout); the list prints it in a hidden frame, PDF and email use it too. */
    public function print($id)
    {
        $quotation = Quotation::with(['charges', 'options', 'customer', 'prospect', 'containers', 'packages'])->findOrFail($id);
        // Settings › Quotation picks the layout; ?style=letter|table prints the other one once
        $style = in_array(request('style'), ['letter', 'table'], true) ? request('style') : \App\Services\Sales\QuotationSettings::get('print_style');

        return view($style === 'table' ? 'modules.quotation.print' : 'modules.quotation.print-letter', $this->printData($quotation));
    }

    /** Everything the quotation print shows: company, party, the charge lines with VAT, totals, notes, terms. */
    public function printData(Quotation $quotation): array
    {
        $company = authUserCompany();
        $base = $company->base_currency ?: 'SAR';

        // the quotation is printed in the currency it was quoted in: when every charge line is in one currency (USD ...) the lines show
        // that currency's own amounts; a quotation mixing currencies is printed in the company currency (local_amount) with the quoted amount under each line
        $options = ($quotation->relationLoaded('options') ? $quotation->options : $quotation->options()->get())->sortBy('option_no')->values();
        $primaryOptionId = optional($options->firstWhere('is_primary', true))->id;
        $allCharges = $quotation->charges->sortBy(fn($c) => [(int) $c->line_no, (int) $c->sort_order, $c->id])->values();
        $lineCurrencies = $allCharges->filter(fn($c) => ($c->basis ?? 'fixed') !== 'actual')->pluck('currency')->filter()->map(fn($c) => strtoupper($c))->unique()->values();
        $currency = $lineCurrencies->count() === 1 ? $lineCurrencies->first() : $base;
        $inQuotedCurrency = $lineCurrencies->count() === 1 && $currency !== $base;

        $toRow = function ($c) use ($inQuotedCurrency, $base) {
            $qty = (float) $c->qty ?: 1;
            $quoted = strtoupper((string) $c->currency) ?: $base;
            $mixed = !$inQuotedCurrency && $quoted !== $base;
            $beforeVat = round((float) ($inQuotedCurrency ? ($c->fcy_amount ?? $c->local_amount) : $c->local_amount), 2);
            $pct = vatPercent($c->tax_group_code);
            $remarks = $c->remarks;
            $basis = $c->basis ?? 'fixed';
            // approx. and "as per actual" lines are listed with their wording in the amount columns, never added up
            $basisText = match ($basis) {
                'actual' => 'As per actual',
                'approx' => 'Approx. ' . $quoted . ' ' . rtrim(rtrim(number_format((float) $c->amount_per_qty, 4), '0'), '.') . ($c->unit ? ' / ' . $c->unit : '') . ' - billed as actual',
                default => null,
            };
            if ($basisText) {
                $beforeVat = 0.0;
                $mixed = false;
            }
            if ($mixed) {
                $note = $quoted . ' ' . number_format((float) $c->fcy_amount, 2) . ' @ ' . rtrim(rtrim(number_format((float) $c->ex_rate, 6, '.', ''), '0'), '.');
                $remarks = trim($remarks . ' ' . '(' . $note . ')');
            }

            return [
                'description' => $c->charge_description,
                'remarks' => $remarks,
                'unit' => $c->unit,
                'qty' => $qty,
                'unit_price' => round($beforeVat / $qty, 4),
                'before_vat' => $beforeVat,
                'vat_pct' => $pct,
                'vat' => round($beforeVat * $pct / 100, 4),
                'basis' => $basis,
                'basis_text' => $basisText,
                'option_id' => $c->option_id ? (int) $c->option_id : null,
            ];
        };
        $rows = $allCharges->map($toRow);
        $commonRows = $rows->whereNull('option_id')->values();
        $sum = fn($set) => ['sub' => round($set->sum('before_vat'), 2), 'vat' => round($set->sum('vat'), 2), 'total' => round($set->sum('before_vat') + $set->sum('vat'), 2)];

        // one table per carrier option: its facts (carrier, route, transit ...), its own lines, its total with the lines for every option
        $mode = strtolower((string) $quotation->shipment_mode);
        $isAir = $mode === 'air';
        $isLand = in_array($mode, ['land', 'road'], true);
        $hasEtd = $quotation->hasEtd();
        $optionTables = $options->map(function ($o) use ($rows, $commonRows, $sum, $isAir, $isLand, $hasEtd, $primaryOptionId) {
            $own = $rows->where('option_id', (int) $o->id)->values();
            return [
                'no' => (int) $o->option_no,
                'carrier' => $o->carrier,
                'chosen' => (int) $o->id === (int) $primaryOptionId,
                'facts' => array_values(array_filter([
                    [$isAir ? 'AOL' : ($isLand ? 'Pickup' : 'POL'), $o->pol],
                    [$isAir ? 'AOD' : ($isLand ? 'Delivery' : 'POD'), $o->pod],
                    ['Truck', $isLand ? $o->truck_type : null],
                    ['Transit Time', $o->transit_time],
                    [$isLand ? 'Free Time' : 'Free Time at POD', $o->free_time],
                    ['Tentative ETD', $hasEtd ? $o->etd : null],
                    ['Routing', $o->routing],
                ], fn($f) => filled($f[1]))),
                'remarks' => $o->remarks,
                'lines' => $own,
                'own' => $sum($own),
                'total' => $sum($own->concat($commonRows)),
            ];
        })->values();
        $chosen = $optionTables->firstWhere('chosen', true) ?? $optionTables->first();

        // the totals block: the lines for every option + the chosen option's
        $lines = $chosen ? $commonRows->concat($chosen['lines']) : $commonRows;
        $party = $quotation->customer_id ? $quotation->customer : $quotation->prospect;
        $today = \Carbon\Carbon::today();
        $validUntil = $quotation->valid_until ? \Carbon\Carbon::createFromFormat('d-m-Y', $quotation->valid_until) : null;
        $issued = $quotation->posted_at ? \Carbon\Carbon::parse($quotation->getRawOriginal('posted_at') ?? $quotation->posted_at) : $quotation->created_at;
        $status = (int) $quotation->status;
        $watermark = match (true) {
            $status === QuotationEnum::EXPIRED->value, $status === QuotationEnum::PENDING->value && $validUntil && $validUntil->lt($today) => __('EXPIRED'),
            $status === QuotationEnum::CANCELLED->value => __('CANCELLED'),
            $status === QuotationEnum::REVISED->value => __('REVISED'),
            default => null,
        };

        // terms: the quotation's own, else the company's terms for its activity; one bullet per line
        $termsText = $quotation->terms ?: \App\Models\Master\QuotationTerm::forActivity($quotation->activity_id);
        $terms = collect(preg_split('/\R+/u', trim(html_entity_decode(strip_tags(preg_replace('#<(br|/p|/li|/div)\s*/?>#i', "\n", (string) $termsText))))))
            ->map(fn($t) => trim(ltrim(trim($t), '•-*·')))->filter()->values()->all();
        // term sections: the section titles print as headings, not as bullets
        $termTitles = collect($quotation->termSectionsList())->pluck('title')->filter()->map(fn($t) => trim($t))->all();

        return [
            'quotation' => $quotation,
            'company' => $company,
            'currency' => $currency,
            'party' => $party,
            'partyName' => $quotation->customer_id ? ($party->name_en ?? '') : ($party->name ?? ''),
            'partyCompany' => $quotation->customer_id ? ($party->name_ar ?? null) : ($party->company_name ?? null),
            'partyAddress' => $quotation->customer_id
                ? collect([$party->address1_en ?? null, $party->city_en ?? null])->filter()->implode(', ')
                : collect([$party->address ?? null, $party->city ?? null])->filter()->implode(', '),
            'partyPhone' => $party->phone ?? null,
            'partyVat' => $quotation->customer_id ? ($party->vat_number ?? null) : null,
            'lines' => $lines,
            'optionTables' => $optionTables,
            'commonRows' => $commonRows,
            'chosenOption' => $chosen,
            'subTotal' => round($lines->sum('before_vat'), 2),
            'vatTotal' => round($lines->sum('vat'), 2),
            'grandTotal' => round($lines->sum('before_vat') + $lines->sum('vat'), 2),
            'issued' => $issued,
            'validUntil' => $validUntil,
            'watermark' => $watermark,
            'notes' => trim(strip_tags((string) $quotation->notes)),
            'terms' => $terms,
            'termTitles' => $termTitles,
            // Settings › Quotation › Bank details on the print (hidden by default)
            'bank' => \App\Services\Sales\QuotationSettings::get('bank_details', (int) $quotation->company_id) === 'show' ? \App\Models\Master\Bank::orderBy('sort')->first() : null,
            'accentColor' => '#4338ca',
        ] + $this->letterData($quotation, $company);
    }

    /**
     * What the letter print adds: the greeting / opening / closing texts, the cargo summary line, each carrier option with its facts and rate
     * sentences, the lines for every option (fixed / approx. / actual), the term sections and who prepared it.
     */
    private function letterData(Quotation $quotation, $company): array
    {
        $mode = strtolower((string) $quotation->shipment_mode);
        $mode = $mode === 'road' ? 'land' : $mode;
        $unitRows = DB::table('units')->where(fn($q) => $q->where('company_id', $quotation->company_id)->orWhereNull('company_id'))
            ->get(['id', 'unit_name', 'unit_symbol']);
        $units = $unitRows->mapWithKeys(fn($u) => [mb_strtolower($u->unit_name) => $u->unit_symbol ?: $u->unit_name]);
        $unitsById = $unitRows->mapWithKeys(fn($u) => [(int) $u->id => $u->unit_symbol ?: $u->unit_name]);
        $unitLabel = function ($unit) use ($units, $unitsById) {
            if (!filled($unit)) return null;
            // older lines kept the unit's id
            $label = (string) (is_numeric($unit) ? ($unitsById[(int) $unit] ?? null) : ($units[mb_strtolower($unit)] ?? $unit));
            if ($label === '') return null;
            return preg_match('/^[a-z]{1,4}$/', $label) ? strtoupper($label) : $label;
        };
        $place = function ($v) use ($quotation) {
            if (!filled($v) || !is_numeric($v)) return $v;
            $model = strtolower((string) $quotation->shipment_mode) === 'air' ? Airport::class : Port::class;
            return $model::whereKey($v)->value('name') ?? $v;
        };
        $amount = fn($v) => rtrim(rtrim(number_format((float) $v, 4, '.', ','), '0'), '.');

        // one charge as the sentence the customer reads: "Sea freight EXW charges from China till Jeddah port: 8080 USD / 20'"
        $sentence = function ($c) use ($unitLabel, $amount) {
            $basis = $c->basis ?: 'fixed';
            $unit = $unitLabel($c->unit);
            $vat = vatPercent($c->tax_group_code) > 0 ? ' + VAT' : '';
            if ($basis === 'actual' || (float) $c->amount_per_qty <= 0) {
                $value = 'As per actual';
            } else {
                $value = $amount($c->amount_per_qty) . ' ' . strtoupper((string) $c->currency) . ($unit ? ' / ' . $unit : '')
                    // "x 2" for counted units (containers, trucks, BLs); a per-KG / CBM / W/M rate shows only the rate, as forwarders quote it
                    . ((int) $c->qty > 1 && !in_array(strtoupper((string) $unit), ['KG', 'G', 'CBM', 'W/M', 'M3'], true) ? ' x ' . (int) $c->qty : '')
                    . ($basis === 'approx' ? ' approx.' : '') . $vat;
            }
            return ['label' => (string) $c->charge_description, 'value' => $value, 'remarks' => $c->remarks, 'basis' => $basis];
        };

        $charges = $quotation->charges->sortBy(fn($c) => [(int) $c->line_no, $c->id])->values();
        $options = $quotation->relationLoaded('options') ? $quotation->options : $quotation->options()->get();
        $isAir = $mode === 'air';
        $isLand = $mode === 'land';
        $hasEtd = $quotation->hasEtd();
        $optionBlocks = $options->map(function ($o) use ($charges, $sentence, $quotation, $place, $isAir, $isLand, $hasEtd) {
            $facts = array_filter([
                [$isAir ? 'Airline' : ($isLand ? 'Transporter' : 'Carrier'), $o->carrier],
                [$isAir ? 'AOL' : ($isLand ? 'Pickup' : 'POL'), $o->pol ? $place($o->pol) : null],
                [$isAir ? 'AOD' : ($isLand ? 'Delivery' : 'POD'), $o->pod ? $place($o->pod) : null],
                [$isLand ? 'Type of Truck/Trailer' : null, $isLand ? $o->truck_type : null],
                ['Transit Time', $o->transit_time],
                [$isLand ? 'Free Time' : 'Free time at POD', $o->free_time],
                [$hasEtd ? 'Tentative ETD' : null, $hasEtd ? $o->etd : null],
                ['Routing', $o->routing],
            ], fn($f) => $f[0] && filled($f[1]));
            return [
                'no' => (int) $o->option_no, 'primary' => (bool) $o->is_primary, 'remarks' => $o->remarks, 'facts' => array_values($facts),
                'lines' => $charges->where('option_id', $o->id)->map($sentence)->values()->all(),
            ];
        })->values()->all();

        $common = $charges->whereNull('option_id')->map($sentence)->values();
        $ownerId = $quotation->followUpOwnerId();
        $preparer = $ownerId ? \Illuminate\Support\Facades\DB::table('users')->where('company_id', $quotation->company_id)->where('id', $ownerId)->first(['name', 'email', 'phone']) : null;

        return [
            'mode' => $mode,
            'greeting' => \App\Services\Sales\QuotationSettings::text('greeting', $company->name),
            'opening' => \App\Services\Sales\QuotationSettings::text('opening', $company->name),
            'closing' => \App\Services\Sales\QuotationSettings::text('closing', $company->name),
            'openingAr' => \App\Services\Sales\QuotationSettings::text('opening_ar', $company->name_ar ?: $company->name),
            'closingAr' => \App\Services\Sales\QuotationSettings::text('closing_ar', $company->name_ar ?: $company->name),
            'signOff' => \App\Services\Sales\QuotationSettings::text('sign_off', $company->name),
            'cargoLine' => $quotation->cargoSummaryLine(),
            'route' => array_filter([$place($quotation->pol), $place($quotation->pod)]),
            'optionBlocks' => $optionBlocks,
            // no options: the carrier picked on the General tab still prints
            'headerFacts' => !$optionBlocks && filled($quotation->carrier) ? [[$isAir ? 'Airline' : ($isLand ? 'Transporter' : 'Carrier'), $quotation->carrier]] : [],
            'commonLines' => $common->where('basis', '!=', 'approx')->values()->all(),
            'approxLines' => $common->where('basis', 'approx')->values()->all(),
            'termSections' => collect($quotation->termSectionsList())->map(fn($sec) => [
                'title' => $sec['title'] ?? '',
                'items' => collect(preg_split('/\R+/u', trim(html_entity_decode(strip_tags((string) $sec['body'])))))
                    ->map(fn($t) => trim(preg_replace('/^(?:[•\-\*·▪●]|o(?=\s))\s*/u', '', trim($t))))->filter()->values()->all(),
            ])->filter(fn($sec) => $sec['items'])->values()->all(),
            'preparer' => $preparer,
        ];
    }

    /**
     * Get quotation email data
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function getQuotationEmailData($id)
    {
        $quotation = Quotation::with(['customer', 'prospect'])->findOrFail($id);

        $data = [
            'id' => $quotation->id,
            'to' => '',
            'cc' => Auth::user()->email,
            'pending' => (int) $quotation->status === QuotationEnum::PENDING->value,
        ];

        // Set recipient email based on customer or prospect
        if ($quotation->customer_id) {
            $data['to'] = $quotation->customer->email;
        } elseif ($quotation->prospect_id) {
            $data['to'] = $quotation->prospect->email;
        }

        return response()->json($data);
    }

    /**
     * Send email
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function sendEmail(Request $request)
    {
        $request->validate([
            'to' => 'required|email',
            'subject' => 'required|string',
            'body' => 'required|string',
            'quotation_id' => 'nullable|integer',
        ]);

        // "Include accept / reject link": a button to the customer's page for this quotation (only while it waits for an answer)
        $data = ['body' => $request->body, 'signature' => \App\Services\Mail\EmailSignature::forRequest($request)];
        if ($request->boolean('customer_link') && $request->filled('quotation_id')) {
            $quotation = Quotation::findOrFail((int) $request->quotation_id);
            if ((int) $quotation->status !== QuotationEnum::PENDING->value) {
                return response()->json(['success' => false, 'message' => __('Only a pending quotation can be sent with an accept / reject link.')], 422);
            }
            $data['action_url'] = \App\Http\Controllers\Crm\QuotationResponseController::urlFor($quotation);
            $data['action_label'] = 'View and accept the quotation';
        }

        // Attachments are kept on disk; the queue stores only where they are.
        $attachments = [];
        if ($request->hasFile('attachment')) {
            foreach ((array) $request->file('attachment') as $file) {
                $path = $file->store('email-attachments', 'public');
                $attachments[] = ['path' => storage_path('app/public/' . $path), 'name' => $file->getClientOriginalName(), 'mime' => $file->getClientMimeType()];
            }
        }

        // Store the email; the worker sends it within a minute.
        app(\App\Services\Mail\EmailQueueService::class)->enqueue(
            $request->to, $request->subject, 'emails.generic', $data,
            ['type' => 'quotation', 'cc' => $request->cc, 'attachments' => $attachments] + \App\Services\Mail\EmailSender::loginUser($request)
        );

        return response()->json([
            'success' => true,
            'message' => __('Email has been queued for sending.')
        ]);
    }

    /** New version of a pending / expired quotation (QTN/…-R1); the old one becomes Revised. */
    public function revise(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $request->validate(['revision_notes' => ['required', 'string', 'max:255']], [], ['revision_notes' => __('Why revise?')]);
        $new = \App\Services\Crm\QuotationRevision::create(Quotation::findOrFail($id), trim($request->input('revision_notes')));

        return response()->json([
            'status' => 'success',
            'message' => __('Revision :no created. Update the rates and save.', ['no' => $new->row_no]),
            'id' => $new->id,
            'row_no' => $new->row_no,
        ]);
    }

    /** Turn a prospect into an active customer (once) and remember the link on the prospect. */
    public function convertProspectToCustomer(int $prospectId): Customer
    {
        $prospect = Prospect::findOrFail($prospectId);
        if ($prospect->customer_id && ($existing = Customer::find($prospect->customer_id))) {
            return $existing;
        }

        $customer = new Customer();
        $customer->name_en = $prospect->name;
        $customer->name_ar = $prospect->name;
        $customer->email = $prospect->email;
        $customer->phone = $prospect->phone;
        $customer->address1_en = $prospect->address;
        $customer->city_en = $prospect->city;
        $customer->country = $prospect->country ?: 'SA';
        $customer->salesperson_id = $prospect->salesperson_id;
        $customer->rank = $prospect->rank;
        $customer->contact_person = $prospect->contact_person;
        $customer->currency = 'SAR';
        $customer->business_type = 'unregistered';
        $customer->status = \App\Enums\CustomerStatusEnum::CONFIRMED->value;
        $customer->unique_row_no = sprintf("%03d", (Customer::withTrashed()->max('unique_row_no') ?? 0) + 1);
        $customer->row_no = 'CS' . $customer->unique_row_no;
        $this->setBaseColumns($customer);
        $customer->save();

        $prospect->customer_id = $customer->id;
        $prospect->status = 'converted';
        LostDeal::clear($prospect);
        $prospect->save();

        return $customer;
    }

    /** Delete is allowed only when nothing else points at this record (see DeletionGuard). */
    public function delete($id)
    {
        $model = Quotation::findOrFail($id);
        $guard = app(\App\Services\DeletionGuard::class);
        $why = $guard->blockers('quotation', (int) $id);
        if ($why) {
            return $guard->refusal(__('quotation'), $why);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($model, $id) {
            // soft delete: containers, packages and charges stay with the quotation so it can be brought back
            if ($model->enquiry_id) {
                // the enquiry is open again once its quotation is gone
                \Illuminate\Support\Facades\DB::table('enquiries')->where('id', $model->enquiry_id)->where('status', \App\Enums\EnquiryEnum::QUOTATION->value)->update(['status' => \App\Enums\EnquiryEnum::CONFIRMED->value]);
            }
            $model->delete();
        });

        return response()->json(['status' => 'success', 'message' => __('Quotation deleted successfully')]);
    }
}

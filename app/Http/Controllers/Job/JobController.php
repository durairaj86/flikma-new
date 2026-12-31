<?php

namespace App\Http\Controllers\Job;

use App\Services\DocumentNumber;
use App\Enums\JobEnum;
use App\Http\Controllers\Controller;
use App\Models\Job\Job;
use App\Models\Job\JobClearance;
use App\Models\Job\JobContainer;
use App\Models\Job\JobPackage;
use App\Models\Master\LogisticActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class JobController extends Controller
{
    public function modal(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        $job = new Job();
        $job->clearance = new JobClearance();
        $containers = [new JobContainer()];
        $packages = [new JobPackage()];
        $polPod = preloadPOLAndPOD();
        $carriers = defaultCarriers();
        return view('modules.job.job-form', compact('job', 'containers', 'packages', 'polPod', 'carriers'));
    }

    public function edit($id)
    {
        $job = Job::with('containers', 'packages', 'clearance')->findOrFail($id);
        $containers = $job->containers && $job->containers->count() > 0 ? $job->containers : [new JobContainer()];
        $packages = $job->packages && $job->packages->count() > 0 ? $job->packages : [new JobPackage()];
        $job->clearance = $job->clearance ?: new JobClearance();
        $polPod = preloadPOLAndPOD($job->shipment_mode);
        $carriers = defaultCarriers($job->shipment_mode);
        return view('modules.job.job-form', compact('job', 'containers', 'packages', 'polPod', 'carriers'));
    }

    public function store(Request $request)
    {

        $request->merge(['customer' => decodeId($request->input('customer'))]);
        $request->merge(['salesperson_id' => decodeId($request->input('salesperson_id'))]);

        $numericArrays = [
            'quantity',
            'length',
            'width',
            'height',
            'package_weight',
            'package_volume',
            'total_weight',
            'chargeable_weight',
            'gross', 'net', 'vol', 'container_qty'
        ];

        foreach ($numericArrays as $field) {
            if ($request->has($field)) {
                $request->merge([
                    $field => collect($request->$field)->map(fn($v) => is_string($v) ? str_replace(',', '', $v) : $v
                    )->toArray(),
                ]);
            }
        }

        $validated = $request->validate([
            // General Info
            'customer' => 'required|company_exists:customers,id',
            'posting_date' => 'required|date',
            'salesperson_id' => ['nullable', 'integer', function ($attribute, $value, $fail) {
                if (!\App\Models\Master\Salesperson\Salesperson::whereKey($value)->exists()) {
                    $fail(__('Choose a salesperson from the list.'));
                }
            }],
            'services' => 'nullable|array|max:3',
            'shipping_reference_no' => 'nullable|string|max:255',
            'remarks' => 'nullable|string|max:1000',
            'requirements' => 'nullable|array',
            'requirements.*' => 'nullable|string',

            // Shipment & Cargo
            //'shipment_mode' => 'required|string',
            'activity_id' => 'required|integer',
            'cargo_type' => 'nullable|string',
            'incoterm' => 'nullable|string|max:10',
            'carrier' => 'nullable|string|max:255',
            'awb_number' => 'nullable|string|max:255',
            'hbl_number' => 'nullable|string|max:255',
            'client_ref' => 'nullable|string|max:255',
            'other_job_no' => 'nullable|string|max:50',
            // decimal(15,4) columns: text here was a 500 from MySQL ("Incorrect decimal value")
            'volume' => 'nullable|numeric|min:0|max:99999999999',
            'weight' => 'nullable|numeric|min:0|max:99999999999',
            'commodity' => 'nullable|string|max:255',
            'no_of_pieces' => 'nullable|numeric',

            // Parties
            'shipper' => 'nullable|string|max:255',
            'shipper_address' => 'nullable|string|max:1000',
            'consignee' => 'nullable|string|max:255',
            'consignee_address' => 'nullable|string|max:1000',
            'pickup_date' => 'nullable|string|max:255',
            'pickup_address' => 'nullable|string|max:1000',
            'delivery_date' => 'nullable|string|max:255',
            'delivery_address' => 'nullable|string|max:1000',

            // Routing & Schedule
            'place_of_receipt' => 'nullable|string|max:255',
            'pol' => 'nullable|string|max:255',
            'pod' => 'nullable|string|max:255',
            'place_of_delivery' => 'nullable|string|max:255',
            'final_destination' => 'nullable|string|max:255',
            'etd' => 'nullable|date',
            'eta' => 'nullable|date',
            'atd' => 'nullable|date',
            'ata' => 'nullable|date',
            'transshipment_port' => 'nullable|string|max:255',

            // Customs & Clearance
            'hs_code' => 'nullable|string|max:50',
            'declaration_no' => 'nullable|string|max:100',
            'customs_broker' => 'nullable|string|max:255',
            'port_clearance' => 'nullable|string|max:255',
            'type_of_clearance' => 'nullable|string|max:50',
            'doc_received' => 'nullable|date',
            'bl_receive_date' => 'nullable|date',
            'original_doc_received' => 'nullable|date',
            'saber_certificate_date' => 'nullable|date',
            'bayan_date' => 'nullable|date',
            'bayan_no' => 'nullable|string|max:100',
            'do_date' => 'nullable|date',
            'do_no' => 'nullable|string|max:100',
            'duty_amount' => 'nullable|numeric|min:0',
            'duty_amount_client' => 'nullable|numeric|min:0',
            'demurrage_date' => 'nullable|date',
            'do_remarks' => 'nullable|string|max:1000',
            'lab_clearance' => 'nullable|boolean',
            'inspection' => 'nullable|boolean',
            'clearance_status' => 'nullable|string|max:50',
            'clearance_date' => 'nullable|date',
            'clearance_remarks' => 'nullable|string|max:1000',

            // Containers (array validation)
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

            // Packages (array validation)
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

            // Documents (files)
            'bl_copy' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'awb_copy' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'invoice_copy' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'packing_list' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'other_docs.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);
        $this->assertPartyNotBlocked('customer', $request->input('customer'));   // no new job for a blocked customer

        $userId = Auth::id();
        /*DB::beginTransaction();
        try {*/
        $companyId = companyId();
        if ($request->filled('data-id')) {
            // update existing job
            $job = Job::findOrFail($request->input('data-id'));
        } else {
            $job = new Job();
            $prefix = 'JOB-' . date('y') . '-';
            $job->unique_row_no = DocumentNumber::next(Job::class, $prefix);
            // Same format QuotationController::convertToJob uses, so a job
            // number is consistent regardless of how the job was created.
            // The form has no row_no input, so this must be generated here
            // — it was previously read from a request field that never
            // existed, leaving every new job without a job number.
            $job->row_no = $prefix . sprintf('%04d', $job->unique_row_no);
            // status defaults to the DB literal 'pending', which every read
            // path (list/tabs/actions) fails to match against JobEnum's
            // integer values — set it explicitly so a new job is visible.
            $job->status = JobEnum::PENDING->value;

            $this->setBaseColumns($job);
        }

        $shipmentMode = LogisticActivity::activities()->where('id', $validated['activity_id'])->pluck('mode')->first();

        $job->customer_id = $validated['customer'];
        $job->posted_at = $validated['posting_date'];
        $job->salesperson_id = $validated['salesperson_id'] ?? null;
        $job->services = $validated['services'] ?? null;
        $job->shipping_ref = $validated['shipping_reference_no'] ?? null;
        $job->remarks = $validated['remarks'] ?? null;
        $job->cargo_requirements = $validated['requirements'] ?? null;

        // Shipment & Cargo
        $job->shipment_mode = $shipmentMode;
        $job->activity_id = $validated['activity_id'] ?? null;
        $job->cargo_type = $validated['cargo_type'] ?? null;
        $job->incoterm = $validated['incoterm'] ?? null;
        $job->carrier = $validated['carrier'] ?? null;
        $job->voyage_flight_no = $request['voyage_flight_no'] ?? null;
        $job->awb_number = $validated['awb_number'] ?? null;
        $job->hbl_number = $validated['hbl_number'] ?? null;
        $job->client_ref = $validated['client_ref'] ?? null;
        $job->other_job_no = $validated['other_job_no'] ?? null;
        // volume/weight are NOT NULL decimal columns (default 0); an empty
        // form field must fall back to 0, not null.
        $job->volume = $validated['volume'] ?? 0;
        $job->weight = $validated['weight'] ?? 0;
        $job->commodity = $validated['commodity'] ?? null;
        $job->no_of_pieces = $validated['no_of_pieces'] ?? null;

        // Parties
        $job->shipper = $validated['shipper'] ?? null;
        $job->shipper_address = $validated['shipper_address'] ?? null;
        $job->consignee = $validated['consignee'] ?? null;
        $job->consignee_address = $validated['consignee_address'] ?? null;
        $job->pickup_date = $validated['pickup_date'] ?? null;
        $job->pickup_address = $validated['pickup_address'] ?? null;
        $job->delivery_date = $validated['delivery_date'] ?? null;
        $job->delivery_address = $validated['delivery_address'] ?? null;

        // Routing & Schedule
        $job->place_of_receipt = $validated['place_of_receipt'] ?? null;
        $job->pol = $validated['pol'] ?? null;
        $job->pod = $validated['pod'] ?? null;
        $job->place_of_delivery = $validated['place_of_delivery'] ?? null;
        $job->final_destination = $validated['final_destination'] ?? null;
        $job->etd = $validated['etd'] ?? null;
        $job->eta = $validated['eta'] ?? null;
        $job->atd = $validated['atd'] ?? null;
        $job->ata = $validated['ata'] ?? null;
        $job->transshipment_port = $validated['transshipment_port'] ?? null;

        $job->save();

        // Customs & Clearance
        /*$clearance = new JobClearance();
        $clearance->job_id = $job->id;
        $clearance->hs_code = $validated['hs_code'] ?? null;
        $clearance->declaration_no = $validated['declaration_no'] ?? null;
        $clearance->customs_broker = $validated['customs_broker'] ?? null;
        $clearance->port_clearance = $validated['port_clearance'] ?? null;
        $clearance->type_of_clearance = $validated['type_of_clearance'] ?? null;
        $clearance->doc_received = $validated['doc_received'] ?? null;
        $clearance->bl_receive_date = $validated['bl_receive_date'] ?? null;
        $clearance->original_doc_received = $validated['original_doc_received'] ?? null;
        $clearance->saber_certificate_date = $validated['saber_certificate_date'] ?? null;
        $clearance->bayan_date = $validated['bayan_date'] ?? null;
        $clearance->bayan_no = $validated['bayan_no'] ?? null;
        $clearance->do_date = $validated['do_date'] ?? null;
        $clearance->do_no = $validated['do_no'] ?? null;
        $clearance->duty_amount = $validated['duty_amount'] ?? 0;
        $clearance->duty_amount_client = $validated['duty_amount_client'] ?? 0;
        $clearance->demurrage_date = $validated['demurrage_date'] ?? null;
        $clearance->do_remarks = $validated['do_remarks'] ?? null;
        $clearance->lab_clearance = $validated['lab_clearance'] ?? false;
        $clearance->inspection = $validated['inspection'] ?? false;
        $clearance->clearance_status = $validated['clearance_status'] ?? null;
        $clearance->clearance_date = $validated['clearance_date'] ?? null;
        $clearance->clearance_remarks = $validated['clearance_remarks'] ?? null;
        $this->setBaseColumns($clearance);
        $clearance->save();*/

        // Older jobs may have no clearance record yet, so create one instead of failing.
        $clearance = $request->filled('data-id')
            ? (JobClearance::where('job_id', $request->get('data-id'))->first() ?? new JobClearance())
            : new JobClearance();

        $clearance->hs_code = $validated['hs_code'] ?? null;
        $clearance->declaration_no = $validated['declaration_no'] ?? null;
        $clearance->customs_broker = $validated['customs_broker'] ?? null;
        $clearance->port_clearance = $validated['port_clearance'] ?? null;
        $clearance->type_of_clearance = $validated['type_of_clearance'] ?? null;
        $clearance->doc_received = $validated['doc_received'] ?? null;
        $clearance->bl_receive_date = $validated['bl_receive_date'] ?? null;
        $clearance->original_doc_received = $validated['original_doc_received'] ?? null;
        $clearance->saber_certificate_date = $validated['saber_certificate_date'] ?? null;
        $clearance->bayan_date = $validated['bayan_date'] ?? null;
        $clearance->bayan_no = $validated['bayan_no'] ?? null;
        $clearance->do_date = $validated['do_date'] ?? null;
        $clearance->do_no = $validated['do_no'] ?? null;
        $clearance->duty_amount = $validated['duty_amount'] ?? 0;
        $clearance->duty_amount_client = $validated['duty_amount_client'] ?? 0;
        $clearance->demurrage_date = $validated['demurrage_date'] ?? null;
        $clearance->do_remarks = $validated['do_remarks'] ?? null;
        $clearance->lab_clearance = $validated['lab_clearance'] ?? false;
        $clearance->inspection = $validated['inspection'] ?? false;
        $clearance->clearance_status = $validated['clearance_status'] ?? null;
        $clearance->clearance_date = $validated['clearance_date'] ?? null;
        $clearance->clearance_remarks = $validated['clearance_remarks'] ?? null;
        $clearance->posted_at = formDate($validated['posting_date']);
        $clearance->company_id = $companyId;

        $clearance->job_id = $job->id; // ensure job id is set

        $clearance->save();

        if ($request->has('container_size')) {
            $jobContainers = [];
            foreach ($request->container_size as $i => $size) {
                if (!$size) continue;
                $jobContainers[] = [
                    'job_id' => $job->id,
                    'container_size' => $size,
                    'container_number' => $request->container_no[$i] ?? null,
                    'seal_number' => $request->seal_no[$i] ?? null,
                    'gross_weight' => $request->gross[$i] ?? null,
                    'net_weight' => $request->net[$i] ?? null,
                    'volume' => $request->vol[$i] ?? null,
                    'hazardous' => $request->haz[$i] ?? 0,
                    // Newly Added Fields
                    'qty' => $request->container_qty[$i] ?? null,
                    'uom' => $request->container_uom[$i] ?? null,
                    // Updated Remarks Field
                    'remarks' => $request->container_remark[$i] ?? null,
                    'container_type' => $request->container_type[$i] ?? 'dry',
                    'user_id' => $userId,
                    'company_id' => $companyId,
                ];
            }
            // Delete existing containers for this job
            DB::table('job_containers')->where('job_id', $job->id)->delete();
            DB::table('job_containers')->insert($jobContainers);
        }

        if ($request->has('package_type')) {
            $jobPackages = [];
            foreach ($request->package_type as $i => $package_type) {
                if (!$package_type && !$request->description_goods[$i]) continue;
                $jobPackages[] = [
                    'job_id' => $job->id,
                    //'commodity_type' => $commodity,
                    'package_type' => $package_type,
                    'description_goods' => $request->description_goods[$i] ?? null,
                    //'hs_code' => $request->package_hs_code[$i] ?? null,
                    'quantity' => $request->quantity[$i] ?? null,
                    'length' => $request->length[$i] ?? null,
                    'width' => $request->width[$i] ?? null,
                    'height' => $request->height[$i] ?? null,
                    'package_weight' => $request->package_weight[$i] ?? null,
                    'total_weight' => $request->total_weight[$i] ?? null,
                    'chargeable_weight' => $request->chargeable_weight[$i] ?? null,
                    'volume' => $request->package_volume[$i] ?? null,
                    'user_id' => $userId,
                    'company_id' => $companyId,
                ];
            }
            // Delete existing packages for this job
            DB::table('job_packages')->where('job_id', $job->id)->delete();
            DB::table('job_packages')->insert($jobPackages);
        }

        $docFields = [
            'bl_copy' => 'Bill of Lading',
            'awb_copy' => 'Airway Bill',
            'invoice_copy' => 'Invoice',
            'packing_list' => 'Packing List',
        ];

        foreach ($docFields as $field => $docType) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);

                // Store file in public disk
                $path = $file->store('documents/' . $companyId . '/jobs/' . $job->id, 'public');

                // Save record
                $job->documents()->create([
                    'document_type' => $docType,
                    'file_path' => $path,
                    'file_name' => $file->getClientOriginalName(), // ✅ Original file name
                    'title' => 'job',
                    'posted_date' => now(),
                    'user_id' => $userId,
                    'company_id' => $companyId,
                ]);
            }
        }


        if ($request->hasFile('other_docs')) {
            foreach ($request->file('other_docs') as $file) {
                $path = $file->store($companyId . '/jobs/documents/' . $job->id, 'public');
                $job->documents()->create([
                    'document_type' => 'Other',
                    'file_path' => $path,
                    'title' => 'Job',
                    'posted_date' => now(),
                    'user_id' => $userId,
                    'company_id' => $companyId,
                ]);
            }
        }

        DB::commit();
        return response()->json([
            'status' => 'success',
            'job_id' => $job->id,
            'message' => __('Job saved successfully')
        ]);
        /*} catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => $e->getMessage()]);
        }*/
    }

    public function fetchAllRows(Request $request): \Illuminate\Http\JsonResponse
    {
        $filter = $request->filterData;

        // Shared filters so the tab counts always match the visible list
        // (company scoping is applied globally on the Job model).
        $applyFilters = function ($query) use ($filter) {
            $query->when(isset($filter['filter-from-date'], $filter['filter-to-date']),
                function ($query) use ($filter) {
                    $from = Carbon::parse($filter['filter-from-date'])->startOfDay();
                    $to = Carbon::parse($filter['filter-to-date'])->addDay()->startOfDay();

                    $query->where('posted_at', '>=', $from)
                        ->where('posted_at', '<', $to);
                }
            )
            ->when($filter['customers'] ?? null, function ($query, $customers) {
                $query->whereIn('customer_id', decodeIds($customers));
            })
            ->when($filter['filter_carrier'] ?? null, function ($query, $carrier) {
                $query->where('carrier', 'like', "%{$carrier}%");
            })
            ->when($filter['filter-pol'] ?? null, function ($query, $pol) {
                $query->where('pol', 'like', "%{$pol}%");
            })
            ->when($filter['filter-pod'] ?? null, function ($query, $pod) {
                $query->where('pod', 'like', "%{$pod}%");
            })
            ->when($filter['mode'] ?? null, function ($query, $mode) {
                if (in_array($mode, ['fcl', 'lcl'])) {
                    $ids = LogisticActivity::activities()->filter(fn($a) => stripos($a->name, $mode) !== false)->pluck('id');
                    $query->whereIn('activity_id', $ids->all() ?: [0]);
                } elseif ($mode === 'sea') {
                    $query->whereRaw("LOWER(shipment_mode) IN ('sea','ocean')");
                } elseif ($mode === 'air') {
                    $query->whereRaw("LOWER(shipment_mode) = 'air'");
                } elseif ($mode === 'road') {
                    $query->whereRaw("LOWER(shipment_mode) IN ('road','land','truck','trucking')");
                }
            })
            ->when($filter['quick'] ?? null, function ($query, $quick) {
                $ids = \App\Services\Job\JobInsights::buckets()[$quick] ?? [];
                $query->whereIn('jobs.id', $ids ?: [0]);
            });
        };

        $rows = Job::withTrashed()->select(
            'jobs.id as id',
            'jobs.row_no as row_no',
            'customer_id',
            'posted_at',
            'services',
            'shipment_mode',
            'activity_id',
            'pol',
            'pod',
            'eta',
            'etd',
            'ata',
            'atd',
            'commodity',
            'awb_number',
            'hbl_number',
            'shipping_ref',
            'carrier',
            'shipper',
            'consignee',
            'incoterm',
            'place_of_receipt',
            'place_of_delivery',
            'final_destination',
            'weight',
            'volume',
            'no_of_pieces',
            'pickup_date',
            'delivery_date',
            'remarks',
            // Clearance fields stored directly on jobs
            'doc_received',
            'bl_receive_date',
            'bayan_date',
            'bayan_no',
            'do_date',
            'do_no',
            'demurrage_date',
            'hs_code',
            'declaration_no',
            'salesperson_id',
            'jobs.created_by as created_by',
            'jobs.company_id as company_id',
            'jobs.updated_at as updated_at',
            'jobs.status as status',
            'invoice_json',
            // Correlated subquery (not a join) — jobs and quotations share many
            // unqualified column names above (pol, pod, customer_id, ...), so a
            // leftJoin here would make those ambiguous.
            DB::raw('(SELECT quotations.row_no FROM quotations WHERE quotations.id = jobs.quotation_id AND quotations.deleted_at IS NULL) AS linked_quotation_no'),
        )->with('customer:id,name_en,name_ar,email,phone', 'invoices', 'milestones', 'containers:id,job_id,container_number,container_no,discharged_at,returned_at,free_days', 'clearance:id,job_id,clearance_status,clearance_date,updated_at')->withCount(['containers', 'documents'])
            ->where('jobs.status', JobEnum::fromName($request->tab))
            ->tap($applyFilters)
            ->when(($filter['sort'] ?? '') === 'eta', fn($q) => $q->orderByRaw("(jobs.eta IS NULL OR jobs.eta = '') asc")->orderBy('jobs.eta'))
            ->when(($filter['sort'] ?? '') === 'oldest', fn($q) => $q->orderBy('jobs.id'))
            ->when(($filter['sort'] ?? '') === 'job', fn($q) => $q->orderBy('jobs.row_no'))
            ->when(!in_array($filter['sort'] ?? '', ['eta', 'oldest', 'job']), fn($q) => $q->orderByDesc('jobs.id'));

        $owners = \App\Models\User::withoutGlobalScopes()->where("company_id", companyId())->pluck("name", "id");

        // Counts per status using the same filters as the list
        $statusCounts = Job::withTrashed()->select('jobs.status', DB::raw('COUNT(*) as total'))
            ->tap($applyFilters)
            ->groupBy('jobs.status')
            ->pluck('total', 'status')
            ->toArray();

        // Normalize counts for all statuses
        $allCounts = [];
        foreach (JobEnum::cases() as $status) {
            $allCounts[$status->name] = $statusCounts[$status->value] ?? 0;
        }

        $activity = LogisticActivity::activities();
        return DataTables::eloquent($rows)
            ->filter(function ($query) use ($request) {
                // Search the things people actually quote: job no, customer, B/L, AWB, references, container numbers.
                $term = trim((string) ($request->input('search.value') ?? ''));
                if ($term === '') return;
                $query->where(function ($w) use ($term) {
                    $like = "%{$term}%";
                    $w->where('jobs.row_no', 'like', $like)->orWhere('hbl_number', 'like', $like)->orWhere('awb_number', 'like', $like)
                        ->orWhere('shipping_ref', 'like', $like)->orWhere('client_ref', 'like', $like)->orWhere('carrier', 'like', $like)
                        ->orWhere('shipper', 'like', $like)->orWhere('consignee', 'like', $like)->orWhere('commodity', 'like', $like)
                        ->orWhereHas('customer', fn($q) => $q->where('name_en', 'like', $like))
                        ->orWhereHas('containers', fn($q) => $q->where('container_number', 'like', $like)->orWhere('container_no', 'like', $like));
                });
            })
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'data-name' => fn($model) => $model->row_no,
                'data-title' => fn($model) => $model->row_no,
                'class' => 'row-item',
                'id' => fn($model) => 'job-' . strtolower($model->row_no ?? $model->id),
            ])
            ->editColumn('services', fn($model) => getSelectedServices($model->services, true))
            ->editColumn('created_at', fn($model) => Carbon::parse($model->created_at)->format('d-m-Y'))
            ->editColumn('eta', fn($model) => filled($model->eta) ? Carbon::parse($model->eta)->translatedFormat('d-M-Y') : '')
            ->editColumn('etd', fn($model) => filled($model->etd) ? Carbon::parse($model->etd)->translatedFormat('d-M-Y') : '')
            ->editColumn('ata', fn($model) => filled($model->ata) ? Carbon::parse($model->ata)->translatedFormat('d-M-Y') : '')
            ->editColumn('atd', fn($model) => filled($model->atd) ? Carbon::parse($model->atd)->translatedFormat('d-M-Y') : '')
            ->editColumn('doc_received',   fn($m) => filled($m->doc_received)   ? Carbon::parse($m->doc_received)->translatedFormat('d-M-Y')   : '')
            ->editColumn('bl_receive_date',fn($m) => filled($m->bl_receive_date)? Carbon::parse($m->bl_receive_date)->translatedFormat('d-M-Y'): '')
            ->editColumn('bayan_date',     fn($m) => filled($m->bayan_date)     ? Carbon::parse($m->bayan_date)->translatedFormat('d-M-Y')     : '')
            ->editColumn('do_date',        fn($m) => filled($m->do_date)        ? Carbon::parse($m->do_date)->translatedFormat('d-M-Y')        : '')
            ->editColumn('demurrage_date', fn($m) => filled($m->demurrage_date) ? Carbon::parse($m->demurrage_date)->translatedFormat('d-M-Y') : '')
            // Flat keys for column settings (computed / relation-based)
            ->addColumn('customer_name',   fn($model) => $model->customer?->name_en ?? '')
            ->addColumn('activity_name',   fn($model) => $activity->where('id', $model->activity_id)->pluck('name')->first() ?? '')
            ->addColumn('clearance_status',fn($model) => $model->clearance?->clearance_status ?? '')
            ->addColumn('clearance_date',  fn($model) => $model->clearance?->clearance_date ? Carbon::parse($model->clearance->clearance_date)->translatedFormat('d-M-Y') : '')
            ->addColumn('health', fn($m) => $m->status === 1 ? \App\Services\Job\JobInsights::health($m) : null)
            ->addColumn('progress', fn($m) => \App\Services\Job\JobInsights::progress($m))
            ->addColumn('billing', fn($m) => \App\Services\Job\JobInsights::billing($m))
            ->addColumn('owner', fn($m) => $owners[$m->salesperson_id ?: $m->created_by] ?? '')
            ->addColumn('cargo', fn($m) => [
                'commodity' => $m->commodity, 'weight' => (float)$m->weight, 'volume' => (float)$m->volume,
                'pieces' => $m->no_of_pieces, 'containers' => $m->containers_count, 'incoterm' => $m->incoterm ?: $m->incoterms,
            ])
            ->addColumn('customs', fn($m) => [
                'status' => $m->clearance?->clearance_status, 'bayan_no' => $m->bayan_no, 'do_no' => $m->do_no,
            ])
            ->addColumn('delivery', fn($m) => filled($m->delivery_date) ? Carbon::parse($m->delivery_date)->translatedFormat('d-M-Y') : '')
            // delivery date passed while the job is still open: the card shows it in red
            ->addColumn('delivery_late', fn($m) => filled($m->delivery_date) && (int) $m->status === 1 && Carbon::parse($m->delivery_date)->endOfDay()->isPast())
            // when the job was last touched: whole days (the card says "Today" / "3d ago") and the exact time for the hover
            ->addColumn('updated', fn($m) => $m->updated_at ? [
                'days' => (int) abs(now()->startOfDay()->diffInDays(Carbon::parse($m->updated_at)->startOfDay())),
                'at' => Carbon::parse($m->updated_at)->translatedFormat('d-M-Y H:i'),
            ] : null)
            ->addColumn('value', fn($m) => (float)$m->grand_total ? number_format($m->grand_total, 2) . ' ' . $m->currency : '')
            ->addColumn('refs', fn($m) => [
                'bl' => $m->hbl_number, 'awb' => $m->awb_number, 'ref' => $m->shipping_ref ?: $m->client_ref,
                'containers' => $m->containers->map(fn($x) => $x->container_number ?: $x->container_no)->filter()->values()->take(3)->all(),
                'container_count' => $m->containers_count,
            ])
            ->addColumn('money', fn($m) => $m->invoice_json['money'] ?? null)
            ->addColumn('detention', function ($m) {
                // Worst container still out: in detention, ending soon, or free days left.
                $worst = null;
                foreach ($m->containers as $x) {
                    if (!$x->discharged_at || $x->returned_at) continue;
                    $f = \App\Http\Controllers\Job\DemurrageController::figures($x, 0);
                    if (!$worst || $f['left'] < $worst['left']) $worst = $f;
                }
                return $worst ? ['state' => $worst['state'], 'left' => $worst['left'], 'over' => $worst['over']] : null;
            })
            ->addColumn('route_from', fn($m) => $m->pol_name ?: $m->pol)
            ->addColumn('route_to', fn($m) => $m->pod_name ?: $m->pod)
            // country of the POL / POD, for the flag next to each city (App\Services\Job\PortCountry)
            ->addColumn('pol_cc', fn($m) => \App\Services\Job\PortCountry::iso($m->pol))
            ->addColumn('pod_cc', fn($m) => \App\Services\Job\PortCountry::iso($m->pod))
            ->addColumn('invoices', fn($model) => [
                'draft'    => $model->invoices->where('status', 1)->count(),
                'approved' => $model->invoices->where('status', 3)->count(),
            ])
            ->rawColumns(['status'])
            ->with(['statusCounts' => $allCounts])
            ->toJson();
    }

    /** Counts and the jobs that need attention, for the panel above the list. */
    public function insights(): \Illuminate\Http\JsonResponse
    {
        return response()->json(\App\Services\Job\JobInsights::snapshot());
    }

    /** Free-text question about the open jobs, answered by the AI assistant. */
    public function ask(Request $request, \App\Services\GeminiService $gemini): \Illuminate\Http\JsonResponse
    {
        $q = trim((string)$request->input('question'));
        if ($q === '') {
            return response()->json(['status' => 'error', 'message' => __('Type a question first.')], 422);
        }
        $context = \App\Services\Job\JobInsights::context();
        $prompt = "You are the operations assistant of a freight forwarding company. Today is " . today()->format('d M Y') . ".\n"
            . "Below are the company's open jobs, one per line (job no | customer | mode | route | carrier | dates | health | progress | billing).\n"
            . "Answer the question using ONLY these jobs. Be short and practical: plain sentences or a short list, mention job numbers, say what to do next. "
            . "If the answer is not in the data, say so. Do not invent data.\n\nJOBS:\n" . ($context ?: '(no open jobs)') . "\n\nQUESTION: " . mb_substr($q, 0, 500);
        $answer = $gemini->generateResponse($prompt, false, 0.3, 'job_assistant');
        if (!$answer) {
            return response()->json(['status' => 'error', 'message' => __('The AI assistant is not available right now. Please try again in a moment.')], 503);
        }

        return response()->json(['status' => 'success', 'answer' => trim($answer)]);
    }

    public function actions($id)
    {
        $job = Job::select(
            'id',
            'row_no',
            'status'
        )->withTrashed()->findOrFail($id);
        $contextMenu = collect([]);
        $edit = $delete = [];

        if ($job->status === JobEnum::PENDING->value || $job->status === JobEnum::COMPLETED->value) {
            $contextMenu->push([
                'label' => __('Invoice'),
                'type' => 'submenu',
                'separator' => 'after',
                'icon' => 'move_to',
                'items' => [
                    ...(\App\Models\Job\CostSheet::enabled() && userCan('finances.cost-sheets', 'view') ? [[
                        'label' => __('Cost Sheet'),
                        'code' => '01CSVW',
                        'id' => 'cost_sheet',
                        'data-id' => $job->id,
                        'icon' => 'view',
                    ]] : []),
                    [
                        'label' => __('Customer Invoice'),
                        'code' => '01CSBK',
                        'id' => 'customer_invoice',
                        'data-id' => $job->id,
                        'data-value' => '/invoice/customer/list/' . encodeId($job->id),
                        'icon' => 'customer_invoice'
                    ],
                    [
                        'label' => __('Supplier Invoice'),
                        'code' => '01CSRJ',
                        'id' => 'supplier_invoice',
                        'class' => 'supplier_invoice',
                        'data-id' => $job->id,
                        'data-value' => '/invoice/supplier/list/' . encodeId($job->id),
                        'icon' => 'supplier_invoice'
                    ],
                    [
                        'label' => __('Proforma Invoice'),
                        'code' => '01CSRJ',
                        'id' => 'proforma_invoice',
                        'class' => 'proforma_invoice',
                        'data-id' => $job->id,
                        'data-value' => '/invoice/proforma/list/' . encodeId($job->id),
                        'icon' => 'proforma_invoice'
                    ]
                ]
            ]);
        }

        if ($job->status === JobEnum::PENDING->value) {
            $contextMenu->push([
                'label' => __('Move to'),
                'type' => 'submenu',
                'separator' => 'after',
                'icon' => 'move_to',
                'items' => [
                    [
                        'label' => __('Completed'),
                        'code' => '01CSBK',
                        'id' => 'row_completed',
                        'data-id' => $job->id,
                        'data-value' => JobEnum::COMPLETED->value,
                        'icon' => 'confirmed'
                    ],
                    [
                        'label' => __('Cancelled'),
                        'code' => '01CSRJ',
                        'id' => 'row_rejected',
                        'class' => 'row_rejected',
                        'data-id' => $job->id,
                        'data-value' => JobEnum::CANCELLED->value,
                        'icon' => 'rejected'
                    ]
                ]
            ]);
        } elseif ($job->status === JobEnum::fromName('completed')) {
            $edit = [
                'label' => __('Edit'),
                'code' => '01CSED',
                'id' => 'row_edit',
                'class' => 'row_edit',
                'data-id' => $job->id,
                'type' => 'item',
                'icon' => 'edit'
            ];
        }

        if ($job->status === JobEnum::PENDING->value) {
            $edit = [
                'label' => __('Edit'),
                'code' => '01CSED',
                'id' => 'row_edit',
                'class' => 'row_edit',
                'data-id' => $job->id,
                'type' => 'item',
                'icon' => 'edit'
            ];
            $delete = [
                'label' => __('Delete'),
                'code' => '01CSED',
                'id' => 'row_delete',
                'class' => 'row_delete',
                'data-id' => $job->id,
                'type' => 'item',
                'icon' => 'delete'
            ];
            $contextMenu->push([
                'label' => __('Send Email'),
                'code' => '01CSEM',
                'id' => 'row_email',
                'data-id' => $job->id,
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
            'data-id' => $job->id,
            'type' => 'item',
            'icon' => 'print',
            'onclick' => 'JOB.printPreview(' . $job->id . ')',
            //'separator' => 'before',
        ]);
        if ($job->status === JobEnum::PENDING->value) {
            $contextMenu->push([
                'label' => __('Update Tracking'),
                'code' => '01CSVW',
                'id' => 'row_tracking',
                'class' => 'row_tracking',
                'data-id' => $job->id,
                'type' => 'item',
                'icon' => 'view',
            ]);
        }
        $contextMenu->push([
            'label' => __('View'),
            'code' => '01CSVW',
            'id' => 'row_view',
            'class' => 'row_view',
            'data-id' => $job->id,
            'type' => 'item',
            'icon' => 'view',
            //'separator' => 'before',
        ]);
        if ($job->status === JobEnum::PENDING->value) {
            $contextMenu->push([
                'label' => __('Actions'),
                'type' => 'submenu',
                'icon' => 'action',
                'items' => [$edit, $delete]
            ]);
        } elseif ($job->status === JobEnum::COMPLETED->value) {
            $contextMenu->push([
                'label' => __('Actions'),
                'type' => 'submenu',
                'icon' => 'action',
                'items' => [$edit]
            ]);
        }
        return response()->json($contextMenu->values());
    }

    public function updateStatus($id, $status): \Illuminate\Http\JsonResponse
    {
        $job = Job::findOrFail($id);
        $job->status = $status;
        $job->save();

        return response()->json([
            'status' => 'success',
            'message' => __('Job status updated successfully!'),
            'data' => [
                'id' => $job->id,
                'status' => $job->status,
            ],
        ]);
    }

    public function overview($id)
    {
        $job = Job::with(['customer', 'containers', 'packages', 'activity'])->withTrashed()->findOrFail($id);
        return view('modules.job.view-overview', compact('job'));
    }

    public function overviewDrawer($id)
    {
        $job = Job::with(['customer', 'containers', 'packages', 'activity', 'documents', 'clearance', 'quotation'])
            ->withTrashed()
            ->findOrFail($id);

        $fin = \App\Services\Job\JobFinancials::collect($job);
        [$activity, $history] = $this->jobHistory($job);

        return view('modules.job.view-overview-drawer', compact('job', 'fin', 'activity', 'history'));
    }

    /** Who created / last changed the job, and every change to it in plain words (newest first), from its log entries. */
    private function jobHistory(Job $job): array
    {
        $logs = \App\Models\Log\LogHistory::where('company_id', $job->company_id)->where('loggable_type', Job::class)
            ->where('loggable_id', $job->id)->orderByDesc('id')->limit(300)->get();
        $skip = ['updated_at', 'created_at', 'updated_by', 'user_id', 'company_id', 'unique_row_no', 'invoice_json', 'tracking_token', 'base_grand_total',
            'base_paid_amount', 'paid_amount', 'grand_total', 'is_currency_locked', 'currency_locked_at', 'currency_locked_by', 'deleted_at', 'id'];
        $ids = fn ($field) => $logs->flatMap(fn ($l) => [$l->changes['old'][$field] ?? null, $l->changes['new'][$field] ?? null])->filter()->unique();
        $names = [
            'customer_id' => \App\Models\Customer\Customer::whereIn('id', $ids('customer_id'))->pluck('name_en', 'id'),
            'activity_id' => \Illuminate\Support\Facades\DB::table('logistic_activities')->whereIn('id', $ids('activity_id'))
                ->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->pluck('name', 'id'),
            'salesperson_id' => \Illuminate\Support\Facades\DB::table('users')->where('company_id', companyId())->whereIn('id', $ids('salesperson_id'))->pluck('name', 'id'),
            'prepared_by' => \Illuminate\Support\Facades\DB::table('users')->where('company_id', companyId())->whereIn('id', $ids('prepared_by'))->pluck('name', 'id'),
        ];
        $dates = ['eta', 'etd', 'ata', 'atd', 'pickup_date', 'delivery_date', 'job_date', 'posted_at', 'bayan_date', 'do_date', 'bl_receive_date', 'doc_received',
            'original_doc_received', 'saber_certificate_date', 'demurrage_date'];
        $statuses = ['1' => __('Pending'), '2' => __('Completed'), '3' => __('Cancelled'), '4' => __('Trashed')];
        $labels = ['pol' => __('POL'), 'pod' => __('POD'), 'eta' => __('ETA'), 'etd' => __('ETD'), 'ata' => __('ATA (Actual)'), 'atd' => __('ATD (Actual)'),
            'hbl_number' => __('B/L No'), 'awb_number' => __('AWB No'), 'customer_id' => __('Customer'), 'activity_id' => __('Department'), 'row_no' => __('Job No'),
            'salesperson_id' => __('Salesperson'), 'prepared_by' => __('Prepared By'), 'client_ref' => __('Customer Reference'), 'voyage_flight_no' => __('Vessel / Flight No'),
            'other_job_no' => __('Other Job No.'), 'no_of_pieces' => __('No. of Pieces')];
        $value = function ($field, $v) use ($names, $dates, $statuses) {
            if ($v === null || $v === '' || $v === '[]') return '—';
            if (isset($names[$field])) return $names[$field][$v] ?? '#' . $v;
            if ($field === 'status') return $statuses[(string) (int) $v] ?? (string) $v;
            if ($field === 'services') {   // stored as JSON text in the log, e.g. ["1","2"]
                $list = is_array($v) ? $v : (json_decode((string) $v, true) ?: []);
                try { return $list ? services($list) : '—'; } catch (\Throwable) { return (string) $v; }
            }
            if (in_array($field, $dates, true)) { try { return Carbon::parse($v)->format('d-m-Y'); } catch (\Throwable) { return (string) $v; } }
            if (is_array($v)) return implode(', ', $v);
            return \Illuminate\Support\Str::limit((string) $v, 120);
        };

        $history = [];
        $created = null;
        foreach ($logs as $log) {
            $new = $log->changes['new'] ?? [];
            $old = $log->changes['old'] ?? [];
            $items = [];
            if ($log->action === 'created') {
                $created ??= $log;
                $title = __('Job created');
            } elseif ($log->action === 'deleted') {
                $title = __('Deleted');
            } else {
                $title = isset($new['status']) ? __('Status') . ': ' . $value('status', $new['status']) : __('Job updated');
                foreach ($new as $field => $nv) {
                    if (in_array($field, $skip, true) || $field === 'status') continue;
                    $was = $value($field, $old[$field] ?? null);
                    $now = $value($field, $nv);
                    if ($was !== $now) $items[] = ['field' => $labels[$field] ?? __(\Illuminate\Support\Str::headline($field)), 'old' => $was, 'new' => $now];
                }
                if (!$items && !isset($new['status'])) continue;
            }
            $history[] = ['at' => $log->created_at, 'by' => $log->user_id['name'] ?? '—', 'title' => $title, 'items' => $items];
        }
        $userName = fn ($id) => $id ? \Illuminate\Support\Facades\DB::table('users')->where('company_id', companyId())->where('id', $id)->value('name') : null;
        $activity = [
            'created' => [$created?->created_at ?? $job->created_at, $created?->user_id['name'] ?? $userName($job->created_by ?? null)],
            'updated' => [$logs->first()?->created_at ?? $job->updated_at, $logs->first()?->user_id['name'] ?? $userName($job->updated_by ?? null)],
            'status' => $statuses[(string) (int) $job->status] ?? '—',
        ];

        return [$activity, $history];
    }

    public function delete($id)
    {
        $job = Job::findOrFail($id);
        $guard = app(\App\Services\DeletionGuard::class);
        $why = $guard->blockers('job', (int) $id);
        if ($why) {
            return $guard->refusal(__('job'), $why);
        }
        $job->update(['status' => 4]);
        $job->delete();

        return response()->json([
            'status' => 'success',
            'message' => __('Job deleted successfully!'),
        ]);
    }

    public function print($id)
    {
        return view('modules.job.job-print', $this->printData($this->allPrint($id)));
    }

    /**
     * Everything the job print shows (the quotation print's layout): customer, job details, and titled sections of label / value
     * pairs (routing, cargo, customs) with their Arabic labels. Empty values are left out; a section with nothing in it is not printed.
     */
    public function printData(Job $job): array
    {
        $customer = $job->customer;
        $clearance = $job->clearance;
        $date = fn($v) => showDate($v);
        $num = fn($v, $dec, $unit) => (float) $v ? number_format((float) $v, $dec) . ' ' . $unit : null;
        // customs details live on the job and on its clearance record: the clearance record wins where it has a value
        $cl = fn($field) => $clearance->{$field} ?? $job->{$field} ?? null;
        $mode = shipmentMode()[$job->shipment_mode] ?? ucfirst((string) $job->shipment_mode);
        $statusLabel = JobEnum::tryFrom((int) $job->status)?->label();

        $sections = [
            [['Shipment Routing', 'مسار الشحنة'], [
                ['Shipper', 'الشاحن', $job->shipper],
                ['Consignee', 'المرسل إليه', $job->consignee],
                ['Place of Receipt', 'مكان الاستلام', $job->place_of_receipt],
                ['POL', 'ميناء التحميل', $job->pol],
                ['POD', 'ميناء التفريغ', $job->pod],
                ['Place of Delivery', 'مكان التسليم', $job->place_of_delivery],
                ['Final Destination', 'الوجهة النهائية', $job->final_destination],
                ['Transshipment Port', 'ميناء المسافنة', $job->transshipment_port],
                ['ETD', 'موعد المغادرة', $date($job->etd)],
                ['ETA', 'موعد الوصول', $date($job->eta)],
                ['ATD', 'المغادرة الفعلية', $date($job->atd)],
                ['ATA', 'الوصول الفعلي', $date($job->ata)],
                ['Delivery', 'التسليم', $date($job->delivery_date)],
                ['Incoterm', 'شروط التسليم', $job->incoterm ?: $job->incoterms],
                ['Carrier', 'الناقل', $job->carrier],
                ['Voyage / Flight No', 'رقم الرحلة', $job->voyage_flight_no],
            ]],
            [['Cargo Details', 'تفاصيل البضاعة'], [
                ['Commodity', 'السلعة', $job->commodity],
                ['Cargo Type', 'نوع الشحنة', $job->cargo_type],
                ['No. of Pieces', 'عدد القطع', $job->no_of_pieces],
                ['Weight', 'الوزن', $num($job->weight, 2, 'kg')],
                ['Volume', 'الحجم', $num($job->volume, 3, 'CBM')],
                ['House B/L No', 'رقم بوليصة الشحن', $job->hbl_number],
                ['AWB No', 'رقم بوليصة الشحن الجوي', $job->awb_number],
                ['Shipping Reference', 'مرجع الشحن', $job->shipping_ref],
                ['Client Reference', 'مرجع العميل', $job->client_ref],
                ['Services', 'الخدمات', $job->services ? services($job->services) : null],
            ]],
            [['Customs & Clearance', 'الجمارك والتخليص'], [
                ['HS Code', 'رمز النظام المنسق', $cl('hs_code')],
                ['Declaration No', 'رقم البيان', $cl('declaration_no')],
                ['Customs Broker', 'المخلص الجمركي', $cl('customs_broker')],
                ['Port Clearance', 'ميناء التخليص', $cl('port_clearance')],
                ['Bayan No', 'رقم البيان الجمركي', $cl('bayan_no')],
                ['Bayan Date', 'تاريخ البيان الجمركي', $date($cl('bayan_date'))],
                ['D.O No', 'رقم إذن التسليم', $cl('do_no')],
                ['D.O Date', 'تاريخ إذن التسليم', $date($cl('do_date'))],
                ['Clearance Status', 'حالة التخليص', $clearance->clearance_status ?? null],
                ['Clearance Date', 'تاريخ التخليص', $date($clearance->clearance_date ?? null)],
                ['Duty Amount', 'قيمة الرسوم', (float) $cl('duty_amount') ? number_format((float) $cl('duty_amount'), 2) : null],
            ]],
        ];
        $sections = collect($sections)
            ->map(fn($s) => [$s[0], array_values(array_filter($s[1], fn($p) => filled($p[2])))])
            ->filter(fn($s) => $s[1])->values()->all();

        return [
            'job' => $job,
            'company' => authUserCompany(),
            'partyName' => $customer->name_en ?? '',
            'partyCompany' => $customer->name_ar ?? null,
            'partyAddress' => collect([$customer->address1_en ?? null, $customer->city_en ?? null])->filter()->implode(', '),
            'partyPhone' => $customer->phone ?? null,
            'partyVat' => $customer->vat_number ?? null,
            'jobDetails' => [
                ['Job Date', 'تاريخ المهمة', $date($job->posted_at)],
                ['Salesperson', 'مندوب المبيعات', \App\Models\User::withoutGlobalScopes()->find($job->salesperson_id ?: $job->created_by)?->name],
                ['Department', 'القسم', $job->activity->name ?? null],
                ['Shipment Mode', 'نوع الشحن', $mode],
                ['Status', 'الحالة', $statusLabel],
            ],
            'statusLabel' => $statusLabel,
            'sections' => $sections,
            'watermark' => (int) $job->status === JobEnum::CANCELLED->value ? __('CANCELLED') : null,
            'accentColor' => '#4338ca',
        ];
    }

    public function allPrint($id)
    {
        return Job::with('containers', 'packages', 'customer', 'activity', 'clearance', 'documents')->withTrashed()->findOrFail($id);
    }
}

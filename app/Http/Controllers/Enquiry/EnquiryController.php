<?php

namespace App\Http\Controllers\Enquiry;

use App\Enums\EnquiryEnum;
use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Enquiry\Enquiry;
use App\Models\Enquiry\EnquirySub;
use App\Models\Master\LogisticActivity;
use App\Services\Crm\LostDeal;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Yajra\DataTables\Facades\DataTables;

class EnquiryController extends Controller
{
    public function modal(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        $enquiry = new Enquiry();
        $polPod = preloadPOLAndPOD();
        return view('modules.enquiry.enquiry-form', compact('polPod', 'enquiry'));
    }

    public function edit($id)
    {
        $enquiry = Enquiry::findOrFail($id);
        $polPod = preloadPOLAndPOD($enquiry->shipment_type);

        return view('modules.enquiry.enquiry-form', compact('polPod', 'enquiry'));
    }

    public function store(Request $request)
    {
        // a value that is not an id (the "+ Add New Prospect" option __new__, a stale hash) becomes -1: the rules below then
        // answer "invalid" (422) instead of decodeId()'s 404
        foreach (['customer', 'prospect', 'salesperson_id'] as $key) {
            try {
                $request->merge([$key => decodeId($request->input($key))]);
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException|\InvalidArgumentException) {
                $request->merge([$key => -1]);
            }
        }
        // Validate request
        $validated = $request->validate([
            'customer' => 'nullable|required_without:prospect|company_exists:customers,id',

            // Prospect (required when customer is NOT selected)
            'prospect' => 'nullable|required_without:customer|company_exists:prospects,id',

            'company' => 'nullable|string|max:255',

            'shipment_category' => 'required|in:container,package',
            'pickup_date' => 'nullable|date',
            'expiry_date' => 'nullable|date|after_or_equal:pickup_date',
            'weight' => 'nullable|numeric|min:0',
            'volume' => 'nullable|numeric|min:0',
            'pol' => 'required|string|max:100',
            'pod' => 'required|string|max:100',
            'remark' => 'nullable|string',
            'handled_by' => 'nullable|integer',
            'approx_cost' => 'nullable|numeric|min:0|max:9999999999',
            'approx_selling' => 'nullable|numeric|min:0|max:9999999999',
            // an activity this company can use (its own or a shared one): it gives the enquiry its mode
            'activity_id' => ['required', 'string', function ($attribute, $value, $fail) {
                if (!LogisticActivity::whereKey((int) $value)->whereNotNull('mode')->exists()) {
                    $fail(__('Choose an activity from the list.'));
                }
            }],
            // the dropdown lists the Salesperson master (x-common.salesperson), as on customers, prospects and quotations
            'salesperson_id' => ['nullable', function ($attribute, $value, $fail) {
                if (!\App\Models\Master\Salesperson\Salesperson::whereKey((int) $value)->exists()) {
                    $fail(__('Choose a salesperson from the list.'));
                }
            }],
            // optional details (an enquiry email carries them)
            'reference_no' => 'nullable|string|max:60',
            'commodity' => 'nullable|string|max:191',
            'service_type' => 'nullable|in:door_to_door,door_to_port,port_to_door,port_to_port',
            'origin_city' => 'nullable|string|max:100',
            'destination_city' => 'nullable|string|max:100',
        ], [], [
            'customer' => __('Customer'), 'prospect' => __('Prospect'), 'shipment_category' => __('Shipment category'), 'pol' => __('POL'),
            'pod' => __('POD'), 'activity_id' => __('Activity'), 'salesperson_id' => __('Salesperson'), 'pickup_date' => __('Pickup date'),
            'expiry_date' => __('Expiry date'), 'reference_no' => __('Reference no.'), 'commodity' => __('Commodity'),

            /*'container_number.*' => 'required_if:shipment_category,container|string|max:50',
            'container_type.*' => 'required_if:shipment_category,container|string|max:50',
            'container_size.*' => 'required_if:shipment_category,container|string|max:50',
            'container_quantity.*' => 'required_if:shipment_category,container|integer|min:1',

            'package_type.*' => 'required_if:shipment_category,package|string|max:50',
            'length.*' => 'required_if:shipment_category,package|numeric|min:0',
            'width.*' => 'required_if:shipment_category,package|numeric|min:0',
            'height.*' => 'required_if:shipment_category,package|numeric|min:0',
            'weight.*' => 'required_if:shipment_category,package|numeric|min:0',*/
        ]);
        $this->assertPartyNotBlocked('customer', $request->input('customer'));   // no new enquiry for a blocked customer


        /*if ($request->filled('customer')) {
            $enquiryCustomer = Customer::findOrFail($request->customer);
        }*/

        $enquiryData = [
            'shipment_mode' => LogisticActivity::activities($request->activity_id)->pluck('mode')->first(),
            'shipment_category' => $request->shipment_category,
            'services' => $request->services,
            'pickup_date' => $request->pickup_date,
            'expiry_date' => $request->expiry_date,
            'weight' => $request->weight,
            'volume' => $request->volume,
            'pol' => $request->pol,
            'origin_city' => $request->origin_city ?: null,
            'pod' => $request->pod,
            'destination_city' => $request->destination_city ?: null,
            'reference_no' => $request->reference_no ?: null,
            'commodity' => $request->commodity ?: null,
            'service_type' => $request->service_type ?: null,
            'remark' => $request->remark,
            'salesperson_id' => $request->salesperson_id,
            'activity_id' => $request->activity_id,
            'customer_id' => $request->customer,
            'prospect_id' => $request->prospect,
            'shipper' => $request->shipper,
            'place_of_receipt' => $request->place_of_receipt,
            'incoterm' => $request->incoterm,
            // the pricing executive (a user of this company) and the approximate cost / selling of the RFQ
            'handled_by' => $request->filled('handled_by') && \App\Models\User::where('company_id', companyId())->whereKey((int) $request->handled_by)->exists()
                ? (int) $request->handled_by : null,
            'approx_cost' => $request->filled('approx_cost') ? (float) $request->approx_cost : null,
            'approx_selling' => $request->filled('approx_selling') ? (float) $request->approx_selling : null,
        ];

        /*$customerData = [];
        if ($request->has('prospect_name') && $request->prospect_name != '') {
            $customerData['customer_id'] = null;
            $customerData['prospect_name'] = $request->prospect_name;
            $customerData['prospect_phone'] = $request->prospect_phone;
        } else {
            $customerData['customer_id'] = $request->customer;
            $customerData['prospect_name'] = null;
            $customerData['prospect_phone'] = null;
        }

        $enquiryData = array_merge($enquiryData, $customerData);*/

        /*DB::beginTransaction();

        try {*/
        if (isset($request['data-id']) and filled($request['data-id'])) {
            $enquiry = Enquiry::findOrFail($request->input('data-id'));
            $enquiry->update($enquiryData);
        } else {
            $extraData['unique_row_no'] = sprintf("%03d", (Enquiry::withTrashed()->max('unique_row_no') ?? 0) + 1);
            $extraData['row_no'] = 'ENQ' . $extraData['unique_row_no'];
            $extraData['user_id'] = Auth::id();
            $extraData['company_id'] = companyId();
            $enquiry = Enquiry::create(array_merge($enquiryData, $extraData));
        }

        DB::table('enquiry_subs')->where('enquiry_id', $enquiry->id)->delete();
        // 3️⃣ Insert Enquiry Items
        if ($request->shipment_category === 'container' && isset($request->container['type'])) {
            $containers = [];
            foreach ($request->container['type'] as $i => $type) {
                $containers[] = [
                    'enquiry_id' => $enquiry->id,
                    'type' => 'container',
                    'container_number' => $request->container['number'][$i] ?? null,
                    'container_type' => $type,
                    'container_size' => $request->container['size'][$i] ?? null,
                    'container_quantity' => $request->container['quantity'][$i] ?? null,
                    'container_hazardous' => $request->container['hazardous'][$i] ?? null,
                ];
            }
            DB::table('enquiry_subs')->insert($containers);
        } elseif ($request->shipment_category === 'package' && isset($request->package['type'])) {
            $packages = [];
            foreach ($request->package['type'] as $i => $type) {
                $packages[] = [
                    'enquiry_id' => $enquiry->id,
                    'type' => 'package',
                    'package_type' => $type,
                    'length' => $request->package['length'][$i] ?? null,
                    'width' => $request->package['width'][$i] ?? null,
                    'height' => $request->package['height'][$i] ?? null,
                    'weight' => $request->package['weight'][$i] ?? null,
                ];
            }
            DB::table('enquiry_subs')->insert($packages);
        }

        /*DB::commit();*/

        return response()->json([
            'status' => 'success',
            'message' => __('Enquiry saved successfully'),
            'customer_id' => $enquiry->id,
        ]);

        /*} catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => __('Failed to save enquiry: ') . $e->getMessage()
            ]);
        }*/
    }

    /**
     * The "Send Email" drawer of an enquiry: a ready subject and message asking for rates. The agents' replies are matched to the enquiry by the
     * customer's reference in the subject (see AutoMailDetector::enquiryOfAnswer), so the reference is kept in it. Written in English: it goes to partners abroad.
     */
    public function emailData($id): \Illuminate\Http\JsonResponse
    {
        $enquiry = Enquiry::findOrFail($id);

        $route = trim(($enquiry->pol ?: ($enquiry->origin_city ?: '?')) . ' > ' . ($enquiry->pod ?: ($enquiry->destination_city ?: '?')));
        $mode = trim(implode(' ', array_filter([ucfirst((string) $enquiry->shipment_mode), (string) $enquiry->shipment_category])));
        $subject = 'Rate request ' . $enquiry->row_no . ($enquiry->reference_no ? ' / ' . $enquiry->reference_no : '') . ' - ' . $route . ($mode ? ' (' . $mode . ')' : '');

        $lines = array_filter([
            'Shipment: ' . ($mode ?: '-'),
            'Route: ' . $route,
            $enquiry->commodity ? 'Commodity: ' . $enquiry->commodity : null,
            $enquiry->weight ? 'Weight: ' . rtrim(rtrim(number_format((float) $enquiry->weight, 2, '.', ''), '0'), '.') . ' kg' : null,
            $enquiry->volume ? 'Volume: ' . rtrim(rtrim(number_format((float) $enquiry->volume, 3, '.', ''), '0'), '.') . ' cbm' : null,
            $enquiry->incoterm ? 'Incoterm: ' . $enquiry->incoterm : null,
            $enquiry->pickup_date ? 'Ready date: ' . Carbon::parse($enquiry->pickup_date)->format('d M Y') : null,
        ]);

        $body = "Dear Partner,\n\nKindly quote your best rate and transit time for the shipment below:\n\n"
            . implode("\n", $lines)
            . "\n\nPlease keep the reference in the subject when you reply.\n\nBest regards,";

        return response()->json(['subject' => $subject, 'body' => $body, 'enquiry_no' => $enquiry->row_no]);
    }

    /** Email the enquiry to the chosen agents: one email each (they never see each other's address), queued for the mail worker. */
    public function sendEmail(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $enquiry = Enquiry::findOrFail($id);

        $request->validate([
            'to' => ['nullable', 'array', 'max:30'],
            'to.*' => ['required', 'email', 'max:191'],
            'to_manual' => ['nullable', 'string', 'max:2000'],
            'cc' => ['nullable', 'string', 'max:500'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'attachment.*' => ['nullable', 'file', 'max:10240'],
        ], [], ['to' => __('To'), 'to.*' => __('To'), 'to_manual' => __('To'), 'subject' => __('Subject'), 'body' => __('Message')]);

        // agents picked + addresses typed: one list, each address once (an agent also typed by hand is not mailed twice)
        $typed = preg_split('/[,;\s]+/', (string) $request->input('to_manual'), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($typed as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                return response()->json(['message' => __(':a is not a valid email address.', ['a' => $address]), 'errors' => ['to_manual' => [__('Enter valid email addresses.')]]], 422);
            }
        }
        $recipients = collect((array) $request->input('to'))->merge($typed)->map(fn ($a) => strtolower(trim($a)))->filter()->unique()->values();
        if ($recipients->isEmpty()) {
            return response()->json(['message' => __('Select at least one agent or type an email address.'), 'errors' => ['to' => [__('Select at least one agent or type an email address.')]]], 422);
        }
        if ($recipients->count() > 30) {
            return response()->json(['message' => __('Send to at most 30 addresses at a time.'), 'errors' => ['to' => [__('Send to at most 30 addresses at a time.')]]], 422);
        }

        $cc = collect(preg_split('/[,;\s]+/', (string) $request->input('cc'), -1, PREG_SPLIT_NO_EMPTY))->unique()->values();
        foreach ($cc as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                return response()->json(['message' => __('The CC address :a is not a valid email.', ['a' => $address]), 'errors' => ['cc' => [__('Enter valid email addresses.')]]], 422);
            }
        }

        // Attachments are kept on disk once; every email points at the same files.
        $attachments = [];
        foreach ((array) $request->file('attachment') as $file) {
            $path = $file->store('email-attachments', 'public');
            $attachments[] = ['path' => storage_path('app/public/' . $path), 'name' => $file->getClientOriginalName(), 'mime' => $file->getClientMimeType()];
        }

        $data = ['body' => $request->input('body'), 'signature' => \App\Services\Mail\EmailSignature::forRequest($request)];
        $queue = app(\App\Services\Mail\EmailQueueService::class);
        $sent = 0;
        foreach ($recipients as $to) {
            $queue->enqueue($to, $request->input('subject'), 'emails.generic', $data, [
                'type' => 'enquiry-rate-request',
                'related_type' => 'enquiry', 'related_id' => $enquiry->id,
                'cc' => $cc->isNotEmpty() ? $cc->implode(',') : null,
                'attachments' => $attachments,
            ] + \App\Services\Mail\EmailSender::loginUser($request));
            $sent++;
        }

        return response()->json([
            'success' => true,
            'status' => 'success',
            'message' => trans_choice('{1} Email has been queued for sending.|[2,*] :n emails have been queued for sending.', $sent, ['n' => $sent]),
            'enquiry_id' => $enquiry->id,
        ]);
    }

    /** The rate-request emails of this enquiry, one row per recipient, with where each one stands (Emails tab of the drawer). */
    public function emails($id)
    {
        $enquiry = Enquiry::findOrFail($id);
        $emails = \App\Models\EmailQueue::where('company_id', companyId())->where('related_type', 'enquiry')->where('related_id', $enquiry->id)
            ->orderByDesc('id')->get(['id', 'to', 'cc', 'from_address', 'subject', 'status', 'attempts', 'error_message', 'available_at', 'sent_at', 'failed_at', 'created_by', 'created_at']);
        $agents = \App\Models\Sales\Agent::withTrashed()->whereIn(\Illuminate\Support\Facades\DB::raw('lower(email)'), $emails->pluck('to')->map(fn ($e) => strtolower($e))->unique()->values())
            ->get(['name', 'email', 'country'])->keyBy(fn ($a) => strtolower($a->email));
        $senders = \App\Models\User::whereIn('id', $emails->pluck('created_by')->filter()->unique())->pluck('name', 'id');
        $max = \App\Services\Mail\EmailQueueService::MAX_ATTEMPTS;
        $state = fn ($e) => match (true) {
            $e->status === 'sent' => 'sent',
            $e->status === 'failed' && $e->attempts >= $max => 'failed',
            $e->status === 'failed' => 'retrying',
            $e->status === 'skipped' => 'skipped',
            default => 'waiting',
        };

        $received = self::receivedEmails($enquiry);
        $recipients = self::threadRecipients($received);

        // grouping by sender: the company's own mailboxes' domains are "our team"; an agent of Sales > Agents names its domain
        $settings = \App\Services\Mail\MailSettings::all(companyId());
        $ownDomains = collect(\App\Services\Mail\MailSettings::mailboxes($settings))->concat($received->pluck('mailbox'))
            ->map(fn ($m) => \App\Models\Sales\Agent::domainOf($m))->filter()->unique()->values()->all();
        $agentsByDomain = \App\Models\Sales\Agent::withTrashed()->whereNotNull('email')->get(['name', 'email'])
            ->groupBy(fn ($a) => \App\Models\Sales\Agent::domainOf($a->email))->map->first();

        return view('modules.enquiry.enquiry-emails', compact('enquiry', 'emails', 'agents', 'senders', 'state', 'received', 'recipients', 'ownDomains', 'agentsByDomain'));
    }

    /**
     * Emails Auto Mail Detect read from the company's mailbox for this enquiry: the email it was made from, the agents' rate emails,
     * and every other email of the same conversation (same Outlook conversation, else the same subject without RE: / FW:).
     */
    private static function receivedEmails(Enquiry $enquiry): \Illuminate\Support\Collection
    {
        $db = \Illuminate\Support\Facades\DB::table('mail_messages')->where('company_id', companyId());
        $rateIds = \App\Models\Enquiry\EnquiryCarrierRate::withTrashed()->where('enquiry_id', $enquiry->id)->pluck('id');
        $own = (clone $db)->where(fn ($q) => $q->where(fn ($r) => $r->where('related_type', Enquiry::class)->where('related_id', $enquiry->id))
            ->orWhere(fn ($r) => $r->where('related_type', \App\Models\Enquiry\EnquiryCarrierRate::class)->whereIn('related_id', $rateIds)))->get();
        $conversations = $own->pluck('conversation_id')->filter()->unique()->values();
        $threads = $own->pluck('thread_key')->filter()->unique()->values();
        $more = $conversations->isEmpty() && $threads->isEmpty() ? collect() : (clone $db)->whereNotIn('id', $own->pluck('id'))
            ->where(fn ($q) => $q->when($conversations->isNotEmpty(), fn ($w) => $w->whereIn('conversation_id', $conversations))
                ->when($threads->isNotEmpty(), fn ($w) => $w->orWhereIn('thread_key', $threads)))
            ->limit(100)->get();

        return $own->concat($more)->sortByDesc(fn ($m) => $m->received_at ?: $m->created_at)->values();
    }

    /**
     * To / CC of the listed mailbox emails (Flikma keeps only the sender): asked from the mailbox once per conversation and kept
     * 30 minutes. Keyed by message_id. Empty when the mailbox cannot be reached; the list then shows senders only.
     */
    private static function threadRecipients(\Illuminate\Support\Collection $received): array
    {
        if ($received->isEmpty()) {
            return [];
        }
        $settings = \App\Services\Mail\MailSettings::all(companyId());
        if (!\App\Services\Mail\MailSettings::isConfigured($settings)) {
            return [];
        }
        $reader = app(\App\Services\Mail\MailReaderFactory::class)->for($settings);
        $key = fn ($mailbox, $conversationId) => 'mail-to:' . companyId() . ':' . md5($mailbox . '|' . $conversationId);
        $threads = $received->whereNotNull('conversation_id')->groupBy('mailbox')
            ->map(fn ($rows) => $rows->pluck('conversation_id')->unique()->take(20)->values());
        // every thread's cached answer in one read; only the missing ones are asked from the mailbox (and kept 30 minutes)
        $cached = \Illuminate\Support\Facades\Cache::many($threads->flatMap(fn ($ids, $mailbox) => $ids->map(fn ($id) => $key($mailbox, $id)))->all());
        $out = [];
        $fresh = [];
        foreach ($threads as $mailbox => $ids) {
            $box = array_merge($settings, array_filter(['mailbox' => $mailbox]));
            foreach ($ids as $conversationId) {
                $k = $key($mailbox, $conversationId);
                if (!isset($cached[$k])) {
                    try {
                        $cached[$k] = $fresh[$k] = $reader->recipients($box, [$conversationId]);
                    } catch (\Throwable $e) {
                        break 2;   // mailbox not reachable now: no recipients, the list still shows
                    }
                }
                $out += (array) $cached[$k];
            }
        }
        if ($fresh) {
            \Illuminate\Support\Facades\Cache::putMany($fresh, now()->addMinutes(30));
        }

        return $out;
    }

    /**
     * One email of the enquiry's Emails tab, in the side drawer. "out-<id>": an email Flikma sent (email_queues), shown as it was sent.
     * "in-<id>": an email read from the mailbox (mail_messages), fetched from Outlook / IMAP again (Flikma keeps only its header),
     * kept 30 minutes; when the mailbox cannot give it any more, an agent's rate email still shows the text saved with its rate.
     */
    public function showEmail(string $key)
    {
        abort_unless(preg_match('/^(in|out)-(\d+)$/', $key, $m), 404);
        [, $kind, $id] = $m;

        if ($kind === 'out') {
            $e = \App\Models\EmailQueue::where('company_id', companyId())->findOrFail($id);
            $html = null;
            if (!$e->sensitive && $e->view) {
                try {
                    $html = (new \App\Mail\DynamicMail($e->subject, $e->view, $e->data_json ?? [], [], $e->from_address, $e->from_name, $e->reply_to))->render();
                } catch (\Throwable $ex) {
                    $html = null;
                }
            }
            $mail = [
                'kind' => 'out', 'subject' => $e->subject, 'from' => trim(($e->from_name ?: '') . ($e->from_address ? ' <' . $e->from_address . '>' : '')),
                'to' => $e->to, 'cc' => $e->cc, 'at' => $e->sent_at ?? $e->created_at, 'status' => $e->status, 'error' => $e->error_message,
                'by' => $e->created_by ? \App\Models\User::whereKey($e->created_by)->value('name') : null,
                'body' => $html, 'is_html' => true, 'attachments' => collect($e->attachments_json ?? [])->map(fn ($a) => ['name' => is_array($a) ? ($a['name'] ?? basename((string) ($a['path'] ?? ''))) : basename((string) $a), 'size' => null])->all(),
            ];

            return view('modules.enquiry.enquiry-email-view', compact('mail'));
        }

        $row = \Illuminate\Support\Facades\DB::table('mail_messages')->where('company_id', companyId())->where('id', $id)->first();
        abort_unless($row, 404);
        $found = null;
        $error = null;
        try {
            $found = \Illuminate\Support\Facades\Cache::remember('mail-view:' . companyId() . ':' . $row->id, now()->addMinutes(30), function () use ($row) {
                $settings = \App\Services\Mail\MailSettings::all(companyId());
                if (!\App\Services\Mail\MailSettings::isConfigured($settings)) {
                    return null;
                }
                $settings = array_merge($settings, array_filter(['mailbox' => $row->mailbox, 'folder' => $row->folder]));

                return app(\App\Services\Mail\MailReaderFactory::class)->for($settings)->find($settings, (string) $row->message_id);
            });
        } catch (\Throwable $ex) {
            $error = $ex->getMessage();
        }
        // the mailbox no longer has it: an agent's rate email keeps its text in the rate
        $saved = !$found && $row->related_type === \App\Models\Enquiry\EnquiryCarrierRate::class
            ? \App\Models\Enquiry\EnquiryCarrierRate::withTrashed()->whereKey($row->related_id)->value('note') : null;

        $mail = [
            'kind' => 'in', 'subject' => $found['subject'] ?? $row->subject,
            'from' => trim(($found['from_name'] ?? $row->from_name) . ' <' . ($found['from_email'] ?? $row->from_email) . '>'),
            'to' => $found['to'] ?? $row->mailbox, 'cc' => $found['cc'] ?? null,
            'at' => ($found['received_at'] ?? null) ? \Illuminate\Support\Carbon::parse($found['received_at'])->setTimezone(config('app.timezone')) : ($row->received_at ? \Illuminate\Support\Carbon::parse($row->received_at) : null),
            'detected' => $row->detected_type, 'note' => $row->note, 'related_type' => $row->related_type, 'related_id' => $row->related_id,
            'mailbox' => $row->mailbox, 'is_read' => $found['is_read'] ?? null, 'web_link' => $found['web_link'] ?? null,
            'body' => $found['body'] ?? $saved, 'is_html' => $found ? (bool) $found['is_html'] : false, 'attachments' => $found['attachments'] ?? [],
            'gone' => !$found, 'error' => $error,
        ];
        // amounts, dates, days and surcharges marked, and the key lines listed on top (as the agent-rate email view does)
        $plain = $mail['is_html'] ? \App\Services\Mail\EnquiryExtractor::plainText((string) $mail['body']) : (string) $mail['body'];
        $mail['highlight'] = trim($plain) !== '' ? \App\Services\Sales\RateEmailHighlighter::analyse($plain) : null;

        return view('modules.enquiry.enquiry-email-view', compact('mail'));
    }

    /** Send a failed rate-request email again (three new tries). */
    public function retryEmail($id, $emailId)
    {
        $enquiry = Enquiry::findOrFail($id);
        $email = \App\Models\EmailQueue::where('company_id', companyId())->where('related_type', 'enquiry')->where('related_id', $enquiry->id)->findOrFail($emailId);
        abort_unless($email->status === 'failed', 422, __('Only a failed email can be sent again.'));
        $email->update(['status' => 'pending', 'attempts' => 0, 'available_at' => null, 'error_message' => null, 'failed_at' => null]);

        return response()->json(['status' => 'success', 'message' => __('The email will be sent again.')]);
    }

    public function fetchAllRows(Request $request): \Illuminate\Http\JsonResponse
    {
        $filter = $request->filterData ?? [];

        // Shared filters so the tab counts always match the visible list
        // (company scoping is applied globally on the Enquiry model).
        $applyFilters = function ($query) use ($filter) {
            $query->when(isset($filter['filter-from-date'], $filter['filter-to-date']),
                function ($query) use ($filter) {

                    $from = \Illuminate\Support\Carbon::parse($filter['filter-from-date'])->startOfDay();
                    $to = Carbon::parse($filter['filter-to-date'])->addDay()->startOfDay();

                    $query->where('created_at', '>=', $from)
                        ->where('created_at', '<', $to);
                }
            )
            ->when(isset($filter['customers']) && !empty($filter['customers']), function ($query) use ($filter) {
                $query->whereIn('customer_id', decodeIds($filter['customers']));
            })
            ->when(isset($filter['filter-pol']) && !empty($filter['filter-pol']), function ($query) use ($filter) {
                $query->where('pol', 'like', "%{$filter['filter-pol']}%");
            })
            ->when(isset($filter['filter-pod']) && !empty($filter['filter-pod']), function ($query) use ($filter) {
                $query->where('pod', 'like', "%{$filter['filter-pod']}%");
            })
            ->when(isset($filter['activity_id']) && !empty($filter['activity_id']), function ($query) use ($filter) {
                $query->where('activity_id', $filter['activity_id']);
            });
        };

        // "Email Received Rate" tab: enquiries (of any status) that have an agent rate read from an email and not confirmed yet
        $hasPendingRates = fn ($q) => $q->whereExists(fn ($sub) => $sub->select(DB::raw(1))->from('enquiry_carrier_rates as r')
            ->whereColumn('r.enquiry_id', 'enquiries.id')->where('r.status', 'pending')->whereNull('r.deleted_at'));
        $agentRatesTab = $request->input('tab') === 'agentrates';

        $rows = Enquiry::select(
            'id',
            'row_no',
            'unique_row_no',
            'customer_id',
            'prospect_id',
            'shipment_mode',
            'shipment_category',
            'pol',
            'pod',
            'reference_no',
            'commodity',
            'origin_city',
            'destination_city',
            'pickup_date',
            'weight',
            'volume',
            'status',
            'activity_id',
            'expiry_date',
            'incoterm',
            'service_type',
            'salesperson_id',
            'created_at',
            'company_id',
            // Correlated subquery (not a join) — enquiries and quotations
            // share many unqualified column names above (customer_id, pol,
            // pod, status, activity_id, ...), so a leftJoin here would make
            // those ambiguous.
            DB::raw('(SELECT quotations.row_no FROM quotations WHERE quotations.enquiry_id = enquiries.id AND quotations.deleted_at IS NULL ORDER BY quotations.id DESC LIMIT 1) AS linked_quotation_no'),
            // agent rates read from emails that nobody has confirmed yet (highlighted in the list)
            DB::raw("(SELECT COUNT(*) FROM enquiry_carrier_rates r WHERE r.enquiry_id = enquiries.id AND r.status = 'pending' AND r.deleted_at IS NULL) AS pending_rates"),
            // the next open follow-up on this enquiry (CRM), for the "Follow-up overdue" note
            DB::raw("(SELECT MIN(a.follow_up_at) FROM crm_activities a WHERE a.subject_type = 'enquiry' AND a.subject_id = enquiries.id AND a.company_id = enquiries.company_id AND a.deleted_at IS NULL AND a.follow_up_at IS NOT NULL AND a.follow_up_done_at IS NULL) AS next_follow_up"),
        )->selectRaw("EXISTS(SELECT 1 FROM mail_messages mm WHERE mm.company_id = enquiries.company_id AND mm.related_type = ? AND mm.related_id = enquiries.id AND mm.detected_type = 'enquiry') AS is_auto", [Enquiry::class])->with(['customer:id,name_en,name_ar,email,phone,row_no,contact_person', 'prospect:id,name,email,phone,row_no,contact_person', 'activity:id,name', 'salesperson:id,name'])
            ->when($agentRatesTab, $hasPendingRates, fn ($q) => $q->where('status', EnquiryEnum::fromName($request->input('tab') ?: 'pending')))
            ->tap($applyFilters)
            ->orderbyDesc('unique_row_no');

        // Counts per status using the same filters as the list
        $statusCounts = Enquiry::select('status', DB::raw('COUNT(*) as total'))
            ->tap($applyFilters)
            ->groupBy('status')
            ->pluck('total', 'status')
            ->toArray();

        // Normalize counts for all statuses (so missing ones appear as 0)
        $allCounts = [];
        foreach (EnquiryEnum::cases() as $status) {
            $allCounts[$status->name] = $statusCounts[$status->value] ?? 0;
        }

        $allCounts['AGENTRATES'] = Enquiry::query()->tap($hasPendingRates)->tap($applyFilters)->count();

        $today = Carbon::today();

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            // the one search box finds an enquiry by its number, the customer's reference (e.g. AL/12/263789, also typed as AL-12-263789 or
            // AL 12 263789, because mail clients show it differently), the customer / prospect, the ports, the commodity or its quotation
            ->filterColumn('row_no', function ($q, $keyword) {
                $keyword = trim($keyword);
                $plain = preg_replace('/[^A-Za-z0-9]/', '', $keyword);
                $q->where(function ($w) use ($keyword, $plain) {
                    $w->where('enquiries.row_no', 'like', "%{$keyword}%")
                        ->orWhere('enquiries.reference_no', 'like', "%{$keyword}%")
                        ->orWhere('enquiries.pol', 'like', "%{$keyword}%")
                        ->orWhere('enquiries.pod', 'like', "%{$keyword}%")
                        ->orWhere('enquiries.commodity', 'like', "%{$keyword}%");
                    if (strlen($plain) >= 3) {
                        $w->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(enquiries.reference_no, '/', ''), '-', ''), ' ', ''), '.', '') like ?", ["%{$plain}%"]);
                    }
                    $w->orWhereHas('customer', fn ($c) => $c->where('name_en', 'like', "%{$keyword}%")->orWhere('name_ar', 'like', "%{$keyword}%")->orWhere('row_no', 'like', "%{$keyword}%"))
                        ->orWhereHas('prospect', fn ($c) => $c->where('name', 'like', "%{$keyword}%")->orWhere('row_no', 'like', "%{$keyword}%"))
                        ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('quotations')->whereColumn('quotations.enquiry_id', 'enquiries.id')
                            ->whereNull('quotations.deleted_at')->where('quotations.row_no', 'like', "%{$keyword}%"));
                });
            })
            ->setRowAttr([
                'data-id' => fn($model) => $model->id,
                'data-name' => fn($model) => $model->row_no,
                'class' => 'row-item',
                'id' => fn($model) => 'customer-' . strtolower($model->row_no ?? $model->id),
            ])
            ->addColumn('name', function ($model) {
                if ($model->customer_id) {
                    return [
                        'name' => $model->customer->name_en,
                        'row_no' => $model->customer->row_no,
                        'type' => 'customer',
                    ];
                } else {
                    return [
                        'name' => $model->prospect->name,
                        'row_no' => $model->prospect->row_no,
                        'type' => 'prospect',
                    ];
                }
            })
            ->addColumn('contact', function ($model) {
                if ($model->customer_id) {
                    return [
                        'person' => $model->customer->contact_person,
                        'email' => $model->customer->email,
                        'phone' => $model->customer->phone,
                    ];
                } else {
                    return [
                        'person' => $model->prospect->contact_person,
                        'email' => $model->prospect->email,
                        'phone' => $model->prospect->phone,
                    ];
                }
            })
            /*->editColumn('customer_name', fn($model) => $model->customer_id ? $model->customer->name_en : $model->customer_name)
            ->editColumn('customer_email', fn($model) => $model->customer_id ? $model->customer->email : $model->customer_email)
            ->editColumn('customer_phone', fn($model) => $model->customer_id ? $model->customer->phone : $model->customer_phone)
            ->editColumn('activity_id', fn($model) => $model->activity->name)*/
            ->editColumn('status', function ($model) {
                return match ($model->status) {
                    1 => '<span class="badge bg-warning text-dark">' . __('Waiting') . '</span>',
                    2 => '<span class="badge bg-success">' . __('Confirmed') . '</span>',
                    3 => '<span class="badge bg-info text-dark">' . __('For Quotation') . '</span>',
                    4 => '<span class="badge bg-danger">' . __('Cancelled') . '</span>',
                    5 => '<span class="badge bg-primary">' . __('Quoted') . '</span>',
                    default => '<span class="badge bg-secondary">' . __('Unknown') . '</span>',
                };
            })->rawColumns(['status'])
            ->addColumn('status_code', fn($model) => (int) $model->getRawOriginal('status'))
            ->addColumn('salesperson_name', fn($model) => $model->salesperson->name ?? null)
            ->addColumn('pickup_fmt', fn($model) => $model->pickup_date ? Carbon::parse($model->pickup_date)->format('d-m-Y') : null)
            ->addColumn('expiry_fmt', fn($model) => $model->expiry_date ? Carbon::parse($model->expiry_date)->format('d-m-Y') : null)
            // days until the enquiry expires (negative = already expired)
            ->addColumn('expiry_in', fn($model) => $model->expiry_date ? (int) $today->diffInDays(Carbon::parse($model->expiry_date)->startOfDay(), false) : null)
            ->addColumn('age_days', fn($model) => (int) Carbon::parse($model->created_at)->startOfDay()->diffInDays($today))
            ->addColumn('follow_up_overdue', fn($model) => $model->next_follow_up && Carbon::parse($model->next_follow_up)->startOfDay()->lt($today))
            // what is still missing on an enquiry made from an email
            ->addColumn('missing', function ($model) {
                $gaps = [];
                if (!$model->pol && !$model->origin_city) {
                    $gaps[] = __('origin');
                }
                if (!$model->pod && !$model->destination_city) {
                    $gaps[] = __('destination');
                }
                if (!$model->weight && !$model->volume && !$model->commodity) {
                    $gaps[] = __('cargo');
                }

                return $gaps;
            })
            ->editColumn('created_at', fn($model) => Carbon::parse($model->created_at)->format('d-m-Y'))
            ->with([
                'statusCounts' => $allCounts,  // ✅ send to DataTables response
            ])
            ->toJson();
    }

    public function updateStatus(Request $request, $id, $status): \Illuminate\Http\JsonResponse
    {
        $enquiry = Enquiry::findOrFail($id);
        // only a status the enquiry knows (a made-up number from the URL is refused before anything is saved)
        abort_unless(is_numeric($status) && EnquiryEnum::tryFrom((int) $status), 422, __('Unknown status.'));
        $enquiry->status = $status; // e.g., confirmed = 2
        if ($status == EnquiryEnum::CANCELLED->value) {
            // a cancelled enquiry is a lost deal: it must say why
            LostDeal::apply($enquiry, $request);
            $enquiry->remark = 'Customer Cancelled';
        } else {
            LostDeal::clear($enquiry);
        }
        $enquiry->save();

        return response()->json([
            'status' => 'success',
            'message' => __('Enquiry status updated successfully!'),
            'data' => [
                'id' => $enquiry->id,
                'status' => $enquiry->status, // numeric (0,1,2..)
                'label' => EnquiryEnum::from($enquiry->status)->label(), // "Confirmed"
            ],
        ]);
    }

    public function actions($id)
    {
        $enquiry = Enquiry::select(
            'id',
            'customer_id',
            'prospect_id',
            'shipment_mode',
            'shipment_category',
            'pol',
            'pod',
            'pickup_date',
            'weight',
            'volume',
            'status',
            'remark'
        )->findOrFail($id);
        $contextMenu = collect([]);
        $edit = $delete = [];
        if ($enquiry->status === EnquiryEnum::PENDING->value) {
            $contextMenu->push([
                'label' => __('Confirmed'),
                'code' => '01CSBK',
                'id' => 'row_confirmed',
                'class' => 'row_confirmed',
                'data-id' => $enquiry->id,
                'data-value' => EnquiryEnum::CONFIRMED->value,
                'type' => 'item',
                'icon' => 'confirmed',
            ]);
            $contextMenu->push([
                'label' => __('Cancelled'),
                'code' => '01CSRJ',
                'id' => 'row_rejected',
                'class' => 'row_rejected',
                'data-id' => $enquiry->id,
                'data-value' => EnquiryEnum::CANCELLED->value,
                'type' => 'item',
                'icon' => 'rejected',
                'separator' => 'after',
            ]);
        } elseif ($enquiry->status === EnquiryEnum::fromName('confirmed')) {
            $contextMenu->push([
                'label' => __('Convert to Quotation'),
                'code' => '01CSBK',
                'id' => 'row_quotation',
                'class' => 'row_quotation',
                'data-id' => $enquiry->id,
                'type' => 'item',
                'icon' => 'convert',
                'separator' => 'after',
                'onclick' => 'ENQUIRY.convertToQuotation(' . $enquiry->id . ')',
            ]);
        }

        if ($enquiry->status === EnquiryEnum::PENDING->value) {
            $edit = [
                'label' => __('Edit'),
                'code' => '01CSED',
                'id' => 'row_edit',
                'class' => 'row_edit',
                'data-id' => $enquiry->id,
                'type' => 'item',
                'icon' => 'edit'
            ];
            $contextMenu->push([
                'label' => __('Send Email'),
                'code' => '01CSEM',
                'id' => 'row_email',
                'data-id' => $enquiry->id,
                'type' => 'item',
                'icon' => 'email',
                'separator' => 'after',
            ]);
        }

        /*if ($enquiry->status === EnquiryEnum::QUOTATION->value) {
            $contextMenu->push([
                'label' => __('Find quotation from ' . $enquiry->customer_name),
                'code' => '01INLI',
                'id' => 'row_search',
                'data-id' => $enquiry->id,
                'type' => 'item',
                'icon' => 'search',
            ]);
        }*/


        $contextMenu->push([
            'label' => __('Print'),
            'code' => '01CSVW',
            'id' => 'row_print',
            'class' => 'row_print',
            'data-id' => $enquiry->id,
            'type' => 'item',
            'icon' => 'print',
            'onclick' => 'ENQUIRY.printPreview(' . $enquiry->id . ')',
            //'separator' => 'before',
        ]);
        $contextMenu->push([
            'label' => __('View'),
            'code' => '01CSVW',
            'id' => 'row_view',
            'class' => 'row_view',
            'data-id' => $enquiry->id,
            'type' => 'item',
            'icon' => 'view',
            //'separator' => 'before',
        ]);
        $contextMenu->push([
            'label' => __('Log Activity'),
            'code' => '01CSVW',
            'id' => 'row_log_activity',
            'data-id' => $enquiry->id,
            'type' => 'item',
            'icon' => 'comments',
        ]);
        if ($enquiry->status === EnquiryEnum::PENDING->value) {
            $contextMenu->push([
                'label' => __('Actions'),
                'type' => 'submenu',
                'icon' => 'action',
                'items' => [$edit]
            ]);
        }
        return response()->json($contextMenu->values());
    }

    public function overview($id)
    {
        $enquiry = Enquiry::with(['customer', 'enquirySubs'])->findOrFail($id);
        return view('modules.enquiry.view-overview', compact('enquiry'));
    }

    public function overviewDrawer($id)
    {
        $enquiry = Enquiry::with(['customer', 'prospect', 'activity'])->findOrFail($id);

        // Linked documents shown at the top of the drawer.
        $quotation = \App\Models\Quotation\Quotation::where('enquiry_id', $enquiry->id)->latest('id')->first(['id', 'row_no', 'job_id']);
        $quotationNo = $quotation?->row_no;
        $jobNo = $quotation?->job_id ? \App\Models\Job\Job::whereKey($quotation->job_id)->value('row_no') : null;
        $quotationId = $quotation?->id;
        $jobId = $quotation?->job_id;

        // Time frame: who posted it and when each status change happened (from the change log).
        $statusLabels = [
            EnquiryEnum::PENDING->value => __('Moved to Pending'),
            EnquiryEnum::CONFIRMED->value => __('Confirmed'),
            EnquiryEnum::QUOTATION->value => __('Converted to Quotation'),
            EnquiryEnum::CANCELLED->value => __('Cancelled'),
            EnquiryEnum::COMPLETED->value => __('Completed'),
        ];
        $icons = [
            EnquiryEnum::CONFIRMED->value => 'bi-check-circle', EnquiryEnum::QUOTATION->value => 'bi-arrow-repeat',
            EnquiryEnum::CANCELLED->value => 'bi-x-circle', EnquiryEnum::COMPLETED->value => 'bi-flag',
        ];
        $timeline = [];
        $logs = \App\Models\Log\LogHistory::where('loggable_type', Enquiry::class)
            ->where('loggable_id', $enquiry->id)->orderBy('id')->get();
        foreach ($logs as $log) {
            $by = $log->user_id['name'] ?? null;
            if ($log->action === 'created') {
                $timeline[] = ['label' => __('Posted'), 'at' => $log->created_at, 'by' => $by, 'icon' => 'bi-send'];
            } elseif ($log->action === 'updated' && isset($log->changes['new']['status'])) {
                $st = (int) $log->changes['new']['status'];
                if (isset($statusLabels[$st])) {
                    $timeline[] = ['label' => $statusLabels[$st], 'at' => $log->created_at, 'by' => $by, 'icon' => $icons[$st] ?? 'bi-clock'];
                }
            }
        }
        if (!$timeline) {
            $timeline[] = ['label' => __('Posted'), 'at' => $enquiry->created_at, 'by' => null, 'icon' => 'bi-send'];
        }

        $users = fn ($id) => \Illuminate\Support\Facades\DB::table('users')->where('company_id', companyId())->where('id', $id)->value('name');
        [$activity, $history] = \App\Services\Log\RecordHistory::build($enquiry,
            ['pol' => __('POL'), 'pod' => __('POD'), 'row_no' => __('Enquiry No'), 'customer_id' => __('Customer'), 'prospect_id' => __('Prospect'),
             'activity_id' => __('Department'), 'salesperson_id' => __('Salesperson'), 'handled_by' => __('Handled By'), 'remark' => __('Notes')],
            ['status' => fn ($v) => \App\Enums\EnquiryEnum::tryFrom((int) $v)?->label(),
             'customer_id' => fn ($v) => \App\Models\Customer\Customer::whereKey($v)->value('name_en'),
             'prospect_id' => fn ($v) => \Illuminate\Support\Facades\DB::table('prospects')->where('company_id', companyId())->where('id', $v)->value('name'),
             'activity_id' => fn ($v) => \Illuminate\Support\Facades\DB::table('logistic_activities')->where('id', $v)->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->value('name'),
             'salesperson_id' => $users, 'handled_by' => $users],
            ['expiry_date', 'pickup_date'], ['approx_cost', 'approx_selling'],
            fn ($v) => \App\Enums\EnquiryEnum::tryFrom((int) $v)?->label(), ['module_link_no']);
        $people = \Illuminate\Support\Facades\DB::table('users')->where('company_id', companyId())
            ->whereIn('id', array_filter([$enquiry->salesperson_id, $enquiry->handled_by]))->pluck('name', 'id');

        // made by Auto Mail Detect from an email: show which email, so it is clear this enquiry was not typed in
        $autoMail = \Illuminate\Support\Facades\DB::table('mail_messages')->where('company_id', companyId())->where('related_type', Enquiry::class)
            ->where('related_id', $enquiry->id)->where('detected_type', 'enquiry')->first(['from_name', 'from_email', 'subject', 'received_at']);

        return view('modules.enquiry.view-overview-drawer', compact('enquiry', 'quotationNo', 'jobNo', 'quotationId', 'jobId', 'timeline', 'activity', 'history', 'people', 'autoMail'));
    }

    public function print($id)
    {
        $enquiry = Enquiry::with(['customer', 'prospect', 'activity', 'enquirySubs'])->findOrFail($id);
        return view('modules.enquiry.print', compact('enquiry'));
    }

    /**
     * Get enquiry data for conversion to quotation
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function getEnquiryData($id)
    {
        $enquiry = Enquiry::with('enquirySubs', 'customer', 'prospect', 'activity')->find($id);

        if (!$enquiry) {
            return Response::json(['error' => 'Enquiry not found'], 404);
        }

        // Prepare data for quotation
        $data = [
            'customer_id' => $enquiry->customer_id,
            'prospect_id' => $enquiry->prospect_id,
            'prospect' => $enquiry->prospect ? [
                'id' => $enquiry->prospect->id,
                'name' => $enquiry->prospect->name,
                'row_no' => $enquiry->prospect->row_no,
            ] : null,
            'activity_id' => $enquiry->activity_id,
            'services' => $enquiry->services,
            'shipment_mode' => $enquiry->shipment_mode,
            'shipment_category' => $enquiry->shipment_category,
            'incoterm' => $enquiry->incoterm,
            'pol' => $enquiry->pol,
            'pod' => $enquiry->pod,
            'place_of_receipt' => $enquiry->place_of_receipt,
            'place_of_delivery' => $enquiry->place_of_delivery,
            'salesperson_id' => $enquiry->salesperson_id,
            'shipper' => $enquiry->shipper,
            'volume' => $enquiry->volume,
            'pickup_date' => $enquiry->pickup_date,
            'enquiry_id' => $enquiry->id,
            'enquiry_row_no' => $enquiry->row_no,
        ];

        return Response::json($data);
    }

    /** Delete is allowed only when nothing else points at this record (see DeletionGuard). */
    public function delete($id)
    {
        $model = Enquiry::findOrFail($id);
        $guard = app(\App\Services\DeletionGuard::class);
        $why = $guard->blockers('enquiry', (int) $id);
        if ($why) {
            return $guard->refusal(__('enquiry'), $why);
        }

        // soft delete: the lines stay with the enquiry so it can be brought back
        $model->delete();

        return response()->json(['status' => 'success', 'message' => __('Enquiry deleted successfully')]);
    }
}

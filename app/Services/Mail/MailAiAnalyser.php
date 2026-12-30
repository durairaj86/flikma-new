<?php

namespace App\Services\Mail;

use App\Exceptions\AiTokenLimitExceededException;
use App\Services\GeminiService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Lets the AI read one email and decide what it is (a new enquiry, a supplier invoice, a reply, anything else) and pull the
 * shipment details out of it. The answer is never trusted as it comes: every value is checked against Flikma's own lists
 * (modes, incoterms, container codes, ports) before it is used, and anything that does not fit is dropped.
 */
class MailAiAnalyser
{
    public const KINDS = ['new_enquiry', 'supplier_invoice', 'reply', 'other'];

    public function __construct(private GeminiService $gemini, private EnquiryExtractor $extractor)
    {
    }

    /**
     * @return array{ok:bool, unavailable:?string, kind:?string, confidence:float, reason:string, x:array}
     */
    public function analyse(array $message, array $mailboxes, string $companyName, bool $wantEnquiry, bool $wantInvoice): array
    {
        $none = ['ok' => false, 'unavailable' => null, 'kind' => null, 'confidence' => 0.0, 'reason' => '', 'x' => []];

        $subject = (string) ($message['subject'] ?? '');
        $text = Str::limit(EnquiryExtractor::plainText((string) ($message['body'] ?? '')) ?: strip_tags((string) ($message['preview'] ?? '')), 3500, '');
        $attachments = collect((array) ($message['attachments'] ?? []))->pluck('name')->filter()->take(8)->implode(', ');

        $domains = collect($mailboxes)->map(fn ($m) => str_contains($m, '@') ? substr($m, strpos($m, '@') + 1) : '')->filter()->unique()->implode(', ');
        $sizes = implode(', ', array_keys(containerSize()));
        $incoterms = implode(', ', EnquiryExtractor::INCOTERMS);

        $prompt = <<<PROMPT
You read the shared mailbox of a freight forwarding / logistics company ("{$companyName}"). Decide what ONE incoming email is and extract its data.
Internal mail domain(s) of the company: {$domains}. The mailbox read is: {$this->first($mailboxes)}.

Choose "kind":
- "new_enquiry": a NEW request to the company's pricing team for a freight / transport / clearance price, rate, quotation or space. It is usually written by a colleague (internal domain) forwarding a customer's request, or by a customer. It lists the shipment (route, mode, incoterm, containers, cargo ...) and asks for a quote or best rate.
- "supplier_invoice": an invoice or bill sent by a supplier asking to be paid.
- "reply": an answer or follow-up to something already sent: replies and forwards (Re:, Fw:, AW:), offers or rates sent BACK by carriers / agents / partners (they often repeat our own reference such as AL/11/263524, say "thank you for your enquiry", "please find our offer"), acknowledgements, confirmations, chasers, internal discussion in a thread.
- "other": everything else: shipping documents (booking, BL / MBL draft, arrival notice, delivery order), payment advice, newsletters, marketing, notices, automatic messages.
If unsure between new_enquiry and the others, choose the other kind and give a low confidence. Only an email that really asks for a price is a new_enquiry.

Return ONLY this JSON (null for anything not written in the email, never guess):
{"kind":"new_enquiry|supplier_invoice|reply|other","confidence":0.0-1.0,"reason":"one short sentence",
 "enquiry":{"reference":"the company's own reference in the subject, e.g. AL/11/263524, or null","mode":"sea|air|road|rail|null","category":"container|package|null","incoterm":"one of: {$incoterms} or null",
  "pol":"port / airport / city of loading as written or null","pod":"port / airport / city of discharge as written or null","origin":"origin country or city","destination":"destination country or city",
  "containers":[{"size":"one of: {$sizes}","quantity":1}],"weight_kg":null,"volume_cbm":null,"commodity":"the goods, short","service_type":"door_to_door|door_to_port|port_to_door|port_to_port|null",
  "pickup_address":"pickup / cargo location or null","shipper":"shipper / supplier name or null","customer_name":"the end customer the quote is for, if named, or null","pickup_date":"YYYY-MM-DD or null"}}
Fill "enquiry" only when kind is new_enquiry. A container written as 40HQ is 40HC, 20' or 20FT is 20GP, 40' or 40FT is 40GP.

EMAIL
From: {$this->from($message)}
Subject: {$subject}
Attachments: {$attachments}
Body:
{$text}
PROMPT;

        try {
            $raw = $this->gemini->generateResponse($prompt, true, 0.1, 'Auto mail detect');
        } catch (AiTokenLimitExceededException $e) {
            return ['unavailable' => __('the AI token balance is finished'), 'ok' => false] + $none;
        } catch (\Throwable $e) {
            return ['unavailable' => $e->getMessage(), 'ok' => false] + $none;
        }

        $data = $raw ? json_decode(trim(preg_replace('/^```(?:json)?|```$/m', '', $raw)), true) : null;
        if (!is_array($data) || !in_array($data['kind'] ?? null, self::KINDS, true)) {
            return ['unavailable' => __('the AI gave no usable answer'), 'ok' => false] + $none;
        }

        return [
            'ok' => true,
            'unavailable' => null,
            'kind' => $data['kind'],
            'confidence' => max(0.0, min(1.0, (float) ($data['confidence'] ?? 0))),
            'reason' => Str::limit(trim((string) ($data['reason'] ?? '')), 200, ''),
            'x' => $data['kind'] === 'new_enquiry' ? $this->normalise((array) ($data['enquiry'] ?? [])) : [],
        ];
    }

    /**
     * An agent / carrier's answer to one of our enquiries: is it a rate offer, and what are its charge lines? The first PDF or
     * image attached is read too, as rates usually come in a sheet. The answer only fills a rate that waits for a person to confirm it.
     *
     * @return array{ok:bool, unavailable:?string, is_rate:bool, confidence:float, reason:string, rate:array}
     */
    public function analyseRate(array $message, string $enquiryNo, string $companyName, array $cargo = []): array
    {
        $none = ['ok' => false, 'unavailable' => null, 'is_rate' => false, 'confidence' => 0.0, 'reason' => '', 'rate' => [], 'rates' => []];

        $subject = (string) ($message['subject'] ?? '');
        // "valid 1 week" counts from the day the agent wrote
        try {
            $emailDate = Carbon::parse((string) ($message['received_at'] ?? 'now'))->toDateString();
        } catch (\Throwable $e) {
            $emailDate = now()->toDateString();
        }
        $text = Str::limit(EnquiryExtractor::plainText((string) ($message['body'] ?? '')) ?: strip_tags((string) ($message['preview'] ?? '')), 5000, '');

        // the enquiry's cargo, so a per-kg / per-cbm price or a weight-break table is read for this shipment and not as a total
        $cargoText = collect([
            'mode' => $cargo['mode'] ?? null,
            'gross weight kg' => $cargo['weight'] ?? null,
            'volume cbm' => $cargo['volume'] ?? null,
            'chargeable weight kg' => $cargo['chargeable_kg'] ?? null,
            'containers' => $cargo['containers'] ?? null,
        ])->filter(fn ($v) => $v !== null && $v !== '' && $v !== 0.0)->map(fn ($v, $k) => "{$k}: {$v}")->implode(', ') ?: 'not given';

        $prompt = <<<PROMPT
You read an email that an agent / carrier / partner sent back to the freight forwarder "{$companyName}" about its enquiry {$enquiryNo}.
Decide whether it OFFERS A PRICE (rates / charges / quotation) and read the charges. An acknowledgement, a question, a refusal or a chaser with no prices is not an offer.
When a rate sheet is attached, read the charges from it as well as from the email text.

Return ONLY this JSON (null for anything not written, never guess a number):
{"is_rate":true|false,"confidence":0.0-1.0,"reason":"one short sentence",
 "agent":{"carrier":"the company that wrote the email (its signature / email domain), never the airline or shipping line it books","contact":"person who wrote it or null",
  "phone":"the writer's phone from the signature or null","country":"the agent's country from the signature, full English name (e.g. United Arab Emirates), or null","city":"the agent's city from the signature or null"},
 "rates":[{"option":"the airline / carrier / service that tells this offer from the others, or null","mode":"sea|air|land|null",
  "origin":"origin port / airport / city or null","destination":"destination port / airport / city or null","equipment":"e.g. FCL 40HC, LCL, 319.66 kg chargeable or null",
  "transit_days":null,"frequency":"e.g. Weekly or null","valid_until":"YYYY-MM-DD or null",
  "lines":[{"description":"the charge name as the email writes it (never renamed: transport / trucking is not ocean freight)","currency":"3-letter code","rate":0.0,"basis":"shipment|kg|cbm|wm|container","qty":1,"min":null}]}]}
ALTERNATIVES: when the email gives several alternative offers to choose from (a different airline, carrier, routing, sailing or transit time, each with its own price), give ONE entry in "rates" for each alternative and repeat any charge that is common to all. Never merge alternatives into one entry and never keep only the first. "option" is a short name for the alternative, at most 5 words: the airline or carrier, plus the routing or destination only when two alternatives share the airline (e.g. "EK", "QR to DMM", "MSC via Sines"). Prices for several container sizes (20' / 40' / 40HC) are NOT alternatives: one entry per carrier / routing with a line for each size the cargo below needs (every size when the cargo does not say). One offer with several charges (freight, fuel, documentation) is ONE entry with several lines. With a single offer "option" is null. Transit time, validity, weight and routing belong to the alternative they are written under; only a detail written once for the whole email (above or below all alternatives) applies to every alternative.
transit_days is a number: for a range such as "4 to 5 days" use the larger. valid_until is a date: "valid 1 week" counts from the email date ({$emailDate}); a date written without a year (31/01, 31 Jan) is the next such date on or after the email date; "valid 10 days" is the email date + 10; "end of January" is the last day of the next January; null when nothing is written.
"rate" is the price of ONE unit as written; "basis" is that unit: "kg" (per kg, /kg, per chargeable kg, a weight-break column), "cbm" (per cbm), "wm" (per W/M, revenue ton), "container" (per container / unit), "shipment" (per shipment, per BL / AWB, flat, lump sum). "qty" is the number of units: the containers for "container", 1 for "shipment"; for "kg", "cbm" and "wm" put the quantity only when the email states it, else 1.
For "kg" use the chargeable weight the email states for that offer (CW / CHW / chargeable weight) as qty; else 1. For "container" use the number of containers the email prices, else 1.
A charge written as a base plus a per-kg part ("SEK 485 + SEK 1.80/kg") is TWO lines: the base (shipment) and the per-kg part (kg). A per-kg (or per-cbm) charge with a minimum ("2.00/kg or 395 minimum", "min USD 8"): give the per-kg rate with basis "kg" and the minimum amount in "min"; do not work out which one applies.
A surcharge written as a percentage of another charge ("EUR 515 + 17% fuel") is its own line with the amount worked out (EUR 87.55, basis shipment), named e.g. "Fuel surcharge 17%".
Leave out charges that apply only if something happens: "if needed", "as actual if incurred / applied", waiting / detention / storage per hour or day, extra HS codes, re-weighing, photo service, inspection on request.
A number is a price only when it is written as one; never read a postal code, phone, reference, weight or a table's column number as a charge.
Air rates are almost always per kg (e.g. "USD 3.20/kg", "8.00 per kg"), and so are fuel / security surcharges (FSC, SSC, MYC) of air; never read such a price as the total of the shipment.
A weight-break table (Min / -45 / +45 / +100 / +300 / +500 / +1000 kg): give ONE freight line with the rate of the break that fits the chargeable weight of the cargo below (the highest break not above it). When a minimum charge is written and the rate x chargeable weight is less than it, give the minimum instead with basis "shipment".
One line per charge. Leave "lines" empty when no price is given.

CARGO OF THE ENQUIRY
{$cargoText}

EMAIL
From: {$this->from($message)}
Subject: {$subject}
Body:
{$text}
PROMPT;

        $file = collect((array) ($message['attachments'] ?? []))->first(fn ($a) => ($a['content_bytes'] ?? '') !== '' && strlen((string) $a['content_bytes']) < 10_000_000
            && preg_match('/\.(pdf|png|jpe?g)$/i', (string) ($a['name'] ?? '')));

        // the AI now and then answers with nothing usable: it is asked once more before giving up
        $data = null;
        for ($try = 0; $try < 2 && !(is_array($data) && array_key_exists('is_rate', $data)); $try++) {
            try {
                if ($file) {
                    $mime = preg_match('/\.pdf$/i', (string) $file['name']) ? 'application/pdf' : (preg_match('/\.png$/i', (string) $file['name']) ? 'image/png' : 'image/jpeg');
                    $raw = $this->gemini->generateVisionResponse($prompt, (string) $file['content_bytes'], $mime, true, null, 'Auto mail detect');
                } else {
                    $raw = $this->gemini->generateResponse($prompt, true, 0.1, 'Auto mail detect');
                }
            } catch (AiTokenLimitExceededException $e) {
                return ['unavailable' => __('the AI token balance is finished'), 'ok' => false] + $none;
            } catch (\Throwable $e) {
                return ['unavailable' => $e->getMessage(), 'ok' => false] + $none;
            }
            $data = $raw ? json_decode(trim(preg_replace('/^```(?:json)?|```$/m', '', $raw)), true) : null;
        }
        if (!is_array($data) || !array_key_exists('is_rate', $data)) {
            return ['unavailable' => __('the AI gave no usable answer'), 'ok' => false] + $none;
        }

        // one entry per alternative of the email (the agent's details are shared); an older answer with a single "rate" still works
        $agent = (array) ($data['agent'] ?? []);
        $list = is_array($data['rates'] ?? null) ? array_values(array_filter($data['rates'], 'is_array'))
            : (is_array($data['rate'] ?? null) ? [$data['rate']] : []);
        $rates = array_map(fn ($o) => $this->normaliseRate(array_merge($agent, $o), $message), array_slice($list, 0, 12));
        // the same carrier and route given once per container size ("Emirates 20'" and "Emirates 40'HC") is one offer with a line per size
        $merged = [];
        foreach ($rates as $r) {
            $key = mb_strtolower(trim(($r['option'] ?? '') . '|' . ($r['origin'] ?? '') . '|' . ($r['destination'] ?? '')));
            if ($r['option'] && isset($merged[$key])) {
                // a per-shipment charge repeated with each size (BL fee) is counted once
                $same = fn ($a, $b) => $a['basis'] === 'shipment' && $b['basis'] === 'shipment' && $a['rate'] == $b['rate']
                    && $a['currency'] === $b['currency'] && mb_strtolower($a['description']) === mb_strtolower($b['description']);
                foreach ($r['lines'] as $l) {
                    if (!collect($merged[$key]['lines'])->contains(fn ($m) => $same($m, $l))) {
                        $merged[$key]['lines'][] = $l;
                    }
                }
                $merged[$key]['equipment'] = Str::limit(trim(implode(', ', array_unique(array_filter([$merged[$key]['equipment'], $r['equipment']])))), 100, '');
                continue;
            }
            $merged[$key ?: uniqid()] = $r;
        }
        $rates = array_slice(array_values($merged), 0, 8);
        if (!$rates) {
            $rates = [$this->normaliseRate($agent, $message)];
        }

        return [
            'ok' => true,
            'unavailable' => null,
            'is_rate' => (bool) $data['is_rate'],
            'confidence' => max(0.0, min(1.0, (float) ($data['confidence'] ?? 0))),
            'reason' => Str::limit(trim((string) ($data['reason'] ?? '')), 200, ''),
            'rate' => $rates[0],
            'rates' => $rates,
        ];
    }

    /**
     * A customer's email about one of our quotations: what do they want? accept / revise (and which changes) / cancel / a question / other.
     * The answer only fills a reply that waits for a person; nothing on the quotation changes from this.
     *
     * @return array{ok:bool, unavailable:?string, is_reply:bool, decision:string, confidence:float, reason:string, summary:?string, changes:?string}
     */
    public function analyseQuotationReply(array $message, string $quotationNo, string $companyName): array
    {
        $none = ['ok' => false, 'unavailable' => null, 'is_reply' => false, 'decision' => 'other', 'confidence' => 0.0, 'reason' => '', 'summary' => null, 'changes' => null];
        $subject = (string) ($message['subject'] ?? '');
        $text = Str::limit(EnquiryExtractor::plainText((string) ($message['body'] ?? '')) ?: strip_tags((string) ($message['preview'] ?? '')), 4000, '');

        $prompt = <<<PROMPT
You read an email that a customer sent to the freight forwarder "{$companyName}" about its quotation {$quotationNo}.
Read only the customer's newest message (ignore the quoted earlier emails under it) and decide what the customer wants:
- "accept": they agree / confirm / approve the quotation or ask to go ahead with the booking.
- "revise": they want a change (a lower rate, other route, other equipment, other dates, a different term ...) before agreeing.
- "cancel": they decline, cancel, found another provider, or the shipment is not going ahead.
- "question": they only ask a question or for information, without a decision.
- "other": anything else (an automatic reply, a thank-you, unrelated to this quotation).
If it is not an answer to this quotation at all, set "is_reply" to false.

Return ONLY this JSON:
{"is_reply":true|false,"decision":"accept|revise|cancel|question|other","confidence":0.0-1.0,"reason":"one short sentence",
 "summary":"what the customer says, one or two short sentences in English","changes":"the changes they ask for, short, or null"}

EMAIL
From: {$this->from($message)}
Subject: {$subject}
Body:
{$text}
PROMPT;

        try {
            $raw = $this->gemini->generateResponse($prompt, true, 0.1, 'Auto mail detect');
        } catch (AiTokenLimitExceededException $e) {
            return ['unavailable' => __('the AI token balance is finished'), 'ok' => false] + $none;
        } catch (\Throwable $e) {
            return ['unavailable' => $e->getMessage(), 'ok' => false] + $none;
        }

        $data = $raw ? json_decode(trim(preg_replace('/^```(?:json)?|```$/m', '', $raw)), true) : null;
        if (!is_array($data) || !array_key_exists('is_reply', $data)) {
            return ['unavailable' => __('the AI gave no usable answer'), 'ok' => false] + $none;
        }
        $str = fn ($v, int $max) => ($v = trim((string) ($v ?? ''))) !== '' && !in_array(strtolower($v), ['null', 'n/a', 'none', '-'], true) ? Str::limit($v, $max, '') : null;
        $decision = strtolower((string) ($data['decision'] ?? 'other'));

        return [
            'ok' => true,
            'unavailable' => null,
            'is_reply' => (bool) $data['is_reply'],
            'decision' => in_array($decision, \App\Models\Quotation\QuotationReply::DECISIONS, true) ? $decision : 'other',
            'confidence' => max(0.0, min(1.0, (float) ($data['confidence'] ?? 0))),
            'reason' => Str::limit(trim((string) ($data['reason'] ?? '')), 200, ''),
            'summary' => $str($data['summary'] ?? null, 500),
            'changes' => $str($data['changes'] ?? null, 2000),
        ];
    }

    private function normaliseRate(array $r, array $message): array
    {
        $str = fn ($v, int $max) => ($v = trim((string) ($v ?? ''))) !== '' && !in_array(strtolower($v), ['null', 'n/a', 'none', '-'], true) ? Str::limit($v, $max, '') : null;

        $mode = strtolower((string) ($r['mode'] ?? ''));
        $mode = ['sea' => 'sea', 'air' => 'air', 'land' => 'land', 'road' => 'land', 'rail' => 'land'][$mode] ?? null;

        $lines = [];
        foreach (array_slice((array) ($r['lines'] ?? []), 0, 40) as $l) {
            $rate = $l['rate'] ?? null;
            $description = $str($l['description'] ?? null, 100);
            if (!$description || !is_numeric($rate) || (float) $rate <= 0) {
                continue;
            }
            $cur = strtoupper(trim((string) ($l['currency'] ?? '')));
            $qty = is_numeric($l['qty'] ?? null) && (float) $l['qty'] > 0 ? (float) $l['qty'] : 1.0;
            $basis = strtolower(trim((string) ($l['basis'] ?? '')));
            $lines[] = ['description' => $description, 'currency' => preg_match('/^[A-Z]{3}$/', $cur) ? $cur : '', 'rate' => round((float) $rate, 4), 'qty' => $qty,
                'basis' => in_array($basis, ['kg', 'cbm', 'wm', 'container', 'shipment'], true) ? $basis : 'shipment',
                'min' => is_numeric($l['min'] ?? null) && (float) $l['min'] > 0 ? round((float) $l['min'], 4) : null];
        }

        $days = $r['transit_days'] ?? null;
        $valid = null;
        if (!empty($r['valid_until'])) {
            try {
                $date = Carbon::parse((string) $r['valid_until']);
                // a validity well before the email was written is a year read wrong ("31/01" taken as last January): the next one
                $sent = Carbon::parse((string) ($message['received_at'] ?? 'now'))->startOfDay();
                for ($i = 0; $i < 2 && $date->lt($sent->copy()->subDays(60)); $i++) {
                    $date->addYear();
                }
                $valid = $date->toDateString();
            } catch (\Throwable $e) {
                $valid = null;
            }
        }

        return [
            'carrier' => $str($r['carrier'] ?? null, 100) ?: $str($message['from_name'] ?? null, 100) ?: $str($message['from_email'] ?? null, 100),
            // the alternative's own name when the email offers several (another airline / carrier)
            'option' => $str($r['option'] ?? null, 60),
            'contact' => $str($r['contact'] ?? null, 100),
            // from the signature: fills an agent created from this email
            'phone' => $str($r['phone'] ?? null, 40),
            'country' => $str($r['country'] ?? null, 80),
            'city' => $str($r['city'] ?? null, 80),
            'mode' => $mode,
            'origin' => $str($r['origin'] ?? null, 150),
            'destination' => $str($r['destination'] ?? null, 150),
            'equipment' => $str($r['equipment'] ?? null, 100),
            'transit_days' => is_numeric($days) && $days >= 0 && $days <= 999 ? (int) $days : null,
            'frequency' => $str($r['frequency'] ?? null, 50),
            'valid_until' => $valid,
            'lines' => $lines,
        ];
    }

    /** The AI's fields, kept only where they fit Flikma's own values. */
    private function normalise(array $e): array
    {
        $str = fn ($v, int $max = 191) => ($v = trim((string) ($v ?? ''))) !== '' && !in_array(strtolower($v), ['null', 'n/a', 'none', '-'], true) ? Str::limit($v, $max, '') : null;

        $mode = strtolower((string) ($e['mode'] ?? ''));
        $mode = in_array($mode, ['sea', 'air', 'road', 'rail'], true) ? $mode : null;

        $incoterm = strtoupper((string) ($e['incoterm'] ?? ''));
        $incoterm = in_array($incoterm, EnquiryExtractor::INCOTERMS, true) ? $incoterm : null;

        $containers = [];
        foreach ((array) ($e['containers'] ?? []) as $c) {
            $size = strtoupper(trim((string) ($c['size'] ?? '')));
            if (!array_key_exists($size, containerSize())) {
                continue;
            }
            $key = $size;
            $containers[$key] = ['size' => $size, 'type' => EnquiryExtractor::containerType($size), 'quantity' => ($containers[$key]['quantity'] ?? 0) + max(1, min(999, (int) ($c['quantity'] ?? 1)))];
        }

        $number = fn ($v) => is_numeric($v) && (float) $v > 0 ? round((float) $v, 3) : null;
        $service = in_array($e['service_type'] ?? null, ['door_to_door', 'door_to_port', 'port_to_door', 'port_to_port'], true) ? $e['service_type'] : null;

        $date = null;
        if (!empty($e['pickup_date'])) {
            try {
                $d = Carbon::parse((string) $e['pickup_date']);
                $date = $d->isFuture() || $d->isToday() ? $d->toDateString() : null;
            } catch (\Throwable $ex) {
                $date = null;
            }
        }

        $category = in_array($e['category'] ?? null, ['container', 'package'], true) ? $e['category'] : null;

        // a country is not a port: "Germany" as the port of loading is left empty (the origin keeps it)
        $port = function ($text) use ($str, $mode) {
            $text = $str($text, 100);
            if (!$text) {
                return null;
            }
            $found = $this->extractor->port($text, $mode);
            $isCountry = $found && !str_contains($found, ' - ') && in_array(strtolower(trim(explode(',', $found)[0])), array_map('strtolower', countries()), true);

            return $isCountry ? null : $found;
        };

        return [
            'reference' => $str($e['reference'] ?? null, 60),
            'mode' => $mode,
            'category' => $containers ? 'container' : $category,
            'incoterm' => $incoterm,
            'pol' => $port($e['pol'] ?? null),
            'pod' => $port($e['pod'] ?? null),
            'origin' => $str($e['origin'] ?? null, 100),
            'destination' => $str($e['destination'] ?? null, 100),
            'containers' => array_values($containers),
            'weight' => $number($e['weight_kg'] ?? null),
            'volume' => $number($e['volume_cbm'] ?? null),
            'commodity' => $str($e['commodity'] ?? null, 191),
            'service_type' => $service,
            'place_of_receipt' => $str($e['pickup_address'] ?? null, 128),
            'shipper' => $str($e['shipper'] ?? null, 128),
            'customer_name' => $str($e['customer_name'] ?? null, 191),
            'pickup_date' => $date,
        ];
    }

    private function first(array $mailboxes): string
    {
        return (string) ($mailboxes[0] ?? '');
    }

    private function from(array $message): string
    {
        return trim(($message['from_name'] ?? '') . ' <' . ($message['from_email'] ?? '') . '>');
    }
}

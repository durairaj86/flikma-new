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

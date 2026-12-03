<?php

namespace App\Services\Mail;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reads an enquiry email (subject + text) and fills what the enquiry form asks for: shipment mode, container / package,
 * incoterm, port of loading / discharge, containers, weight, volume, pickup place and date, shipper, and the company's own
 * reference. Nothing is guessed: a value that is not in the email stays empty, and a port is only filled when it is clear.
 *
 * Subjects of the form "AL/11/263524//INDIA TO DAMMAM//EXW//SEA//RFQ ..." and bodies with lines such as "POL: VENICE, ITALY",
 * "SHIP VIA: SEA", "DELIVERY TERM: EXW", "Required container: 1x40FT", "Pickup Address: ..." are understood.
 */
class EnquiryExtractor
{
    public const INCOTERMS = ['EXW', 'FCA', 'FAS', 'FOB', 'CFR', 'CIF', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP', 'DAT'];

    /** Words that make an email an enquiry (a request for a price, rate or space). */
    private const ENQUIRY_WORDS = '/\b(rfq|enquiry|inquiry|enquire|quote|quotation|quoting|rates?|pricing|price|freight|shipment|cargo|container|fcl|lcl|pickup|pol|pod|exw|fob|cif|cfr)\b|عرض\s*سعر|استفسار|أسعار|اسعار|شحن|شحنة/iu';

    /** "RE:", "FW:", "AW:", Italian "R:" / "I:", Chinese "回复：" ..., also behind a ticket tag such as [## AE_10281 ##]. */
    private const REPLY_PREFIX = '(?:\[[^\]]*\]\s*)?(?:(?:re|r|fw|fwd|aw|sv|i|tr|wg|rv|enc|回复|答复|转发|رد|إعادة توجيه)\s*[:：]\s*(?:\[[^\]]*\]\s*)?)+';

    /** The company's own reference in a subject, e.g. AL/11/263524 (used to recognise the same enquiry sent twice). */
    public static function reference(string $subject): ?string
    {
        return preg_match('/\b([A-Z]{1,6}\/\d{1,3}\/\d{3,})\b/', $subject, $m) ? $m[1] : null;
    }

    /** Subjects of shipping paperwork and other mail that is not a request for a price. */
    private const NOT_ENQUIRY_SUBJECT = '/\b(mbl|hbl|mawb|hawb|b\/l|bl draft|draft (of )?(bl|mbl|hbl)|bill of lading|booking confirmation|arrival notice|delivery order|invoice|payment advice|statement of account|debit note|credit note|manifest|shipping instruction)\b/i';

    /** The opening of an answer to an enquiry (a partner replying with an offer or an acknowledgement). */
    private const ANSWER_BODY = '/^\W*(?:(?:hello|hi|dear|good (?:day|morning|afternoon))\b[^\n]{0,40}\n+\W*)*(?:good day\W*\n+\W*)?(thank you for (?:your|the) (?:inquiry|enquiry|email|mail|request)|thanks for (?:your|the) (?:inquiry|enquiry)|we (?:are|have) (?:working|received)|please find (?:our|the) (?:offer|quotation|quote|rates?)|(?:our|the) (?:offer|quotation|rates?) (?:is|are)|kindly find (?:our|the) (?:offer|quotation|rates?))/iu';

    /** True when the email reads like an enquiry (not a notice, an answer, paperwork or an invoice). */
    public static function looksLikeEnquiry(string $subject, string $body): bool
    {
        if (preg_match(self::NOT_ENQUIRY_SUBJECT, $subject) || preg_match(self::ANSWER_BODY, ltrim($body))) {
            return false;
        }

        return (bool) preg_match(self::ENQUIRY_WORDS, $subject . ' ' . Str::limit($body, 1500, ''));
    }

    /** Subject without "RE:", "FW:" ... and extra spaces, lower case: the same enquiry sent twice gives the same text. */
    public static function normalizedSubject(string $subject): string
    {
        $subject = preg_replace('/^\s*' . self::REPLY_PREFIX . '/iu', '', $subject);

        return Str::lower(trim(preg_replace('/\s+/u', ' ', (string) $subject)));
    }

    public static function isReplySubject(string $subject): bool
    {
        return (bool) preg_match('/^\s*' . self::REPLY_PREFIX . '/iu', $subject);
    }

    /** Plain text of an email body (HTML or text), without the quoted earlier mail below the new text. */
    public static function plainText(?string $body): string
    {
        $text = (string) $body;
        if ($text === '') {
            return '';
        }
        if (preg_match('/<\s*(html|body|div|p|br|table)\b/i', $text)) {
            $text = preg_replace('#<(style|script|head)\b.*?</\1>#is', ' ', $text);
            $text = preg_replace('#<\s*br\s*/?>|</(p|div|tr|li|h\d|table)>#i', "\n", $text);
            $text = strip_tags($text);
        }
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        // the quoted earlier mail is not part of this enquiry
        $text = preg_split('/\n\s*(?:-{2,}\s*Original Message|_{5,}|From:\s.+\n\s*Sent:|On .{5,80} wrote:|De\s*:\s.+\n)/i', $text)[0];
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/\n\s*\n\s*(\n\s*)+/", "\n\n", $text);

        return trim($text);
    }

    /**
     * @return array{reference:?string, mode:?string, category:string, incoterm:?string, pol:?string, pod:?string,
     *     route:?string, containers:array, weight:?float, volume:?float, place_of_receipt:?string, shipper:?string,
     *     pickup_date:?string}
     */
    public function extract(string $subject, string $body): array
    {
        $text = self::plainText($body);
        $reference = self::reference($subject);
        $tokens = $this->subjectTokens($subject, $reference);

        $mode = $this->mode($tokens, $text, $subject);
        [$subjectFrom, $subjectTo] = $this->route($tokens);

        $polLabel = $this->label($text, ['POL', 'Port of loading', 'Loading port', 'Origin port', 'Port of origin']);
        $podLabel = $this->label($text, ['POD', 'Port of discharge', 'Discharge port', 'Destination port', 'Port of destination']);
        // a port written in the email is kept as written when it is not in the port list; a place read from the subject
        // route (often a country such as INDIA) is only used when it is clearly one port
        $pol = $polLabel ? $this->port($polLabel, $mode) : ($subjectFrom ? $this->port($subjectFrom, $mode, true) : null);
        $pod = $podLabel ? $this->port($podLabel, $mode) : ($subjectTo ? $this->port($subjectTo, $mode, true) : null);

        // the first place that names containers counts them (the same list is often repeated in the subject and the body)
        $containers = $this->containers($subject)
            ?: $this->containers((string) $this->label($text, ['Required container', 'Required containers', 'Container', 'Containers', 'Equipment']))
            ?: $this->containers(Str::limit($text, 1500, ''));
        $isContainer = !empty($containers) || preg_match('/\b(fcl|container)\b/i', $subject . ' ' . $text);

        return [
            'reference' => $reference,
            'mode' => $mode,
            'category' => $isContainer ? 'container' : 'package',
            'incoterm' => $this->incoterm($tokens, $text),
            'pol' => $pol,
            'pod' => $pod,
            'route' => $subjectFrom && $subjectTo ? Str::limit($subjectFrom . ' → ' . $subjectTo, 200, '') : null,
            'containers' => $containers,
            'weight' => $this->number($text, '/(?:gross\s*)?(?:weight|wt)\s*[:\-]?\s*([\d][\d,\.]*)\s*(kgs?|kilos?|tons?|tonnes?|mts?)\b/i', true),
            'volume' => $this->number($text, '/(?:volume|vol)?\s*[:\-]?\s*([\d][\d,\.]*)\s*(cbm|m3|m³|cubic)/i'),
            'place_of_receipt' => $this->label($text, ['Pickup address', 'Pick up address', 'Pickup location', 'Pick-up location', 'Place of receipt', 'Pickup', 'Pick up', 'Pick-up'], 128),
            'shipper' => $this->label($text, ['Shipper', 'Supplier', 'Exporter'], 128) ?: $this->subjectShipper($tokens),
            'commodity' => $this->commodity($text, $tokens, $subjectFrom, $subjectTo),
            'service_type' => $this->serviceType($tokens, $subject . ' ' . Str::limit($text, 1500, '')),
            'origin' => $this->place($this->label($text, ['Origin', 'Country of origin', 'Origin country'], 100) ?: $subjectFrom),
            'destination' => $this->place($this->label($text, ['Destination', 'Country of destination', 'Destination country'], 100) ?: $subjectTo),
            'pickup_date' => $this->date($this->label($text, ['Cargo ready date', 'Cargo ready', 'Ready date', 'Pickup date', 'Pick up date', 'Readiness'])),
        ];
    }

    // ───────────────────────── subject ─────────────────────────

    private function subjectTokens(string $subject, ?string $reference): array
    {
        $subject = self::normalizedSubject($subject) === '' ? '' : preg_replace('/^\s*' . self::REPLY_PREFIX . '/iu', '', $subject);
        if ($reference) {
            $subject = str_replace($reference, ' ', $subject);
        }

        return array_values(array_filter(array_map('trim', preg_split('#\s*(?://|/|\|)\s*#', $subject)), fn ($t) => $t !== ''));
    }

    private function route(array $tokens): array
    {
        $clean = function (string $from, string $to): array {
            $from = trim(preg_replace('/^(?:.*\bfrom\s+|(?:fob|exw|cif|cfr|fca|dap|ddp)\s+)/iu', '', $from), " .-");
            $to = trim(preg_split('/[.;]|\s+PO\b|\s+MRF\b/u', $to)[0], " .-");

            return [$from, $to];
        };
        // a short "A TO B" piece first; a whole sentence ("... from X to Y. PO 123") only when nothing shorter says it
        foreach ([40, 200] as $max) {
            foreach ($tokens as $token) {
                if (preg_match('/^(.{2,' . $max . '}?)\s+(?:to|->|→)\s+(.{2,' . $max . '})$/iu', $token, $m)) {
                    return $clean($m[1], $m[2]);
                }
            }
            // TIANJIN-JED, CHINA-JED
            if ($max === 40) {
                foreach ($tokens as $token) {
                    if (preg_match('/^([A-Za-z][A-Za-z .]{2,29})\s*-\s*([A-Za-z][A-Za-z .]{2,29})$/u', $token, $m)) {
                        return [trim($m[1]), trim($m[2])];
                    }
                }
            }
        }

        return [null, null];
    }

    private function mode(array $tokens, string $text, string $subject): ?string
    {
        $labelled = $this->label($text, ['Ship via', 'Mode of shipment', 'Mode', 'Shipment mode', 'Transport mode']);
        foreach ([$labelled, ...$tokens] as $candidate) {
            $candidate = Str::lower((string) $candidate);
            if ($candidate === '') {
                continue;
            }
            if (preg_match('/^(sea|ocean|sea[-\s]?fcl|sea[-\s]?lcl|fcl|lcl)\b/', $candidate)) {
                return 'sea';
            }
            if (preg_match('/^(air|airfreight|air freight)\b/', $candidate)) {
                return 'air';
            }
            if (preg_match('/^(road|truck|trucking|land|ftl)\b/', $candidate)) {
                return 'road';
            }
            if (preg_match('/^rail\b/', $candidate)) {
                return 'rail';
            }
        }
        $haystack = Str::lower($subject . ' ' . Str::limit($text, 800, ''));
        foreach (['sea' => '/\b(sea freight|ocean freight|sea shipment|container|fcl|lcl)\b/', 'air' => '/\b(air freight|airfreight|air shipment|air cargo)\b/', 'road' => '/\b(road freight|trucking|ftl)\b/', 'rail' => '/\brail freight\b/'] as $mode => $pattern) {
            if (preg_match($pattern, $haystack)) {
                return $mode;
            }
        }

        return null;
    }

 /** A place as text: "INDIA" → "India"; a short code such as JED stays in capitals. */
    private function place(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return Str::limit(preg_match('/^[A-Za-z]{2,3}$/', $value) ? strtoupper($value) : Str::title(Str::lower($value)), 100, '');
    }

    /** "SHPPR: SCAMANDER" / "SHIPPER: LEBO HEALTH CARE" in the subject. */
    private function subjectShipper(array $tokens): ?string
    {
        foreach ($tokens as $token) {
            if (preg_match('/^(?:shppr|shipper|supplier)\s*[:\-]\s*(.{2,100})$/iu', $token, $m)) {
                return Str::limit(trim($m[1]), 128, '');
            }
        }

        return null;
    }

    private function serviceType(array $tokens, string $text): ?string
    {
        foreach ($tokens as $token) {
            if (preg_match('/^(dd|d2d)(\b|[-\s])/i', trim($token))) {
                return 'door_to_door';
            }
        }

        return match (true) {
            (bool) preg_match('/door\s*(?:to|2|-)\s*door|\bd2d\b/i', $text) => 'door_to_door',
            (bool) preg_match('/door\s*(?:to|2|-)\s*port/i', $text) => 'door_to_port',
            (bool) preg_match('/port\s*(?:to|2|-)\s*door/i', $text) => 'port_to_door',
            (bool) preg_match('/port\s*(?:to|2|-)\s*port/i', $text) => 'port_to_port',
            default => null,
        };
    }

    /** The goods: a "Commodity:" line, else the subject piece that is not a route, term, mode, container or reference. */
    private function commodity(string $text, array $tokens, ?string $from, ?string $to): ?string
    {
        $labelled = $this->label($text, ['Commodity', 'Cargo description', 'Description of goods', 'Goods description', 'Goods', 'Product', 'Material'], 191);
        if ($labelled) {
            return $labelled;
        }
        $skip = '/^(sea|air|ocean|road|rail|fcl|lcl|rfq|exw|fob|cif|cfr|fca|fas|cpt|cip|dap|dpu|ddp|dat|dd|d2d|dp|dg|mbl|draft)$/i';
        foreach ($tokens as $token) {
            $t = trim($token);
            $t = trim(preg_replace('/^(?:rfq|rate request|quote request)\s*[:\-]?\s*/iu', '', $t));
            $t = trim(preg_replace('/\s+(?:PO|MRF|OC)\b.*$/u', '', $t));   // a purchase order / reference after the goods
            if (mb_strlen($t) < 3 || mb_strlen($t) > 80 || preg_match($skip, $t)) {
                continue;
            }
            if (preg_match('/\b(to|->|→)\b/i', $t) || ($from && stripos($t, $from) === 0) || ($from && stripos($t, $from) !== false && $to && stripos($t, $to) !== false)) {
                continue;   // the route
            }
            if (preg_match('/^(shppr|shipper|supplier|dd\b|d2d\b)|\b(request|kindly|please|estimate|quote|best|rates?|port|airport|container)\b/i', $t)) {
                continue;
            }
            if (preg_match('/^\d|\d\s*[xX*×+]\s*\d|\b(20|40|45)\s*(ft|hc|hq|gp|fr|rf)\b|^[A-Z]{1,3}\d|\bPO\b|\bMRF\b/', $t)) {
                continue;   // containers, numbers, PO / reference codes
            }
            if (preg_match('/[A-Za-z]{3}/', $t)) {
                // "FLUID-EKM": a short trailing code is a port / place code, not the goods
                $t = preg_replace('/[\s\-]+[A-Z]{2,3}$/', '', $t);
                // "COFFEE BASE 22536 - DOHLE": what follows " - " is a customer / code, not the goods
                $t = trim(preg_split('/\s+-\s+/', $t)[0]);
                $t = trim(preg_replace('/\s+\d{3,}\b.*$/', '', $t));

                return Str::limit(Str::title(Str::lower($t)), 191, '');
            }
        }

        return null;
    }

    private function incoterm(array $tokens, string $text): ?string
    {
        $labelled = strtoupper((string) $this->label($text, ['Delivery term', 'Delivery terms', 'Incoterm', 'Incoterms', 'Terms of delivery']));
        foreach ([$labelled, ...$tokens] as $candidate) {
            if (preg_match('/\b(' . implode('|', self::INCOTERMS) . ')\b/', strtoupper((string) $candidate), $m)) {
                return $m[1];
            }
        }

        return null;
    }

    // ───────────────────────── containers / numbers ─────────────────────────

    /** @return array<int, array{size:string, type:string, quantity:int}> */
    private function containers(string $text): array
    {
        $found = [];
        $add = function (int $qty, string $size, string $kind, bool $joined) use (&$found) {
            [$code, $type] = $this->containerCode($size, $kind);
            $key = $code . '|' . $type;
            $qty = max(1, $qty);
            // "1X40+1X40" is two; the same container named again in a sentence is still the same container
            $found[$key] = ['size' => $code, 'type' => $type, 'quantity' => $joined || !isset($found[$key]) ? ($found[$key]['quantity'] ?? 0) + $qty : max($found[$key]['quantity'], $qty)];
        };
        $kinds = 'hc|hq|rf|rh|ot|fr|tk|gp|dc|ft|reefer|refer|flat\s*rack|open\s*top|tank|high\s*cube|standard|dry';

        // 2 x 40 FR, 1X40+1X40, 2x20', 1x40FT
        if (preg_match_all("/(\d{1,2})\s*[xX×]\s*(20|40|45)\s*['’]?\s*(?:ft|feet)?\s*[\-\s]?({$kinds})?/iu", $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            $prevEnd = null;
            foreach ($all as $m) {
                $start = $m[0][1];
                $joined = $prevEnd !== null && preg_match('/^\s*[+,&]\s*$/', substr($text, $prevEnd, $start - $prevEnd));
                $add((int) $m[1][0], $m[2][0], $m[3][0] ?? '', (bool) $joined);
                $prevEnd = $start + strlen($m[0][0]);
            }
        }
        // (40FT REFER), 40' HC  — one container when no count is written
        if (!$found && preg_match_all("/\b(20|40|45)\s*['’]?\s*(?:ft|feet|foot)?\s*[\-\s]?({$kinds})\b/iu", $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $add(1, $m[1], $m[2], false);
            }
        }

        return array_values($found);
    }

    /** Container type name (as the enquiry form stores it) of a size code such as 40RF. */
    public static function containerType(string $code): string
    {
        return match (true) {
            str_ends_with($code, 'RF'), str_ends_with($code, 'RH') => 'Reefer',
            str_ends_with($code, 'OT') => 'Open Top',
            str_ends_with($code, 'FR') => 'Flat Rack',
            str_ends_with($code, 'TK') => 'Tank',
            default => 'Dry',
        };
    }

    /** [containerSize key such as 40HC, container type such as Dry] */
    private function containerCode(string $size, string $kind): array
    {
        $kind = strtolower(preg_replace('/\s+/', '', $kind));
        $size = (int) $size;

        return match (true) {
            in_array($kind, ['rf', 'reefer', 'refer'], true) => [$size . 'RF', 'Reefer'],
            $kind === 'rh' => ['40RH', 'Reefer'],
            in_array($kind, ['ot', 'opentop'], true) => [($size === 45 ? 40 : $size) . 'OT', 'Open Top'],
            in_array($kind, ['fr', 'flatrack'], true) => [($size === 45 ? 40 : $size) . 'FR', 'Flat Rack'],
            in_array($kind, ['tk', 'tank'], true) => ['20TK', 'Tank'],
            in_array($kind, ['hc', 'hq', 'highcube'], true) => [($size === 20 ? 40 : $size) . 'HC', 'Dry'],
            default => [($size === 45 ? '45HC' : $size . 'GP'), 'Dry'],
        };
    }

    private function number(string $text, string $pattern, bool $weight = false): ?float
    {
        if (!preg_match($pattern, $text, $m)) {
            return null;
        }
        $value = (float) str_replace(',', '', $m[1]);
        if ($weight && preg_match('/^(ton|tonne|mt)/i', $m[2] ?? '')) {
            $value *= 1000;   // the form takes kilograms
        }

        return $value > 0 ? round($value, 3) : null;
    }

    private function date(?string $value): ?string
    {
        if (!$value) {
            return null;
        }
        try {
            $date = Carbon::parse(trim($value));

            return $date->isFuture() || $date->isToday() ? $date->toDateString() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ───────────────────────── body labels ─────────────────────────

    /** The text after a "Label:" at the start of a line (bullets and bold marks allowed). */
    private function label(string $text, array $labels, int $max = 120): ?string
    {
        foreach ($labels as $label) {
            $pattern = '/^[\s\*\-•·>]*' . str_replace('\ ', '\s+', preg_quote($label, '/')) . '\s*[:\-–]\s*(.+)$/imu';
            if (preg_match($pattern, $text, $m)) {
                $value = trim(preg_replace('/[\*_]+/', '', $m[1]), " \t.;");
                if ($value !== '' && !preg_match('/^(n\/?a|tbc|tbd|-+)$/i', $value)) {
                    return Str::limit($value, $max, '');
                }
            }
        }

        return null;
    }

    // ───────────────────────── ports ─────────────────────────

    /**
     * "CODE - Name" of the matching port when it is clear (country given, or one port of that name); otherwise the
     * text as written, so the user sees what the email said.
     */
    public function port(string $text, ?string $mode, bool $onlyIfMatched = false): ?string
    {
        $raw = trim(Str::limit($text, 100, ''));
        $parts = array_values(array_filter(array_map('trim', explode(',', preg_replace('/\([^)]*\)/', '', $text)))));
        $place = $parts[0] ?? '';
        $country = count($parts) > 1 ? end($parts) : null;

        // "DAMMAM/JEDDAH PORT": the first of several is taken
        $place = trim(explode('/', $place)[0]);
        $place = trim(preg_replace('/\b(sea\s*port|seaport|air\s*port|airport|port of|port|harbou?r|terminal|icd)\b/i', ' ', $place));
        $place = trim(preg_replace('/\s+/', ' ', $place));
        if ($place === '' || mb_strlen($place) < 2) {
            return $onlyIfMatched ? null : ($raw ?: null);
        }

        $countryCode = $country ? $this->countryCode($country) : null;
        $table = $mode === 'air' ? 'airports' : 'ports';
        $alias = ['venice' => 'venezia', 'dammam' => 'ad dammam', 'dubai' => 'jebel ali'];
        $name = $alias[strtolower($place)] ?? $place;

        $query = fn () => DB::table($table)->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'));

        $match = null;
        if (preg_match('/^[A-Za-z]{3}$/', $place)) {
            // a three-letter code (JED, DMM): the port whose code ends with it, in the country given or Saudi Arabia
            $rows = $query()->whereRaw('UPPER(code) LIKE ?', ['__' . strtoupper($place)])->get(['code', 'name', 'country_name']);
            $match = $rows->firstWhere('country_name', $countryCode ?: 'SA') ?? ($rows->count() === 1 ? $rows->first() : null);
        }
        if (!$match) {
            $rows = $query()->whereRaw('LOWER(name) = ?', [strtolower($name)])->get(['code', 'name', 'country_name']);
            if ($countryCode) {
                $rows = $rows->where('country_name', $countryCode);
            }
            $match = $rows->count() === 1 ? $rows->first() : null;
            if (!$match && $countryCode) {
                $rows = $query()->where('country_name', $countryCode)->whereRaw('LOWER(name) LIKE ?', [strtolower($name) . '%'])->get(['code', 'name', 'country_name']);
                $match = $rows->count() === 1 ? $rows->first() : null;
            }
        }

        if ($match) {
            return Str::limit($match->code . ' - ' . $match->name, 100, '');
        }

        return $onlyIfMatched ? null : ($raw ?: null);
    }

    private function countryCode(string $name): ?string
    {
        $name = strtolower(trim($name));
        $alias = ['uae' => 'AE', 'u.a.e' => 'AE', 'ksa' => 'SA', 'usa' => 'US', 'uk' => 'GB', 'england' => 'GB'];
        if (isset($alias[$name])) {
            return $alias[$name];
        }
        foreach (countries() as $code => $label) {
            if (strtolower($label) === $name || strtolower($code) === $name) {
                return $code;
            }
        }

        return null;
    }
}

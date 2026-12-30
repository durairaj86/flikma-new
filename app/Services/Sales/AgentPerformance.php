<?php

namespace App\Services\Sales;

use App\Models\Enquiry\EnquiryCarrierRate;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How each agent / carrier did before, for Best rate: their past rates on other enquiries (how many were confirmed, how many chosen),
 * the jobs that came from a chosen rate of theirs (or name them as carrier) and whether those arrived on time, and how fast they
 * answered our rate requests. A rate is matched to its history by its agent (Sales > Agents) or, without one, by carrier name.
 * Everything is read in a few queries for all the rates at once.
 */
class AgentPerformance
{
    /** days late that still count as on time (ports and feeders rarely land on the exact day) */
    public const ON_TIME_GRACE = 1;

    /**
     * @param  Collection<int, EnquiryCarrierRate>  $rates  the rates being compared
     * @return array<int, array> keyed by rate id: rates, confirmed, wins, jobs, on_time, response_hours
     */
    public static function forRates(Collection $rates, int $enquiryId): array
    {
        $companyId = (int) companyId();
        $key = fn ($r) => $r->agent_id ? 'a' . $r->agent_id : 'n' . mb_strtolower(trim((string) $r->carrier));
        $agentIds = $rates->pluck('agent_id')->filter()->unique()->values();
        $names = $rates->whereNull('agent_id')->map(fn ($r) => mb_strtolower(trim((string) $r->carrier)))->filter()->unique()->values();

        // their past rates on other enquiries
        $past = EnquiryCarrierRate::where('enquiry_id', '!=', $enquiryId)
            ->where(fn ($q) => $q->whereIn('agent_id', $agentIds)->orWhere(fn ($w) => $w->whereNull('agent_id')->whereIn(DB::raw('lower(trim(carrier))'), $names)))
            ->get(['id', 'agent_id', 'carrier', 'status', 'is_selected', 'enquiry_id', 'transit_days', 'created_at']);
        $pastByKey = $past->groupBy($key);

        // jobs made from their chosen rates (rate -> quotation -> job), and jobs naming them as carrier
        $chosenIds = $past->where('is_selected', true)->pluck('id');
        $quoteRate = $chosenIds->isEmpty() ? collect() : \App\Support\OwnRecords::restrict(DB::table('quotations'), 'quotations')->where('company_id', $companyId)->whereIn('carrier_rate_id', $chosenIds)->pluck('carrier_rate_id', 'id');
        $jobs = \App\Support\OwnRecords::restrict(DB::table('jobs'), 'jobs')->where('company_id', $companyId)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereIn('quotation_id', $quoteRate->keys())->orWhereIn(DB::raw('lower(trim(carrier))'), $names->merge($rates->pluck('carrier')->map(fn ($c) => mb_strtolower(trim((string) $c))))->unique()))
            ->get(['id', 'quotation_id', 'carrier', 'etd', 'eta', 'atd', 'ata']);
        $rateById = $past->keyBy('id');

        // when we asked each agent (our rate requests) and when their rate came in, per enquiry
        $emails = $agentIds->isEmpty() ? collect() : \App\Models\Sales\Agent::withTrashed()->whereIn('id', $agentIds)->pluck('email', 'id')->map(fn ($e) => strtolower((string) $e));
        $asked = $emails->isEmpty() ? collect() : DB::table('email_queues')->where('company_id', $companyId)->where('type', 'enquiry-rate-request')
            ->where('related_type', 'enquiry')->whereNotNull('sent_at')->whereIn(DB::raw('lower(`to`)'), $emails->values())
            ->get(['to', 'related_id', 'sent_at']);

        $out = [];
        foreach ($rates as $r) {
            $k = $key($r);
            $mine = $pastByKey->get($k, collect());
            $carrierName = mb_strtolower(trim((string) $r->carrier));

            // on time: arrived by the promised ETA (+ grace), or, with no ETA, within the quoted transit days of the rate it came from
            $myJobs = $jobs->filter(function ($j) use ($quoteRate, $rateById, $k, $key, $carrierName) {
                $fromRate = $j->quotation_id && isset($quoteRate[$j->quotation_id]) ? $rateById->get($quoteRate[$j->quotation_id]) : null;

                return ($fromRate && $key($fromRate) === $k) || ($j->carrier && mb_strtolower(trim($j->carrier)) === $carrierName);
            });
            $judged = 0;
            $onTime = 0;
            foreach ($myJobs as $j) {
                $ata = self::date($j->ata);
                if (!$ata) {
                    continue;   // not arrived yet
                }
                $eta = self::date($j->eta);
                $atd = self::date($j->atd);
                $quoted = $j->quotation_id && isset($quoteRate[$j->quotation_id]) ? $rateById->get($quoteRate[$j->quotation_id])?->transit_days : null;
                if ($eta) {
                    $late = $eta->diffInDays($ata, false) > self::ON_TIME_GRACE;
                } elseif ($atd && $quoted && $atd->lte($ata)) {
                    $late = $atd->diffInDays($ata) > $quoted + self::ON_TIME_GRACE;
                } else {
                    continue;   // nothing to judge it by
                }
                $judged++;
                $onTime += $late ? 0 : 1;
            }

            // reply time: rate received minus our request to this agent on the same enquiry (this one and earlier ones)
            $hours = [];
            if ($r->agent_id && ($mail = $emails->get($r->agent_id))) {
                foreach ($mine->concat([$r]) as $p) {
                    $sent = $asked->first(fn ($a) => strtolower($a->to) === $mail && (int) $a->related_id === (int) $p->enquiry_id);
                    if ($sent && $p->created_at) {
                        $h = Carbon::parse($sent->sent_at)->diffInMinutes($p->created_at, false) / 60;
                        if ($h > 0 && $h < 24 * 30) {
                            $hours[] = $h;
                        }
                    }
                }
            }

            $out[$r->id] = [
                'rates' => $mine->count(),
                'confirmed' => $mine->where('status', EnquiryCarrierRate::CONFIRMED)->count(),
                'wins' => $mine->where('is_selected', true)->count(),
                'jobs' => $judged,
                'on_time' => $onTime,
                'response_hours' => $hours ? round(array_sum($hours) / count($hours), 1) : null,
            ];
        }

        return $out;
    }

    /** A job date stored as text (Y-m-d or d-m-Y); null when empty or unreadable. */
    private static function date(?string $v): ?Carbon
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        try {
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
                return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay() : null;
            }
            if (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})$/', $v, $m)) {
                return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? Carbon::create((int) $m[3], (int) $m[2], (int) $m[1])->startOfDay() : null;
            }
        } catch (\Throwable) {
        }

        return null;
    }
}

<?php

namespace App\Services\Sales;

use App\Models\Enquiry\EnquiryCarrierRate;
use App\Models\Sales\Agent;
use Illuminate\Support\Collection;

/**
 * "Best rate" for an enquiry: scores the confirmed, unexpired carrier rates 0-100 on price, transit days, the agent's Trust and
 * Service stars (Sales > Agents), past business with that agent / carrier, and how sure the reading of the quote is.
 * A missing fact counts as neutral (and is shown as such) so a rate is never punished for what nobody has recorded.
 */
class CarrierRateScorer
{
    /** share of the 100 points */
    public const WEIGHTS = ['price' => 35, 'days' => 15, 'trust' => 15, 'service' => 15, 'history' => 10, 'confidence' => 10];

    private const NEUTRAL = 0.6;

    /** past wins that give full marks for past business */
    private const FULL_HISTORY = 5;

    /**
     * @param  Collection<int, EnquiryCarrierRate>  $rates  the comparable rates of one enquiry (two or more)
     * @return array<int, array> one row per rate, best first: rate, score, parts (0-1 each), facts, best (bool)
     */
    public static function rank(Collection $rates, int $enquiryId): array
    {
        $agents = Agent::withTrashed()->whereIn('id', $rates->pluck('agent_id')->filter()->unique())->get()->keyBy('id');
        $minCost = $rates->where('cost_total', '>', 0)->min('cost_total') ?: 0;
        $minDays = $rates->whereNotNull('transit_days')->where('transit_days', '>', 0)->min('transit_days') ?: 0;

        $rows = [];
        foreach ($rates as $r) {
            $agent = $r->agent_id ? $agents->get($r->agent_id) : null;
            $wins = self::wins($r, $enquiryId);
            $confidence = $r->ai_confidence !== null ? (float) $r->ai_confidence : 1.0;   // typed in or confirmed by a person: full

            $parts = [
                'price' => $minCost > 0 && $r->cost_total > 0 ? $minCost / (float) $r->cost_total : 0.0,
                'days' => $minDays > 0 && $r->transit_days > 0 ? $minDays / (float) $r->transit_days : self::NEUTRAL,
                'trust' => $agent?->trust_rating ? $agent->trust_rating / 5 : self::NEUTRAL,
                'service' => $agent?->service_rating ? $agent->service_rating / 5 : self::NEUTRAL,
                'history' => min($wins, self::FULL_HISTORY) / self::FULL_HISTORY,
                'confidence' => $confidence,
            ];
            $score = 0.0;
            foreach (self::WEIGHTS as $k => $w) {
                $score += $parts[$k] * $w;
            }
            $rows[] = [
                'rate' => $r, 'agent' => $agent, 'score' => (int) round($score), 'parts' => $parts, 'best' => false,
                'facts' => [
                    'wins' => $wins, 'trust' => $agent?->trust_rating, 'service' => $agent?->service_rating,
                    'confidence' => $confidence, 'days_known' => $r->transit_days > 0,
                ],
            ];
        }
        // an expired rate is shown for reference but cannot be used: it goes after the usable ones and is never the best
        usort($rows, fn ($a, $b) => [(int) $a['rate']->isExpired(), $b['score'], $a['rate']->cost_total] <=> [(int) $b['rate']->isExpired(), $a['score'], $b['rate']->cost_total]);
        if ($rows && !$rows[0]['rate']->isExpired()) {
            $rows[0]['best'] = true;
        }

        return $rows;
    }

    /**
     * Why the first row is the best, in plain sentences: overall lead, then each factor against the other offers, then where it
     * gains or loses points against each of them.
     *
     * @return array{points: array<int, array{0: string, 1: string, 2: bool}>, versus: array<int, string>} [icon, text, isPlus]
     */
    public static function explain(array $rows, string $cur): array
    {
        $fmt = fn ($v) => $cur . ' ' . number_format((float) $v, decimals());
        $best = $rows[0];
        $b = $best['rate'];
        $others = array_slice($rows, 1);
        $points = [];

        $second = $others[0] ?? null;
        $points[] = ['bi-trophy', __('Highest total score: :s out of 100, :d points ahead of :name (:s2).', [
            's' => $best['score'], 'd' => $best['score'] - $second['score'], 'name' => $second['rate']->carrier, 's2' => $second['score'],
        ]), true];

        // price
        $cheapest = collect($rows)->sortBy(fn ($x) => (float) $x['rate']->cost_total)->first();
        if ((float) $b->cost_total <= (float) $cheapest['rate']->cost_total) {
            $next = collect($others)->sortBy(fn ($x) => (float) $x['rate']->cost_total)->first();
            $points[] = ['bi-cash-coin', __('Lowest price: :p, :d less than :name.', ['p' => $fmt($b->cost_total), 'd' => $fmt($next['rate']->cost_total - $b->cost_total), 'name' => $next['rate']->carrier]), true];
        } else {
            $points[] = ['bi-cash-coin', __('Not the cheapest: :d more than :name (:p), but it makes up for it on the other points below.', [
                'd' => $fmt($b->cost_total - $cheapest['rate']->cost_total), 'name' => $cheapest['rate']->carrier, 'p' => $fmt($cheapest['rate']->cost_total)]), false];
        }

        // transit days
        if ($best['facts']['days_known']) {
            $fastest = collect($rows)->filter(fn ($x) => $x['facts']['days_known'])->sortBy(fn ($x) => $x['rate']->transit_days)->first();
            $points[] = $fastest['rate']->id === $b->id || $fastest['rate']->transit_days == $b->transit_days
                ? ['bi-clock', __('Fastest transit: :d days.', ['d' => $b->transit_days]), true]
                : ['bi-clock', __('Transit :d days, :x days slower than :name.', ['d' => $b->transit_days, 'x' => $b->transit_days - $fastest['rate']->transit_days, 'name' => $fastest['rate']->carrier]), false];
        } else {
            $points[] = ['bi-clock', __('Transit days not given, counted as average.'), false];
        }

        // trust / service
        foreach (['trust' => __('Trust'), 'service' => __('Service')] as $k => $label) {
            $mine = $best['facts'][$k];
            $top = collect($others)->max(fn ($x) => $x['facts'][$k] ?? 0);
            if (!$mine) {
                $points[] = [$k === 'trust' ? 'bi-shield-check' : 'bi-headset', __(':f not rated for this agent, counted as average.', ['f' => $label]), false];
            } else {
                $points[] = [$k === 'trust' ? 'bi-shield-check' : 'bi-headset', $mine >= $top
                    ? __(':f :n out of 5, the highest of these offers.', ['f' => $label, 'n' => $mine])
                    : __(':f :n out of 5, lower than another offer (:m).', ['f' => $label, 'n' => $mine, 'm' => $top]), $mine >= $top];
            }
        }

        // past business and confidence
        $w = $best['facts']['wins'];
        $points[] = ['bi-briefcase', $w ? trans_choice('Past business: chosen once before on another enquiry.|Past business: chosen :n times before on other enquiries.', $w, ['n' => $w]) : __('No past business with it yet.'), $w > 0];
        $points[] = ['bi-patch-check', $b->ai_confidence !== null
            ? __('Read from the agent\'s email; the reading was :p% sure.', ['p' => (int) round($best['facts']['confidence'] * 100)])
            : __('Entered or checked by your staff, so fully trusted.'), $b->ai_confidence === null || $best['facts']['confidence'] >= 0.8];

        // where it gains and loses points against each other offer
        $names = ['price' => __('rate'), 'days' => __('transit days'), 'trust' => __('trust'), 'service' => __('service'), 'history' => __('past business'), 'confidence' => __('confidence')];
        $versus = [];
        foreach ($others as $o) {
            $gain = $lose = [];
            foreach (self::WEIGHTS as $k => $wt) {
                $d = round(($best['parts'][$k] - $o['parts'][$k]) * $wt, 1);
                if ($d > 0) {
                    $gain[] = $names[$k] . ' +' . $d;
                } elseif ($d < 0) {
                    $lose[] = $names[$k] . ' ' . $d;
                }
            }
            $versus[] = __('Against :name (:s): gains on :gain', ['name' => $o['rate']->carrier, 's' => $o['score'], 'gain' => $gain ? implode(', ', $gain) : '—'])
                . ($lose ? '; ' . __('loses on :lose', ['lose' => implode(', ', $lose)]) : '') . '.';
        }

        return ['points' => $points, 'versus' => $versus];
    }

    /** Times this agent (or, with no agent, a carrier of the same name) was the selected rate on another enquiry. */
    private static function wins(EnquiryCarrierRate $r, int $enquiryId): int
    {
        $q = EnquiryCarrierRate::where('is_selected', true)->where('enquiry_id', '!=', $enquiryId);
        if ($r->agent_id) {
            $q->where('agent_id', $r->agent_id);
        } else {
            $q->whereRaw('lower(carrier) = ?', [mb_strtolower(trim((string) $r->carrier))]);
        }

        return $q->count();
    }
}

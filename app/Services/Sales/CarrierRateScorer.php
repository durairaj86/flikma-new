<?php

namespace App\Services\Sales;

use App\Models\Enquiry\EnquiryCarrierRate;
use App\Models\Sales\Agent;
use Illuminate\Support\Collection;

/**
 * "Best rate" for an enquiry: scores its carrier rates 0-100 on price, transit days, the agent's Trust and Service stars
 * (Sales > Agents), how the agent did before (on-time delivery of past jobs, past rates chosen, share of past rates confirmed,
 * how fast they answer: AgentPerformance), how long the quote stays valid, and how sure the reading of the quote is.
 * A missing fact counts as neutral (and is shown as such) so a rate is never punished for what nobody has recorded.
 */
class CarrierRateScorer
{
    /** share of the 100 points */
    public const WEIGHTS = [
        'price' => 28, 'days' => 10, 'ontime' => 15, 'trust' => 8, 'service' => 8,
        'history' => 10, 'confirmed' => 6, 'response' => 5, 'validity' => 5, 'confidence' => 5,
    ];

    /** past rates needed before the share of confirmed ones counts (one rate says little) */
    private const MIN_SAMPLE = 2;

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
        // an air rate whose freight is surely per kg but saved as the total cannot be compared on price until its qty is fixed
        $cargo = \App\Services\Mail\AutoMailDetector::cargoOf($enquiryId);
        $doubt = $rates->mapWithKeys(fn ($r) => [$r->id => $r->perKgSuspect($cargo['mode'], $cargo['chargeable_kg'])]);
        $minCost = $rates->reject(fn ($r) => $doubt[$r->id])->where('cost_total', '>', 0)->min('cost_total') ?: 0;
        $minDays = $rates->whereNotNull('transit_days')->where('transit_days', '>', 0)->min('transit_days') ?: 0;
        $perf = AgentPerformance::forRates($rates, $enquiryId);

        $rows = [];
        foreach ($rates as $r) {
            $agent = $r->agent_id ? $agents->get($r->agent_id) : null;
            $p = $perf[$r->id] ?? ['rates' => 0, 'confirmed' => 0, 'wins' => 0, 'jobs' => 0, 'on_time' => 0, 'response_hours' => null];
            $wins = $p['wins'];
            $daysLeft = $r->valid_until ? (int) today()->diffInDays($r->valid_until, false) : null;
            // how sure the reading was; typed in or confirmed by a person: full; read from email before readings were scored: 0.8
            $confidence = match (true) {
                $r->ai_confidence !== null => (float) $r->ai_confidence,
                $r->isPending() && $r->source === 'Email' => 0.8,
                default => 1.0,
            };

            $parts = [
                'price' => $minCost > 0 && $r->cost_total > 0 && !$doubt[$r->id] ? min(1.0, $minCost / (float) $r->cost_total) : 0.0,
                'days' => $minDays > 0 && $r->transit_days > 0 ? $minDays / (float) $r->transit_days : self::NEUTRAL,
                'trust' => $agent?->trust_rating ? $agent->trust_rating / 5 : self::NEUTRAL,
                'service' => $agent?->service_rating ? $agent->service_rating / 5 : self::NEUTRAL,
                'history' => min($wins, self::FULL_HISTORY) / self::FULL_HISTORY,
                // past jobs that arrived on time; no finished job yet: average
                'ontime' => $p['jobs'] ? $p['on_time'] / $p['jobs'] : self::NEUTRAL,
                // share of their past rates you confirmed (a rate nobody confirmed was usually not usable)
                'confirmed' => $p['rates'] >= self::MIN_SAMPLE ? $p['confirmed'] / $p['rates'] : self::NEUTRAL,
                // average reply time to our rate requests: a day or less full marks, a week or more 0.2
                'response' => $p['response_hours'] === null ? self::NEUTRAL : max(0.2, min(1.0, 1 - ($p['response_hours'] - 24) / 180)),
                // days the quote stays valid: three weeks or more full marks; expired nothing; no date: average
                'validity' => $daysLeft === null ? self::NEUTRAL : ($daysLeft < 0 ? 0.0 : min(1.0, 0.3 + $daysLeft / 30)),
                'confidence' => $confidence,
            ];
            $score = 0.0;
            foreach (self::WEIGHTS as $k => $w) {
                $score += $parts[$k] * $w;
            }
            $rows[] = [
                'rate' => $r, 'agent' => $agent, 'score' => (int) round($score), 'parts' => $parts, 'best' => false,
                'doubt' => $doubt[$r->id] ? __(':line has qty 1 but the cargo is :kg chargeable kg: the rate looks per kg. Edit the rate and enter the kg as qty.', ['line' => $doubt[$r->id], 'kg' => $cargo['chargeable_kg']]) : null,
                'facts' => [
                    'wins' => $wins, 'trust' => $agent?->trust_rating, 'service' => $agent?->service_rating,
                    'confidence' => $confidence, 'days_known' => $r->transit_days > 0,
                    'past_rates' => $p['rates'], 'past_confirmed' => $p['confirmed'], 'jobs' => $p['jobs'], 'on_time' => $p['on_time'],
                    'response_hours' => $p['response_hours'], 'days_left' => $daysLeft,
                ],
            ];
        }
        // an expired rate, or one whose per-kg price is saved as the total, is shown for reference but goes after the usable ones and is never the best
        $out = fn ($row) => (int) ($row['rate']->isExpired() || $row['doubt']);
        usort($rows, fn ($a, $b) => [$out($a), $b['score'], $a['rate']->cost_total] <=> [$out($b), $a['score'], $b['rate']->cost_total]);
        if ($rows && !$out($rows[0])) {
            $rows[0]['best'] = true;
            self::markSecond($rows);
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
        $priced = collect($rows)->reject(fn ($x) => $x['doubt']);
        $cheapest = $priced->sortBy(fn ($x) => (float) $x['rate']->cost_total)->first();
        if (!$cheapest || (float) $b->cost_total <= (float) $cheapest['rate']->cost_total) {
            $next = collect($others)->reject(fn ($x) => $x['doubt'])->sortBy(fn ($x) => (float) $x['rate']->cost_total)->first();
            $points[] = !$next ? ['bi-cash-coin', __('Lowest price: :p.', ['p' => $fmt($b->cost_total)]), true] : ['bi-cash-coin', __('Lowest price: :p, :d less than :name.', ['p' => $fmt($b->cost_total), 'd' => $fmt($next['rate']->cost_total - $b->cost_total), 'name' => $next['rate']->carrier]), true];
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

        // on-time delivery, confirmations and reply speed: how the agent did before
        $f = $best['facts'];
        $points[] = ['bi-truck', $f['jobs']
            ? __('On time in :n of :m past jobs (:p%).', ['n' => $f['on_time'], 'm' => $f['jobs'], 'p' => (int) round($f['on_time'] * 100 / $f['jobs'])])
            : __('No finished job with this agent yet, so on-time delivery counts as average.'), $f['jobs'] && $f['on_time'] / $f['jobs'] >= 0.8];
        if ($f['past_rates'] >= self::MIN_SAMPLE) {
            $points[] = ['bi-check2-square', __(':n of their :m past rates were confirmed.', ['n' => $f['past_confirmed'], 'm' => $f['past_rates']]), $f['past_confirmed'] / $f['past_rates'] >= 0.5];
        }
        if ($f['response_hours'] !== null) {
            $points[] = ['bi-reply', __('Replies to rate requests in about :h hours.', ['h' => $f['response_hours']]), $f['response_hours'] <= 24];
        }

        // past business and confidence
        $w = $best['facts']['wins'];
        $points[] = ['bi-briefcase', $w ? trans_choice('Past business: chosen once before on another enquiry.|Past business: chosen :n times before on other enquiries.', $w, ['n' => $w]) : __('No past business with it yet.'), $w > 0];
        $points[] = ['bi-patch-check', match (true) {
            $b->ai_confidence !== null => __('Read from the agent\'s email; the reading was :p% sure.', ['p' => (int) round($best['facts']['confidence'] * 100)]),
            $b->isPending() && $b->source === 'Email' => __('Read from the agent\'s email, not checked yet.'),
            default => __('Entered or checked by your staff, so fully trusted.'),
        }, $best['facts']['confidence'] >= 0.8];

        // where it gains and loses points against each other offer
        $names = ['price' => __('rate'), 'days' => __('transit days'), 'ontime' => __('on-time delivery'), 'trust' => __('trust'), 'service' => __('service'),
            'history' => __('past business'), 'confirmed' => __('confirmed before'), 'response' => __('reply speed'), 'validity' => __('validity'), 'confidence' => __('confidence')];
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

    /** points behind the best within which the runner-up is always worth a look */
    public const SECOND_CLOSE = 15;

    /** points behind within which it is still worth it when it beats the best on price, days or the agent's stars */
    public const SECOND_EDGE = 25;

    /**
     * With three rates or more, the runner-up is marked as the second choice when it is worth it: close to the best, or better
     * on something that matters (cheaper, faster, a better-rated agent). Never an expired one. Adds 'second' and 'second_reason'.
     */
    private static function markSecond(array &$rows): void
    {
        foreach ($rows as &$r) {
            $r['second'] = false;
            $r['second_reason'] = [];
        }
        unset($r);
        if (count($rows) < 3 || !isset($rows[1]) || $rows[1]['rate']->isExpired() || $rows[1]['doubt']) {
            return;
        }
        $best = $rows[0];
        $two = $rows[1];
        $gap = $best['score'] - $two['score'];
        $base = strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');
        $fmt = fn ($v) => $base . ' ' . number_format(abs((float) $v), decimals());

        $edges = [];
        $costDiff = (float) $two['rate']->cost_total - (float) $best['rate']->cost_total;
        if ($costDiff < 0) {
            $edges[] = __(':a cheaper', ['a' => $fmt($costDiff)]);
        }
        if ($two['facts']['days_known'] && $best['facts']['days_known'] && $two['rate']->transit_days < $best['rate']->transit_days) {
            $edges[] = __(':n days faster', ['n' => $best['rate']->transit_days - $two['rate']->transit_days]);
        }
        if (($two['facts']['trust'] ?? 0) > ($best['facts']['trust'] ?? 0)) {
            $edges[] = __('more trusted agent');
        }
        if (($two['facts']['service'] ?? 0) > ($best['facts']['service'] ?? 0)) {
            $edges[] = __('better service');
        }
        if ($gap > self::SECOND_CLOSE && !($edges && $gap <= self::SECOND_EDGE)) {
            return;
        }
        // what it costs you against the best, so the choice is clear
        $trade = [];
        if ($costDiff > 0) {
            $trade[] = __(':a more', ['a' => $fmt($costDiff)]);
        }
        if ($two['facts']['days_known'] && $best['facts']['days_known'] && $two['rate']->transit_days > $best['rate']->transit_days) {
            $trade[] = __(':n days slower', ['n' => $two['rate']->transit_days - $best['rate']->transit_days]);
        }
        $rows[1]['second'] = true;
        $rows[1]['second_reason'] = array_merge(
            [__(':n points behind the best', ['n' => $gap])],
            $edges,
            $trade
        );
    }
}

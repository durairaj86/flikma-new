<?php

namespace App\Services\Finance;

/**
 * Money rounding for ledger entries. Document lines keep 4 decimals, the document totals and the ledger 2: rounding each
 * line (or each account) on its own can leave the entry a cent away from the document total. fit() rounds the parts to
 * 2 decimals and puts the remainder on the largest part, so the parts always add up to the document's own total.
 */
class Rounding
{
    /**
     * @param array $parts  key => amount (any precision)
     * @param float $target the total the rounded parts must add up to (already 2 decimals: sub_total, base_sub_total ...)
     * @return array key => amount rounded to $decimals, summing exactly to $target
     */
    public static function fit(array $parts, float $target, int $decimals = 2): array
    {
        if (!$parts) {
            return [];
        }
        $rounded = array_map(fn ($v) => round((float) $v, $decimals), $parts);
        $diff = round(round($target, $decimals) - array_sum($rounded), $decimals);
        if (abs($diff) >= 0.5 / (10 ** $decimals)) {
            // the largest part absorbs the remainder (a cent or two), where it matters least
            uasort($parts, fn ($a, $b) => abs((float) $b) <=> abs((float) $a));
            $largest = array_key_first($parts);
            $rounded[$largest] = round($rounded[$largest] + $diff, $decimals);
        }

        return $rounded;
    }
}

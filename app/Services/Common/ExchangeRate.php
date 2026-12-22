<?php

namespace App\Services\Common;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** The rate to turn one unit of a currency into another, for places with no person to type it (a rate read from an email). */
class ExchangeRate
{
    /** USD is pegged for SAR, the same figure /currency/rate gives the forms; other pairs come from the rate service. Null when unknown. */
    public static function rate(string $from, string $to): ?float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);
        if ($from === $to) {
            return 1.0;
        }
        if ($from === 'USD' && $to === 'SAR') {
            return 3.76;
        }
        $key = config('services.exchangerate.key');
        if (!$key) {
            return null;
        }

        $cacheKey = "fx:{$from}:{$to}";
        if ($cached = Cache::get($cacheKey)) {
            return (float) $cached;
        }
        try {
            $r = Http::timeout(5)->get("https://v6.exchangerate-api.com/v6/{$key}/pair/{$from}/{$to}");
            $x = (float) ($r->json('conversion_rate') ?? 0);
        } catch (\Throwable $e) {
            return null;
        }
        if ($x <= 0) {
            return null;   // not remembered: the next try asks again
        }
        Cache::put($cacheKey, $x, now()->addHours(12));

        return $x;
    }
}

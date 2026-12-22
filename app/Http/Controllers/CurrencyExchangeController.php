<?php

namespace App\Http\Controllers;

use App\Services\Common\ExchangeRate;

class CurrencyExchangeController extends Controller
{
    /** How much one unit of $base is in $target, for the forms' exchange-rate boxes (the same rates the rest of the app uses). */
    public function getExchangeRate($base, $target, $amount = 1)
    {
        $base = strtoupper((string) $base);
        $target = strtoupper((string) $target);
        if (!preg_match('/^[A-Z]{3}$/', $base) || !preg_match('/^[A-Z]{3}$/', $target)) {
            return response()->json(['error' => true, 'message' => __('Unknown currency')], 422);
        }
        $rate = ExchangeRate::rate($base, $target);
        if (!$rate) {
            return response()->json(['error' => true, 'message' => __('The exchange rate for :from could not be found. Enter it by hand.', ['from' => $base])], 422);
        }

        return ['conversion_rate' => $rate, 'conversion_result' => round($rate * (float) $amount, 6)];
    }
}

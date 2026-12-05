<?php

namespace App\Services\Job;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The country (two-letter code) of a job's POL / POD, for the flag next to it on the job list.
 * A port or airport is saved on the job as its code or as "CODE - Name" (JED - King Abdulaziz International Airport, NLGRA-'s-Gravendeel),
 * sometimes as plain text (Jebel Ali). The code is looked up in the ports / airports lists; a port whose country column is not a country code
 * (a few imported rows hold a coordinate) falls back to the first two letters of its 5-letter UN/LOCODE; plain text is matched by name.
 */
class PortCountry
{
    private static array $byName = [];

    /** code => ISO2 for every port and airport (cached for a day: about 23,000 short rows). */
    private static function codes(): array
    {
        return Cache::remember('port-country-codes-v1', now()->addDay(), function () {
            $map = [];
            foreach (DB::table('ports')->get(['code', 'country_name']) as $p) {
                if ($iso = self::clean($p->country_name, $p->code)) {
                    $map[strtoupper(trim($p->code))] = $iso;
                }
            }
            foreach (DB::table('airports')->get(['code', 'country_name']) as $a) {
                if ($iso = self::clean($a->country_name, null)) {
                    $map[strtoupper(trim($a->code))] ??= $iso;
                }
            }

            return $map;
        });
    }

    /** A usable country code: the stored one, else the first two letters of a UN/LOCODE. */
    private static function clean($country, $code): ?string
    {
        $country = strtoupper(trim((string) $country));
        if (preg_match('/^[A-Z]{2}$/', $country)) {
            return $country;
        }
        $code = strtoupper(trim((string) $code));

        return preg_match('/^[A-Z]{5}$/', $code) ? substr($code, 0, 2) : null;
    }

    /** Two-letter country code of a saved POL / POD value, or null when it cannot be told. */
    public static function iso(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $codes = self::codes();
        // "CODE - Name", "CODE-Name" or just "CODE"
        if (preg_match('/^([A-Za-z]{3,5})(?=\s*-|\s*$)/', $value, $m) && isset($codes[strtoupper($m[1])])) {
            return $codes[strtoupper($m[1])];
        }
        // plain text: the name of a port or airport
        $name = mb_strtolower(trim(preg_replace('/^[A-Za-z]{3,5}\s*-\s*/', '', $value)));
        if (!array_key_exists($name, self::$byName)) {
            $row = DB::table('ports')->whereRaw('LOWER(name) = ?', [$name])->first(['code', 'country_name'])
                ?: DB::table('airports')->whereRaw('LOWER(name) = ?', [$name])->first(['code', 'country_name']);
            // "Jebel Ali" is "Port of Jebel Ali" in the list: the shortest port or airport name that contains it
            if (!$row && mb_strlen($name) >= 4) {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $name) . '%';
                $row = DB::table('ports')->whereRaw('LOWER(name) LIKE ?', [$like])->orderByRaw('LENGTH(name)')->first(['code', 'country_name'])
                    ?: DB::table('airports')->whereRaw('LOWER(name) LIKE ?', [$like])->orderByRaw('LENGTH(name)')->first(['code', 'country_name']);
            }
            self::$byName[$name] = $row ? self::clean($row->country_name, $row->code) : null;
        }

        return self::$byName[$name];
    }
}

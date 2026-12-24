<?php

namespace App\Services\Ocr\Support;

use App\Models\Master\Description;
use App\Models\Master\Unit;
use App\Models\Supplier\Supplier;

/** Finds the company's own master records (supplier, description, unit) for values read from a document. */
class MasterMatcher
{
    private const UNIT_SYNONYMS = [
        'pcs' => ['pcs', 'pc', 'piece', 'pieces', 'nos', 'no', 'no.', 'each', 'ea', 'unit', 'units'],
        'kg' => ['kg', 'kgs', 'kilogram', 'kilograms'],
        'box' => ['box', 'boxes', 'bx'],
        'ctn' => ['ctn', 'carton', 'cartons'],
    ];

    /** VAT number first (unique per supplier), then the exact name, then a partial name. Company-scoped by CompanyScopeTrait. */
    public static function supplier(string $name, string $taxNumber = ''): ?Supplier
    {
        $digits = preg_replace('/\D/', '', Normalizer::digits($taxNumber));
        if (strlen($digits) >= 8) {
            $byVat = Supplier::where('vat_number', $digits)->first();
            if ($byVat) {
                return $byVat;
            }
        }
        if ($name === '') {
            return null;
        }

        return Supplier::whereRaw('LOWER(name_en) = ?', [mb_strtolower($name)])->first()
            ?? Supplier::where('name_en', 'like', '%' . $name . '%')->first();
    }

    public static function description(string $text): ?object
    {
        if ($text === '') {
            return null;
        }
        $needle = mb_strtolower($text);
        $all = Description::pickable();   // only active ones are ever suggested

        return $all->first(fn ($d) => mb_strtolower($d->description) === $needle)
            ?? $all->first(fn ($d) => $d->description !== '' && (str_contains($needle, mb_strtolower($d->description)) || str_contains(mb_strtolower($d->description), $needle)));
    }

    public static function unit(string $text): ?object
    {
        $needle = mb_strtolower(trim($text));
        if ($needle === '') {
            return null;
        }
        $candidates = [$needle];
        foreach (self::UNIT_SYNONYMS as $list) {
            if (in_array($needle, $list, true)) {
                $candidates = $list;
                break;
            }
        }

        return Unit::units()->first(fn ($u) => in_array(mb_strtolower((string) $u->unit_name), $candidates, true)
            || in_array(mb_strtolower((string) $u->unit_symbol), $candidates, true));
    }
}

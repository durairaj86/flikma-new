<?php

namespace App\Models\Enquiry;

use App\Traits\CompanyScopeTrait;
use App\Traits\Log\LogHistoryTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One carrier's offer on an enquiry: internal buying cost, compared before the quotation. See the create migration. */
class EnquiryCarrierRate extends Model
{
    use CompanyScopeTrait, LogHistoryTrait, SoftDeletes;

    protected $fillable = [
        'enquiry_id', 'carrier', 'contact', 'mode', 'origin', 'destination', 'equipment', 'transit_days', 'frequency',
        'valid_until', 'source', 'note', 'lines', 'freight_total', 'other_total', 'cost_total', 'is_selected', 'created_by',
        'status', 'confirmed_by', 'confirmed_at', 'agent_id', 'ai_confidence',
    ];

    protected $casts = ['lines' => 'array', 'valid_until' => 'date', 'is_selected' => 'boolean', 'confirmed_at' => 'datetime'];

    public const PENDING = 'pending';
    public const CONFIRMED = 'confirmed';

    public function enquiry(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    /** The agent of Sales > Agents it came from (kept when the agent is deleted later). */
    public function agent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\Sales\Agent::class)->withTrashed();
    }

    /** Read from an agent's email and not yet confirmed by a person: not compared, not selectable. */
    /** The change log (LogHistoryTrait) names a record by this. */
    public function getNameAttribute(): ?string
    {
        return $this->carrier;
    }

    /** What the carrier quoted in each currency (rate x qty per line), e.g. ['USD' => 1200.0, 'SAR' => 300.0]. */
    public function receivedByCurrency(string $base): array
    {
        $base = strtoupper($base);
        $out = [];
        foreach ($this->lines ?? [] as $l) {
            $cur = strtoupper($l['currency'] ?? $base);
            $out[$cur] = ($out[$cur] ?? 0) + (float) ($l['rate'] ?? 0) * (float) ($l['qty'] ?? 1);
        }

        return $out;
    }

    /** A line in another currency still has no real exchange rate (1 or none), so the company-currency total is not converted. */
    public function needsExchangeRate(string $base): bool
    {
        $base = strtoupper($base);
        foreach ($this->lines ?? [] as $l) {
            if (strtoupper($l['currency'] ?? $base) !== $base && self::noRate($l['ex_rate'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lines and totals with today's exchange rate filled in for every foreign line that has none (rate 1 or empty).
     * Null when a currency has no rate today. Nothing is saved: [lines, freight total, other total].
     */
    public function withTodaysRates(string $base): ?array
    {
        $base = strtoupper($base);
        $lines = [];
        foreach ($this->lines ?? [] as $l) {
            $lc = strtoupper($l['currency'] ?? $base);
            if ($lc !== $base && self::noRate($l['ex_rate'] ?? null)) {
                $l['ex_rate'] = \App\Services\Common\ExchangeRate::rate($lc, $base);
                if (!$l['ex_rate']) {
                    return null;
                }
            }
            $lines[] = $l;
        }

        return self::totalLines($lines, $base);
    }

    /**
     * A foreign line's exchange rate that was never really entered: empty, zero or exactly 1. Below 1 is a real rate
     * (1 SEK = 0.357 SAR, 1 INR = 0.04 SAR), so only exactly 1 means "not set".
     */
    public static function noRate($exRate): bool
    {
        $x = (float) ($exRate ?? 0);

        return $x <= 0 || abs($x - 1.0) < 1e-9;
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /**
     * A freight line that is surely a per-kg price saved as the whole amount: on an air enquiry of 45 kg or more, a line with qty 1 whose name says per kg, or a freight line that
     * comes to less than 1 (company currency) per chargeable kg; no air freight is that cheap. Mostly "USD 8/kg" read from an
     * agent's email before rates were multiplied by the weight. Returns the line's description, else null.
     */
    public function perKgSuspect(?string $mode, ?float $chargeableKg): ?string
    {
        if ($mode !== 'air' || !$chargeableKg || $chargeableKg < 45) {
            return null;
        }
        foreach ($this->lines ?? [] as $l) {
            $d = (string) ($l['description'] ?? '');
            if ((float) ($l['qty'] ?? 1) == 1.0 && (float) ($l['local'] ?? 0) > 0
                && (self::saysPerKg($d) || (self::isFreightLine($d) && (float) $l['local'] < $chargeableKg))) {
                return (string) $l['description'];
            }
        }

        return null;
    }

    /** A charge name that is the main freight: ocean / sea / air freight, O/F, A/F, basic freight, "net rates" (an airline rate per kg). */
    public static function isFreightLine(string $description): bool
    {
        return (bool) preg_match('#freight|frieght|\b[oa]\s?/\s?f\b|\bocean\b|\bfrt\b|\bnet\s+rates?\b|\bbasic\s+rate\b#i', $description);
    }

    public function hasFreightLine(): bool
    {
        return collect($this->lines ?? [])->contains(fn ($l) => self::isFreightLine((string) ($l['description'] ?? '')) && (float) ($l['rate'] ?? 0) > 0);
    }

    /**
     * Why this rate cannot be compared on price as it is, or null: an air freight per kg saved as the total, or, on a sea / air enquiry
     * where other offers carry freight, no freight at all (only trucking, clearance or local charges: a part of the job).
     *
     * @return array{short: string, long: string}|null
     */
    public function doubtReason(?string $mode, ?float $chargeableKg, bool $othersHaveFreight): ?array
    {
        if ($line = $this->perKgSuspect($mode, $chargeableKg)) {
            return ['short' => __('Looks per kg: enter :kg kg as qty', ['kg' => $chargeableKg]),
                'long' => __(':line has qty 1 but the cargo is :kg chargeable kg: the rate looks per kg. Edit the rate and enter the kg as qty.', ['line' => $line, 'kg' => $chargeableKg])];
        }
        if ($othersHaveFreight && in_array($mode, ['sea', 'air'], true) && !$this->hasFreightLine()) {
            return ['short' => __('No freight charge: part of the job only?'),
                'long' => __('No freight charge in this offer: it may cover only part of the job (trucking, clearance or local charges). Check it before you compare.')];
        }

        return null;
    }

    /** A charge name that says its price is per kg: "per kg", "/kg", "per chargeable kg", "USD 3.2 kg". */
    public static function saysPerKg(string $description): bool
    {
        return (bool) preg_match('#(per|/)\s*(chargeable\s*|ch\.?\s*)?(kg|kilo)#i', $description);
    }

    public function isExpired(): bool
    {
        return $this->valid_until && $this->valid_until->lt(today());
    }

    /**
     * Clean charge lines and total them in the company currency; a line whose name says "freight" counts as freight, the rest as other.
     *
     * @return array{0: array, 1: float, 2: float} lines, freight total, other total
     */
    public static function totalLines(array $rows, string $base): array
    {
        $base = strtoupper($base);
        $lines = [];
        $freight = $other = 0.0;
        foreach ($rows as $l) {
            $rate = (float) ($l['rate'] ?? 0);
            if (trim((string) ($l['description'] ?? '')) === '' && $rate == 0.0) {
                continue;
            }
            $cur = strtoupper($l['currency'] ?? $base);
            $exRate = $cur === $base ? 1.0 : ((float) ($l['ex_rate'] ?? 0) ?: 1.0);
            $qty = (float) ($l['qty'] ?? 1) ?: 1.0;
            $local = round($rate * $qty * $exRate, 2);
            $lines[] = ['description' => trim((string) ($l['description'] ?? '')), 'currency' => $cur, 'ex_rate' => $exRate, 'rate' => $rate, 'qty' => $qty, 'local' => $local];
            if (preg_match('/freight/i', (string) ($l['description'] ?? ''))) {
                $freight += $local;
            } else {
                $other += $local;
            }
        }

        return [$lines, round($freight, 2), round($other, 2)];
    }
}

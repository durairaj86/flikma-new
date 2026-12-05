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
        'status', 'confirmed_by', 'confirmed_at',
    ];

    protected $casts = ['lines' => 'array', 'valid_until' => 'date', 'is_selected' => 'boolean', 'confirmed_at' => 'datetime'];

    public const PENDING = 'pending';
    public const CONFIRMED = 'confirmed';

    /** Read from an agent's email and not yet confirmed by a person: not compared, not selectable. */
    /** The change log (LogHistoryTrait) names a record by this. */
    public function getNameAttribute(): ?string
    {
        return $this->carrier;
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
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

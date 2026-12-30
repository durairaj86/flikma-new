<?php

namespace App\Models\Quotation;

use App\Models\Customer\Customer;
use App\Models\Master\LogisticActivity;
use App\Models\Prospect\Prospect;
use App\Models\Master\Salesperson\Salesperson;
use App\Traits\Log\LogHistoryTrait;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\CompanyScopeTrait;

class Quotation extends Model
{
    use CompanyScopeTrait, \App\Traits\OwnRecordsTrait, LogHistoryTrait, SoftDeletes;

    protected $fillable = [
        'customer_id', 'posted_at', 'valid_until', 'services', 'salesman',
        'prepared_by', 'quotation_type', 'shipment_mode', 'shipment_category',
        'incoterm', 'pol', 'pod', 'place_of_receipt', 'place_of_delivery',
        'final_destination', 'carrier', 'terms', 'shipper', 'volume', 'pickup_date',
        'prospect_id',
        // Container / Consignment header fields
        'department', 'vessel_name', 'voyage_no', 'no_of_pcs',
        'gross_weight', 'weight_unit', 'volume_weight', 'volume_unit',
        'chargeable_unit', 'hs_code', 'cargo_description', 'consignment_remarks',
        'container_type', 'no_of_containers',
        'subject', 'customer_ref', 'stackable', 'cargo_type', 'weight_class', 'cargo_summary', 'term_sections',
    ];

    protected $casts = [
        'services' => 'array',
        'customer_response_at' => 'datetime',
        'expiry_reminded_at' => 'datetime',
        'term_sections' => 'array',
        'stackable' => 'boolean',
    ];

    /** Cargo flags printed in the cargo summary line, e.g. (3.252 CBM / SEA / LCL / STACKABLE / GENERAL CARGO / NON-DG / NORMAL WEIGHT). */
    public const CARGO_TYPES = ['general' => 'General Cargo', 'dg' => 'DG Cargo', 'reefer' => 'Reefer Cargo', 'odc' => 'ODC Cargo'];
    public const WEIGHT_CLASSES = ['normal' => 'Normal Weight', 'heavy' => 'Heavy Weight'];

    /** customer_status: the customer's own answer from the accept / reject link in the quotation email. */
    public const CUSTOMER_NO_ANSWER = 0;
    public const CUSTOMER_ACCEPTED = 1;
    public const CUSTOMER_REJECTED = 2;

    /** Days before valid_until when the salesperson gets an "expires soon" follow-up. */
    public const EXPIRY_REMINDER_DAYS = 3;

    /** The first quotation of a revision chain (revisions point at it with parent_quotation_id). */
    public function rootId(): int
    {
        return (int) ($this->parent_quotation_id ?: $this->id);
    }

    /** Every version of this quotation, oldest first (the original and its -R1, -R2 ...). */
    public function revisionChain()
    {
        $root = $this->rootId();

        return static::where(fn($q) => $q->whereKey($root)->orWhere('parent_quotation_id', $root))
            ->orderBy('revision_count')->orderBy('id')
            ->get(['id', 'row_no', 'status', 'revision_count', 'revision_notes', 'posted_at', 'valid_until', 'created_at']);
    }

    /** Who follows this quotation up: the salesperson's user, else whoever created it. */
    public function followUpOwnerId(): ?int
    {
        $userId = $this->salesperson_id
            ? Salesperson::withoutGlobalScopes()->whereKey($this->salesperson_id)->value('user_id')
            : null;

        return (int) ($userId ?: $this->user_id) ?: null;
    }

    /**
     * Quotation total in the company currency: the fixed lines that count (common lines + the primary option's, see in_total);
     * grand_total is not kept up to date.
     */
    public function chargesTotal(): float
    {
        return (float) ($this->relationLoaded('charges') ? $this->charges->where('in_total', true)->sum('local_amount') : $this->charges()->where('in_total', true)->sum('local_amount'));
    }

    /**
     * After the options or lines change: exactly one primary option (the customer's choice, else Option 1), the header carrier follows it,
     * and in_total marks the lines that make the quotation value (fixed lines with no option or the primary option's).
     */
    public function refreshOptionTotals(?int $primaryId = null): void
    {
        $options = QuotationOption::where('quotation_id', $this->id)->orderBy('option_no')->get();
        $primary = $options->firstWhere('id', $primaryId) ?? $options->firstWhere('is_primary', true) ?? $options->first();
        if ($options->isNotEmpty()) {
            QuotationOption::where('quotation_id', $this->id)->update(['is_primary' => false]);
            QuotationOption::whereKey($primary->id)->update(['is_primary' => true]);
            if ($primary->carrier && $primary->carrier !== $this->carrier) {
                static::withoutGlobalScopes()->whereKey($this->id)->update(['carrier' => $primary->carrier]);
                $this->carrier = $primary->carrier;
            }
        }
        QuotationCharge::where('quotation_id', $this->id)->update(['in_total' => false]);
        QuotationCharge::where('quotation_id', $this->id)->where('basis', 'fixed')
            ->where(fn($q) => $q->whereNull('option_id')->when($primary, fn($q) => $q->orWhere('option_id', $primary->id)))
            ->update(['in_total' => true]);
    }

    /** Term sections to print, in order: [['title' => ..., 'body' => ...]]; a quotation saved before sections keeps its one terms text. */
    public function termSectionsList(): array
    {
        $sections = collect($this->term_sections ?? [])->filter(fn($s) => trim((string) ($s['body'] ?? '')) !== '')->values()->all();
        if (!$sections && trim((string) $this->terms) !== '') {
            $sections = [['title' => 'Terms & Conditions', 'body' => (string) $this->terms]];
        }

        return $sections;
    }

    /** Sea categories that sail on their own vessel booking. Only these have a Tentative ETD (not air, LCL / consolidation, courier, land). */
    public const ETD_CATEGORIES = ['', 'fcl', 'break-bulk'];

    public function hasEtd(): bool
    {
        return strtolower((string) $this->shipment_mode) === 'sea'
            && in_array(strtolower((string) $this->shipment_category), self::ETD_CATEGORIES, true);
    }

    /**
     * The cargo summary line under the greeting, e.g. (2 x 20' & 1 x 40' / SEA / FCL / GENERAL CARGO / NON-DG / NORMAL WEIGHT) or
     * (3 CRATES / CW: 1568 KG / AIR / STACKABLE / ...): the typed override, else built from the containers, the packages and the cargo flags.
     */
    public function cargoSummaryLine(): string
    {
        if (filled($this->cargo_summary)) {
            return '(' . trim($this->cargo_summary, " ()") . ')';
        }
        $num = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
        $containers = $this->relationLoaded('containers') ? $this->containers : $this->containers()->get();
        $packages = $this->relationLoaded('packages') ? $this->packages : $this->packages()->get();
        $mode = strtolower((string) $this->shipment_mode);
        $mode = $mode === 'road' ? 'land' : $mode;
        $parts = [];

        // containers: 2 x 20' & 1 x 40'
        $byType = $containers->filter(fn($c) => filled($c->container_size))->groupBy('container_size')
            ->map(fn($rows, $size) => max(1, (int) $rows->sum(fn($c) => (float) ($c->qty ?: $c->quantity ?: 1)))  . ' x ' . $size);
        if ($byType->isNotEmpty()) {
            $parts[] = $byType->implode(' & ');
        }
        // packages: 3 CRATES, volume, air chargeable weight (header figures when there are no package lines)
        $pcs = (float) $packages->sum('quantity') ?: (float) $this->no_of_pcs;
        if ($pcs > 0) {
            $types = $packages->pluck('package_type')->filter()->unique();
            $type = $types->count() === 1 ? (packageType()[$types->first()] ?? (is_numeric($types->first()) ? null : $types->first())) : null;
            $parts[] = $num($pcs) . ' ' . strtoupper($type ? \Illuminate\Support\Str::plural($type, (int) $pcs) : ($pcs == 1 ? 'PKG' : 'PKGS'));
        }
        $volume = (float) $packages->sum('volume') ?: (float) $containers->sum('volume') ?: (float) $this->volume;
        if ($volume > 0 && $mode !== 'air') {
            $parts[] = 'VOLUME: ' . $num($volume) . ' ' . ($this->volume_unit ?: 'CBM');
        }
        $gross = (float) $packages->sum('total_weight') ?: (float) $containers->sum('gross_weight') ?: (float) $this->gross_weight;
        $chargeable = (float) $packages->sum('chargeable_weight') ?: max((float) $this->volume_weight, 0);
        // no gross weight on the print (user 2026-12-24); air still shows the chargeable weight
        if ($mode === 'air' && max($chargeable, $gross) > 0) {
            $parts[] = 'CW: ' . $num(max($chargeable, $gross)) . ' KG';
        }
        if ($mode) {
            $parts[] = strtoupper($mode);
        }
        if ($this->shipment_category) {
            $parts[] = strtoupper((string) (shipmentCategory()[$this->shipment_category] ?? $this->shipment_category));
        }
        if ($this->stackable !== null) {
            $parts[] = $this->stackable ? 'STACKABLE' : 'NON-STACKABLE';
        }
        if ($this->cargo_type) {
            $parts[] = strtoupper(self::CARGO_TYPES[$this->cargo_type] ?? $this->cargo_type);
            $parts[] = $this->cargo_type === 'dg' ? 'DG' : 'NON-DG';
        } elseif ($containers->contains(fn($c) => (int) $c->hazardous === 1)) {
            $parts[] = 'DG';
        }
        if ($this->weight_class) {
            $parts[] = strtoupper(self::WEIGHT_CLASSES[$this->weight_class] ?? $this->weight_class);
        }

        return $parts ? '(' . implode(' / ', $parts) . ')' : '';
    }

    public function containers()
    {
        return $this->hasMany(QuotationContainer::class);
    }

    public function packages()
    {
        return $this->hasMany(QuotationPackage::class);
    }

    public function charges()
    {
        return $this->hasMany(QuotationCharge::class)->orderBy('line_no');
    }

    /** The lines that make the quotation value (see in_total): for withSum('valueCharges as total', 'local_amount'). */
    public function valueCharges()
    {
        return $this->hasMany(QuotationCharge::class)->where('in_total', true);
    }

    public function options()
    {
        return $this->hasMany(QuotationOption::class)->orderBy('option_no');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(Salesperson::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(LogisticActivity::class);
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    protected function postedAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    /**
     * Mutator for valid_until.
     */
    protected function validUntil(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    /**
     * Mutator for pickup_date.
     */
    protected function pickupDate(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }
}

<?php

namespace App\Models\Finance\Asset;

use App\Enums\AssetStatusEnum;
use App\Models\Finance\Account\Account;
use App\Models\Supplier\Supplier;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Traits\CompanyScopeTrait;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Asset extends Model
{
    use CompanyScopeTrait, SoftDeletes;

    protected $fillable = [
        'company_id',
        'row_no',
        'name_en',
        'name_ar',
        'category_id',
        'acquisition_date',
        'cost',
        'residual_value',
        'initial_accumulated',
        'useful_life_months',
        'months_already_depreciated',
        'depreciation_method',
        'status',
        'depreciation_start_date',
        'disposed_at',
        'closed_at',
        'notes',
        'is_active',
        'created_by',
        'updated_by',
        // New fields
        'supplier_id',
        'running_asset_account_id',
        'depreciation_expense_account_id',
        'invoice_number',
        'invoice_date',
        'serial_no',
        'location',
        'accumulated_account_id',
        'funding',
        'funding_account_id',
        'purchase_finance_id',
        'disposal_amount',
        'disposal_account_id',
        'disposal_finance_id',
    ];

    protected $casts = [
        'acquisition_date' => 'date',
        'depreciation_start_date' => 'date',
        'disposed_at' => 'date',
        'closed_at' => 'date',
        'invoice_date' => 'date',
        'cost' => 'decimal:2',
        'residual_value' => 'decimal:2',
        'initial_accumulated' => 'decimal:2',
        'disposal_amount' => 'decimal:2',
        'useful_life_months' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'category_id');
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class, 'asset_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(AssetAttachment::class, 'asset_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function runningAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'running_asset_account_id');
    }

    public function depreciationExpenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'depreciation_expense_account_id');
    }

    public function scopeStatus($query, $statusName)
    {
        $val = AssetStatusEnum::fromName($statusName);
        if ($val) {
            $query->where('status', $val);
        }
        return $query;
    }

    protected function acquisitionDate(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function depreciationStartDate(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    public function accumulatedAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'accumulated_account_id');
    }

    /** First day of the month depreciation starts (falls back to the acquisition date). */
    public function startMonth(): Carbon
    {
        $raw = $this->getRawOriginal('depreciation_start_date') ?: $this->getRawOriginal('acquisition_date');

        return Carbon::parse($raw)->startOfMonth();
    }

    /** Straight line, monthly: (cost - residual) / useful life in months. */
    public function monthlyDepreciation(): float
    {
        return $this->useful_life_months > 0
            ? round(((float) $this->cost - (float) $this->residual_value) / $this->useful_life_months, 2)
            : 0.0;
    }

    /** Depreciation charged so far: brought forward + every posted month. */
    public function accumulated(): float
    {
        $posted = $this->relationLoaded('depreciations')
            ? $this->depreciations->sum('amount')
            : $this->depreciations()->sum('amount');

        return round((float) $this->initial_accumulated + (float) $posted, 2);
    }

    public function bookValue(): float
    {
        return round((float) $this->cost - $this->accumulated(), 2);
    }

    /** What is still to be depreciated before the book value reaches the residual value. */
    public function remainingDepreciable(): float
    {
        return max(0, round((float) $this->cost - (float) $this->residual_value - $this->accumulated(), 2));
    }

    public function lastPeriod(): ?string
    {
        return $this->depreciations()->max('period');
    }

    public function isDisposed(): bool
    {
        return (int) $this->status === AssetStatusEnum::DISPOSED->value;
    }

    /** Current / Running / Closed follows what is posted; Disposed is set by the disposal. */
    public function refreshStatus(): void
    {
        if ($this->isDisposed()) {
            return;
        }
        $this->load('depreciations');
        $status = $this->depreciations->isEmpty() ? AssetStatusEnum::CURRENT
            : ($this->remainingDepreciable() > 0.004 ? AssetStatusEnum::RUNNING : AssetStatusEnum::CLOSED);
        if ((int) $this->status !== $status->value) {
            $this->forceFill(['status' => $status->value])->saveQuietly();
        }
    }

    public function getAccumulatedDepreciationAttribute(): float
    {
        return $this->accumulated();
    }

    public function getBookValueAttribute(): float
    {
        return max(0.0, $this->bookValue());
    }
}

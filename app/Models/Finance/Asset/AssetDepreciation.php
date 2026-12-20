<?php

namespace App\Models\Finance\Asset;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\CompanyScopeTrait;

class AssetDepreciation extends Model
{
    use CompanyScopeTrait;

    protected $fillable = [
        'company_id',
        'asset_id',
        'finance_id',
        'period',
        'period_start',
        'period_end',
        'amount',
        'accumulated',
        'book_value',
        'posted',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'posted' => 'boolean',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}

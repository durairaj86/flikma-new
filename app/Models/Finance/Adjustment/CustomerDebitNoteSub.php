<?php

namespace App\Models\Finance\Adjustment;

use App\Models\Master\Description;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerDebitNoteSub extends Model
{
    use SoftDeletes;

    public function customerDebitNote(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CustomerDebitNote::class);
    }

    public function description()
    {
        return $this->belongsTo(Description::class);
    }
}

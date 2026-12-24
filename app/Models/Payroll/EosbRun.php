<?php

namespace App\Models\Payroll;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One month's end of service accrual for the company (one voucher). */
class EosbRun extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'month', 'year', 'posting_date', 'total', 'employee_count', 'user_id'];

    protected $casts = [
        'posting_date' => 'date',
        'total' => 'decimal:2',
    ];

    public function accruals(): HasMany
    {
        return $this->hasMany(EosbAccrual::class, 'run_id');
    }

    public function voucherNo(): string
    {
        return sprintf('EOS-%d%02d', $this->year, $this->month);
    }
}

<?php

namespace App\Models\Payroll;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An employee's line in a monthly end of service accrual: entitlement to date and the movement booked that month. */
class EosbAccrual extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'run_id', 'employee_id', 'as_of', 'service_years', 'wage', 'entitlement', 'amount'];

    protected $casts = [
        'as_of' => 'date',
        'service_years' => 'decimal:4',
        'wage' => 'decimal:2',
        'entitlement' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(EosbRun::class, 'run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'employee_id');
    }
}

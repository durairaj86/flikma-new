<?php

namespace App\Models\Payroll;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The end of service benefit paid when an employee leaves (draft → paid); paying it releases the employee's provision. */
class EosbSettlement extends Model
{
    use BelongsToCompany;

    /** Reason for leaving => [label, Labour Law article]. Resignation is the only one with a reduced benefit; art. 80 has none. */
    public const REASONS = [
        'termination' => ['Termination by the employer', 'Art. 84'],
        'contract_end' => ['End of fixed-term contract', 'Art. 84'],
        'resignation' => ['Resignation', 'Art. 85'],
        'article_87' => ['Leaving for force majeure / marriage or childbirth (female)', 'Art. 87'],
        'article_80' => ['Dismissal under Article 80 (no benefit)', 'Art. 80'],
    ];

    protected $fillable = [
        'company_id', 'employee_id', 'reason', 'last_working_day', 'service_years', 'wage', 'full_entitlement', 'factor', 'amount',
        'provision_released', 'status', 'payment_date', 'bank_account_id', 'remarks', 'user_id',
    ];

    protected $casts = [
        'last_working_day' => 'date',
        'payment_date' => 'date',
        'service_years' => 'decimal:4',
        'wage' => 'decimal:2',
        'full_entitlement' => 'decimal:2',
        'factor' => 'decimal:4',
        'amount' => 'decimal:2',
        'provision_released' => 'decimal:2',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'employee_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Finance\Account\Account::class, 'bank_account_id');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function reasonLabel(): string
    {
        return __(self::REASONS[$this->reason][0] ?? $this->reason);
    }

    public function voucherNo(): string
    {
        return 'EOS-S-' . $this->id;
    }
}

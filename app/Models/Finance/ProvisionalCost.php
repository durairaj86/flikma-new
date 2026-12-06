<?php

namespace App\Models\Finance;

use App\Models\Job\Job;
use App\Models\Supplier\Supplier;
use App\Traits\CompanyScopeTrait;
use App\Traits\Log\LogHistoryTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** What a supplier is expected to bill for a job, before the supplier's invoice arrives (not posted to the accounts). See the create migration. */
class ProvisionalCost extends Model
{
    use CompanyScopeTrait, LogHistoryTrait, SoftDeletes;

    public const WAITING = 1;
    public const REPLACED = 2;
    public const CANCELLED = 3;

    protected $fillable = ['row_no', 'unique_row_no', 'job_id', 'supplier_id', 'description', 'currency', 'currency_rate', 'amount', 'base_amount',
        'posted_at', 'note', 'status', 'replaced_by_id', 'replaced_by_no', 'replaced_at', 'user_id'];

    protected $casts = ['posted_at' => 'date', 'replaced_at' => 'datetime'];

    public function job()
    {
        return $this->belongsTo(Job::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    /** The change log names a record by this. */
    public function getNameAttribute(): ?string
    {
        return $this->row_no;
    }

    /**
     * A supplier invoice was approved: the provisional costs of the same job and supplier that were waiting are replaced by it.
     * Nobody has to close them by hand.
     */
    public static function closeFor($invoice): int
    {
        if (!$invoice->job_id || !$invoice->supplier_id) {
            return 0;
        }
        $rows = static::withoutGlobalScopes()->where('company_id', $invoice->company_id)->where('job_id', $invoice->job_id)
            ->where('supplier_id', $invoice->supplier_id)->where('status', self::WAITING)->get();
        foreach ($rows as $pc) {
            $pc->forceFill(['status' => self::REPLACED, 'replaced_by_id' => $invoice->id, 'replaced_by_no' => $invoice->row_no, 'replaced_at' => now()])->save();
        }
        if ($rows->isNotEmpty()) {
            \App\Services\Job\JobInvoiceSummary::refresh((int) $invoice->job_id);
        }

        return $rows->count();
    }
}

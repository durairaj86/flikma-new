<?php

namespace App\Models\Finance\SupplierInvoice;

use App\Models\Documents\Documents;
use App\Models\Job\Job;
use App\Models\Supplier\Supplier;
use App\Traits\Log\LogHistoryTrait;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use App\Traits\CompanyScopeTrait;

class SupplierInvoice extends Model
{
    use CompanyScopeTrait, LogHistoryTrait, SoftDeletes;

    protected static function booted(): void
    {
        // an approved supplier invoice replaces the provisional costs waiting for the same job and supplier (see ProvisionalCost::closeFor)
        static::saved(function (self $invoice) {
            if ((int) $invoice->status === \App\Enums\SupplierInvoiceEnum::APPROVED->value && ($invoice->wasChanged('status') || $invoice->wasRecentlyCreated || $invoice->wasChanged('job_id'))) {
                \App\Models\Finance\ProvisionalCost::closeFor($invoice);
            }
        });
    }

    public function supplierInvoiceSubs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SupplierInvoiceSub::class);
    }

    public function job(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function supplier(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Documents::class, 'documentable');
    }

    protected function postedAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : \Carbon\Carbon::today()->format('d-m-Y'),
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function invoiceDate(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function dueAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    /** Rows in job_links for this document (one per job it belongs to). */
    public function jobLinks(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(\App\Models\Job\JobLink::class, 'linkable');
    }
}

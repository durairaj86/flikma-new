<?php

namespace App\Models\Job;

use App\Models\Customer\Customer;
use App\Models\Documents\Documents;
use App\Models\Finance\CustomerInvoice\CustomerInvoice;
use App\Models\Master\LogisticActivity;
use App\Traits\CompanyScopeTrait;
use App\Traits\Log\LogHistoryTrait;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Job extends Model
{
    use CompanyScopeTrait, \App\Traits\OwnRecordsTrait, LogHistoryTrait, SoftDeletes;

    public $fillable = ['status'];
    protected $casts = [
        'services' => 'array',
        'invoice_json' => 'array',
        'cargo_requirements' => 'array',
        // jobs.status is a varchar column holding JobEnum's integer values
        // as strings (e.g. '1'). Without this cast, every strict comparison
        // against JobEnum::X->value in JobController::actions() ('1' === 1)
        // silently fails, hiding every conditional menu item (Move to,
        // Invoice, Edit, Delete) and leaving only the two unconditional
        // ones (Print, View) visible on every job regardless of status.
        'status' => 'integer',
    ];
    protected $appends = ['pol_code', 'pol_name','pod_code', 'pod_name'];
    public static $mapFromQuotation = [
        'customer_id',
        'prospect_id',
        'posted_at',
        'services',
        'activity_id',
        'shipment_mode',
        'shipment_category',
        'incoterm',
        'pol',
        'pod',
        'place_of_receipt',
        'place_of_delivery',
        'final_destination',
        'carrier',
        'prepared_by',
        'salesperson_id',
        'terms',
        'shipper',
        'commodity',
        'pickup_date',
        'pickup_address',
    ];


    public function documents(): MorphMany
    {
        return $this->morphMany(Documents::class, 'documentable');
    }

    public function customer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function milestones(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JobMilestone::class);
    }

    public function clearance()
    {
        // job_clearances is not company scoped: keep to this company (one legacy row has no company, so shared NULL too)
        return $this->hasOne(JobClearance::class)->where(fn ($q) => $q->where('job_clearances.company_id', companyId())->orWhereNull('job_clearances.company_id'));
    }


    public function containers()
    {
        return $this->hasMany(JobContainer::class);
    }

    public function packages()
    {
        return $this->hasMany(JobPackage::class);
    }

    /** Every document of this job (invoices, credit notes, expenses, collections, payments ...) from the one table. */
    public function links(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JobLink::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Quotation\Quotation::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(LogisticActivity::class);
    }

    public function invoices(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CustomerInvoice::class);
    }

    protected function polCode(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) =>
            isset($attributes['pol']) ? explode('-', $attributes['pol'])[0] : '',
        );
    }

    /**
     * Get the POL Name (The part after the dash)
     */
    protected function polName(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes) {
                if (empty($attributes['pol']) || !str_contains($attributes['pol'], '-')) {
                    return null;
                }
                return explode('-', $attributes['pol'])[1];
            },
        );
    }

    protected function podCode(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) =>
            isset($attributes['pod']) ? explode('-', $attributes['pod'])[0] : '',
        );
    }

    protected function podName(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes) {
                if (empty($attributes['pod']) || !str_contains($attributes['pod'], '-')) {
                    return null;
                }
                return explode('-', $attributes['pod'])[1];
            },
        );
    }

    protected function postedAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function eta(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function etd(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function ata(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function atd(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function pickupDate(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function deliveryDate(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function dutyPaymentDate(): Attribute
    {
        return Attribute::make(
            get: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : null,
            set: fn($value) => $value ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null,
        );
    }
}

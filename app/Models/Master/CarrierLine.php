<?php

namespace App\Models\Master;

use App\Traits\CompanyOrGlobalScopeTrait;
use Illuminate\Database\Eloquent\Model;

/** Shipping lines and airlines: seeded global rows (company_id NULL) plus the company's own. */
class CarrierLine extends Model
{
    use CompanyOrGlobalScopeTrait;

    protected $table = 'carrier_lines';
    public $timestamps = false;
    protected $guarded = [];
}

<?php

namespace App\Models\Quotation;

use Illuminate\Database\Eloquent\Model;

class QuotationCharge extends Model
{
    protected $table = 'quotation_charges';

    protected $fillable = [
        'quotation_id', 'line_no', 'charge_description',
        'unit', 'qty', 'currency', 'ex_rate',
        'amount_per_qty', 'fcy_amount', 'local_amount',
        'tax_group_code', 'remarks', 'sort_order', 'option_id', 'basis', 'in_total',
    ];

    /** How a line's amount is shown and counted: fixed is printed and counted; approx is printed "approx." and not counted; actual has no amount. */
    public const BASES = ['fixed' => 'Fixed amount', 'approx' => 'Approx.', 'actual' => 'As per actual'];
}

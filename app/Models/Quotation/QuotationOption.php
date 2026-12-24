<?php

namespace App\Models\Quotation;

use Illuminate\Database\Eloquent\Model;

/** One carrier offer on a quotation (Option 1, Option 2 ...): carrier, route override, transit details; its lines are the charges with its option_id. */
class QuotationOption extends Model
{
    protected $table = 'quotation_options';

    protected $fillable = [
        'quotation_id', 'option_no', 'carrier', 'pol', 'pod', 'transit_time', 'free_time', 'etd', 'routing', 'truck_type', 'remarks',
        'carrier_rate_id', 'is_primary',
    ];

    protected $casts = ['is_primary' => 'boolean'];

    /** Truck types offered for land quotations (free text is kept too). */
    public const TRUCK_TYPES = ['1 Ton', '3 Ton', '7 Ton', '10 Ton', 'Flatbed', 'Lowbed', 'Curtain side', 'Reefer', 'Box truck'];

    public function charges()
    {
        return $this->hasMany(QuotationCharge::class, 'option_id')->orderBy('line_no');
    }
}

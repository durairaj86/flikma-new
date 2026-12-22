<?php

namespace App\Models\Sales;

use App\Traits\CompanyScopeTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An overseas agent / partner of the company: the people an enquiry's rate request is emailed to (Sales › Agents). */
class Agent extends Model
{
    use CompanyScopeTrait, SoftDeletes;

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** Active agents of the current company, by name: the dropdown of the enquiry email. */
    public static function options()
    {
        return static::where('is_active', true)->orderBy('name')->get(['id', 'name', 'email', 'country']);
    }
}

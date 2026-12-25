<?php

namespace App\Models\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One time an ErrorLog issue happened: when, for which company/user, on which page, command or job. */
class ErrorLogOccurrence extends Model
{
    public $timestamps = false;

    protected $fillable = ['error_log_id', 'company_id', 'user_id', 'method', 'url', 'ip', 'occurred_at'];

    protected $casts = ['occurred_at' => 'datetime'];

    public function company()
    {
        return $this->belongsTo(\App\Models\Master\Company::class)->withoutGlobalScopes();
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One notification of one user (the header bell). Not company-scoped: every query filters on user_id. */
class AppNotification extends Model
{
    protected $table = 'app_notifications';

    protected $guarded = [];

    protected $casts = ['read_at' => 'datetime'];
}

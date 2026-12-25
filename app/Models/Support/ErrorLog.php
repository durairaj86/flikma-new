<?php

namespace App\Models\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * One server error issue (Admin > Error Log), written by ErrorLogRecorder. Platform-wide: no company scope — the companies it hit
 * are on its occurrences.
 */
class ErrorLog extends Model
{
    public const STATUSES = ['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'ignored' => 'Ignored'];

    protected $fillable = [
        'fingerprint', 'level', 'exception_class', 'message', 'file', 'line', 'trace', 'occurrences', 'first_seen_at', 'last_seen_at',
        'status', 'admin_note', 'resolved_at', 'resolved_by', 'recurred_count', 'recurred_at',
    ];

    protected $casts = [
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'resolved_at' => 'datetime',
        'recurred_at' => 'datetime',
    ];

    public function history()
    {
        return $this->hasMany(ErrorLogOccurrence::class);
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by')->withoutGlobalScopes();
    }

    /** E-000123 */
    public function getNumberAttribute(): string
    {
        return 'E-' . str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function getShortClassAttribute(): string
    {
        return $this->exception_class ? class_basename($this->exception_class) : 'Log ' . $this->level;
    }
}

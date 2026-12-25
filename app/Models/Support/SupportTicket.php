<?php

namespace App\Models\Support;

use App\Models\User;
use App\Traits\CompanyScopeTrait;
use Illuminate\Database\Eloquent\Model;

/** A ticket raised from the right bar (issue or suggestion). Saved by SupportTicketController, sent on by SupportTicketNotifier. */
class SupportTicket extends Model
{
    use CompanyScopeTrait;

    public const TYPES = ['issue' => 'Issue', 'suggestion' => 'Suggestion'];

    /** Images a user can add besides the screenshot (the drawer enforces the same number). */
    public const MAX_IMAGES = 1;

    /** Worked in Admin > Support Tickets. */
    public const STATUSES = ['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];

    protected $fillable = [
        'company_id', 'user_id', 'type', 'title', 'description', 'page_url', 'page_title', 'screenshot_path', 'attachments', 'error_details',
        'user_agent', 'status', 'admin_note', 'reply', 'replied_at', 'resolved_at', 'resolved_by', 'email_queue_id', 'crisp_session_id', 'crisp_status', 'crisp_error',
    ];

    protected $casts = [
        'error_details' => 'array',
        'attachments' => 'array',
        'resolved_at' => 'datetime',
        'replied_at' => 'datetime',
    ];

    // Admin reads across companies: the related rows are loaded without the company scope.
    public function user()
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }

    public function company()
    {
        return $this->belongsTo(\App\Models\Master\Company::class)->withoutGlobalScopes();
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by')->withoutGlobalScopes();
    }

    /** Number shown to the customer and support: T-000123. */
    public function getNumberAttribute(): string
    {
        return 'T-' . str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Tickets the signed-in user may see under "My tickets": their own; the company owner (Super User) sees the whole company's.
     * The company scope keeps it to the current company either way.
     */
    public function scopeVisibleTo($query, $user)
    {
        return isSuperUser($user) ? $query : $query->where('user_id', $user->id);
    }

    /** Screenshot first, then the added images: local-disk paths. */
    public function imagePaths(): array
    {
        return array_values(array_filter(array_merge([$this->screenshot_path], $this->attachments ?? [])));
    }
}

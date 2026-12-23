<?php

namespace App\Models\Sales;

use App\Traits\CompanyScopeTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An overseas agent / partner of the company: the people an enquiry's rate request is emailed to (Sales › Agents). */
class Agent extends Model
{
    use CompanyScopeTrait, SoftDeletes;

    /** Mail providers anyone can sign up with: two addresses there are not the same company. */
    public const FREE_MAIL_DOMAINS = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'yahoo.com',
        'ymail.com', 'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'mail.com', 'zoho.com', 'yandex.com', 'qq.com', '163.com', 'rediffmail.com'];

    protected $casts = [
        'is_active' => 'boolean',
        'needs_review' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    /**
     * Active, confirmed agents of the current company, by name: the dropdown of the enquiry email and of a carrier rate.
     * An agent created from an email that nobody confirmed yet is left out, except $include (the agent a rate already points at).
     */
    public static function options(?int $include = null)
    {
        return static::where(fn ($q) => $q->where('is_active', true)->where('needs_review', false)
            ->when($include, fn ($w) => $w->orWhere('id', $include)))
            ->orderBy('name')->get(['id', 'name', 'email', 'country', 'needs_review']);
    }

    /** The domain of an email address ("maersk.com"), or null. */
    public static function domainOf(?string $email): ?string
    {
        $email = strtolower(trim((string) $email));

        return str_contains($email, '@') ? substr($email, strrpos($email, '@') + 1) : null;
    }
}

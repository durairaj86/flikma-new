<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use Throwable;

/**
 * Writes the notifications shown on the header bell. Never throws: a notification must not break the action that caused it.
 *   Notifier::send($userIds, $companyId, ...)  specific people
 *   Notifier::toCompany($companyId, ...)  every active user of the company (low-volume events only)
 *   Notifier::toSuperUsers($companyId, ...)  the company's Super Users (approvals)
 * $title and $body are stored as written, so pass them already translated into the language of the people who read them.
 */
class Notifier
{
    public static function send(array $userIds, int $companyId, string $type, string $icon, string $title, ?string $body = null, ?string $url = null): void
    {
        try {
            $now = now();
            $rows = [];
            foreach (array_unique(array_filter(array_map('intval', $userIds))) as $uid) {
                $rows[] = ['company_id' => $companyId, 'user_id' => $uid, 'type' => $type, 'icon' => $icon, 'title' => mb_substr($title, 0, 191),
                    'body' => $body === null ? null : mb_substr($body, 0, 500), 'url' => $url, 'created_at' => $now, 'updated_at' => $now];
            }
            if ($rows) {
                AppNotification::insert($rows);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function toCompany(int $companyId, string $type, string $icon, string $title, ?string $body = null, ?string $url = null, array $except = []): void
    {
        self::send(self::activeUsers($companyId)->pluck('id')->diff($except)->all(), $companyId, $type, $icon, $title, $body, $url);
    }

    public static function toSuperUsers(int $companyId, string $type, string $icon, string $title, ?string $body = null, ?string $url = null, array $except = []): void
    {
        $ids = self::activeUsers($companyId)->filter(fn($u) => isSuperUser($u))->pluck('id')->diff($except)->all();
        self::send($ids, $companyId, $type, $icon, $title, $body, $url);
    }

    private static function activeUsers(int $companyId)
    {
        return User::withoutGlobalScopes()->where('company_id', $companyId)->where('status', 'active')->get();
    }
}

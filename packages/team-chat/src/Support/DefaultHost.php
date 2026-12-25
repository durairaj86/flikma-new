<?php

namespace Durai\TeamChat\Support;

use Durai\TeamChat\Contracts\ChatHost;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/** ChatHost driven by config('team-chat'): tenant column, active status column and last-seen column on the users table. */
class DefaultHost implements ChatHost
{
    public function canChat(Authenticatable $user): bool
    {
        return !self::tenantColumn() || $this->tenantId($user) !== null;
    }

    public function tenantId(Authenticatable $user): ?int
    {
        $col = self::tenantColumn();
        $id = $col ? $user->{$col} : null;

        return $id === null ? null : (int) $id;
    }

    public function colleagues(Authenticatable $user): Builder
    {
        $model = config('team-chat.user_model');
        $q = $model::query()->withoutGlobalScopes()->whereKeyNot($user->getAuthIdentifier());
        if ($col = self::tenantColumn()) {
            $q->where($col, $this->tenantId($user));
        }
        if ($active = config('team-chat.users.active_column')) {
            $q->where($active, config('team-chat.users.active_value'));
        }

        return $q;
    }

    public function profile(Authenticatable $user): array
    {
        return ['name' => (string) ($user->name ?? $user->email ?? ('#' . $user->getAuthIdentifier())), 'subtitle' => null, 'photo' => null];
    }

    public function isOnline(Authenticatable $user): bool
    {
        $col = config('team-chat.users.last_seen_column');
        $seen = $col ? $user->{$col} : null;

        return $seen && now()->diffInMinutes($seen, true) <= (int) config('team-chat.users.online_minutes', 6);
    }

    public function documents(Authenticatable $user, string $search): array
    {
        return [];
    }

    public function document(Authenticatable $user, string $type, int $id): ?array
    {
        return null;
    }

    public static function tenantColumn(): ?string
    {
        return config('team-chat.tenant_column') ?: null;
    }
}

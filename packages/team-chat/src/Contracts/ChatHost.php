<?php

namespace Durai\TeamChat\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/** What the chat needs to know about the host app's users. Bind your own class in config('team-chat.host'). */
interface ChatHost
{
    /** May this signed-in user use the chat at all? */
    public function canChat(Authenticatable $user): bool;

    /** The user's company (tenant) id, or null when the app has no tenants. */
    public function tenantId(Authenticatable $user): ?int;

    /** Everyone the user may chat with (same company, active, not the user). */
    public function colleagues(Authenticatable $user): Builder;

    /** Name, short line under it (department / role) and photo URL (null = initials) for one user. */
    public function profile(Authenticatable $user): array;

    public function isOnline(Authenticatable $user): bool;

    /**
     * App records the user may link in a message by typing # (jobs, invoices ...), matching $search; [] when the app has none.
     * Each: ['type', 'id', 'label', 'no', 'sub', 'icon' (Bootstrap icon class), 'url'].
     */
    public function documents(Authenticatable $user, string $search): array;

    /** One linkable record, re-read and checked for this user (company + rights); null when missing or not allowed. */
    public function document(Authenticatable $user, string $type, int $id): ?array;
}

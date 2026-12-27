<?php

namespace App\Support;

use App\Services\TeamChat\ChatDocuments;
use Durai\TeamChat\Contracts\ChatHostDocumentTypes;
use Durai\TeamChat\Support\DefaultHost;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Flikma rules for the team chat package (packages/team-chat): colleagues are the people of the same company who can
 * sign in (active, not terminated, login allowed); an admin using "Login as" cannot chat as that person.
 */
class TeamChatHost extends DefaultHost implements ChatHostDocumentTypes
{
    public function canChat(Authenticatable $user): bool
    {
        return $user->company_id !== null && !session('impersonating');
    }

    public function colleagues(Authenticatable $user): Builder
    {
        return \App\Models\User::withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->whereKeyNot($user->getAuthIdentifier())
            ->activeStatus()
            ->whereNull('terminated_at')
            ->where('login_permission', 'yes')
            ->where(fn ($q) => $q->where('login_enabled', true)->orWhereNull('login_enabled'));
    }

    public function profile(Authenticatable $user): array
    {
        return [
            'name' => (string) ($user->name ?: $user->email),
            // the user's own chat "About" label (set in FlikmaChat's Profile) comes first; ?? null until the column exists on the server
            'subtitle' => ($user->chat_about ?? null) ?: ($user->designation ?: ($user->department ?: null)),
            'photo' => $user->profile_photo_path ? asset($user->profile_photo_path) : null,
        ];
    }

    public function documents(Authenticatable $user, string $search): array
    {
        return $this->docs($user)->search($search);
    }

    public function document(Authenticatable $user, string $type, int $id): ?array
    {
        return $this->docs($user)->find($type, $id);
    }

    public function documentTypes(Authenticatable $user): array
    {
        return $this->docs($user)->modules();
    }

    public function documentsOfType(Authenticatable $user, string $type, string $search): array
    {
        return $this->docs($user)->search($search, $type);
    }

    /** One per user per request, so the rights and the company currency are read once for a page of messages. */
    private array $docs = [];

    private function docs(Authenticatable $user): ChatDocuments
    {
        return $this->docs[$user->getAuthIdentifier()] ??= new ChatDocuments($user);
    }
}

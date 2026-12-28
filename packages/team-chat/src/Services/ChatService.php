<?php

namespace Durai\TeamChat\Services;

use Durai\TeamChat\Contracts\ChatHost;
use Durai\TeamChat\Events\MessageSent;
use Durai\TeamChat\Models\Conversation;
use Durai\TeamChat\Models\Message;
use Durai\TeamChat\Models\Participant;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * All chat reads and writes for one signed-in user. Every query is limited to the user's tenant (company) and to
 * chats the user takes part in, so one company never sees another's chats.
 */
class ChatService
{
    private ?string $tenantCol;

    private ?int $tenant;

    private int $me;

    /** "type:id" => card, so a page of messages reads each linked record once */
    private array $docCache = [];

    public function __construct(private ChatHost $host, private Authenticatable $user)
    {
        $this->tenantCol = config('team-chat.tenant_column') ?: null;
        $this->tenant = $host->tenantId($user);
        $this->me = (int) $user->getAuthIdentifier();
    }

    /** Applies the tenant filter to a query on a chat table (optionally aliased). */
    private function tenant($query, string $alias = '')
    {
        return $this->tenantCol ? $query->where(($alias ? $alias . '.' : '') . $this->tenantCol, $this->tenant) : $query;
    }

    private function tenantValues(): array
    {
        return $this->tenantCol ? [$this->tenantCol => $this->tenant] : [];
    }

    // ---- reading ---------------------------------------------------------------------------------------

    /** The user's chats, newest first, each with the other person, the last message and the unread count. */
    public function inbox(?string $search = null, int $limit = 50, ?string $type = null): array
    {
        $convs = $this->tenant(Conversation::query())
            ->whereIn('id', $this->myConversationIds())
            ->when($type, fn ($q) => $q->where('type', $type))
            ->whereNotNull('last_message_at')
            ->orderByDesc('last_message_at')->limit($search ? 300 : $limit)->get();
        if ($convs->isEmpty()) {
            return [];
        }
        $ids = $convs->pluck('id')->all();

        $lastIds = $this->tenant(Message::query())->whereIn('conversation_id', $ids)->groupBy('conversation_id')
            ->selectRaw('MAX(id) as id')->pluck('id');
        $last = $this->tenant(Message::query())->whereIn('id', $lastIds)->get()->keyBy('conversation_id');
        $unread = $this->unreadByConversation($ids);
        $others = $this->otherPeople($ids);
        $users = $this->users($others->flatten()->merge($last->pluck('user_id'))->unique()->all());

        $rows = [];
        foreach ($convs as $c) {
            $other = $users[$others[$c->id][0] ?? 0] ?? null;
            $row = [
                'id' => $c->id,
                'type' => $c->type,
                'title' => $c->type === 'group' ? $c->name : ($other['name'] ?? __('Former colleague')),
                'person' => $c->type === 'group' ? null : $other,
                'last' => isset($last[$c->id]) ? $this->preview($last[$c->id], $c->type === 'group' ? $users : null) : null,
                'unread' => $unread[$c->id] ?? 0,
                'members' => $c->type === 'group' ? count($others[$c->id] ?? []) + 1 : null,
                'at' => optional($c->last_message_at)->toIso8601String(),
            ];
            if ($search && !Str::contains(Str::lower($row['title'] . ' ' . ($row['last']['text'] ?? '')), Str::lower($search))) {
                continue;
            }
            $rows[] = $row;
        }

        return array_slice($rows, 0, $limit);
    }

    /** Colleagues for the People tab, online first, each with the id of the existing direct chat (if any). */
    public function people(?string $search = null): array
    {
        $q = $this->host->colleagues($this->user);
        if ($search) {
            $q->where(fn (Builder $w) => $w->where('name', 'like', '%' . $search . '%')->orWhere('email', 'like', '%' . $search . '%'));
        }
        $people = $q->orderBy('name')->limit(200)->get();

        $keys = $people->mapWithKeys(fn ($u) => [Conversation::directKey($this->me, (int) $u->getAuthIdentifier()) => (int) $u->getAuthIdentifier()]);
        $direct = $this->tenant(Conversation::query())->where('type', 'direct')->whereIn('direct_key', $keys->keys())
            ->pluck('id', 'direct_key');

        return $people->map(function ($u) use ($direct) {
            $p = $this->card($u);
            $p['conversation_id'] = $direct[Conversation::directKey($this->me, $p['id'])] ?? null;

            return $p;
        })->sortByDesc('online')->values()->all();
    }

    /** One chat for the panel header: title, the other person, and how far they have read. */
    public function conversation(int $id): array
    {
        $c = $this->mine($id);
        $otherIds = $this->otherPeople([$id])[$id] ?? [];
        $users = $this->users($otherIds);
        $other = $users[$otherIds[0] ?? 0] ?? null;

        return [
            'id' => $c->id,
            'type' => $c->type,
            'title' => $c->type === 'group' ? $c->name : ($other['name'] ?? __('Former colleague')),
            'person' => $c->type === 'group' ? null : $other,
            'read_upto' => $this->othersReadUpto($id),
            'read_any' => $this->othersReadAny($id),
            'delivered_upto' => $this->othersDeliveredUpto($id),
            'rx' => $this->reactionCursor($id),
            'members' => count($otherIds) + 1,
            'can_manage' => $this->canManage($c),
            'managed' => $c->type === 'group' && $c->direct_key !== null,
        ];
    }

    // ---- groups ----------------------------------------------------------------------------------------

    /** A new group with the creator and the chosen colleagues; the creator is its first admin (rename, add, remove, make admins). */
    public function createGroup(string $name, array $userIds): Conversation
    {
        $ids = $this->colleagueIds($userIds);
        abort_if(!$ids, 422, __('Choose at least one person.'));

        return DB::transaction(function () use ($name, $ids) {
            $c = Conversation::create($this->tenantValues() + ['type' => 'group', 'name' => $name, 'created_by' => $this->me]);
            foreach (array_merge([$this->me], $ids) as $uid) {
                Participant::firstOrCreate(['conversation_id' => $c->id, 'user_id' => $uid] + $this->tenantValues(), ['is_admin' => $uid === $this->me]);
            }
            $this->system($c->id, 'created', $ids, ['name' => $name]);

            return $c;
        });
    }

    /** People in a chat: card + admin flag + how far each has read. 'manager' is kept as an alias of is_admin for older clients. */
    public function members(int $id): array
    {
        $c = $this->mine($id);
        $rows = $this->tenant(Participant::query())->where('conversation_id', $id)->get(['user_id', 'is_admin', 'last_read_message_id']);
        $users = $this->users($rows->pluck('user_id')->all());

        return $rows->map(fn ($r) => ($users[(int) $r->user_id] ?? ['id' => (int) $r->user_id, 'name' => __('Former colleague'), 'initials' => '?', 'online' => false, 'photo' => null, 'subtitle' => null])
            + ['is_admin' => $admin = $r->is_admin && $c->type === 'group' && $c->direct_key === null, 'manager' => $admin, 'me' => (int) $r->user_id === $this->me, 'read_upto' => (int) $r->last_read_message_id])
            ->sortBy(fn ($m) => [$m['me'] ? 0 : 1, $m['manager'] ? 0 : 1, Str::lower($m['name'])])->values()->all();
    }

    public function addMembers(int $id, array $userIds): void
    {
        $c = $this->mine($id);
        abort_unless($this->canManage($c), 403);
        $current = $this->tenant(Participant::query())->where('conversation_id', $id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        $ids = array_values(array_diff($this->colleagueIds($userIds), $current));
        abort_if(!$ids, 422, __('Choose at least one person.'));
        DB::transaction(function () use ($c, $ids) {
            foreach ($ids as $uid) {
                // starts as read up to now: a new member sees the history but it does not count as unread
                Participant::firstOrCreate(['conversation_id' => $c->id, 'user_id' => $uid] + $this->tenantValues(),
                    ['last_read_message_id' => (int) $this->tenant(Message::query())->where('conversation_id', $c->id)->max('id')]);
            }
            $this->system($c->id, 'added', $ids);
        });
    }

    /** An admin removes someone; anyone may remove themselves (leave). When the last admin goes, the longest member becomes admin. */
    public function removeMember(int $id, int $userId): void
    {
        $c = $this->mine($id);
        abort_unless($c->type === 'group', 422);
        $self = $userId === $this->me;
        abort_unless($self || $this->canManage($c), 403);
        abort_unless($this->tenant(Participant::query())->where('conversation_id', $id)->where('user_id', $userId)->exists(), 404);

        DB::transaction(function () use ($c, $userId, $self) {
            $this->system($c->id, $self ? 'left' : 'removed', $self ? [] : [$userId]);
            $this->tenant(Participant::query())->where('conversation_id', $c->id)->where('user_id', $userId)->delete();
            $this->keepAnAdmin($c);
        });
    }

    /** An admin makes a member an admin or takes it away (also from themselves); plain groups only. */
    public function setAdmin(int $id, int $userId, bool $admin): void
    {
        $c = $this->mine($id);
        abort_unless($this->canManage($c), 403);
        $row = $this->tenant(Participant::query())->where('conversation_id', $id)->where('user_id', $userId)->first();
        abort_unless($row, 404);
        if ((bool) $row->is_admin === $admin) {
            return;
        }
        abort_if(!$admin && !$this->tenant(Participant::query())->where('conversation_id', $id)->where('is_admin', true)->whereKeyNot($row->id)->exists(),
            422, __('A group needs at least one admin.'));

        DB::transaction(function () use ($c, $row, $userId, $admin) {
            $this->tenant(Participant::query())->whereKey($row->id)->update(['is_admin' => $admin, 'updated_at' => now()]);
            $this->system($c->id, $admin ? 'admin_added' : 'admin_removed', [$userId]);
            $this->keepAnAdmin($c);
        });
    }

    /** A group is never left without an admin: the longest-standing member takes over (created_by follows for older clients). */
    private function keepAnAdmin(Conversation $c): void
    {
        $members = $this->tenant(Participant::query())->where('conversation_id', $c->id);
        if ((clone $members)->where('is_admin', true)->exists()) {
            return;
        }
        $next = (clone $members)->orderBy('id')->first();
        if ($next) {
            $this->tenant(Participant::query())->whereKey($next->id)->update(['is_admin' => true, 'updated_at' => now()]);
            $this->tenant(Conversation::query())->whereKey($c->id)->update(['created_by' => $next->user_id]);
        }
    }

    public function renameGroup(int $id, string $name): void
    {
        $c = $this->mine($id);
        abort_unless($this->canManage($c), 403);
        if ($name === $c->name) {
            return;
        }
        $this->tenant(Conversation::query())->whereKey($id)->update(['name' => $name, 'updated_at' => now()]);
        $this->system($id, 'renamed', [], ['name' => $name]);
    }

    /** Only colleagues the host allows (same company, can sign in), never the user. */
    private function colleagueIds(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn ($v) => $v > 0 && $v !== $this->me)));
        if (!$ids) {
            return [];
        }

        return $this->host->colleagues($this->user)->whereKey($ids)->get()->map(fn ($u) => (int) $u->getAuthIdentifier())->all();
    }

    /** Plain groups are managed by their admins; job threads and other app-made groups (direct_key set) by the app. */
    private function canManage(Conversation $c): bool
    {
        return $c->type === 'group' && $c->direct_key === null
            && $this->tenant(Participant::query())->where('conversation_id', $c->id)->where('user_id', $this->me)->where('is_admin', true)->exists();
    }

    /** "X added Y" style line; the text is made per reader in present(). */
    private function system(int $conversationId, string $event, array $userIds = [], array $extra = []): void
    {
        $this->store($conversationId, ['type' => 'system', 'body' => null, 'meta' => ['event' => $event, 'users' => array_values($userIds)] + $extra], false);
    }

    /** Messages of a chat, oldest first: the latest page, or older than $before, or newer than $after. */
    public function messages(int $id, ?int $before = null, ?int $after = null): array
    {
        $this->mine($id);
        // deleted messages stay in the history as "Message deleted" (present() blanks them)
        $q = $this->tenant(Message::withTrashed())->where('conversation_id', $id);
        if ($after) {
            $rows = $q->where('id', '>', $after)->orderBy('id')->limit(200)->get();
        } else {
            $rows = $q->when($before, fn ($w) => $w->where('id', '<', $before))
                ->orderByDesc('id')->limit((int) config('team-chat.messages.page_size', 30))->get()->reverse()->values();
        }
        // senders plus the people named in "added / removed" lines
        $users = $this->users($rows->pluck('user_id')->merge($rows->flatMap(fn ($m) => $m->meta['users'] ?? []))->unique()->all());
        $reactions = $this->reactionMap($rows->pluck('id')->all());

        return $rows->map(fn ($m) => ['reactions' => $reactions[$m->id] ?? []] + $this->present($m, $users))->all();
    }

    /** How many colleagues show as online now. */
    public function onlineCount(): int
    {
        return $this->host->colleagues($this->user)->limit(500)->get()->filter(fn ($u) => $this->host->isOnline($u))->count();
    }

    public function unreadTotal(): int
    {
        return (int) array_sum($this->unreadByConversation());
    }

    /** The newest message id the user can see: new-message pop-ups start after it. */
    public function latestId(): int
    {
        return (int) $this->tenant(Message::query())->whereIn('conversation_id', $this->myConversationIds())->max('id');
    }

    /**
     * One check for news: unread total, messages from others newer than $since (for pop-ups, muted chats left out),
     * and — when a chat is open — its messages newer than $after and the other side's read mark.
     */
    public function poll(int $since, ?int $open = null, int $after = 0, ?int $rx = null): array
    {
        $this->markDelivered();
        $muted = $this->tenant(Participant::query())->where('user_id', $this->me)->where('muted', true)->pluck('conversation_id')->all();
        $incoming = $this->tenant(Message::query())
            ->whereIn('conversation_id', $this->myConversationIds())
            ->whereNotIn('conversation_id', $muted ?: [0])
            ->where('user_id', '!=', $this->me)->where('id', '>', $since)
            ->orderBy('id')->limit(20)->get();
        $users = $this->users($incoming->pluck('user_id')->merge($incoming->pluck('meta.users')->flatten())->unique()->all());
        $titles = $this->tenant(Conversation::query())->whereIn('id', $incoming->pluck('conversation_id')->unique())->pluck('name', 'id');

        $out = [
            'unread_total' => $this->unreadTotal(),
            'latest_id' => max($since, (int) $incoming->max('id')),
            // pop-ups: every direct message; in a group only when the user is @mentioned or was added
            'incoming' => $incoming->map(fn ($m) => $this->present($m, $users) + ['group' => $titles[$m->conversation_id] ?? null,
                'alert' => !isset($titles[$m->conversation_id]) || in_array($this->me, array_map('intval', array_merge($m->meta['mentions'] ?? [], ($m->meta['event'] ?? '') === 'added' || ($m->meta['event'] ?? '') === 'created' ? ($m->meta['users'] ?? []) : [])), true)])->all(),
        ];
        if ($open && !$this->isParticipant($open)) {
            $out['open_gone'] = $open;   // removed from the chat (or it was deleted): the panel closes it
        } elseif ($open) {
            // after = 0 (an empty chat, nothing shown yet) still sends what has arrived; the panel skips ids it already shows
            $out['open'] = ['id' => $open, 'messages' => $this->messages($open, null, $after ?: null), 'read_upto' => $this->othersReadUpto($open),
                'read_any' => $this->othersReadAny($open), 'delivered_upto' => $this->othersDeliveredUpto($open), 'online' => $this->othersOnline($open),
                'members' => $this->tenant(Participant::query())->where('conversation_id', $open)->count()];
            if ($rx !== null) {
                // reactions added, changed or taken away since the screen's cursor: the full list of each such message
                $changed = $this->tenant(DB::table('chat_message_reactions'))->where('conversation_id', $open)->where('id', '>', $rx)
                    ->distinct()->pluck('message_id')->map(fn ($v) => (int) $v)->all();
                $map = $this->reactionMap($changed);
                $out['open']['reactions'] = (object) collect($changed)->mapWithKeys(fn ($id) => [$id => $map[$id] ?? []])->all();
                $out['open']['rx'] = $this->reactionCursor($open);
            }
            // messages deleted in the last 15 minutes, so open chats blank them without reloading
            $out['open']['deleted'] = $this->tenant(Message::onlyTrashed())->where('conversation_id', $open)
                ->where('deleted_at', '>=', now()->subMinutes(15))->pluck('id')->map(fn ($v) => (int) $v)->all();
        }

        return $out;
    }

    // ---- writing ---------------------------------------------------------------------------------------

    /** The direct chat with a colleague, created on first use. */
    public function directWith(int $userId): Conversation
    {
        abort_if($userId === $this->me, 422, __('You cannot start a chat with yourself.'));
        abort_unless($this->host->colleagues($this->user)->whereKey($userId)->exists(), 404);

        $key = Conversation::directKey($this->me, $userId);

        return DB::transaction(function () use ($key, $userId) {
            $c = $this->tenant(Conversation::query())->where('type', 'direct')->where('direct_key', $key)->lockForUpdate()->first();
            if (!$c) {
                $c = Conversation::create($this->tenantValues() + ['type' => 'direct', 'direct_key' => $key, 'created_by' => $this->me]);
            }
            foreach ([$this->me, $userId] as $uid) {
                Participant::firstOrCreate(['conversation_id' => $c->id, 'user_id' => $uid] + $this->tenantValues());
            }

            return $c;
        });
    }

    /** $meta: extra data kept with the message (e.g. ['doc' => [...]] for a shared document); $body stays the readable text. */
    public function send(int $conversationId, string $body, ?array $meta = null, array $mentions = []): array
    {
        if ($ids = $this->mentionIds($conversationId, $mentions)) {
            $meta = ($meta ?? []) + ['mentions' => $ids];
        }

        return $this->store($conversationId, ['type' => 'text', 'body' => $body, 'meta' => $meta]);
    }

    /**
     * A reply: text that quotes another message of the same chat. The quote is a snapshot (who, a short preview, whether it was a
     * photo), so it still reads right after that message is deleted.
     */
    public function reply(int $conversationId, string $body, int $replyTo, array $mentions = []): array
    {
        $this->mine($conversationId);
        $q = $this->tenant(Message::query())->where('conversation_id', $conversationId)->whereKey($replyTo)->first();
        abort_unless($q && $q->type !== 'system', 422, __('The message you reply to is not in this chat.'));
        $who = $this->users([(int) $q->user_id])[(int) $q->user_id] ?? null;

        return $this->send($conversationId, $body, ['reply' => [
            'id' => (int) $q->id, 'user_id' => (int) $q->user_id, 'name' => $who['name'] ?? __('Former colleague'), 'type' => $q->type,
            'text' => Str::limit($this->previewText($q), 140), 'image' => (bool) $q->file_path && str_starts_with((string) $q->file_mime, 'image/'),
            'sticker' => $q->type === 'sticker' ? (string) ($q->meta['sticker'] ?? '') : null,
        ]], $mentions);
    }

    /**
     * Forwards one message (text, file, voice clip, sticker, shared record or location) into up to forward_max of the user's chats.
     * A file is not copied: the new message points at the same stored file. Marked meta.forwarded.
     */
    public function forward(int $messageId, array $conversationIds): array
    {
        $m = $this->tenant(Message::query())->whereKey($messageId)->first();
        abort_unless($m && $this->isParticipant((int) $m->conversation_id), 404);
        abort_if($m->type === 'system', 422, __('This message cannot be forwarded.'));
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $conversationIds)))), 0, (int) config('team-chat.messages.forward_max', 5));
        abort_unless($ids, 422, __('Choose at least one chat.'));
        foreach ($ids as $id) {
            $this->mine($id);   // 404 before anything is sent when one of them is not the user's chat
        }
        $meta = array_intersect_key($m->meta ?? [], array_flip(['doc', 'sticker', 'location'])) + ['forwarded' => true];
        $values = ['type' => $m->type, 'body' => $m->body, 'meta' => $meta];
        if ($m->file_path) {
            $values += ['file_path' => $m->file_path, 'file_name' => $m->file_name, 'file_size' => $m->file_size, 'file_mime' => $m->file_mime, 'duration' => $m->duration];
        }

        return array_map(fn ($id) => $this->store($id, $values), $ids);
    }

    /** Deletes the user's own message for everyone (soft delete: it shows as "Message deleted"), within delete_minutes of sending. */
    public function deleteMessage(int $messageId): array
    {
        $m = $this->tenant(Message::query())->whereKey($messageId)->first();
        abort_unless($m && $this->isParticipant((int) $m->conversation_id), 404);
        abort_unless((int) $m->user_id === $this->me && $m->type !== 'system', 403, __('You can only delete your own messages.'));
        $limit = (int) config('team-chat.messages.delete_minutes', 1440);
        abort_if($limit > 0 && $m->created_at->lt(now()->subMinutes($limit)), 422,
            __('Messages older than :h hours can no longer be deleted.', ['h' => max(1, intdiv($limit, 60))]));
        $m->delete();

        return ['id' => (int) $m->id, 'conversation_id' => (int) $m->conversation_id];
    }

    /** @mentioned ids that really are other people in this chat. */
    private function mentionIds(int $conversationId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($v) => $v > 0 && $v !== $this->me)));

        return $ids ? $this->tenant(Participant::query())->where('conversation_id', $conversationId)->whereIn('user_id', $ids)
            ->pluck('user_id')->map(fn ($v) => (int) $v)->all() : [];
    }

    /**
     * Text with one linked app record (typed with #). The record is re-read through the host (company + rights) and only its
     * type / id / number are kept; with no text the body is a readable line, so lists and other apps still show something.
     */
    public function sendDocument(int $conversationId, string $text, string $type, int $id, array $mentions = []): array
    {
        $this->mine($conversationId);
        $doc = $this->host->document($this->user, $type, $id);
        abort_unless($doc, 422, __('This document cannot be shared.'));
        $body = $text !== '' ? $text : '📄 ' . $doc['label'] . ' ' . $doc['no'] . (($doc['sub'] ?? '') !== '' ? ' · ' . $doc['sub'] : '') . "\n" . $doc['url'];

        $meta = ['doc' => ['type' => $doc['type'], 'id' => (int) $doc['id'], 'no' => $doc['no']]];
        if ($ids = $this->mentionIds($conversationId, $mentions)) {
            $meta['mentions'] = $ids;
        }

        return $this->store($conversationId, ['type' => 'text', 'body' => $body, 'meta' => $meta]);
    }

    /** A sticker from config('team-chat.stickers'), code "pack/code"; anything not listed is refused. */
    public function sendSticker(int $conversationId, string $code): array
    {
        [$pack, $name] = explode('/', $code, 2) + [1 => ''];
        abort_unless(isset(config('team-chat.stickers')[$pack][$name]), 422, __('This sticker is not available.'));

        return $this->store($conversationId, ['type' => 'sticker', 'body' => null, 'meta' => ['sticker' => $pack . '/' . $name]]);
    }

    /** A file or voice clip (already checked by SafeFile), kept on the private chat disk. */
    public function sendFile(int $conversationId, UploadedFile $file, string $caption = '', bool $voice = false, ?int $duration = null): array
    {
        $this->mine($conversationId);
        $ext = strtolower($file->getClientOriginalExtension());
        // uploads.path is an optional folder inside the disk; empty = straight into the disk's folder
        $dir = ltrim(trim((string) config('team-chat.uploads.path', 'team-chat'), '/') . '/' . ($this->tenant ?? 'all') . '/' . now()->format('Y/m'), '/');
        $path = $file->storeAs($dir, Str::uuid() . '.' . $ext, config('team-chat.uploads.disk', 'local'));
        abort_unless($path, 500, __('Could not send. Please try again.'));
        $name = $voice ? __('Voice clip') . '.' . $ext : Str::limit(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $file->getClientOriginalName()), 180, '');

        return $this->store($conversationId, [
            'type' => $voice ? 'voice' : 'file', 'body' => $caption !== '' ? $caption : null, 'file_path' => $path, 'file_name' => $name,
            'file_size' => $file->getSize(), 'file_mime' => strtolower((string) $file->getMimeType()),
            'duration' => $voice ? max(1, min((int) $duration, (int) config('team-chat.uploads.voice_max_seconds', 120))) : null,
        ]);
    }

    /** The message carrying a file, if the user is in its chat (404 otherwise). */
    public function fileMessage(int $messageId): Message
    {
        $m = $this->tenant(Message::query())->whereKey($messageId)->whereNotNull('file_path')->firstOrFail();
        abort_unless($this->isParticipant((int) $m->conversation_id), 404);

        return $m;
    }

    private function store(int $conversationId, array $values, bool $announce = true): array
    {
        $c = $this->mine($conversationId);
        $message = DB::transaction(function () use ($c, $values) {
            $m = Message::create($this->tenantValues() + ['conversation_id' => $c->id, 'user_id' => $this->me] + $values);
            $this->tenant(Conversation::query())->whereKey($c->id)->update(['last_message_at' => $m->created_at, 'updated_at' => now()]);
            $this->tenant(Participant::query())->where('conversation_id', $c->id)->where('user_id', $this->me)
                ->update(['last_read_message_id' => $m->id, 'delivered_upto' => $m->id]);

            return $m;
        });

        $recipients = $this->tenant(Participant::query())->where('conversation_id', $c->id)->where('user_id', '!=', $this->me)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if ($announce) {
            MessageSent::dispatch($message, $recipients);
        }

        return $this->present($message, $this->users(array_merge([$this->me], $values['meta']['users'] ?? [])));
    }

    /** Marks the chat read up to $messageId (never moves the mark back). */
    public function markRead(int $conversationId, int $messageId): void
    {
        $this->mine($conversationId);
        $upto = min($messageId, (int) $this->tenant(Message::query())->where('conversation_id', $conversationId)->max('id'));
        $p = $this->tenant(Participant::query())->where('conversation_id', $conversationId)->where('user_id', $this->me)->first();
        if (!$p || $upto <= (int) $p->last_read_message_id) {
            return;
        }
        $this->tenant(Participant::query())->whereKey($p->id)
            ->update(['last_read_message_id' => $upto, 'delivered_upto' => max($upto, (int) $p->delivered_upto), 'updated_at' => now()]);
        if ($upto > (int) $p->delivered_upto) {
            $this->receipt($conversationId, 'delivered', $upto);
        }
        $this->receipt($conversationId, 'read', $upto);
    }

    /**
     * Messages from others that reached this user's screen (any poll counts, the panel open or not) move their delivered
     * mark forward; one query, which only looks at messages above each chat's current mark.
     */
    public function markDelivered(): void
    {
        $tc = $this->tenantCol;
        $rows = DB::table('chat_participants as p')
            ->join('chat_messages as m', function ($j) use ($tc) {
                $j->on('m.conversation_id', '=', 'p.conversation_id')->on('m.id', '>', 'p.delivered_upto')
                    ->where('m.user_id', '!=', $this->me)->whereNull('m.deleted_at');
                if ($tc) {
                    $j->on("m.$tc", '=', "p.$tc");
                }
            })
            ->where('p.user_id', $this->me)
            ->when($tc, fn ($q) => $q->where("p.$tc", $this->tenant))
            ->groupBy('p.id', 'p.conversation_id')
            ->get([DB::raw('p.id as pid'), 'p.conversation_id', DB::raw('MAX(m.id) as upto')]);
        foreach ($rows as $r) {
            $this->tenant(Participant::query())->whereKey($r->pid)->where('delivered_upto', '<', $r->upto)
                ->update(['delivered_upto' => $r->upto]);
            $this->receipt((int) $r->conversation_id, 'delivered', (int) $r->upto);
        }
    }

    private function receipt(int $conversationId, string $kind, int $upto): void
    {
        DB::table('chat_receipts')->insert($this->tenantValues() + [
            'conversation_id' => $conversationId, 'user_id' => $this->me, 'kind' => $kind, 'upto_id' => $upto, 'created_at' => now(),
        ]);
    }

    // ---- reactions and message info ----------------------------------------------------------------------

    /** One reaction per person: a new emoji replaces theirs, the same one (or null) takes it away. */
    public function react(int $messageId, ?string $emoji): array
    {
        $m = $this->tenant(Message::query())->whereKey($messageId)->whereIn('conversation_id', $this->myConversationIds())->first();
        abort_unless($m, 404);
        abort_if($m->type === 'system', 422);
        abort_unless($emoji === null || in_array($emoji, config('team-chat.reactions', []), true), 422, __('This reaction is not available.'));

        DB::transaction(function () use ($m, $emoji) {
            $q = fn () => $this->tenant(DB::table('chat_message_reactions'))->where('message_id', $m->id)->where('user_id', $this->me);
            $old = $q()->lockForUpdate()->value('emoji');
            $q()->delete();
            // a new row even when taking it away, so other screens see the change by id
            DB::table('chat_message_reactions')->insert($this->tenantValues() + [
                'conversation_id' => $m->conversation_id, 'message_id' => $m->id, 'user_id' => $this->me,
                'emoji' => $emoji !== null && $emoji !== $old ? $emoji : null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return ['message_id' => $m->id, 'reactions' => $this->reactionMap([$m->id])[$m->id] ?? [], 'rx' => $this->reactionCursor((int) $m->conversation_id)];
    }

    /** [message id => [{emoji, count, mine, names}]], emojis in the configured order. */
    private function reactionMap(array $messageIds): array
    {
        if (!$messageIds) {
            return [];
        }
        $rows = $this->tenant(DB::table('chat_message_reactions'))->whereIn('message_id', $messageIds)->whereNotNull('emoji')
            ->orderBy('id')->get(['message_id', 'user_id', 'emoji']);
        if ($rows->isEmpty()) {
            return [];
        }
        $users = $this->users($rows->pluck('user_id')->all());
        $order = array_flip(config('team-chat.reactions', []));

        return $rows->groupBy('message_id')->map(fn ($g) => $g->groupBy('emoji')->map(fn ($e, $emoji) => [
            'emoji' => (string) $emoji,
            'count' => $e->count(),
            'mine' => $e->contains(fn ($r) => (int) $r->user_id === $this->me),
            'names' => $e->map(fn ($r) => (int) $r->user_id === $this->me ? __('You') : ($users[(int) $r->user_id]['name'] ?? __('Former colleague')))->values()->all(),
        ])->sortBy(fn ($r) => $order[$r['emoji']] ?? 99)->values()->all())->all();
    }

    private function reactionCursor(int $conversationId): int
    {
        return (int) $this->tenant(DB::table('chat_message_reactions'))->where('conversation_id', $conversationId)->max('id');
    }

    /** Message info, for the sender only: per other member when it reached them and when they read it. */
    public function info(int $messageId): array
    {
        $m = $this->tenant(Message::query())->whereKey($messageId)->whereIn('conversation_id', $this->myConversationIds())->first();
        abort_unless($m, 404);
        abort_unless((int) $m->user_id === $this->me && $m->type !== 'system', 403);

        // people who joined after the message are left out (they were never sent it)
        $parts = $this->tenant(Participant::query())->where('conversation_id', $m->conversation_id)->where('user_id', '!=', $this->me)
            ->where('created_at', '<=', $m->created_at)->get(['user_id', 'last_read_message_id', 'delivered_upto']);
        $times = $this->tenant(DB::table('chat_receipts'))->where('conversation_id', $m->conversation_id)->where('upto_id', '>=', $m->id)
            ->whereIn('user_id', $parts->pluck('user_id'))->groupBy('user_id', 'kind')
            ->get(['user_id', 'kind', DB::raw('MIN(created_at) as at')])->groupBy('user_id');
        $users = $this->users(array_merge([$this->me], $parts->pluck('user_id')->all()));
        $iso = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->toIso8601String() : null;

        $members = $parts->map(function ($p) use ($m, $times, $users, $iso) {
            $t = ($times[$p->user_id] ?? collect())->pluck('at', 'kind');
            $read = (int) $p->last_read_message_id >= $m->id;
            $delivered = $read || (int) $p->delivered_upto >= $m->id;

            return ($users[(int) $p->user_id] ?? ['id' => (int) $p->user_id, 'name' => __('Former colleague'), 'initials' => '?', 'photo' => null])
                + ['read' => $read, 'read_at' => $read ? $iso($t['read'] ?? null) : null,
                   'delivered' => $delivered, 'delivered_at' => $delivered ? $iso($t['delivered'] ?? ($t['read'] ?? null)) : null];
        })->sortBy(fn ($r) => [$r['read'] ? 0 : ($r['delivered'] ? 1 : 2), $r['read_at'] ?? $r['delivered_at'] ?? ''])->values()->all();

        return ['message' => $this->present($m, $users), 'members' => $members];
    }

    // ---- helpers ---------------------------------------------------------------------------------------

    private function myConversationIds()
    {
        return $this->tenant(Participant::query())->where('user_id', $this->me)->select('conversation_id');
    }

    private function isParticipant(int $conversationId): bool
    {
        return $this->tenant(Participant::query())->where('conversation_id', $conversationId)->where('user_id', $this->me)->exists();
    }

    /** The chat, if the user is in it (404 otherwise — never reveal other chats). */
    private function mine(int $id): Conversation
    {
        abort_unless($this->isParticipant($id), 404);

        return $this->tenant(Conversation::query())->findOrFail($id);
    }

    /** conversation id => unread count, for the given chats or all of the user's chats. */
    private function unreadByConversation(?array $ids = null): array
    {
        $q = DB::table('chat_messages as m')
            ->join('chat_participants as p', fn ($j) => $j->on('p.conversation_id', '=', 'm.conversation_id')->where('p.user_id', '=', $this->me))
            ->where('m.user_id', '!=', $this->me)->whereNull('m.deleted_at')
            ->whereColumn('m.id', '>', 'p.last_read_message_id');
        $this->tenant($q, 'm');
        $this->tenant($q, 'p');
        if ($ids !== null) {
            $q->whereIn('m.conversation_id', $ids ?: [0]);
        }

        return $q->groupBy('m.conversation_id')->selectRaw('m.conversation_id, COUNT(*) as n')->pluck('n', 'conversation_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    /** conversation id => [other user ids]. */
    private function otherPeople(array $ids): Collection
    {
        return $this->tenant(Participant::query())->whereIn('conversation_id', $ids ?: [0])->where('user_id', '!=', $this->me)
            ->get(['conversation_id', 'user_id'])->groupBy('conversation_id')->map(fn ($g) => $g->pluck('user_id')->map(fn ($v) => (int) $v)->all());
    }

    /** user id => online, for the other people of a chat (the header dot / "Active now" stays current while the chat is open). */
    private function othersOnline(int $conversationId): array
    {
        $ids = $this->otherPeople([$conversationId])[$conversationId] ?? [];

        return collect($this->users($ids))->mapWithKeys(fn ($u) => [$u['id'] => $u['online']])->all();
    }

    /** How far everyone else has read (the lowest mark): messages up to here are read by all (blue ticks). */
    private function othersReadUpto(int $conversationId): int
    {
        return (int) $this->tenant(Participant::query())->where('conversation_id', $conversationId)->where('user_id', '!=', $this->me)
            ->min('last_read_message_id');
    }

    /** The furthest anyone else has read: up to here at least one person has read (grey double tick in groups). */
    /** Newest message that has reached every other member (what they read has reached them too). */
    private function othersDeliveredUpto(int $conversationId): int
    {
        return (int) $this->tenant(Participant::query())->where('conversation_id', $conversationId)->where('user_id', '!=', $this->me)
            ->min(DB::raw('GREATEST(delivered_upto, last_read_message_id)'));
    }

    private function othersReadAny(int $conversationId): int
    {
        return (int) $this->tenant(Participant::query())->where('conversation_id', $conversationId)->where('user_id', '!=', $this->me)
            ->max('last_read_message_id');
    }

    /** user id => card, loaded in one query and limited to the tenant. */
    private function users(array $ids): array
    {
        $ids = array_values(array_filter(array_unique(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $model = config('team-chat.user_model');
        $q = $model::query()->withoutGlobalScopes()->whereKey($ids);
        if ($this->tenantCol) {
            $q->where($this->tenantCol, $this->tenant);
        }

        return $q->get()->mapWithKeys(fn ($u) => [(int) $u->getAuthIdentifier() => $this->card($u)])->all();
    }

    private function card($u): array
    {
        $p = $this->host->profile($u);
        $name = trim((string) ($p['name'] ?? '')) ?: '?';
        $words = preg_split('/\s+/u', $name);

        return [
            'id' => (int) $u->getAuthIdentifier(),
            'name' => $name,
            'subtitle' => $p['subtitle'] ?? null,
            'photo' => $p['photo'] ?? null,
            'initials' => mb_strtoupper(mb_substr($words[0], 0, 1) . (count($words) > 1 ? mb_substr(end($words), 0, 1) : '')),
            'online' => $this->host->isOnline($u),
        ];
    }

    private function present(Message $m, array $users): array
    {
        $u = $users[(int) $m->user_id] ?? null;
        $gone = $m->trashed();
        $doc = !$gone && isset($m->meta['doc']['type'], $m->meta['doc']['id']) ? $this->docCard($m->meta['doc']) : null;
        $body = $gone ? null : $m->body;
        $meta = $gone ? null : $m->meta;
        if (isset($meta['reply'])) {
            $meta['reply']['thumb'] = $this->replyThumb($meta['reply']);
        }

        return [
            'id' => $m->id,
            'conversation_id' => (int) $m->conversation_id,
            'user_id' => (int) $m->user_id,
            'mine' => (int) $m->user_id === $this->me,
            'name' => $u['name'] ?? __('Former colleague'),
            'initials' => $u['initials'] ?? '?',
            'type' => $m->type,
            // a body that is only the readable line of a shared document is replaced by the card
            'body' => $doc && str_starts_with((string) $body, '📄 ') ? null : $body,
            'deleted' => $gone,
            'meta' => $meta,
            'doc' => $doc,
            'file' => !$gone && $m->file_path ? [
                'url' => route('team-chat.file', $m->id),
                // the light copy for the message list (photos); the original opens on tap
                'thumb' => in_array($m->file_mime, ['image/jpeg', 'image/png', 'image/webp'], true) ? route('team-chat.file.thumb', $m->id) : null,
                'name' => $m->file_name,
                'size' => (int) $m->file_size,
                'mime' => $m->file_mime,
                'image' => in_array($m->file_mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true),
                'duration' => $m->duration ? (int) $m->duration : null,
            ] : null,
            'mentions' => array_map('intval', $m->meta['mentions'] ?? []),
            'reactions' => [],
            'sticker' => !$gone && $m->type === 'sticker' ? $this->stickerCard((string) ($m->meta['sticker'] ?? '')) : null,
            'system' => $m->type === 'system' ? $this->systemText($m, $users) : null,
            'preview' => $gone ? __('Message deleted') : ($m->type === 'system' ? $this->systemText($m, $users) : $this->previewText($m)),
            'at' => $m->created_at->toIso8601String(),
        ];
    }

    /** The record behind a # link, re-read for the reader (a record they may not open shows as unavailable). */
    private function docCard(array $ref): array
    {
        $key = $ref['type'] . ':' . (int) $ref['id'];

        return $this->docCache[$key] ??= $this->host->document($this->user, (string) $ref['type'], (int) $ref['id'])
            ?? ['missing' => true, 'no' => (string) ($ref['no'] ?? '')];
    }

    /** The small picture at the side of a reply's quote: the quoted sticker, or the light copy of the quoted photo. */
    private function replyThumb(array $r): ?string
    {
        if (!empty($r['sticker'])) {
            return $this->stickerCard((string) $r['sticker'])['url'];
        }

        return !empty($r['image']) && !empty($r['id']) ? route('team-chat.file.thumb', (int) $r['id']) : null;
    }

    /** {code, url, label} for a sticker; a code that is no longer listed keeps its code with no picture. */
    private function stickerCard(string $ref): array
    {
        [$pack, $code] = explode('/', $ref, 2) + [1 => ''];
        $label = config('team-chat.stickers')[$pack][$code] ?? null;

        return ['code' => $ref, 'label' => $label ? __($label) : __('Sticker'),
            'url' => $label ? \Durai\TeamChat\Http\Controllers\AssetController::stickerUrl($ref) : null];
    }

    private function previewText(Message $m): string
    {
        return match ($m->type) {
            'sticker' => '🏷 ' . __('Sticker'),
            'voice' => '🎤 ' . __('Voice clip') . ($m->duration ? ' ' . intdiv($m->duration, 60) . ':' . str_pad((string) ($m->duration % 60), 2, '0', STR_PAD_LEFT) : ''),
            'file' => (str_starts_with((string) $m->file_mime, 'image/') ? '🖼 ' : '📎 ') . ($m->body ?: $m->file_name),
            default => isset($m->meta['doc']) && str_starts_with((string) $m->body, '📄 ') ? strtok((string) $m->body, "\n") : (string) $m->body,
        };
    }

    /** "Sara added Omar and Ali" in the reader's language; the user reads "You" for themselves. */
    private function systemText(Message $m, array $users): string
    {
        $name = fn ($id) => (int) $id === $this->me ? __('You') : ($users[(int) $id]['name'] ?? __('Former colleague'));
        $list = collect($m->meta['users'] ?? [])->map($name)->implode(', ');
        $rep = ['actor' => $name($m->user_id), 'users' => $list, 'name' => (string) ($m->meta['name'] ?? '')];

        return match ($m->meta['event'] ?? '') {
            'created' => __(':actor created the group ":name"', $rep),
            'added' => __(':actor added :users', $rep),
            'removed' => __(':actor removed :users', $rep),
            'left' => __(':actor left the group', $rep),
            'renamed' => __(':actor renamed the group to ":name"', $rep),
            'admin_added' => __(':actor made :users an admin', $rep),
            'admin_removed' => __(':actor removed :users as admin', $rep),
            default => '',
        };
    }

    private function preview(Message $m, ?array $users = null): array
    {
        if ($m->type === 'system') {
            $text = $this->systemText($m, $users ?? $this->users(array_merge([(int) $m->user_id], $m->meta['users'] ?? [])));
        } else {
            $text = $m->trashed() ? __('Message deleted') : $this->previewText($m);
            // groups show who wrote the last message
            if ($users !== null && (int) $m->user_id !== $this->me) {
                $text = Str::before($users[(int) $m->user_id]['name'] ?? '', ' ') . ': ' . $text;
            }
        }

        return ['text' => Str::limit($text, 80), 'type' => $m->type, 'mine' => (int) $m->user_id === $this->me];
    }
}

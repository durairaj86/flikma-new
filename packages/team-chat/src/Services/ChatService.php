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
    public function inbox(?string $search = null, int $limit = 50): array
    {
        $convs = $this->tenant(Conversation::query())
            ->whereIn('id', $this->myConversationIds())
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
        $users = $this->users($others->flatten()->unique()->all());

        $rows = [];
        foreach ($convs as $c) {
            $other = $users[$others[$c->id][0] ?? 0] ?? null;
            $row = [
                'id' => $c->id,
                'type' => $c->type,
                'title' => $c->type === 'group' ? $c->name : ($other['name'] ?? __('Former colleague')),
                'person' => $c->type === 'group' ? null : $other,
                'last' => isset($last[$c->id]) ? $this->preview($last[$c->id]) : null,
                'unread' => $unread[$c->id] ?? 0,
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
        ];
    }

    /** Messages of a chat, oldest first: the latest page, or older than $before, or newer than $after. */
    public function messages(int $id, ?int $before = null, ?int $after = null): array
    {
        $this->mine($id);
        $q = $this->tenant(Message::query())->where('conversation_id', $id);
        if ($after) {
            $rows = $q->where('id', '>', $after)->orderBy('id')->limit(200)->get();
        } else {
            $rows = $q->when($before, fn ($w) => $w->where('id', '<', $before))
                ->orderByDesc('id')->limit((int) config('team-chat.messages.page_size', 30))->get()->reverse()->values();
        }
        $users = $this->users($rows->pluck('user_id')->unique()->all());

        return $rows->map(fn ($m) => $this->present($m, $users))->all();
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
    public function poll(int $since, ?int $open = null, int $after = 0): array
    {
        $muted = $this->tenant(Participant::query())->where('user_id', $this->me)->where('muted', true)->pluck('conversation_id')->all();
        $incoming = $this->tenant(Message::query())
            ->whereIn('conversation_id', $this->myConversationIds())
            ->whereNotIn('conversation_id', $muted ?: [0])
            ->where('user_id', '!=', $this->me)->where('id', '>', $since)
            ->orderBy('id')->limit(20)->get();
        $users = $this->users($incoming->pluck('user_id')->unique()->all());
        $titles = $this->tenant(Conversation::query())->whereIn('id', $incoming->pluck('conversation_id')->unique())->pluck('name', 'id');

        $out = [
            'unread_total' => $this->unreadTotal(),
            'latest_id' => max($since, (int) $incoming->max('id')),
            'incoming' => $incoming->map(fn ($m) => $this->present($m, $users) + ['group' => $titles[$m->conversation_id] ?? null])->all(),
        ];
        if ($open && $this->isParticipant($open)) {
            $out['open'] = ['id' => $open, 'messages' => $after ? $this->messages($open, null, $after) : [], 'read_upto' => $this->othersReadUpto($open),
                'online' => $this->othersOnline($open)];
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
    public function send(int $conversationId, string $body, ?array $meta = null): array
    {
        return $this->store($conversationId, ['type' => 'text', 'body' => $body, 'meta' => $meta]);
    }

    /**
     * Text with one linked app record (typed with #). The record is re-read through the host (company + rights) and only its
     * type / id / number are kept; with no text the body is a readable line, so lists and other apps still show something.
     */
    public function sendDocument(int $conversationId, string $text, string $type, int $id): array
    {
        $this->mine($conversationId);
        $doc = $this->host->document($this->user, $type, $id);
        abort_unless($doc, 422, __('This document cannot be shared.'));
        $body = $text !== '' ? $text : '📄 ' . $doc['label'] . ' ' . $doc['no'] . (($doc['sub'] ?? '') !== '' ? ' · ' . $doc['sub'] : '') . "\n" . $doc['url'];

        return $this->store($conversationId, ['type' => 'text', 'body' => $body, 'meta' => ['doc' => ['type' => $doc['type'], 'id' => (int) $doc['id'], 'no' => $doc['no']]]]);
    }

    /** A file or voice clip (already checked by SafeFile), kept on the private chat disk. */
    public function sendFile(int $conversationId, UploadedFile $file, string $caption = '', bool $voice = false, ?int $duration = null): array
    {
        $this->mine($conversationId);
        $ext = strtolower($file->getClientOriginalExtension());
        $dir = trim(config('team-chat.uploads.path', 'team-chat'), '/') . '/' . ($this->tenant ?? 'all') . '/' . now()->format('Y/m');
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

    private function store(int $conversationId, array $values): array
    {
        $c = $this->mine($conversationId);
        $message = DB::transaction(function () use ($c, $values) {
            $m = Message::create($this->tenantValues() + ['conversation_id' => $c->id, 'user_id' => $this->me] + $values);
            $this->tenant(Conversation::query())->whereKey($c->id)->update(['last_message_at' => $m->created_at, 'updated_at' => now()]);
            $this->tenant(Participant::query())->where('conversation_id', $c->id)->where('user_id', $this->me)
                ->update(['last_read_message_id' => $m->id]);

            return $m;
        });

        $recipients = $this->tenant(Participant::query())->where('conversation_id', $c->id)->where('user_id', '!=', $this->me)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        MessageSent::dispatch($message, $recipients);

        return $this->present($message, $this->users([$this->me]));
    }

    /** Marks the chat read up to $messageId (never moves the mark back). */
    public function markRead(int $conversationId, int $messageId): void
    {
        $this->mine($conversationId);
        $max = (int) $this->tenant(Message::query())->where('conversation_id', $conversationId)->max('id');
        $this->tenant(Participant::query())->where('conversation_id', $conversationId)->where('user_id', $this->me)
            ->where('last_read_message_id', '<', min($messageId, $max))
            ->update(['last_read_message_id' => min($messageId, $max), 'updated_at' => now()]);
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

    private function othersReadUpto(int $conversationId): int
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
            'meta' => $gone ? null : $m->meta,
            'doc' => $doc,
            'file' => !$gone && $m->file_path ? [
                'url' => route('team-chat.file', $m->id),
                'name' => $m->file_name,
                'size' => (int) $m->file_size,
                'mime' => $m->file_mime,
                'image' => in_array($m->file_mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true),
                'duration' => $m->duration ? (int) $m->duration : null,
            ] : null,
            'preview' => $gone ? __('Message deleted') : $this->previewText($m),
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

    private function previewText(Message $m): string
    {
        return match ($m->type) {
            'voice' => '🎤 ' . __('Voice clip') . ($m->duration ? ' ' . intdiv($m->duration, 60) . ':' . str_pad((string) ($m->duration % 60), 2, '0', STR_PAD_LEFT) : ''),
            'file' => (str_starts_with((string) $m->file_mime, 'image/') ? '🖼 ' : '📎 ') . ($m->body ?: $m->file_name),
            default => isset($m->meta['doc']) && str_starts_with((string) $m->body, '📄 ') ? strtok((string) $m->body, "\n") : (string) $m->body,
        };
    }

    private function preview(Message $m): array
    {
        return ['text' => Str::limit($m->trashed() ? __('Message deleted') : $this->previewText($m), 80), 'type' => $m->type, 'mine' => (int) $m->user_id === $this->me];
    }
}

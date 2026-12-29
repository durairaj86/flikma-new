<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\User;
use Durai\TeamChat\Models\Conversation;
use Durai\TeamChat\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Masters > Team Conversation: the Super User reads every team chat of the company (read only), with the files people sent.
 * Deleted messages stay visible to the owner, marked as deleted. Nothing here marks a message read for the people in the chat.
 */
class TeamConversationController extends Controller
{
    private const PAGE = 100;

    public function index(Request $request)
    {
        $company = (int) companyId();
        $search = trim(mb_substr((string) $request->query('q', ''), 0, 60));
        $filesOnly = $request->boolean('files');

        $conversations = Conversation::query()
            ->where('company_id', $company)
            ->whereNotNull('last_message_at')
            ->withCount(['messages' => fn ($q) => $q->withTrashed()->where('type', '!=', 'system')])
            ->withCount(['messages as files_count' => fn ($q) => $q->withTrashed()->whereIn('type', ['file', 'voice'])])
            ->with(['participants' => fn ($q) => $q->select('id', 'conversation_id', 'user_id')])
            ->orderByDesc('last_message_at')
            ->limit(500)
            ->get();

        $userIds = $conversations->flatMap(fn ($c) => $c->participants->pluck('user_id'))->unique()->values();
        $users = User::query()->withoutGlobalScopes()->where('company_id', $company)->whereIn('id', $userIds)->get(['id', 'name', 'profile_photo_path'])->keyBy('id');

        foreach ($conversations as $c) {
            $c->title = $c->type === 'group'
                ? ($c->name ?: __('Group'))
                : $c->participants->map(fn ($p) => $users[$p->user_id]->name ?? __('Former colleague'))->implode('  ↔  ');
            $c->people = $c->participants->map(fn ($p) => $users[$p->user_id]->name ?? __('Former colleague'))->implode(', ');
        }

        if ($search !== '') {
            // a match on the chat name, a person in it, or anything written in it
            $inText = Message::withTrashed()->where('company_id', $company)
                ->where(fn ($q) => $q->where('body', 'like', '%' . addcslashes($search, '%_\\') . '%')->orWhere('file_name', 'like', '%' . addcslashes($search, '%_\\') . '%'))
                ->distinct()->pluck('conversation_id')->flip();
            $conversations = $conversations->filter(fn ($c) => Str::contains(Str::lower($c->title . ' ' . $c->people), Str::lower($search)) || isset($inText[$c->id]))->values();
        }

        $open = null;
        $messages = collect();
        $older = false;
        $openId = (int) $request->query('c', 0);
        if ($openId) {
            $open = $conversations->firstWhere('id', $openId)
                ?? Conversation::where('company_id', $company)->with('participants:id,conversation_id,user_id')->find($openId);
            abort_unless($open, 404);
            if (!isset($open->title)) {
                $open->title = $open->name ?: __('Conversation');
                $open->people = '';
            }

            $query = Message::withTrashed()->where('company_id', $company)->where('conversation_id', $open->id)
                ->when($filesOnly, fn ($q) => $q->whereIn('type', ['file', 'voice']))
                ->when($request->integer('before') > 0, fn ($q) => $q->where('id', '<', $request->integer('before')))
                ->orderByDesc('id')->limit(self::PAGE + 1);
            $messages = $query->get();
            $older = $messages->count() > self::PAGE;
            $messages = $messages->take(self::PAGE)->reverse()->values();

            $more = $messages->pluck('user_id')->merge($messages->flatMap(fn ($m) => $m->meta['users'] ?? []))->unique()->diff($users->keys());
            if ($more->isNotEmpty()) {
                $users = $users->union(User::query()->withoutGlobalScopes()->where('company_id', $company)->whereIn('id', $more)->get(['id', 'name', 'profile_photo_path'])->keyBy('id'));
            }
        }

        return view('modules.master.team-conversation.list', compact('conversations', 'open', 'messages', 'older', 'users', 'search', 'filesOnly'));
    }

    /** A file or voice clip from any chat of the owner's company. */
    public function file(Request $request, int $message)
    {
        $m = Message::withTrashed()->where('company_id', (int) companyId())->whereIn('type', ['file', 'voice'])->findOrFail($message);
        $disk = Storage::disk(config('team-chat.uploads.disk', 'local'));

        // same fallback as the chat itself: older rows kept a leading 'team-chat/' folder
        $stored = $m->file_path;
        if (!$stored || !$disk->exists($stored)) {
            $short = str_contains((string) $stored, '/') ? substr($stored, strpos($stored, '/') + 1) : '';
            abort_unless($short !== '' && $disk->exists($short), 404);
            $stored = $short;
        }

        $mime = (string) $m->file_mime;
        if ($m->type === 'voice') {
            $mime = preg_replace('#^video/#', 'audio/', $mime);
        }
        $inline = !$request->boolean('download') && preg_match('#^(image/(jpeg|png|gif|webp)|audio/|video/(webm|ogg|mp4)$|application/pdf$)#', $mime) === 1;
        $headers = [
            'Content-Type' => $mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, max-age=86400',
        ];

        return response()->file($disk->path($stored), $headers)
            ->setContentDisposition($inline ? 'inline' : 'attachment', $m->file_name ?: 'file', Str::ascii((string) $m->file_name) ?: 'file');
    }
}

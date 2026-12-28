<?php

namespace Durai\TeamChat\Http\Controllers;

use Durai\TeamChat\Contracts\ChatHost;
use Durai\TeamChat\Contracts\ChatHostDocumentTypes;
use Durai\TeamChat\Rules\CleanText;
use Durai\TeamChat\Rules\SafeFile;
use Durai\TeamChat\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** JSON endpoints behind the chat panel (resources/assets/team-chat.js). */
class ChatController extends Controller
{
    private function chat(Request $request): ChatService
    {
        $user = $request->user();
        $host = app(ChatHost::class);
        abort_unless($user && $host->canChat($user), 403);

        return new ChatService($host, $user);
    }

    public function bootstrap(Request $request): JsonResponse
    {
        $chat = $this->chat($request);

        return response()->json(['unread_total' => $chat->unreadTotal(), 'latest_id' => $chat->latestId(), 'online' => $chat->onlineCount()]);
    }

    public function inbox(Request $request): JsonResponse
    {
        return response()->json(['items' => $this->chat($request)->inbox($this->search($request))]);
    }

    public function groups(Request $request): JsonResponse
    {
        return response()->json(['items' => $this->chat($request)->inbox($this->search($request), 100, 'group')]);
    }

    public function createGroup(Request $request): JsonResponse
    {
        $chat = $this->chat($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', new CleanText()],
            'members' => ['required', 'array', 'min:1', 'max:200'],
            'members.*' => ['integer'],
        ], [], ['name' => __('group name'), 'members' => __('people')]);
        $c = $chat->createGroup(trim($data['name']), $data['members']);

        return response()->json(['conversation' => $chat->conversation($c->id)]);
    }

    public function members(Request $request, int $conversation): JsonResponse
    {
        $chat = $this->chat($request);

        return response()->json(['conversation' => $chat->conversation($conversation), 'items' => $chat->members($conversation)]);
    }

    public function addMembers(Request $request, int $conversation): JsonResponse
    {
        $chat = $this->chat($request);
        $data = $request->validate(['members' => ['required', 'array', 'min:1', 'max:200'], 'members.*' => ['integer']], [], ['members' => __('people')]);
        $chat->addMembers($conversation, $data['members']);

        return response()->json(['items' => $chat->members($conversation)]);
    }

    public function removeMember(Request $request, int $conversation, int $user): JsonResponse
    {
        $chat = $this->chat($request);
        $chat->removeMember($conversation, $user);

        return response()->json(['left' => $user === (int) $request->user()->getAuthIdentifier()]);
    }

    public function setAdmin(Request $request, int $conversation, int $user): JsonResponse
    {
        $chat = $this->chat($request);
        $data = $request->validate(['admin' => ['required', 'boolean']]);
        $chat->setAdmin($conversation, $user, (bool) $data['admin']);

        return response()->json(['conversation' => $chat->conversation($conversation), 'items' => $chat->members($conversation)]);
    }

    public function react(Request $request, int $message): JsonResponse
    {
        $data = $request->validate(['emoji' => ['nullable', 'string', 'max:16']]);

        return response()->json($this->chat($request)->react($message, $data['emoji'] ?? null));
    }

    public function forward(Request $request, int $message): JsonResponse
    {
        $data = $request->validate(['conversations' => ['required', 'array', 'min:1', 'max:' . (int) config('team-chat.messages.forward_max', 5)], 'conversations.*' => ['integer']],
            ['conversations.required' => __('Choose at least one chat.')]);

        return response()->json(['messages' => $this->chat($request)->forward($message, $data['conversations'])]);
    }

    public function destroyMessage(Request $request, int $message): JsonResponse
    {
        return response()->json($this->chat($request)->deleteMessage($message));
    }

    public function info(Request $request, int $message): JsonResponse
    {
        return response()->json($this->chat($request)->info($message));
    }

    public function rename(Request $request, int $conversation): JsonResponse
    {
        $chat = $this->chat($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:100', new CleanText()]], [], ['name' => __('group name')]);
        $chat->renameGroup($conversation, trim($data['name']));

        return response()->json(['conversation' => $chat->conversation($conversation)]);
    }

    public function people(Request $request): JsonResponse
    {
        return response()->json(['items' => $this->chat($request)->people($this->search($request))]);
    }

    public function direct(Request $request, int $user): JsonResponse
    {
        $chat = $this->chat($request);
        $c = $chat->directWith($user);

        return response()->json(['conversation' => $chat->conversation($c->id)]);
    }

    public function show(Request $request, int $conversation): JsonResponse
    {
        $chat = $this->chat($request);
        $before = $request->integer('before') ?: null;

        return response()->json([
            'conversation' => $before ? null : $chat->conversation($conversation),
            'messages' => $chat->messages($conversation, $before),
        ]);
    }

    public function send(Request $request, int $conversation): JsonResponse
    {
        $chat = $this->chat($request);
        $hasDoc = $request->filled('doc.type');
        $data = $request->validate([
            'body' => [$hasDoc ? 'nullable' : 'required', 'string', 'max:' . (int) config('team-chat.messages.max_length', 2000), new CleanText()],
            'doc.type' => ['nullable', 'string', 'max:40'],
            'doc.id' => ['required_with:doc.type', 'integer', 'min:1'],
            'mentions' => ['nullable', 'array', 'max:50'],
            'mentions.*' => ['integer'],
            'reply_to' => ['nullable', 'integer', 'min:1'],
        ], [], ['body' => __('message')]);
        $mentions = $data['mentions'] ?? [];
        $body = trim(preg_replace("/\r\n?/", "\n", (string) ($data['body'] ?? '')));
        if (!$hasDoc && !empty($data['reply_to'])) {
            return response()->json(['message' => $chat->reply($conversation, $body, (int) $data['reply_to'], $mentions)]);
        }

        if ($hasDoc) {
            return response()->json(['message' => $chat->sendDocument($conversation, $body, $data['doc']['type'], (int) $data['doc']['id'], $mentions)]);
        }
        abort_if($body === '', 422, __('Type a message first.'));

        return response()->json(['message' => $chat->send($conversation, $body, null, $mentions)]);
    }

    /** Sticker packs for the picker: [{pack, items: [{code: 'pack/code', label, url}]}]. */
    public function stickers(Request $request): JsonResponse
    {
        $this->chat($request);
        $packs = [];
        foreach (config('team-chat.stickers', []) as $pack => $items) {
            $packs[] = ['pack' => $pack, 'items' => collect($items)->map(fn ($label, $code) => [
                'code' => $pack . '/' . $code, 'label' => __($label), 'url' => AssetController::stickerUrl($pack . '/' . $code),
            ])->values()->all()];
        }

        return response()->json(['packs' => $packs]);
    }

    public function sendSticker(Request $request, int $conversation): JsonResponse
    {
        $chat = $this->chat($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:80']]);

        return response()->json(['message' => $chat->sendSticker($conversation, $data['code'])]);
    }

    /** A file or a voice clip (voice=1 + duration in seconds), with an optional caption. */
    public function upload(Request $request, int $conversation): JsonResponse
    {
        $chat = $this->chat($request);
        $voice = $request->boolean('voice');
        $data = $request->validate([
            'file' => ['required', $voice ? new SafeFile(config('team-chat.uploads.voice_extensions')) : new SafeFile()],
            'body' => ['nullable', 'string', 'max:' . (int) config('team-chat.messages.max_length', 2000), new CleanText()],
            'duration' => [$voice ? 'required' : 'nullable', 'integer', 'min:1', 'max:' . ((int) config('team-chat.uploads.voice_max_seconds', 120) + 5)],
        ], [], ['file' => __('file'), 'body' => __('message')]);

        return response()->json(['message' => $chat->sendFile($conversation, $data['file'], trim((string) ($data['body'] ?? '')), $voice, $data['duration'] ?? null)]);
    }

    /**
     * Serves a chat file to people in the chat. Pictures, audio and PDF open in the browser; anything else downloads.
     * nosniff + a sandbox policy stop a file from ever running as a page.
     */
    /**
     * A light copy of a chat photo for the message list: at most 640 px on the long side, WebP, made once and kept on the chat disk
     * (thumbs/<hash>.webp). Small photos, GIFs and anything GD cannot read are served as the original. Tapping opens the original.
     */
    public function thumb(Request $request, int $message)
    {
        $m = $this->chat($request)->fileMessage($message);
        if (!in_array($m->file_mime, ['image/jpeg', 'image/png', 'image/webp'], true) || !function_exists('imagewebp')) {
            return $this->file($request, $message);
        }
        $disk = Storage::disk(config('team-chat.uploads.disk', 'local'));
        $stored = self::storedPath($disk, (string) $m->file_path);
        abort_unless($stored !== null, 404);
        $thumb = 'thumbs/' . sha1($stored) . '.webp';
        $headers = ['Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=2592000'];
        if (!$disk->exists($thumb)) {
            $made = self::makeThumb((string) $disk->get($stored), 640);
            if ($made === null) {
                return $this->file($request, $message);   // already small, too big for memory, or unreadable: the original
            }
            $disk->put($thumb, $made);
        }
        try {
            $path = $disk->path($thumb);
        } catch (\Throwable) {
            $path = null;
        }

        return $path && is_file($path) ? response()->file($path, $headers) : response($disk->get($thumb), 200, $headers);
    }

    /** WebP bytes of the photo shrunk to $max px (camera rotation applied), or null when there is nothing to gain. */
    private static function makeThumb(string $bytes, int $max): ?string
    {
        $size = @getimagesizefromstring($bytes);
        if (!$size || ($size[0] <= $max && $size[1] <= $max) || $size[0] * $size[1] > 40_000_000) {
            return null;
        }
        $img = @imagecreatefromstring($bytes);
        if (!$img) {
            return null;
        }
        // iPhone photos often keep their turn in the EXIF tag instead of the pixels
        if (($size[2] ?? 0) === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
            $img = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => imagerotate($img, 180, 0), 6 => imagerotate($img, -90, 0), 8 => imagerotate($img, 90, 0), default => $img,
            };
        }
        $w = imagesx($img); $h = imagesy($img); $k = $max / max($w, $h);
        $out = imagecreatetruecolor(max(1, (int) round($w * $k)), max(1, (int) round($h * $k)));
        imagealphablending($out, false); imagesavealpha($out, true);
        imagecopyresampled($out, $img, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        ob_start(); imagewebp($out, null, 82); $data = (string) ob_get_clean();
        imagedestroy($img); imagedestroy($out);

        return $data !== '' ? $data : null;
    }

    public function file(Request $request, int $message)
    {
        $m = $this->chat($request)->fileMessage($message);
        $disk = Storage::disk(config('team-chat.uploads.disk', 'local'));
        $stored = self::storedPath($disk, (string) $m->file_path);
        abort_unless($stored !== null, 404);

        $mime = (string) $m->file_mime;
        if ($m->type === 'voice' || str_starts_with($mime, 'audio/')) {
            $mime = preg_replace('#^video/#', 'audio/', $mime);   // recorder files are often sniffed as video/webm or video/mp4
        }
        $inline = preg_match('#^(image/(jpeg|png|gif|webp)|audio/|video/(webm|ogg|mp4)$|application/(pdf|ogg)$)#', $mime) === 1;
        $headers = [
            'Content-Type' => $mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, max-age=86400',
        ];
        $disposition = $inline && !$request->boolean('download') ? 'inline' : 'attachment';

        // a local disk gets a BinaryFileResponse: byte ranges (206) are needed by Safari / iPhone to play audio
        try {
            $path = $disk->path($stored);
        } catch (\Throwable) {
            $path = null;
        }
        if ($path && is_file($path)) {
            return response()->file($path, $headers)->setContentDisposition($disposition, $m->file_name, Str::ascii($m->file_name) ?: 'file');
        }

        return $disposition === 'inline' ? $disk->response($stored, $m->file_name, $headers, 'inline') : $disk->download($stored, $m->file_name, $headers);
    }

    /** "#" search over everything (2+ characters), or with ?type= one module from the "/" menu (empty search = latest). */
    /**
     * Where a message's file really is on the disk. Files saved before the folder change carry a "team-chat/" (or other old
     * uploads.path) prefix while the disk's folder already ends in it, so the path is also tried without its first folder.
     */
    private static function storedPath($disk, string $path): ?string
    {
        if ($path !== '' && $disk->exists($path)) {
            return $path;
        }
        $short = str_contains($path, '/') ? substr($path, strpos($path, '/') + 1) : '';
        if ($short !== '' && !preg_match('#^\d+/\d{4}/\d{2}/#', $path) && $disk->exists($short)) {
            return $short;
        }

        return null;
    }

    public function documents(Request $request): JsonResponse
    {
        $this->chat($request);
        $q = $this->search($request);
        $host = app(ChatHost::class);
        $type = (string) $request->query('type', '');
        if ($type !== '' && $host instanceof ChatHostDocumentTypes) {
            return response()->json(['items' => $host->documentsOfType($request->user(), mb_substr($type, 0, 40), (string) $q)]);
        }

        return response()->json(['items' => $q === null || mb_strlen($q) < 2 ? [] : $host->documents($request->user(), $q)]);
    }

    /** The "/" menu; empty when the host has no modules. */
    public function documentTypes(Request $request): JsonResponse
    {
        $this->chat($request);
        $host = app(ChatHost::class);

        return response()->json(['items' => $host instanceof ChatHostDocumentTypes ? $host->documentTypes($request->user()) : []]);
    }

    public function read(Request $request, int $conversation): JsonResponse
    {
        $this->chat($request)->markRead($conversation, $request->integer('message_id'));

        return response()->json(['ok' => true]);
    }

    public function poll(Request $request): JsonResponse
    {
        return response()->json($this->chat($request)->poll(
            $request->integer('since'), $request->integer('open') ?: null, $request->integer('after'),
            $request->has('rx') ? $request->integer('rx') : null
        ));
    }

    private function search(Request $request): ?string
    {
        $q = trim((string) $request->query('q', ''));

        return $q === '' ? null : mb_substr($q, 0, 60);
    }
}

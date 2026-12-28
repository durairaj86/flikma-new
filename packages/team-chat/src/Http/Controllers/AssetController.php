<?php

namespace Durai\TeamChat\Http\Controllers;

use Illuminate\Routing\Controller;

/** Serves the panel's CSS / JS straight from the package, so no publish step is needed; URLs carry the file time as version. */
class AssetController extends Controller
{
    public const FILES = ['team-chat.js' => 'application/javascript', 'team-chat.css' => 'text/css'];

    public function __invoke(string $file)
    {
        abort_unless(isset(self::FILES[$file]), 404);

        return response()->file(self::path($file), [
            'Content-Type' => self::FILES[$file] . '; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /** A sticker image (public, long cache): only codes listed in config('team-chat.stickers'). */
    public function sticker(string $pack, string $code)
    {
        abort_unless(isset(config('team-chat.stickers')[$pack][$code]), 404);
        foreach (['webp' => 'image/webp', 'png' => 'image/png'] as $ext => $mime) {   // an animated WebP wins over a still PNG
            $file = dirname(__DIR__, 3) . '/resources/stickers/' . $pack . '/' . $code . '.' . $ext;
            if (is_file($file)) {
                return response()->file($file, ['Content-Type' => $mime, 'Cache-Control' => 'public, max-age=2592000', 'X-Content-Type-Options' => 'nosniff']);
            }
        }
        abort(404);
    }

    public static function stickerUrl(string $ref): string
    {
        [$pack, $code] = explode('/', $ref, 2) + [1 => ''];
        // ?v = the file's time: phones cache stickers for 30 days, so a redrawn sticker gets a new address
        $base = dirname(__DIR__, 3) . '/resources/stickers/' . $pack . '/' . $code;
        $file = is_file($base . '.webp') ? $base . '.webp' : $base . '.png';

        return route('team-chat.sticker', ['pack' => $pack, 'code' => $code] + (is_file($file) ? ['v' => filemtime($file)] : []));
    }

    public static function path(string $file): string
    {
        return dirname(__DIR__, 3) . '/resources/assets/' . $file;
    }

    public static function url(string $file): string
    {
        return route('team-chat.asset', $file) . '?v=' . filemtime(self::path($file));
    }
}

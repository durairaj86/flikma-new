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

    public static function path(string $file): string
    {
        return dirname(__DIR__, 3) . '/resources/assets/' . $file;
    }

    public static function url(string $file): string
    {
        return route('team-chat.asset', $file) . '?v=' . filemtime(self::path($file));
    }
}

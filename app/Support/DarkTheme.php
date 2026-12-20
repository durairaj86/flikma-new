<?php

namespace App\Support;

/**
 * The dark theme's per-view style sheets (public/css/dark/v/*.css, built by scripts/build-dark-theme.py). A page links only the
 * sheets of the views it actually rendered, so a screen carries the dark rules of its own <style> blocks and nothing else.
 */
class DarkTheme
{
    /** @var array<string,bool> */
    private static array $rendered = [];

    private static ?array $manifest = null;

    /** $path is the file actually rendered — a phone gets `x.mobile.blade.php` under the name `x`, which has its own sheet. */
    public static function record(?string $view, ?string $path = null): void
    {
        if ($view) {
            self::$rendered[$view] = true;
            if ($path && str_ends_with($path, '.mobile.blade.php')) {
                self::$rendered[$view . '.mobile'] = true;
            }
        }
    }

    /** Sheet paths (relative to public/css/dark/) for every view rendered so far that has dark rules. */
    public static function sheets(): array
    {
        if (self::$manifest === null) {
            $file = public_path('css/dark/manifest.json');
            self::$manifest = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        }

        return array_values(array_intersect_key(self::$manifest, self::$rendered));
    }
}

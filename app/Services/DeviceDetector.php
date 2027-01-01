<?php

namespace App\Services;

use Illuminate\Http\Request;

class DeviceDetector
{
    /**
     * Detect the effective device type for the current request.
     *
     * Priority order:
     *  1. ?device=desktop|tablet|mobile query override (useful during app development/tests)
     *  2. Stored session override (set by the same query param)
     *  3. User-Agent sniffing of the raw request (webview/PWA-safe, never depends on JS)
     *
     * Returns 'mobile', 'tablet' or 'desktop'.
     */
    public static function device(?Request $request = null): string
    {
        $request = $request ?: request();

        if ($request === null) {
            return 'desktop';
        }

        $query = strtolower((string) $request->query('device', ''));
        if (in_array($query, ['mobile', 'tablet', 'desktop', 'auto'], true)) {
            if ($query === 'auto') {
                session()->forget('fk_device_override');
            } else {
                session()->put('fk_device_override', $query);
            }
        }

        $override = session()->get('fk_device_override');
        if (in_array($override, ['mobile', 'tablet', 'desktop'], true)) {
            return $override;
        }

        return self::detectFromUserAgent((string) $request->header('User-Agent', ''));
    }

    /**
     * Whether the current device should receive the mobile/tablet (handheld) layout.
     * Tablets intentionally share the mobile layout — the desktop UI is desktop-only.
     */
    public static function isHandheld(?Request $request = null): bool
    {
        return in_array(self::device($request), ['mobile', 'tablet'], true);
    }

    /**
     * Whether the request comes from a native app wrapper (its WebView adds "FlikmaApp" to the User-Agent).
     */
    public static function isNativeApp(?Request $request = null): bool
    {
        $request = $request ?: request();

        if ($request === null) {
            return false;
        }

        return str_contains(
            strtolower((string) $request->header('User-Agent', '')),
            'flikmaapp'
        );
    }

    private static function detectFromUserAgent(string $ua): string
    {
        $ua = strtolower($ua);

        // Tablet-only indicators (no "mobile" marker on Android tablets & iPads).
        if (preg_match('/ipad|tablet|kindle|silk|playbook|nexus 7|xoom|kf[a-z0-9]+|galaxy tab|sm-t[0-9]+/', $ua)) {
            return 'tablet';
        }

        // Ambiguous Android devices: default to mobile unless proven tablet above.
        if (preg_match('/android/', $ua)) {
            return 'mobile';
        }

        if (preg_match('/iphone|ipod|windows phone|blackberry|bb10|opera mini|iemobile|mobile|palm|symbian/' , $ua)) {
            return 'mobile';
        }

        return 'desktop';
    }
}
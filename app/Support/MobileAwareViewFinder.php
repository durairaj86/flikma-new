<?php

namespace App\Support;

use App\Services\DeviceDetector;
use Illuminate\View\FileViewFinder;
use InvalidArgumentException;

/**
 * Resolves views with a mobile-aware fallback:
 *
 * When the current device is a phone/tablet (handheld) AND a mobile variant of a
 * view exists (e.g. `invoices/index.mobile.blade.php` for the `invoices.index`
 * view), the mobile variant is served. Otherwise the original view is used, so the
 * desktop experience is 100% untouched and every un-converted page keeps working
 * on mobile.
 *
 * The mobile variant is a sibling of the base file with `.mobile` inserted before
 * the extension (`invoices/index.mobile.blade.php`, `dashboard.mobile.blade.php`).
 * This bypasses Laravel's "dots are directories" view-name rule entirely, so no
 * directory per variant is needed and no existing layout can be shadowed.
 *
 * The mobile layout itself is named `layouts/app-mobile.blade.php` (view name
 * `layouts.app-mobile`) — a normal resolvable name — and mobile page views extend
 * it directly. PDF/print templates (invoices.print.*, statements.*, ...) have no
 * `.mobile` siblings, so printing/downloading from a phone still renders the
 * desktop template.
 */
class MobileAwareViewFinder extends FileViewFinder
{
    public function find($name): string
    {
        if (is_string($name) && isset($this->views[$name])) {
            return $this->views[$name];
        }

        // Resolve the plain (desktop) view first and keep it cached under its
        // own name — @include/@extends inside a mobile page must reach the
        // desktop partials, which is how e.g. `invoices._form` is reused.
        $base = parent::find($name);

        // Only the top-level view dispatch (controller `view(...)` call, when
        // nothing is rendering yet) is allowed to select a mobile variant.
        // Nested includes/extends are resolved while a view is rendering, so
        // `doneRendering()` is false there and they always get the desktop
        // partial — preventing infinite recursion when a mobile page includes
        // a partial that shares its name with the mobile page itself.
        if ($this->shouldRenderMobileVariant()) {
            $mobile = $this->mobileSibling($base);
            if ($mobile !== null) {
                return $this->views[$name . ':mobile'] = $mobile;
            }
        }

        return $this->views[$name] = $base;
    }

    protected function shouldRenderMobileVariant(): bool
    {
        if (! $this->supportsMobileVariants()) {
            return false;
        }

        try {
            $factory = app('view');
            return $factory instanceof \Illuminate\View\Factory && $factory->doneRendering();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Insert `.mobile` before the file extension of a resolved view path.
     */
    protected function mobileSibling(string $path): ?string
    {
        foreach ($this->extensions as $extension) {
            $suffix = '.' . $extension;

            if (str_ends_with($path, $suffix)) {
                $candidate = substr($path, 0, -strlen($suffix)) . '.mobile' . $suffix;

                if ($this->files->exists($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    protected function supportsMobileVariants(): bool
    {
        try {
            return DeviceDetector::isHandheld();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
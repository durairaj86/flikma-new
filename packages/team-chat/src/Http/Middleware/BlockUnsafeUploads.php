<?php

namespace Durai\TeamChat\Http\Middleware;

use Closure;
use Durai\TeamChat\Support\FileGuard;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * App-wide upload guard: any request carrying an SVG / HTML / script / program file is refused before it reaches the
 * controller, so no form can let one in. JSON and AJAX requests get a 422 with the usual "errors" shape; forms go back with the error.
 */
class BlockUnsafeUploads
{
    public function handle(Request $request, Closure $next)
    {
        foreach ($this->files($request->allFiles()) as $field => $file) {
            if ($error = FileGuard::unsafe($file)) {
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['message' => $error, 'errors' => [$field => [$error]]], 422);
                }

                return back()->withErrors([$field => $error])->withInput($request->except(array_keys($request->allFiles())));
            }
        }

        return $next($request);
    }

    /** @return iterable<string, UploadedFile> field name in dot form => file */
    private function files(array $files, string $prefix = ''): iterable
    {
        foreach ($files as $key => $value) {
            $field = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if ($value instanceof UploadedFile) {
                yield $field => $value;
            } elseif (is_array($value)) {
                yield from $this->files($value, $field);
            }
        }
    }
}

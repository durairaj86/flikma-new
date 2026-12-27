<?php

namespace Durai\TeamChat\Support;

use Illuminate\Http\UploadedFile;

/**
 * Upload safety checks shared by the chat, the SafeFile rule and the app-wide BlockUnsafeUploads middleware.
 *   FileGuard::unsafe($file)  blocked anywhere: SVG, HTML, scripts, programs — by any part of the name and by the file's real content
 *   FileGuard::check($file, $allowed, $maxKb)  unsafe() + size limit + allowed types + content must match the extension
 * Both return a translated message, or null when the file is fine.
 */
class FileGuard
{
    /** Content types that are never accepted, whatever the file is called. */
    private const BLOCKED_MIMES = [
        'image/svg+xml', 'image/svg', 'text/html', 'application/xhtml+xml', 'text/xml', 'application/xml',
        'application/javascript', 'text/javascript', 'application/x-javascript',
        'text/x-php', 'application/x-php', 'application/x-httpd-php',
        'application/x-dosexec', 'application/x-msdownload', 'application/x-executable', 'application/x-mach-binary',
        'application/x-sharedlib', 'application/x-sh', 'text/x-shellscript', 'application/java-archive', 'application/x-msi',
        'application/vnd.android.package-archive', 'application/x-shockwave-flash',
    ];

    private const HTML_MIMES = ['text/html', 'application/xhtml+xml', 'text/xml', 'application/xml'];

    /** Data files that may hold an HTML/XML table (bank statement exports); unsafe() lets their HTML through, check() does not. */
    private const HTML_DATA_EXTENSIONS = ['xls', 'csv', 'txt'];

    /** Content types an allowed extension may really have; an extension missing here is not content-checked. */
    private const EXPECTED_MIMES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'gif' => ['image/gif'], 'webp' => ['image/webp'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/cdfv2', 'application/x-ole-storage', 'application/octet-stream'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/cdfv2', 'application/x-ole-storage', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'csv' => ['text/*', 'application/csv'], 'txt' => ['text/*'],
        'webm' => ['audio/webm', 'video/webm'], 'ogg' => ['audio/ogg', 'video/ogg', 'application/ogg'],
        'mp3' => ['audio/mpeg', 'audio/mp3'], 'm4a' => ['audio/mp4', 'audio/x-m4a', 'video/mp4', 'audio/aac'],
        'wav' => ['audio/wav', 'audio/x-wav', 'audio/vnd.wave'],
    ];

    public static function unsafe(UploadedFile $file): ?string
    {
        $name = $file->getClientOriginalName();
        $blocked = array_map('strtolower', config('team-chat.uploads.blocked_extensions', []));

        // every part after the first dot, so "invoice.svg.png" and "shell.php.jpg" are caught too
        $parts = array_slice(explode('.', strtolower(trim($name))), 1);
        foreach ($parts as $part) {
            if (in_array(trim($part), $blocked, true)) {
                return self::msg('unsafe', $name);
            }
        }
        if (!$file->isValid() || !is_readable($file->getRealPath())) {
            return null;   // the form's own validation reports a failed upload
        }

        // banks and other systems often save an HTML table as .xls/.csv; it is only read by the importers, never served as a page
        $htmlOk = in_array(strtolower($file->getClientOriginalExtension()), self::HTML_DATA_EXTENSIONS, true);
        $mime = self::mime($file);
        if (in_array($mime, self::BLOCKED_MIMES, true) && !($htmlOk && in_array($mime, self::HTML_MIMES, true))) {
            return self::msg('unsafe', $name);
        }

        return self::looksLikeCode($file, $mime, $htmlOk) ? self::msg('unsafe', $name) : null;
    }

    public static function check(UploadedFile $file, ?array $allowed = null, ?int $maxKb = null): ?string
    {
        $name = $file->getClientOriginalName();
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $limit = self::readableSize(self::serverLimitKb() * 1024);
            return __('":name" is larger than this server accepts (:max).', ['name' => $name, 'max' => $limit]);
        }
        if (!$file->isValid()) {
            return self::msg('failed', $name);
        }
        if ($error = self::unsafe($file)) {
            return $error;
        }
        // unsafe() lets an HTML table through in .xls/.csv/.txt for the importers; files that get shared and opened (chat) never
        $mime = self::mime($file);
        if (in_array($mime, self::HTML_MIMES, true) || self::looksLikeCode($file, $mime)) {
            return self::msg('unsafe', $name);
        }

        $maxKb ??= (int) config('team-chat.uploads.max_kb', 5120);
        if ($file->getSize() > $maxKb * 1024) {
            return __('":name" is :size. Files must be :max or smaller.', [
                'name' => $name, 'size' => self::readableSize($file->getSize()), 'max' => self::readableSize($maxKb * 1024),
            ]);
        }

        $allowed = array_map('strtolower', $allowed ?? config('team-chat.uploads.allowed_extensions', []));
        $ext = strtolower($file->getClientOriginalExtension());
        if ($allowed && !in_array($ext, $allowed, true)) {
            return __('":name" was not uploaded. Allowed file types: :types.', ['name' => $name, 'types' => implode(', ', $allowed)]);
        }

        $expected = self::EXPECTED_MIMES[$ext] ?? null;
        if ($expected && !self::mimeMatches(self::mime($file), $expected)) {
            return self::msg('mismatch', $name);
        }

        return null;
    }

    /** The upload size PHP itself accepts (upload_max_filesize / post_max_size), in KB. */
    public static function serverLimitKb(): int
    {
        $kb = function ($v) {
            $v = trim((string) $v);
            $n = (float) $v;
            return (int) match (strtolower(substr($v, -1))) { 'g' => $n * 1048576, 'm' => $n * 1024, 'k' => $n, default => $n / 1024 };
        };
        $limits = array_filter([$kb(ini_get('upload_max_filesize')), $kb(ini_get('post_max_size'))]);

        return $limits ? min($limits) : PHP_INT_MAX;
    }

    /** The chat upload limit that really applies: the configured one, or less when PHP accepts less. */
    public static function effectiveMaxKb(): int
    {
        return min((int) config('team-chat.uploads.max_kb', 5120), self::serverLimitKb());
    }

    public static function readableSize(int $bytes): string
    {
        return $bytes >= 1048576 ? rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.') . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }

    private static function mime(UploadedFile $file): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (finfo_file($finfo, $file->getRealPath()) ?: '') : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        return strtolower($mime);
    }

    private static function mimeMatches(string $mime, array $expected): bool
    {
        foreach ($expected as $e) {
            if ($mime === $e || (str_ends_with($e, '/*') && str_starts_with($mime, substr($e, 0, -1)))) {
                return true;
            }
        }

        return false;
    }

    /** SVG / HTML / PHP / script / Windows program hidden under another name; images are also searched for embedded PHP. */
    private static function looksLikeCode(UploadedFile $file, string $mime, bool $htmlOk = false): bool
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if (!$handle) {
            return false;
        }
        $head = (string) fread($handle, 4096);
        fclose($handle);

        if (str_starts_with($head, 'MZ') || str_starts_with($head, "\x7FELF") || str_starts_with($head, '#!')) {
            return true;
        }
        $start = strtolower(ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $head)));
        $markers = $htmlOk ? ['<?php', '<svg', '<script', '<%'] : ['<?php', '<svg', '<!doctype html', '<html', '<script', '<?xml-stylesheet', '<%'];
        foreach ($markers as $marker) {
            if (str_starts_with($start, $marker)) {
                return true;
            }
        }
        if (str_starts_with($start, '<?xml') && str_contains($start, '<svg')) {
            return true;
        }
        if (str_starts_with($mime, 'image/')) {
            $all = (string) file_get_contents($file->getRealPath());

            return stripos($all, '<?php') !== false || stripos($all, '<script') !== false;
        }

        return false;
    }

    private static function msg(string $kind, string $name): string
    {
        return match ($kind) {
            'unsafe' => __('":name" was not uploaded. SVG, HTML, script and program files are not allowed.', ['name' => $name]),
            'mismatch' => __('":name" was not uploaded. The file content does not match its type.', ['name' => $name]),
            default => __('":name" could not be uploaded. Please try again.', ['name' => $name]),
        };
    }
}

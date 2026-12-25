<?php

namespace Durai\TeamChat\Rules;

use Closure;
use Durai\TeamChat\Support\FileGuard;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Validation rule for uploads.
 *   new SafeFile()  chat rules: config('team-chat.uploads') size limit and allowed types, content must match the type, nothing unsafe
 *   new SafeFile(['pdf', 'png'], 2048)  own types and size (KB)
 *   SafeFile::unsafeOnly()  only refuses SVG / HTML / script / program files; the form keeps its own type and size rules
 */
class SafeFile implements ValidationRule
{
    private bool $unsafeOnly = false;

    public function __construct(private ?array $allowed = null, private ?int $maxKb = null)
    {
    }

    public static function unsafeOnly(): self
    {
        $rule = new self();
        $rule->unsafeOnly = true;

        return $rule;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!$value instanceof UploadedFile) {
            $fail(__('Please choose a file.'));

            return;
        }
        $error = $this->unsafeOnly ? FileGuard::unsafe($value) : FileGuard::check($value, $this->allowed, $this->maxKb);
        if ($error) {
            $fail($error);
        }
    }
}

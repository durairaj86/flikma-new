<?php

namespace Durai\TeamChat\Rules;

use Closure;
use Durai\TeamChat\Support\WordFilter;
use Illuminate\Contracts\Validation\ValidationRule;

/** Refuses text holding a blocked word (see WordFilter). The message never repeats the word. */
class CleanText implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!config('team-chat.word_filter.enabled', true) || !is_string($value)) {
            return;
        }
        if (!app(WordFilter::class)->isClean($value)) {
            $fail(__('Message not sent: it contains words that are not allowed. Please rewrite it.'));
        }
    }
}

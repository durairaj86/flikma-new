<?php

namespace Durai\TeamChat\Support;

use Normalizer;

/**
 * Finds blocked words in a text. Words come from the files and lists in config('team-chat.word_filter').
 * Matching is by whole word or phrase, after both sides are normalised the same way:
 *   lower case, accents and Arabic diacritics/tatweel removed, Arabic letter forms unified (أ إ آ ٱ → ا, ة → ه, ى → ي),
 *   look-alike digits/symbols mapped (0→o, 1→i, 3→e, 4→a, 5→s, 7→t, @→a, $→s), repeated letters collapsed (fuuuck → fuck),
 *   and spelt-out letters joined (f u c k / f.u.c.k → fuck). Arabic words also match with a leading و / ف / ب / ل / ال.
 */
class WordFilter
{
    /** @var array<int, string> normalised blocked phrases, each wrapped in spaces */
    private array $phrases;

    /** @var array<string, true> the normalised phrases that are about crime, threats or offences (crime-*.txt lists) */
    private array $crime = [];

    public function __construct(array $words, array $allow = [], array $crimeWords = [])
    {
        $allowed = array_flip(array_map(fn ($w) => self::normalise($w), $allow));
        $phrases = [];
        foreach (array_merge($words, $crimeWords) as $word) {
            $n = self::normalise($word);
            if ($n !== '' && !isset($allowed[$n])) {
                $phrases[' ' . $n . ' '] = true;
            }
        }
        foreach ($crimeWords as $word) {
            $this->crime[self::normalise($word)] = true;
        }
        $this->phrases = array_keys($phrases);
    }

    /** True when a firstMatch() result comes from a crime / threat list (it gets its own message). */
    public function isCrime(?string $match): bool
    {
        return $match !== null && isset($this->crime[$match]);
    }

    public static function fromConfig(): self
    {
        $cfg = config('team-chat.word_filter', []);
        $words = $cfg['extra'] ?? [];
        $crime = $cfg['crime_extra'] ?? [];
        $files = $cfg['files'] ?? [];
        if ($cfg['default_lists'] ?? true) {
            $files = array_merge(glob(dirname(__DIR__, 2) . '/resources/words/*.txt') ?: [], $files);
        }
        foreach ($files as $file) {
            if (is_readable($file)) {
                // files named crime-*.txt hold crime / threat / offence wording
                $isCrime = str_starts_with(basename($file), 'crime');
                foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                    $line = trim($line);
                    if ($line !== '' && !str_starts_with($line, '#')) {
                        $isCrime ? $crime[] = $line : $words[] = $line;
                    }
                }
            }
        }

        return new self($words, $cfg['allow'] ?? [], $crime);
    }

    public function isClean(?string $text): bool
    {
        return $this->firstMatch($text) === null;
    }

    /** The blocked word found (normalised form), or null when the text is clean. */
    public function firstMatch(?string $text): ?string
    {
        if ($text === null || trim($text) === '' || !$this->phrases) {
            return null;
        }
        foreach ($this->variants($text) as $haystack) {
            foreach ($this->phrases as $phrase) {
                if (str_contains($haystack, $phrase)) {
                    return trim($phrase);
                }
            }
        }

        return null;
    }

    /** The text as space-separated normalised tokens: as written, with spelt-out letters joined, and with Arabic prefixes removed. */
    private function variants(string $text): array
    {
        $tokens = self::tokens($text);
        $joined = [];
        $run = [];
        foreach ($tokens as $t) {
            if (mb_strlen($t) === 1) {
                $run[] = $t;
                continue;
            }
            $joined = array_merge($joined, count($run) >= 3 ? [implode('', $run)] : $run, [$t]);
            $run = [];
        }
        $joined = array_merge($joined, count($run) >= 3 ? [implode('', $run)] : $run);

        $stripped = array_map(fn ($t) => self::stripArabicPrefix($t), $joined);

        return array_unique([
            ' ' . implode(' ', $tokens) . ' ',
            ' ' . implode(' ', $joined) . ' ',
            ' ' . implode(' ', $stripped) . ' ',
        ]);
    }

    /** و / ف only when 3+ letters remain and ال when 2+ remain, so short words like فكس (fax) stay as they are. */
    private static function stripArabicPrefix(string $t): string
    {
        if (!preg_match('/^\p{Arabic}/u', $t)) {
            return $t;
        }
        if (preg_match('/^[وف](\p{Arabic}{3,})$/u', $t, $m)) {
            $t = $m[1];
        }
        if (preg_match('/^ال(\p{Arabic}{2,})$/u', $t, $m)) {
            $t = $m[1];
        }

        return $t;
    }

    private static function tokens(string $text): array
    {
        return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', self::normaliseChars($text)), fn ($t) => $t !== ''));
    }

    public static function normalise(string $text): string
    {
        return implode(' ', self::tokens($text));
    }

    private static function normaliseChars(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_D) ?: $text;
        }
        $text = preg_replace('/[\p{Mn}\x{0640}]/u', '', $text);   // accents, Arabic diacritics, tatweel
        $text = strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي',
            '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's',
        ]);
        return preg_replace('/(\p{L})\1+/u', '$1', $text);
    }
}

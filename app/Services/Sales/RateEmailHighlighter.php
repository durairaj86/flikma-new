<?php

namespace App\Services\Sales;

/**
 * Picks out what matters in an agent's rate email, by fixed rules (no AI, same answer every time): amounts and percentages,
 * dates and validity, days / transit / free time, surcharge and condition words, and questions put to us.
 * Returns the text as safe HTML with <mark>s, and the key lines grouped for a summary box.
 */
class RateEmailHighlighter
{
    private const CUR = 'USD|EUR|SAR|AED|GBP|INR|CNY|RMB|JPY|QAR|KWD|OMR|BHD|EGP|TRY|CHF';

    private const PATTERNS = [
        // EUR 515 · 515 EUR · $1,200 · €515 · 17%
        'money' => '/(?:\b(?:' . self::CUR . ')\s?\d[\d,]*(?:\.\d+)?|\d[\d,]*(?:\.\d+)?\s?(?:' . self::CUR . ')\b|[$€£]\s?\d[\d,]*(?:\.\d+)?|\b\d+(?:\.\d+)?\s?%)/u',
        // valid until 31/01/2027 · 31-01-2027 · 31 Jan 2027 · validity
        'date' => '/(?:\b(?:valid(?:ity)?(?:\s+(?:until|till|to|thru|through))?|expir(?:y|es|ing))\b|\b\d{1,2}[\/.-]\d{1,2}[\/.-]\d{2,4}\b|\b\d{1,2}\s(?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?(?:\s\d{4})?\b)/iu',
        // 15 days · transit · free time · demurrage / detention
        'time' => '/(?:\b\d+\s?(?:days?|weeks?|hrs?|hours)\b|\btransit(?:\s+time)?\b|\bfree\s+time\b|\bdemurrage\b|\bdetention\b|\bweekly\b|\bETD\b|\bETA\b)/iu',
        // surcharges and conditions that change the price
        'warn' => '/(?:\bsurcharges?\b|\bsurchages?\b|\b(?:BAF|CAF|PSS|GRI|ISPS|THC|DTHC|war\s+risk)\b|\badditional\s+(?:fees?|charges?|costs?)\b|\bsubject\s+to\b|\bnot\s+included\b|\bexcluding\b|\bexcluded\b|\bmay\s+be\s+applied\b|\bschedule\s+changes?\b|\bshort\s+notice\b|\bweekly\s+review\b|\bfuel\b)/iu',
    ];

    /** The patterns for the browser (marking an HTML email in place): kind => regex source, without delimiters and flags. */
    public static function jsPatterns(): array
    {
        return array_map(fn ($re) => substr($re, 1, strrpos($re, '/') - 1), self::PATTERNS);
    }

    /** @return array{html: string, points: array{questions: string[], prices: string[], conditions: string[]}} */
    public static function analyse(string $text): array
    {
        $points = ['questions' => [], 'prices' => [], 'conditions' => []];
        $html = [];
        foreach (preg_split('/\n/', str_replace("\r", '', $text)) as $line) {
            $plain = trim($line);
            if ($plain !== '' && mb_strlen($plain) < 600) {
                $short = \Illuminate\Support\Str::limit($plain, 220);
                if (str_contains($plain, '?')) {
                    $points['questions'][] = $short;
                } elseif (preg_match(self::PATTERNS['money'], $plain)) {
                    $points['prices'][] = $short;
                }
                if (!str_contains($plain, '?') && preg_match(self::PATTERNS['warn'], $plain)) {
                    $points['conditions'][] = $short;
                }
            }
            $html[] = self::mark($line, str_contains($plain, '?'));
        }
        foreach ($points as $k => $list) {
            $points[$k] = array_slice(array_values(array_unique($list)), 0, 5);
        }

        return ['html' => implode("\n", $html), 'points' => $points];
    }

    /** One line, escaped, with every match wrapped; a question line is marked as a whole. */
    private static function mark(string $line, bool $question): string
    {
        // find the matches on the plain text, then build the escaped line piece by piece (never regex over HTML)
        $spans = [];
        foreach (self::PATTERNS as $kind => $re) {
            if (preg_match_all($re, $line, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$hit, $at]) {
                    $spans[] = [$at, $at + strlen($hit), $kind];
                }
            }
        }
        usort($spans, fn ($a, $b) => [$a[0], $b[1]] <=> [$b[0], $a[1]]);
        $out = '';
        $pos = 0;
        foreach ($spans as [$from, $to, $kind]) {
            if ($from < $pos) {
                continue;   // overlaps an earlier, longer match
            }
            $out .= e(substr($line, $pos, $from - $pos)) . '<mark class="hl-' . $kind . '">' . e(substr($line, $from, $to - $from)) . '</mark>';
            $pos = $to;
        }
        $out .= e(substr($line, $pos));

        return $question && trim($line) !== '' ? '<span class="hl-q">' . $out . '</span>' : $out;
    }
}

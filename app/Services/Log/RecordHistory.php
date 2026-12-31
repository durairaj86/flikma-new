<?php

namespace App\Services\Log;

use App\Models\Log\LogHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Activity (created / last updated, who and when) and the change history of one record, in plain words, from its
 * log_histories entries (LogHistoryTrait). Shown at the end of a document's preview drawer (common._activity-history).
 */
class RecordHistory
{
    /** Columns that are bookkeeping, not something a person changed. */
    private const SKIP = ['id', 'company_id', 'user_id', 'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by', 'unique_row_no',
        'row_created_year', 'is_currency_locked', 'currency_locked_at', 'currency_locked_by', 'customer_token', 'expiry_reminded_at', 'module_link_id',
        'paid_amount', 'base_paid_amount', 'tax_submit_status', 'tax_submitted_at', 'qr', 'invoice_json', 'tracking_token'];

    /**
     * @param array $labels    column => label (others get a readable name from the column)
     * @param array $values    column => fn ($value) => string, for ids, statuses, enums
     * @param array $dates     columns shown as d-m-Y
     * @param array $money     columns shown with the company's decimals
     * @param ?callable $status fn ($statusValue) => label, makes a status change the entry's title
     * @return array [activity, history]
     */
    public static function build(Model $record, array $labels = [], array $values = [], array $dates = [], array $money = [], ?callable $status = null, array $skip = []): array
    {
        $logs = LogHistory::where('company_id', $record->company_id)->where('loggable_type', get_class($record))
            ->where('loggable_id', $record->getKey())->orderByDesc('id')->limit(300)->get();
        $skip = array_merge(self::SKIP, $skip);
        $dec = decimals();
        $fmt = function ($field, $v) use ($values, $dates, $money, $dec) {
            if ($v === null || $v === '' || $v === '[]') return '—';
            if (isset($values[$field])) {
                try { return (string) ($values[$field]($v) ?? '—'); } catch (\Throwable) { return (string) $v; }
            }
            if (in_array($field, $dates, true)) {
                try { return Carbon::parse($v)->format('d-m-Y'); } catch (\Throwable) { return (string) $v; }
            }
            if (in_array($field, $money, true) && is_numeric($v)) return number_format((float) $v, $dec);
            // a list of scalars, or of records (term sections: each shown by its title)
            if (is_array($v)) return Str::limit(implode(', ', array_map(fn ($i) => is_array($i) ? (string) ($i['title'] ?? $i['name'] ?? json_encode($i, JSON_UNESCAPED_UNICODE)) : (string) $i, $v)), 120);
            if (is_bool($v)) return $v ? __('Yes') : __('No');
            return Str::limit((string) $v, 120);
        };

        $history = [];
        $created = null;
        foreach ($logs as $log) {
            $new = $log->changes['new'] ?? [];
            $old = $log->changes['old'] ?? [];
            $items = [];
            if ($log->action === 'created') {
                $created ??= $log;
                $title = __('Created');
            } elseif ($log->action === 'deleted') {
                $title = __('Deleted');
            } elseif ($log->action === 'restored') {
                $title = __('Restored');
            } else {
                $statusChanged = $status && array_key_exists('status', $new);
                $title = $statusChanged ? ($status($new['status']) ?? __('Status changed')) : __('Updated');
                foreach ($new as $field => $nv) {
                    if (in_array($field, $skip, true) || ($statusChanged && $field === 'status')) continue;
                    $was = $fmt($field, $old[$field] ?? null);
                    $now = $fmt($field, $nv);
                    if ($was !== $now) {   // 1 vs "1.0000" is not a change
                        $items[] = ['field' => $labels[$field] ?? __(Str::headline(preg_replace('/_id$/', '', $field))), 'old' => $was, 'new' => $now];
                    }
                }
                if (!$items && !$statusChanged) continue;   // only bookkeeping columns changed
            }
            $history[] = ['at' => $log->created_at, 'by' => $log->user_id['name'] ?? '—', 'title' => $title, 'items' => $items];
        }

        $activity = [
            'created' => [$created?->created_at ?? $record->created_at, $created?->user_id['name'] ?? null],
            'updated' => [$logs->first()?->created_at ?? $record->updated_at, $logs->first()?->user_id['name'] ?? null],
        ];

        return [$activity, $history];
    }
}

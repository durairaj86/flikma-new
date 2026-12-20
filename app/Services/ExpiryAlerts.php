<?php

namespace App\Services;

use App\Models\Crm\CrmActivity;
use App\Models\User;
use App\Services\Mail\EmailQueueService;
use Illuminate\Support\Facades\DB;

/**
 * Expiry alerts: attached documents (Document Center), vehicle registration / insurance and driver licences that expire in exactly
 * 60, 30, 14, 7 or 1 day(s), or today. Once a company's own clock passes 07:00 its Super Users get one email and one bell
 * notification listing them; a company is never alerted twice on the same local date.
 */
class ExpiryAlerts
{
    public const ALERT_DAYS = [60, 30, 14, 7, 1, 0];
    public const SEND_FROM_HOUR = 7;

    /** @return array<int, array{company: int, items: int, to: string}> what was (or, with $dryRun, would be) sent */
    public function run(bool $dryRun = false): array
    {
        $sent = [];
        foreach (DB::table('companies')->whereNull('deleted_at')->get(['id', 'name']) as $company) {
            $now = CrmActivity::localNowNaive((int) $company->id);
            if (!$dryRun && $now->hour < self::SEND_FROM_HOUR) {
                continue;
            }
            $today = $now->copy()->startOfDay();
            $marker = 'expiry-' . $company->id . '-' . $today->toDateString();
            if (DB::table('email_queues')->where('type', 'document-expiry')->where('company_id', $company->id)->where('data_json', 'like', '%' . $marker . '%')->exists()) {
                continue;
            }
            $items = $this->items((int) $company->id, $today);
            if (!$items) {
                continue;
            }

            $owners = User::withoutGlobalScopes()->where('company_id', $company->id)->where('status', 'active')->get()
                ->filter(fn($u) => isSuperUser($u));
            $emails = $owners->pluck('email')->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values();
            if ($emails->isEmpty()) {
                continue;
            }
            $sent[] = ['company' => (int) $company->id, 'items' => count($items), 'to' => $emails->implode(', ')];
            if ($dryRun) {
                continue;
            }

            $title = __(':n document(s) expiring soon', ['n' => count($items)]);
            foreach ($emails as $email) {
                app(EmailQueueService::class)->enqueue($email, $title . ' - ' . $company->name, 'emails.finance.expiry-alert',
                    ['company' => (string) $company->name, 'items' => $items, 'marker' => $marker],
                    ['type' => 'document-expiry', 'company_id' => $company->id]);
            }
            $first = $items[0];
            Notifier::toSuperUsers((int) $company->id, 'document-expiry', 'bi-calendar-x', $title,
                $first['name'] . ' - ' . $first['what'] . ' (' . $first['when'] . ')' . (count($items) > 1 ? ' +' . (count($items) - 1) : ''), $first['url']);
        }

        return $sent;
    }

    /** Everything of the company that expires on one of the alert days, soonest first. */
    public function items(int $companyId, \Carbon\Carbon $today): array
    {
        $dates = collect(self::ALERT_DAYS)->mapWithKeys(fn($d) => [$today->copy()->addDays($d)->toDateString() => $d]);
        $keys = $dates->keys()->all();
        $items = [];
        $add = function (string $name, string $what, ?string $date, string $url) use (&$items, $dates) {
            if ($date && $dates->has($date)) {
                $d = $dates[$date];
                $items[] = ['name' => $name, 'what' => $what, 'date' => $date, 'days' => $d, 'url' => $url,
                    'when' => $d === 0 ? __('today') : __('in :n day(s)', ['n' => $d])];
            }
        };

        foreach (DB::table('documents')->where('company_id', $companyId)->whereIn(DB::raw('DATE(expiry_date)'), $keys)->get(['title', 'file_name', 'expiry_date', 'documentable_type', 'doc_type']) as $r) {
            $add((string) ($r->title ?: $r->file_name), trim(__('Document') . ' ' . ($r->documentable_type ? '(' . __(class_basename($r->documentable_type)) . ')' : '')), substr((string) $r->expiry_date, 0, 10), url('/operation/documents'));
        }
        foreach (DB::table('vehicles')->where('company_id', $companyId)->whereNull('deleted_at')->where('status', 1)
                     ->where(fn($q) => $q->whereIn(DB::raw('DATE(registration_expiry)'), $keys)->orWhereIn(DB::raw('DATE(insurance_expiry)'), $keys))
                     ->get(['plate_no', 'registration_expiry', 'insurance_expiry']) as $v) {
            $add((string) $v->plate_no, __('Vehicle registration'), $v->registration_expiry ? substr($v->registration_expiry, 0, 10) : null, url('/fleet/vehicles'));
            $add((string) $v->plate_no, __('Vehicle insurance'), $v->insurance_expiry ? substr($v->insurance_expiry, 0, 10) : null, url('/fleet/vehicles'));
        }
        foreach (DB::table('drivers')->where('company_id', $companyId)->whereNull('deleted_at')->where('status', 1)
                     ->whereIn(DB::raw('DATE(license_expiry)'), $keys)->get(['name', 'license_expiry']) as $d) {
            $add((string) $d->name, __('Driving licence'), substr((string) $d->license_expiry, 0, 10), url('/fleet/drivers'));
        }

        usort($items, fn($a, $b) => $a['days'] <=> $b['days']);

        return $items;
    }
}

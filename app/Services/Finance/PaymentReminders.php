<?php

namespace App\Services\Finance;

use App\Enums\CustomerInvoiceEnum;
use App\Models\Crm\CrmActivity;
use App\Services\Mail\EmailQueueService;
use Illuminate\Support\Facades\DB;

/**
 * Automatic payment reminders (Settings › Finance › Payment reminders). A company that turned them on gives the days before the due
 * date and the days after it. Once the company's own clock passes 08:00, every approved, unpaid customer invoice whose due date is
 * exactly that many days away gets a reminder; one email per customer lists all of that customer's invoices for the day.
 * invoice_reminder_logs holds one row per invoice and rule, so a rule never fires twice for the same invoice.
 */
class PaymentReminders
{
    public const SEND_FROM_HOUR = 8;

    /** @return array<int, array{customer: string, to: string, invoices: int}> what was (or, with $dryRun, would be) sent */
    public function run(bool $dryRun = false, ?EmailQueueService $mail = null): array
    {
        $mail ??= app(EmailQueueService::class);
        $sent = [];

        foreach (DB::table('companies')->whereNull('deleted_at')->whereNotNull('finance_settings')->get(['id', 'name', 'finance_settings']) as $company) {
            $cfg = array_merge(FinanceSettings::DEFAULTS, json_decode((string) $company->finance_settings, true) ?: []);
            if ($cfg['reminders'] !== 'on') {
                continue;
            }
            $now = CrmActivity::localNowNaive((int) $company->id);
            if (!$dryRun && $now->hour < self::SEND_FROM_HOUR) {
                continue;
            }
            $today = $now->copy()->startOfDay();
            $rules = array_merge(
                array_map(fn($d) => -$d, $this->days($cfg['reminder_before'])),
                $this->days($cfg['reminder_after'])
            );

            $rows = collect();   // [customer_id, invoice, offset]
            foreach ($rules as $offset) {
                $due = $today->copy()->subDays($offset)->toDateString();   // offset -3: due in 3 days = today + 3
                $invoices = DB::table('customer_invoices as i')
                    ->where('i.company_id', $company->id)->whereNull('i.deleted_at')
                    ->where('i.status', CustomerInvoiceEnum::APPROVED->value)
                    ->whereRaw('i.paid_amount < i.grand_total - 0.004')
                    ->whereDate('i.due_at', $due)
                    ->whereNotExists(fn($q) => $q->select(DB::raw(1))->from('invoice_reminder_logs as l')
                        ->whereColumn('l.customer_invoice_id', 'i.id')->where('l.offset_days', $offset))
                    ->get(['i.id', 'i.customer_id', 'i.row_no', 'i.due_at', 'i.currency', 'i.grand_total', 'i.paid_amount']);
                foreach ($invoices as $inv) {
                    $rows->push(['invoice' => $inv, 'offset' => $offset]);
                }
            }
            if ($rows->isEmpty()) {
                continue;
            }

            $customers = DB::table('customers')->where('company_id', $company->id)->whereIn('id', $rows->pluck('invoice.customer_id')->unique())
                ->get(['id', 'name_en', 'email'])->keyBy('id');

            foreach ($rows->groupBy('invoice.customer_id') as $customerId => $items) {
                $customer = $customers->get($customerId);
                $to = trim((string) ($customer->email ?? ''));
                if (!$customer || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    continue;   // no address: nothing to send, and the invoice stays eligible for when one is added
                }
                $lines = $items->sortBy('invoice.due_at')->map(fn($r) => [
                    'no' => $r['invoice']->row_no,
                    'due' => \Illuminate\Support\Carbon::parse($r['invoice']->due_at)->format('d-m-Y'),
                    'overdue_days' => max(0, $r['offset']),
                    'due_in_days' => $r['offset'] < 0 ? -$r['offset'] : 0,
                    'balance' => $r['invoice']->currency . ' ' . number_format((float) $r['invoice']->grand_total - (float) $r['invoice']->paid_amount, 2),
                ])->values()->all();
                $overdue = collect($lines)->where('overdue_days', '>', 0)->count();

                $sent[] = ['customer' => (string) $customer->name_en, 'to' => $to, 'invoices' => count($lines)];
                if ($dryRun) {
                    continue;
                }
                $mail->enqueue(
                    $to,
                    $overdue
                        ? __('Payment reminder: :n overdue invoice(s) - :company', ['n' => $overdue, 'company' => $company->name])
                        : __('Payment reminder: invoice(s) due soon - :company', ['company' => $company->name]),
                    'emails.finance.payment-reminder',
                    ['customer' => (string) $customer->name_en, 'company' => (string) $company->name, 'lines' => $lines],
                    ['type' => 'payment-reminder', 'company_id' => $company->id]
                );
                DB::table('invoice_reminder_logs')->insertOrIgnore($items->map(fn($r) => [
                    'company_id' => $company->id, 'customer_invoice_id' => $r['invoice']->id, 'offset_days' => $r['offset'],
                    'to' => $to, 'sent_on' => $today->toDateString(), 'created_at' => now(), 'updated_at' => now(),
                ])->all());
            }
        }

        return $sent;
    }

    /** "3, 1" → [1, 3] (whole days above zero, no repeats) */
    private function days(?string $csv): array
    {
        $d = array_unique(array_filter(array_map('intval', explode(',', (string) $csv)), fn($n) => $n > 0));
        sort($d);

        return $d;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Finance\PaymentReminders;
use Illuminate\Console\Command;

/** Hourly: queue the payment reminder emails of every company that turned them on (each company's own 08:00 decides when). */
class SendPaymentReminders extends Command
{
    protected $signature = 'invoices:payment-reminders {--dry-run : list what would be sent, send nothing}';

    protected $description = 'Queue payment reminder emails for customer invoices coming due or overdue';

    public function handle(PaymentReminders $reminders): int
    {
        $sent = $reminders->run((bool) $this->option('dry-run'));
        foreach ($sent as $s) {
            $this->line(sprintf('%s <%s>: %d invoice(s)', $s['customer'], $s['to'], $s['invoices']));
        }
        $this->info($this->option('dry-run') ? 'Dry run, nothing queued.' : 'Queued ' . count($sent) . ' reminder email(s).');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Mail\AutoMailDetector;
use Illuminate\Console\Command;

/** Settings › Auto Mail Detect: read every company's mailbox and create the draft enquiries / supplier invoices. */
class AutoMailDetect extends Command
{
    protected $signature = 'mail:detect {--limit=25 : Most unread emails to read per company in one run}';

    protected $description = 'Read the mailboxes set up in Auto Mail Detect and create draft enquiries / supplier invoices';

    public function handle(AutoMailDetector $detector): int
    {
        $summary = $detector->runAll(max(1, (int) $this->option('limit')));

        if (!$summary) {
            $this->info('No company has Auto Mail Detect switched on.');

            return self::SUCCESS;
        }

        $failed = false;
        foreach ($summary as $companyId => $result) {
            if (isset($result['error'])) {
                $failed = true;
                $this->error("Company #$companyId: " . $result['error']);
                continue;
            }
            $this->line(sprintf(
                'Company #%d: %d email(s), %d enquiry(ies), %d supplier invoice(s), %d carrier rate(s), %d quotation reply(ies), %d ignored.',
                $companyId,
                (int) ($result['messages'] ?? 0),
                (int) ($result['enquiries'] ?? 0),
                (int) ($result['supplier_invoices'] ?? 0),
                (int) ($result['carrier_rates'] ?? 0),
                (int) ($result['quotation_replies'] ?? 0),
                (int) ($result['ignored'] ?? 0)
            ));
            foreach ((array) ($result['errors'] ?? []) as $error) {
                $this->warn('  ' . $error);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

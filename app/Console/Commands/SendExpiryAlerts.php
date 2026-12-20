<?php

namespace App\Console\Commands;

use App\Services\ExpiryAlerts;
use Illuminate\Console\Command;

/** Hourly: each company's own 07:00 decides when its Super Users get the expiry digest (once per local day). */
class SendExpiryAlerts extends Command
{
    protected $signature = 'documents:expiry-alerts {--dry-run : list what would be sent, send nothing}';

    protected $description = 'Email and notify Super Users about documents, vehicle papers and driver licences about to expire';

    public function handle(ExpiryAlerts $alerts): int
    {
        $sent = $alerts->run((bool) $this->option('dry-run'));
        foreach ($sent as $s) {
            $this->line(sprintf('company #%d -> %s: %d item(s)', $s['company'], $s['to'], $s['items']));
        }
        $this->info(($this->option('dry-run') ? '[dry run] ' : '') . count($sent) . ' alert(s).');

        return self::SUCCESS;
    }
}

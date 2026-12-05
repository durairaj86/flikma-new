<?php

namespace App\Console\Commands;

use App\Services\Finance\PeriodAutoClose;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PeriodAutoCloseCommand extends Command
{
    protected $signature = 'periods:auto-close';

    protected $description = 'Close the periods of every company that turned on Automatic closing (Masters › Period Closing)';

    public function handle(): int
    {
        $closed = 0;
        // the settings column is JSON (the database may reformat it), so ask each company rather than search the text
        foreach (DB::table('companies')->whereNull('deleted_at')->whereNotNull('finance_settings')->pluck('id') as $companyId) {
            try {
                if (!PeriodAutoClose::enabled((int) $companyId)) {
                    continue;
                }
                if ($cutoff = PeriodAutoClose::run((int) $companyId)) {
                    $closed++;
                    $this->line("Company #$companyId: closed up to " . $cutoff->format('d-m-Y'));
                }
            } catch (\Throwable $e) {
                report($e);
                $this->error("Company #$companyId: " . $e->getMessage());
            }
        }
        $this->info("Closed periods for $closed company(ies).");

        return self::SUCCESS;
    }
}

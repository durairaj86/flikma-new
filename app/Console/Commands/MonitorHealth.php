<?php

namespace App\Console\Commands;

use App\Services\ServerHealth;
use Illuminate\Console\Command;

class MonitorHealth extends Command
{
    protected $signature = 'monitor:health {--dry : show the readings, send nothing}';

    protected $description = 'Check site, database, CPU, memory, disk; alert Slack on a problem';

    public function handle(): int
    {
        try {
            foreach (ServerHealth::run(! $this->option('dry')) as $name => $c) {
                $this->line(sprintf('%-9s %-8s %s', $name, json_encode($c['value']), $c['bad'] ? 'PROBLEM' : 'ok'));
            }
        } catch (\Throwable $e) {
            // say what actually went wrong (the scheduler would only report "exit code 1"); Slack gets this through the logged-error alert
            $this->error('Health monitor failed: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
            \Illuminate\Support\Facades\Log::error('Health monitor failed: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
        }

        return self::SUCCESS;
    }
}

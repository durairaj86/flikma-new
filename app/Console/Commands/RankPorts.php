<?php

namespace App\Console\Commands;

use App\Services\Common\PortRanking;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Rebuilds port_ranks: how often each company uses each port / airport, so its POL / POD searches list those first. */
class RankPorts extends Command
{
    protected $signature = 'ports:rank {--company= : Only this company id}';

    protected $description = 'Rank the ports and airports each company uses most (POL / POD search order)';

    public function handle(): int
    {
        $ids = $this->option('company') ? [(int) $this->option('company')] : DB::table('companies')->pluck('id')->all();
        foreach ($ids as $id) {
            PortRanking::refresh((int) $id);
        }
        $this->info('Ranked ports for ' . count($ids) . ' compan' . (count($ids) === 1 ? 'y' : 'ies') . '.');

        return self::SUCCESS;
    }
}

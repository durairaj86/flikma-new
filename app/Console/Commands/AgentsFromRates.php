<?php

namespace App\Console\Commands;

use App\Services\Mail\AutoMailDetector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Agents for the carrier rates read from agents' emails before rates made their agent (AutoMailDetector::agentFor). Each such rate
 * with no agent gets the agent of its email's sender: an existing one (same email, else same company domain) or a new one "to review"
 * in Sales > Agents, and the rate is linked to it so its stars and history count in Best rate. Safe to run again.
 *
 *   php artisan agents:from-rates --dry     list what would be done
 *   php artisan agents:from-rates
 */
class AgentsFromRates extends Command
{
    protected $signature = 'agents:from-rates {--dry : only list, change nothing}';

    protected $description = 'Create / link agents for email carrier rates that have none';

    public function handle(AutoMailDetector $detector): int
    {
        $rows = DB::table('enquiry_carrier_rates as r')
            ->join('mail_messages as m', fn ($j) => $j->on('m.related_id', '=', 'r.id')->on('m.company_id', '=', 'r.company_id')
                ->where('m.related_type', \App\Models\Enquiry\EnquiryCarrierRate::class))
            ->where('r.source', 'Email')->whereNull('r.agent_id')->whereNull('r.deleted_at')
            ->get(['r.id', 'r.company_id', 'r.carrier', 'r.contact', 'r.created_by', 'm.from_email', 'm.from_name', 'm.subject']);

        $linked = $created = 0;
        foreach ($rows as $r) {
            if ($this->option('dry')) {
                $this->line("rate {$r->id} (company {$r->company_id}): {$r->carrier} <{$r->from_email}>");
                continue;
            }
            $message = ['from_email' => $r->from_email, 'from_name' => $r->from_name, 'subject' => $r->subject];
            $agent = $detector->agentFor((int) $r->company_id, $message, ['carrier' => $r->carrier, 'contact' => $r->contact], (int) $r->created_by);
            if (!$agent) {
                $this->warn("rate {$r->id}: no valid sender email ({$r->from_email})");
                continue;
            }
            DB::table('enquiry_carrier_rates')->where('id', $r->id)->update(['agent_id' => $agent]);
            if ($detector->newAgentId === $agent) {
                DB::table('agents')->where('id', $agent)->update(['source_rate_id' => $r->id]);
                $created++;
            }
            $linked++;
            $this->line("rate {$r->id}: {$r->carrier} -> agent {$agent}");
        }
        $this->info($this->option('dry') ? count($rows) . ' rate(s) without an agent.' : "{$linked} rate(s) linked, {$created} new agent(s) to review in Sales > Agents.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Services\Job;

use App\Models\Finance\ProvisionalCost;
use App\Models\Job\CostSheet;
use App\Models\Quotation\Quotation;
use Illuminate\Support\Facades\DB;

/**
 * The cost still to come on a job, so its profit is not overstated while a supplier invoice is late (all in the company currency):
 *  - provisional costs still waiting are added to the real cost;
 *  - with none, the expected cost is the job's cost sheet (when the company uses it), else the carrier cost saved on the job's quotation,
 *    and what counts is the higher of that and the real cost, so a real invoice takes over by itself.
 * It never changes the accounts: it is only for the profit shown on the job and in the Provisional Report.
 */
class JobCostEstimate
{
    /** @return array{extra: float, kind: ?string, note: ?string, waiting: float, expected: float} */
    public static function forJob(int $jobId, float $realCost): array
    {
        $waiting = ProvisionalCost::withoutGlobalScopes()->where('job_id', $jobId)->where('status', ProvisionalCost::WAITING)->whereNull('deleted_at');
        $waitingSum = round((float) (clone $waiting)->sum('base_amount'), 2);
        if ($waitingSum > 0) {
            $nos = (clone $waiting)->orderBy('id')->pluck('row_no')->filter()->implode(', ');

            return ['extra' => $waitingSum, 'kind' => 'provisional', 'note' => $nos, 'waiting' => $waitingSum, 'expected' => 0.0];
        }

        $expected = 0.0;
        $kind = $note = null;
        if (CostSheet::enabled() && ($sheet = CostSheet::withoutGlobalScopes()->where('job_id', $jobId)->first()) && (float) $sheet->cost_total > 0) {
            $expected = round((float) $sheet->cost_total * ((float) $sheet->currency_rate ?: 1.0), 2);
            $kind = 'cost_sheet';
            $note = $sheet->row_no;
        }
        if ($expected <= 0 && ($q = Quotation::withoutGlobalScopes()->where('job_id', $jobId)->where('cost_total', '>', 0)->whereNotIn('status', [3, 4, 6])->orderByDesc('id')->first())) {
            $expected = round((float) $q->cost_total, 2);
            $kind = 'quotation';
            $note = $q->row_no;
        }
        $extra = $expected > $realCost ? round($expected - $realCost, 2) : 0.0;

        return ['extra' => $extra, 'kind' => $extra > 0 ? $kind : null, 'note' => $extra > 0 ? $note : null, 'waiting' => 0.0, 'expected' => $expected];
    }
}

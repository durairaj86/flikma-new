<?php

namespace App\Livewire\Report\Concerns;

/**
 * Configurable aging buckets for receivable/payable aging reports.
 *
 * The report is split into: Current (not yet due), N interval buckets of
 * $agingInterval days each, and an "Over X Days" bucket for the remainder.
 * e.g. interval 30 / 4 columns => Current, 1-30, 31-60, 61-90, 91-120, Over 120.
 * $agingBasis picks what the age counts from: the due date (overdue days) or the invoice date (days since invoicing).
 */
trait BuildsAgingBuckets
{
    public int $agingInterval = 30;
    public int $agingColumns = 4;
    public string $agingBasis = 'due';

    public const AGING_INTERVALS = [15, 30, 45, 60, 90];
    public const AGING_COLUMN_CHOICES = [1, 2, 3, 4];
    public const AGING_BASES = ['due', 'invoice'];

    public function updatedAgingInterval($value): void
    {
        if (!in_array((int)$value, self::AGING_INTERVALS, true)) {
            $this->agingInterval = 30;
        } else {
            $this->agingInterval = (int)$value;
        }
    }

    public function updatedAgingColumns($value): void
    {
        if (!in_array((int)$value, self::AGING_COLUMN_CHOICES, true)) {
            $this->agingColumns = 4;
        } else {
            $this->agingColumns = (int)$value;
        }
    }

    public function updatedAgingBasis($value): void
    {
        $this->agingBasis = in_array($value, self::AGING_BASES, true) ? $value : 'due';
    }

    public static function agingBasisLabels(): array
    {
        return ['due' => __('Due date'), 'invoice' => __('Invoice date')];
    }

    public function agingBasisLabel(): string
    {
        return self::agingBasisLabels()[$this->agingBasis] ?? self::agingBasisLabels()['due'];
    }

    /** Days the document has aged on $asOf: from its due date or its invoice date, per $agingBasis. */
    public function agingAge($doc, \Carbon\Carbon $asOf): int
    {
        $from = $this->agingBasis === 'invoice'
            ? $doc->invoice_date
            : ($doc->due_at ?? $doc->due_date ?? $doc->invoice_date);

        return (int) \Carbon\Carbon::parse($from)->diffInDays($asOf, false);
    }

    /**
     * @return array<int, array{key: string, label: string, short: string}>
     */
    public function agingBucketDefs(): array
    {
        $defs = [['key' => 'current', 'label' => __('Current'), 'short' => __('Current')]];

        for ($i = 1; $i <= $this->agingColumns; $i++) {
            $from = ($i - 1) * $this->agingInterval + 1;
            $to = $i * $this->agingInterval;
            $defs[] = ['key' => "b$i", 'label' => __(':from-:to Days', ['from' => $from, 'to' => $to]), 'short' => "$from-$to"];
        }

        $over = $this->agingColumns * $this->agingInterval;
        $defs[] = ['key' => 'over', 'label' => __('Over :n Days', ['n' => $over]), 'short' => ">$over"];

        return $defs;
    }

    public function agingBucketKey(int $daysOverdue): string
    {
        if ($daysOverdue <= 0) {
            return 'current';
        }

        $index = (int)ceil($daysOverdue / $this->agingInterval);

        return $index <= $this->agingColumns ? "b$index" : 'over';
    }

    public function emptyAgingBuckets(): array
    {
        return array_fill_keys(array_column($this->agingBucketDefs(), 'key'), 0.0);
    }

    /**
     * Own only (Customers / Suppliers): keep the rows of the customers or suppliers the user may see and add the totals up again from them.
     * The ledger rows carry every party, so they are limited here, once, after the rows are built. $table is 'customers' or 'suppliers'.
     */
    protected function keepOwnParties(array $byParty, array $totals, string $table, string $model): array
    {
        if (! \App\Support\OwnRecords::active($table) || ! $byParty) {
            return [$byParty, $totals];
        }

        $mine = array_flip($model::whereIn('id', array_keys($byParty))->pluck('id')->all());
        $byParty = array_intersect_key($byParty, $mine);

        $totals = array_merge($this->emptyAgingBuckets(), ['grand_total' => 0.0]);
        foreach ($byParty as $row) {
            foreach (array_keys($this->emptyAgingBuckets()) as $bucket) {
                $totals[$bucket] += $row[$bucket];
            }
            $totals['grand_total'] += $row['total'];
        }

        return [$byParty, $totals];
    }
}

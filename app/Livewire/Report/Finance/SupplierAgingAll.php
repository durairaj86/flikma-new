<?php

namespace App\Livewire\Report\Finance;

use App\Exports\ReportTableExport;
use App\Livewire\Report\Concerns\BuildsAgingBuckets;
use App\Models\Finance\SupplierInvoice\SupplierInvoice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

class SupplierAgingAll extends Component
{
    use \App\Traits\Finance\AgingAsOf;

    use BuildsAgingBuckets;

    public string $asOfDate = '';
    public string|int $supplierId = '';

    public function mount(): void
    {
        $this->asOfDate = now()->format('Y-m-d');
    }

    /** The shared supplier dropdown posts hashed ids; keep the property as the plain id. */
    public function updatedSupplierId($value): void
    {
        $this->supplierId = $value ? (string) decodeId((string) $value) : '';
    }

    /** The company's own currency: every figure on this report is in it. */
    public function baseCurrency(): string
    {
        return strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');
    }

    public function getAgingData(): array
    {
        $asOfDate = Carbon::parse($this->asOfDate);

        $invoices = SupplierInvoice::with('supplier:id,name_en,row_no')
            ->where('status', 3)
            ->whereDate('invoice_date', '<=', Carbon::parse($this->asOfDate))
            ->whereHas('supplier')
            ->when(!empty($this->supplierId), fn ($q) => $q->where('supplier_id', $this->supplierId))
            ->orderBy('invoice_date')
            ->get();

        $bySupplier = [];
        $totals = array_merge($this->emptyAgingBuckets(), ['grand_total' => 0.0]);
        $blank = fn (int $id, string $name, string $code) => array_merge($this->emptyAgingBuckets(), [
            'supplier_id' => $id, 'supplier_name' => $name, 'supplier_code' => $code,
            'total' => 0.0, 'overdue' => 0.0, 'oldest_days' => 0, 'open_count' => 0,
        ]);

        $settled = $this->settledAsOf('supplier', Carbon::parse($this->asOfDate));

        foreach ($invoices as $invoice) {
            $balanceFcy = (float)$invoice->grand_total - ($settled[$invoice->id] ?? 0.0);

            if (abs($balanceFcy) < 0.005 || !$invoice->supplier) {
                continue;
            }

            // company currency: an invoice in another currency counts at its booked rate (base total / total)
            $rate = (float) $invoice->grand_total > 0 ? (float) $invoice->base_grand_total / (float) $invoice->grand_total : 1.0;
            $balance = round($balanceFcy * $rate, 2);
            if (abs($balance) < 0.005) {
                continue;
            }

            // a negative balance is supplier credit (settled for more than it was worth): it lowers what is owed, not yet due
            $bucketKey = $this->agingBucketKey($balance < 0 ? 0 : $this->agingAge($invoice, $asOfDate));

            $custId = $invoice->supplier_id;
            $bySupplier[$custId] ??= $blank($custId, (string) $invoice->supplier->name_en, (string) $invoice->supplier->row_no);

            $bySupplier[$custId][$bucketKey] += $balance;
            $bySupplier[$custId]['total'] += $balance;
            $totals[$bucketKey] += $balance;
            $totals['grand_total'] += $balance;

            if ($balance > 0) {
                $bySupplier[$custId]['open_count']++;
                $due = Carbon::parse($invoice->due_at ?? $invoice->due_date ?? $invoice->invoice_date)->startOfDay();
                $late = (int) $due->diffInDays($asOfDate->copy()->startOfDay(), false);
                if ($late > 0) {
                    $bySupplier[$custId]['overdue'] += $balance;
                    $bySupplier[$custId]['oldest_days'] = max($bySupplier[$custId]['oldest_days'], $late);
                }
            }
        }

        // opening balances are owed too (aged from their date), so each row = that supplier's statement balance
        $obs = $this->openingBalancesAsOf('supplier', $asOfDate, $this->supplierId ?: null);
        $names = $obs ? \App\Models\Supplier\Supplier::whereIn('id', array_keys($obs))->get(['id', 'name_en', 'row_no'])->keyBy('id') : collect();
        foreach ($obs as $custId => $ob) {
            $days = (int) Carbon::parse($ob['date'])->diffInDays($asOfDate, false);
            $bucketKey = $this->agingBucketKey($days);
            $bySupplier[$custId] ??= $blank((int) $custId, (string) ($names[$custId]->name_en ?? ''), (string) ($names[$custId]->row_no ?? ''));
            $bySupplier[$custId][$bucketKey] += $ob['amount'];
            $bySupplier[$custId]['total'] += $ob['amount'];
            $totals[$bucketKey] += $ob['amount'];
            $totals['grand_total'] += $ob['amount'];
            if ($ob['amount'] > 0) {
                $bySupplier[$custId]['open_count']++;
                if ($days > 0) {
                    $bySupplier[$custId]['overdue'] += $ob['amount'];
                    $bySupplier[$custId]['oldest_days'] = max($bySupplier[$custId]['oldest_days'], $days);
                }
            }
        }

        // Payments, advances and debit notes that are not tied to a bill: the books (payable account) minus what the
        // rows above add up to, per supplier, so every row is the same figure as that supplier's statement balance.
        $ledger = DB::table('finance_subs as fs')->join('finance as f', 'f.id', '=', 'fs.finance_id')
            ->where('fs.company_id', companyId())->where('fs.account_id', 18)->where('f.is_approved', 1)->whereNotNull('fs.supplier_id')
            ->whereDate('fs.reference_date', '<=', $asOfDate)
            ->when(!empty($this->supplierId), fn ($q) => $q->where('fs.supplier_id', $this->supplierId))
            ->groupBy('fs.supplier_id')->selectRaw('fs.supplier_id, SUM(fs.base_credit - fs.base_debit) AS bal')->pluck('bal', 'supplier_id');
        $ledgerOnly = $ledger->keys()->diff(array_keys($bySupplier));
        $extraNames = $ledgerOnly->isNotEmpty() ? \App\Models\Supplier\Supplier::whereIn('id', $ledgerOnly)->get(['id', 'name_en', 'row_no'])->keyBy('id') : collect();
        foreach ($ledger as $custId => $bal) {
            $custId = (int) $custId;
            $diff = round((float) $bal - ($bySupplier[$custId]['total'] ?? 0.0), 2);
            if (abs($diff) < 0.01) {
                continue;
            }
            $bySupplier[$custId] ??= $blank($custId, (string) ($extraNames[$custId]->name_en ?? ''), (string) ($extraNames[$custId]->row_no ?? ''));
            $bySupplier[$custId]['current'] += $diff;
            $bySupplier[$custId]['total'] += $diff;
            $totals['current'] += $diff;
            $totals['grand_total'] += $diff;
        }

        [$bySupplier, $totals] = $this->keepOwnParties($bySupplier, $totals, 'suppliers', \App\Models\Supplier\Supplier::class);

        // credit limit and terms of the listed suppliers
        $profiles = $bySupplier ? \App\Models\Supplier\Supplier::whereIn('id', array_keys($bySupplier))->get(['id', 'credit_limit', 'credit_days'])->keyBy('id') : collect();
        $suppliers = [];
        $overdueTotal = 0.0;
        foreach ($bySupplier as $id => $row) {
            if (abs($row['total']) < 0.005 && abs($row['overdue']) < 0.005) {
                continue;   // nothing owed either way
            }
            $limit = (float) ($profiles[$id]->credit_limit ?? 0);
            $row['credit_limit'] = $limit;
            $row['credit_days']  = (int) ($profiles[$id]->credit_days ?? 0);
            $row['used_pct']     = $limit > 0 ? (int) round(max($row['total'], 0) / $limit * 100) : null;
            $row['overdue']      = round($row['overdue'], 2);
            $overdueTotal       += $row['overdue'];
            $suppliers[] = $row;
        }
        usort($suppliers, fn($a, $b) => strcasecmp($a['supplier_name'] ?? '', $b['supplier_name'] ?? ''));

        $totals['overdue'] = round($overdueTotal, 2);
        $totals['suppliers'] = count($suppliers);
        $totals['overdue_suppliers'] = count(array_filter($suppliers, fn ($c) => $c['overdue'] > 0));

        return [
            'suppliers' => $suppliers,
            'totals'    => $totals,
        ];
    }

    public function exportExcel()
    {
        $data = $this->getAgingData();
        $bucketDefs = $this->agingBucketDefs();

        $columns = array_merge(
            ['Supplier ID', 'Supplier Name'],
            array_column($bucketDefs, 'label'),
            ['Total']
        );

        $rows = [];
        foreach ($data['suppliers'] as $cust) {
            $row = [$cust['supplier_code'], $cust['supplier_name']];
            foreach ($bucketDefs as $def) {
                $row[] = (float)$cust[$def['key']] ?: '';
            }
            $row[] = (float)$cust['total'];
            $rows[] = $row;
        }

        $totalsRow = ['', 'TOTAL'];
        foreach ($bucketDefs as $def) {
            $totalsRow[] = (float)$data['totals'][$def['key']];
        }
        $totalsRow[] = (float)$data['totals']['grand_total'];

        $meta = [
            'title' => 'SUPPLIER AGING SUMMARY',
            'lines' => [
                'As of: ' . Carbon::parse($this->asOfDate)->format('d M Y')
                    . '  |  Interval: ' . $this->agingInterval . ' days x ' . $this->agingColumns . ' columns'
                    . '  |  Based on: ' . ($this->agingBasis === 'invoice' ? 'invoice date' : 'due date'),
                'Generated on: ' . now()->format('d-m-Y H:i'),
            ],
            'numeric_from' => 3,
        ];

        return Excel::download(
            new ReportTableExport($rows, $totalsRow, $columns, $meta),
            'SupplierAgingSummary-' . $this->asOfDate . '.xlsx'
        );
    }

    public function render()
    {
        $data = $this->getAgingData();

        return view('livewire.report.finance.supplier-aging-summary', array_merge([
            'company'    => authUserCompany(),
            'currency'   => $this->baseCurrency(),
            'bucketDefs' => $this->agingBucketDefs(),
        ], $data));
    }
}

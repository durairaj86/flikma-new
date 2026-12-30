<?php

namespace App\Livewire\Report\Finance;

use App\Exports\ReportTableExport;
use App\Livewire\Report\Concerns\BuildsAgingBuckets;
use App\Models\Finance\CustomerInvoice\CustomerInvoice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

class CustomerAgingAll extends Component
{
    use \App\Traits\Finance\AgingAsOf;

    use BuildsAgingBuckets;

    public string $asOfDate = '';
    public string|int $customerId = '';

    public function mount(): void
    {
        $this->asOfDate = now()->format('Y-m-d');
    }

    /** The shared customer dropdown posts hashed ids; keep the property as the plain id. */
    public function updatedCustomerId($value): void
    {
        $this->customerId = $value ? (string) decodeId((string) $value) : '';
    }

    /** The company's own currency: every figure on this report is in it. */
    public function baseCurrency(): string
    {
        return strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');
    }

    public function getAgingData(): array
    {
        $asOfDate = Carbon::parse($this->asOfDate);

        $invoices = CustomerInvoice::with('customer:id,name_en,row_no')
            ->where('status', 3)
            ->whereDate('invoice_date', '<=', Carbon::parse($this->asOfDate))
            ->whereHas('customer')
            ->when(!empty($this->customerId), fn ($q) => $q->where('customer_id', $this->customerId))
            ->orderBy('invoice_date')
            ->get();

        $byCustomer = [];
        $totals = array_merge($this->emptyAgingBuckets(), ['grand_total' => 0.0]);
        $blank = fn (int $id, string $name, string $code) => array_merge($this->emptyAgingBuckets(), [
            'customer_id' => $id, 'customer_name' => $name, 'customer_code' => $code,
            'total' => 0.0, 'overdue' => 0.0, 'oldest_days' => 0, 'open_count' => 0,
        ]);

        $settled = $this->settledAsOf('customer', Carbon::parse($this->asOfDate));

        foreach ($invoices as $invoice) {
            $balanceFcy = (float)$invoice->grand_total - ($settled[$invoice->id] ?? 0.0);

            if (abs($balanceFcy) < 0.005 || !$invoice->customer) {
                continue;
            }

            // company currency: an invoice in another currency counts at its booked rate (base total / total)
            $rate = (float) $invoice->grand_total > 0 ? (float) $invoice->base_grand_total / (float) $invoice->grand_total : 1.0;
            $balance = round($balanceFcy * $rate, 2);
            if (abs($balance) < 0.005) {
                continue;
            }

            // a negative balance is customer credit (settled for more than it was worth): it lowers what is owed, not yet due
            $bucketKey = $this->agingBucketKey($balance < 0 ? 0 : $this->agingAge($invoice, $asOfDate));

            $custId = $invoice->customer_id;
            $byCustomer[$custId] ??= $blank($custId, (string) $invoice->customer->name_en, (string) $invoice->customer->row_no);

            $byCustomer[$custId][$bucketKey] += $balance;
            $byCustomer[$custId]['total'] += $balance;
            $totals[$bucketKey] += $balance;
            $totals['grand_total'] += $balance;

            if ($balance > 0) {
                $byCustomer[$custId]['open_count']++;
                $due = Carbon::parse($invoice->due_at ?? $invoice->due_date ?? $invoice->invoice_date)->startOfDay();
                $late = (int) $due->diffInDays($asOfDate->copy()->startOfDay(), false);
                if ($late > 0) {
                    $byCustomer[$custId]['overdue'] += $balance;
                    $byCustomer[$custId]['oldest_days'] = max($byCustomer[$custId]['oldest_days'], $late);
                }
            }
        }

        // opening balances are owed too (aged from their date), so each row = that customer's statement balance
        $obs = $this->openingBalancesAsOf('customer', $asOfDate, $this->customerId ?: null);
        $names = $obs ? \App\Models\Customer\Customer::whereIn('id', array_keys($obs))->get(['id', 'name_en', 'row_no'])->keyBy('id') : collect();
        foreach ($obs as $custId => $ob) {
            $days = (int) Carbon::parse($ob['date'])->diffInDays($asOfDate, false);
            $bucketKey = $this->agingBucketKey($days);
            $byCustomer[$custId] ??= $blank((int) $custId, (string) ($names[$custId]->name_en ?? ''), (string) ($names[$custId]->row_no ?? ''));
            $byCustomer[$custId][$bucketKey] += $ob['amount'];
            $byCustomer[$custId]['total'] += $ob['amount'];
            $totals[$bucketKey] += $ob['amount'];
            $totals['grand_total'] += $ob['amount'];
            if ($ob['amount'] > 0) {
                $byCustomer[$custId]['open_count']++;
                if ($days > 0) {
                    $byCustomer[$custId]['overdue'] += $ob['amount'];
                    $byCustomer[$custId]['oldest_days'] = max($byCustomer[$custId]['oldest_days'], $days);
                }
            }
        }

        // Receipts, advances and credit notes that are not tied to an invoice: the books (receivable account) minus what the
        // rows above add up to, per customer, so every row is the same figure as that customer's statement balance.
        $ledger = DB::table('finance_subs as fs')->join('finance as f', 'f.id', '=', 'fs.finance_id')
            ->where('fs.company_id', companyId())->where('fs.account_id', 5)->where('f.is_approved', 1)->whereNotNull('fs.customer_id')
            ->whereDate('fs.reference_date', '<=', $asOfDate)
            ->when(!empty($this->customerId), fn ($q) => $q->where('fs.customer_id', $this->customerId))
            ->groupBy('fs.customer_id')->selectRaw('fs.customer_id, SUM(fs.base_debit - fs.base_credit) AS bal')->pluck('bal', 'customer_id');
        $ledgerOnly = $ledger->keys()->diff(array_keys($byCustomer));
        $extraNames = $ledgerOnly->isNotEmpty() ? \App\Models\Customer\Customer::whereIn('id', $ledgerOnly)->get(['id', 'name_en', 'row_no'])->keyBy('id') : collect();
        foreach ($ledger as $custId => $bal) {
            $custId = (int) $custId;
            $diff = round((float) $bal - ($byCustomer[$custId]['total'] ?? 0.0), 2);
            if (abs($diff) < 0.01) {
                continue;
            }
            $byCustomer[$custId] ??= $blank($custId, (string) ($extraNames[$custId]->name_en ?? ''), (string) ($extraNames[$custId]->row_no ?? ''));
            $byCustomer[$custId]['current'] += $diff;
            $byCustomer[$custId]['total'] += $diff;
            $totals['current'] += $diff;
            $totals['grand_total'] += $diff;
        }

        [$byCustomer, $totals] = $this->keepOwnParties($byCustomer, $totals, 'customers', \App\Models\Customer\Customer::class);

        // credit limit and terms of the listed customers
        $profiles = $byCustomer ? \App\Models\Customer\Customer::whereIn('id', array_keys($byCustomer))->get(['id', 'credit_limit', 'credit_days'])->keyBy('id') : collect();
        $customers = [];
        $overdueTotal = 0.0;
        foreach ($byCustomer as $id => $row) {
            if (abs($row['total']) < 0.005 && abs($row['overdue']) < 0.005) {
                continue;   // nothing owed either way
            }
            $limit = (float) ($profiles[$id]->credit_limit ?? 0);
            $row['credit_limit'] = $limit;
            $row['credit_days']  = (int) ($profiles[$id]->credit_days ?? 0);
            $row['used_pct']     = $limit > 0 ? (int) round(max($row['total'], 0) / $limit * 100) : null;
            $row['overdue']      = round($row['overdue'], 2);
            $overdueTotal       += $row['overdue'];
            $customers[] = $row;
        }
        usort($customers, fn($a, $b) => strcasecmp($a['customer_name'] ?? '', $b['customer_name'] ?? ''));

        $totals['overdue'] = round($overdueTotal, 2);
        $totals['customers'] = count($customers);
        $totals['overdue_customers'] = count(array_filter($customers, fn ($c) => $c['overdue'] > 0));

        return [
            'customers' => $customers,
            'totals'    => $totals,
        ];
    }

    public function exportExcel()
    {
        $data = $this->getAgingData();
        $bucketDefs = $this->agingBucketDefs();

        $columns = array_merge(
            ['Customer ID', 'Customer Name'],
            array_column($bucketDefs, 'label'),
            ['Total']
        );

        $rows = [];
        foreach ($data['customers'] as $cust) {
            $row = [$cust['customer_code'], $cust['customer_name']];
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
            'title' => 'CUSTOMER AGING SUMMARY',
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
            'CustomerAgingSummary-' . $this->asOfDate . '.xlsx'
        );
    }

    public function render()
    {
        $data = $this->getAgingData();

        return view('livewire.report.finance.customer-aging-summary', array_merge([
            'company'    => authUserCompany(),
            'currency'   => $this->baseCurrency(),
            'bucketDefs' => $this->agingBucketDefs(),
        ], $data));
    }
}

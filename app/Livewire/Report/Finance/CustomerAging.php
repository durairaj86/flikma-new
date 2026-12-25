<?php

namespace App\Livewire\Report\Finance;

use App\Exports\ReportTableExport;
use App\Livewire\Report\Concerns\BuildsAgingBuckets;
use App\Models\Customer\Customer;
use App\Models\Finance\CustomerInvoice\CustomerInvoice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

class CustomerAging extends Component
{
    use \App\Traits\Finance\AgingAsOf;

    use BuildsAgingBuckets;

    public string $asOfDate = '';
    public string|int $customerId = '';
    public string $search = '';
    public array $customers = [];

    const AR_ACCOUNT_ID = 17; // Accounts Receivable

    public function mount(): void
    {
        $this->asOfDate = now()->format('Y-m-d');
        $this->loadCustomers();

        // no customer is preselected; a link from a customer (?customer=id) opens that one
        $requested = (int) request()->query('customer');
        if ($requested && collect($this->customers)->contains('id', $requested)) {
            $this->customerId = (string) $requested;
        }
    }

    public function loadCustomers(): void
    {
        // active and blocked customers: a blocked customer still owes what it owes, so it stays on the aging
        $query = Customer::select('id', 'name_en', 'name_ar', 'row_no', 'email', 'phone')
            ->whereIn('status', [\App\Enums\CustomerStatusEnum::CONFIRMED->value, \App\Enums\CustomerStatusEnum::BLOCKED->value])
            ->orderBy('name_en');

        if (!empty($this->search)) {
            $query->where(function ($q) {
                $q->where('name_en', 'like', '%' . $this->search . '%')
                    ->orWhere('name_ar', 'like', '%' . $this->search . '%')
                    ->orWhere('row_no', 'like', '%' . $this->search . '%');
            });
        }

        $this->customers = $query->get()->toArray();
    }

    /** The shared customer dropdown posts hashed ids; keep the property as the plain id. */
    public function updatedCustomerId($value): void
    {
        $this->customerId = $value ? (string) decodeId((string) $value) : '';
    }

    public function updatedSearch(): void
    {
        $this->loadCustomers();
    }

    /** The company's own currency: every figure on this report is in it. */
    public function baseCurrency(): string
    {
        return strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');
    }

    private function getAgingData(): array
    {
        $bucketDefs = $this->agingBucketDefs();

        $empty = [
            'customer' => null,
            'insight'  => null,
            'invoices' => [],
            'summary'  => array_merge($this->emptyAgingBuckets(), ['grand_total' => 0.0]),
        ];

        if (empty($this->customerId)) {
            return $empty;
        }

        $customer = Customer::select('id', 'name_en', 'name_ar', 'row_no', 'email', 'phone', 'contact_person', 'currency', 'credit_limit', 'credit_days', 'vat_number')
            ->find($this->customerId);

        if (!$customer) {
            return $empty;
        }

        $invoices = CustomerInvoice::where('customer_id', $this->customerId)
            ->where('status', 3)
            ->whereDate('invoice_date', '<=', Carbon::parse($this->asOfDate))
            ->when(!empty($this->search), function ($q) {
                $q->where(function ($inner) {
                    $inner->where('row_no', 'like', '%' . $this->search . '%')
                        ->orWhere('invoice_no', 'like', '%' . $this->search . '%');
                });
            })
            ->orderBy('invoice_date')
            ->get();

        $asOfDate = Carbon::parse($this->asOfDate);
        $agingRows = [];
        $summary = array_merge($this->emptyAgingBuckets(), ['grand_total' => 0.0]);

        $settled = $this->settledAsOf('customer', Carbon::parse($this->asOfDate));


        foreach ($invoices as $inv) {
            $dueDate = Carbon::parse($inv->due_at ?? $inv->due_date ?? $inv->invoice_date);
            $balanceFcy = (float)$inv->grand_total - ($settled[$inv->id] ?? 0.0);

            if (abs($balanceFcy) < 0.005) {
                continue;
            }

            // every figure is in the company currency: an invoice in another currency counts at its booked rate
            // (base total / total), not as if its own currency units were company-currency units
            $rate = (float) $inv->grand_total > 0 ? (float) $inv->base_grand_total / (float) $inv->grand_total : 1.0;
            $balance = round($balanceFcy * $rate, 2);
            if (abs($balance) < 0.005) {
                continue;
            }
            $foreign = $inv->currency && strtoupper($inv->currency) !== $this->baseCurrency();

            // settled for more than it was worth: the excess is customer credit, owed back (a negative, not yet due)
            $daysOverdue = $balance < 0 ? 0 : max(0, (int)$dueDate->diffInDays($asOfDate, false));

            $buckets = $this->emptyAgingBuckets();
            $bucketKey = $this->agingBucketKey($balance < 0 ? 0 : $this->agingAge($inv, $asOfDate));
            $buckets[$bucketKey] = $balance;
            $summary[$bucketKey] += $balance;
            $summary['grand_total'] += $balance;

            $agingRows[] = [
                'invoice_no'   => $inv->row_no . ($balance < 0 ? ' — ' . __('Customer credit') : ''),
                'job_no'       => $inv->job_no,
                'currency'     => $foreign ? strtoupper($inv->currency) : null,
                'fcy_balance'  => $foreign ? round($balanceFcy, 2) : null,
                'invoice_date' => Carbon::parse($inv->invoice_date)->translatedFormat('d M Y'),
                'due_date'     => $dueDate->translatedFormat('d M Y'),
                'days_overdue' => $daysOverdue,
                'total'        => $balance,
                'buckets'      => $buckets,
            ];
        }

        // the customer's opening balance is owed too (aged from its date), so aging = statement
        foreach ($this->openingBalancesAsOf('customer', $asOfDate, $customer->id) as $ob) {
            $obDate = Carbon::parse($ob['date']);
            $daysOverdue = (int) $obDate->diffInDays($asOfDate, false);
            $bucketKey = $this->agingBucketKey($daysOverdue);
            $buckets = $this->emptyAgingBuckets();
            $buckets[$bucketKey] = $ob['amount'];
            $summary[$bucketKey] += $ob['amount'];
            $summary['grand_total'] += $ob['amount'];
            array_unshift($agingRows, [
                'invoice_no' => __('Opening balance'), 'job_no' => null, 'currency' => null, 'fcy_balance' => null, 'invoice_date' => $obDate->translatedFormat('d M Y'), 'due_date' => $obDate->translatedFormat('d M Y'),
                'days_overdue' => $daysOverdue, 'total' => $ob['amount'], 'buckets' => $buckets,
            ]);
        }

        // Receipts, advances and credit notes that are not tied to an invoice: the books (receivable account) minus what the
        // rows above add up to, so the aging total is the same figure as the statement balance.
        $ledger = (float) DB::table('finance_subs as fs')->join('finance as f', 'f.id', '=', 'fs.finance_id')
            ->where('fs.company_id', companyId())->where('fs.customer_id', $customer->id)->where('fs.account_id', 5)->where('f.is_approved', 1)
            ->whereDate('fs.reference_date', '<=', $asOfDate)->sum(DB::raw('fs.base_debit - fs.base_credit'));
        $unallocated = round($ledger - $summary['grand_total'], 2);
        if (abs($unallocated) >= 0.01) {
            $buckets = $this->emptyAgingBuckets();
            $buckets['current'] = $unallocated;
            $summary['current'] += $unallocated;
            $summary['grand_total'] += $unallocated;
            $agingRows[] = [
                'invoice_no' => __('Unallocated receipts and credits'), 'job_no' => null, 'currency' => null, 'fcy_balance' => null,
                'invoice_date' => '', 'due_date' => '', 'days_overdue' => 0, 'total' => $unallocated, 'buckets' => $buckets,
            ];
        }

        $overdue = 0.0;
        $oldest = 0;
        foreach ($agingRows as $r) {
            if ($r['total'] > 0 && $r['days_overdue'] > 0) {
                $overdue += $r['total'];
                $oldest = max($oldest, $r['days_overdue']);
            }
        }
        $limit = (float) ($customer->credit_limit ?? 0);
        $insight = [
            'overdue'     => round($overdue, 2),
            'oldest_days' => $oldest,
            'limit'       => $limit,
            'used_pct'    => $limit > 0 ? (int) round(max($summary['grand_total'], 0) / $limit * 100) : null,
            'open_count'  => count(array_filter($agingRows, fn ($r) => $r['total'] > 0)),
        ];

        return [
            'customer' => $customer,
            'invoices' => $agingRows,
            'summary'  => $summary,
            'insight'  => $insight,
        ];
    }

    public function exportExcel()
    {
        $data = $this->getAgingData();

        if (!$data['customer']) {
            return;
        }

        $bucketDefs = $this->agingBucketDefs();

        $columns = array_merge(
            ['Invoice #', 'Invoice Date', 'Due Date', 'Days Overdue'],
            array_column($bucketDefs, 'label'),
            ['Total']
        );

        $rows = [];
        foreach ($data['invoices'] as $inv) {
            $row = [$inv['invoice_no'], $inv['invoice_date'], $inv['due_date'], $inv['days_overdue']];
            foreach ($bucketDefs as $def) {
                $row[] = (float)$inv['buckets'][$def['key']] ?: '';
            }
            $row[] = (float)$inv['total'];
            $rows[] = $row;
        }

        $totalsRow = ['', '', '', 'TOTAL'];
        foreach ($bucketDefs as $def) {
            $totalsRow[] = (float)$data['summary'][$def['key']];
        }
        $totalsRow[] = (float)$data['summary']['grand_total'];

        $meta = [
            'title' => 'CUSTOMER AGING REPORT',
            'lines' => [
                'Customer: ' . $data['customer']->name_en . ' (' . $data['customer']->row_no . ')',
                'As of: ' . Carbon::parse($this->asOfDate)->format('d M Y')
                    . '  |  Interval: ' . $this->agingInterval . ' days x ' . $this->agingColumns . ' columns'
                    . '  |  Based on: ' . ($this->agingBasis === 'invoice' ? 'invoice date' : 'due date'),
                'Generated on: ' . now()->format('d-m-Y H:i'),
            ],
            'numeric_from' => 5,
        ];

        $filename = 'CustomerAging-' . $data['customer']->row_no . '-' . $this->asOfDate . '.xlsx';

        return Excel::download(new ReportTableExport($rows, $totalsRow, $columns, $meta), $filename);
    }

    public function render()
    {
        $data = $this->getAgingData();

        return view('livewire.report.finance.customer-aging', array_merge([
            'company'    => authUserCompany(),
            'currency'   => $this->baseCurrency(),
            'customers'  => $this->customers,
            'bucketDefs' => $this->agingBucketDefs(),
        ], $data));
    }
}

<?php

namespace App\Livewire\Report\Operation;

use App\Exports\ReportTableExport;
use App\Models\Customer\Customer;
use App\Models\Finance\CustomerInvoice\CustomerInvoice;
use App\Models\Finance\SupplierInvoice\SupplierInvoice;
use App\Models\Job\Job;
use App\Enums\CustomerInvoiceEnum;
use App\Enums\JobEnum;
use App\Enums\SupplierInvoiceEnum;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

class CustomerActivityReport extends Component
{
    public $startDate;
    public $endDate;
    public $customerId = '';
    public $customers = [];

    public function mount()
    {
        $this->startDate = now()->startOfMonth()->format('Y-m-d');
        $this->endDate   = now()->endOfMonth()->format('Y-m-d');
        $this->loadCustomers();
    }

    public function loadCustomers()
    {
        $this->customers = Customer::where('company_id', auth()->user()->company_id ?? 1)
            ->orderBy('name_en')
            ->select('id', 'row_no', 'name_en')
            ->get()
            ->toArray();
    }

    public function applyFilter()
    {
        // Triggers re-render
    }

    /** The shared customer dropdown posts hashed ids; keep the property as the plain id. */
    public function updatedCustomerId($value)
    {
        $this->customerId = $value ? (string) decodeId($value) : '';
    }

    public function resetFilter()
    {
        $this->startDate  = now()->startOfMonth()->format('Y-m-d');
        $this->endDate    = now()->endOfMonth()->format('Y-m-d');
        $this->customerId = '';
        $this->dispatch('car-filter-reset');
    }

    protected function getReportData()
    {
        $companyId = auth()->user()->company_id ?? 1;

        $customers = Customer::where('company_id', $companyId);

        if (!empty($this->customerId)) {
            $customers->where('id', $this->customerId);
        }

        $customers = $customers->orderBy('name_en')->get();

        $rows   = [];
        $totals = [
            'total_customers' => 0,
            'total_jobs'      => 0,
            'total_revenue'   => 0,
            'total_cost'      => 0,
            'total_profit'    => 0,
        ];

        foreach ($customers as $customer) {
            // jobs.job_date is a stale legacy column only populated on a
            // handful of old records — real jobs use posted_at (same fix
            // already applied to the Job Report / Provisional Report).
            $jobs = Job::where('company_id', $companyId)
                ->where('customer_id', $customer->id)
                ->whereBetween(DB::raw('DATE(posted_at)'), [$this->startDate, $this->endDate])
                ->whereNull('deleted_at')
                ->where('status', '!=', JobEnum::TRASHED->value)
                ->get();

            if ($jobs->isEmpty()) {
                continue;
            }

            $jobIds    = $jobs->pluck('id');
            $jobCount  = $jobs->count();
            // jobs.status holds JobEnum's numbers (1 pending = still running, 2 completed, 3 cancelled); never the words
            $active    = $jobs->where('status', JobEnum::PENDING->value)->count();
            $completed = $jobs->where('status', JobEnum::COMPLETED->value)->count();
            $cancelled = $jobs->where('status', JobEnum::CANCELLED->value)->count();

            $revenue = (float) CustomerInvoice::whereIn('job_id', $jobIds)
                ->where('company_id', $companyId)
                ->where('status', CustomerInvoiceEnum::APPROVED->value)
                ->sum('grand_total');

            $cost = (float) SupplierInvoice::whereIn('job_id', $jobIds)
                ->where('company_id', $companyId)
                ->where('status', SupplierInvoiceEnum::APPROVED->value)
                ->sum('grand_total');

            $profit = $revenue - $cost;
            $margin = $revenue > 0 ? ($profit / $revenue) * 100 : 0;

            $rows[] = [
                'customer'    => $customer,
                'job_count'   => $jobCount,
                'active'      => $active,
                'completed'   => $completed,
                'cancelled'   => $cancelled,
                'revenue'     => $revenue,
                'cost'        => $cost,
                'profit'      => $profit,
                'margin'      => $margin,
            ];

            $totals['total_customers']++;
            $totals['total_jobs']    += $jobCount;
            $totals['total_revenue'] += $revenue;
            $totals['total_cost']    += $cost;
            $totals['total_profit']  += $profit;
        }

        return [$rows, $totals];
    }

    public function exportExcel()
    {
        [$rows, $totals] = $this->getReportData();

        $columns = ['Customer', 'Code', 'Jobs', 'Active', 'Completed', 'Cancelled', 'Revenue', 'Cost', 'Profit', 'Margin %'];

        $exportRows = [];
        foreach ($rows as $row) {
            $exportRows[] = [
                $row['customer']->name_en, $row['customer']->row_no,
                $row['job_count'], $row['active'], $row['completed'], $row['cancelled'],
                (float) $row['revenue'], (float) $row['cost'], (float) $row['profit'], round($row['margin'], 1),
            ];
        }

        $totalsRow = [
            '', 'TOTAL', $totals['total_jobs'], '', '', '',
            (float) $totals['total_revenue'], (float) $totals['total_cost'], (float) $totals['total_profit'],
            $totals['total_revenue'] > 0 ? round(($totals['total_profit'] / $totals['total_revenue']) * 100, 1) : 0,
        ];

        $meta = [
            'title' => 'CUSTOMER ACTIVITY REPORT',
            'lines' => [
                'Period: ' . \Carbon\Carbon::parse($this->startDate)->format('d M Y') . ' — ' . \Carbon\Carbon::parse($this->endDate)->format('d M Y'),
                'Total Customers: ' . $totals['total_customers'],
                'Generated on: ' . now()->format('d-m-Y H:i'),
            ],
            'numeric_from' => 7,
        ];

        $filename = 'CustomerActivityReport-' . $this->startDate . '-' . $this->endDate . '.xlsx';

        return Excel::download(new ReportTableExport($exportRows, $totalsRow, $columns, $meta), $filename);
    }

    public function render()
    {
        [$rows, $totals] = $this->getReportData();

        return view('livewire.report.operation.customer-activity-report', [
            'rows'   => $rows,
            'totals' => $totals,
        ]);
    }
}

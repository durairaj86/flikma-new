<?php

namespace App\Livewire\Report\Finance;

use App\Exports\ReportTableExport;
use App\Models\Supplier\Supplier;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

class SupplierStatement extends Component
{
    use \App\Livewire\Concerns\SendsStatementMail;

    public $startDate;
    public $endDate;
    public $search = '';
    public $supplierId;
    /** On-screen ledger filter: all | invoice | debit_note | payment | other (print, PDF, Excel and email keep the full statement) */
    public string $type = 'all';
    public $suppliers = [];

    // AP account ID in chart of accounts
    const AP_ACCOUNT_ID = 18;

    public function mount()
    {
        $this->startDate = now()->subMonth(3)->startOfMonth()->format('Y-m-d');
        $this->endDate   = now()->format('Y-m-d');

        $this->loadSuppliers();

        // Deep link (?supplier=ID), like the customer statement: preselect that supplier.
        $requested = request()->query('supplier');
        if ($requested && collect($this->suppliers)->contains('id', (int) $requested)) {
            $this->supplierId = (string) $requested;
        }
        // no supplier is preselected: the page asks the user to choose one (a deep link from a supplier still opens that one)
    }

    public function loadSuppliers()
    {
        $companyId = auth()->user()->company_id ?? 1;

        $this->suppliers = Supplier::where('company_id', $companyId)
            ->when(!empty($this->search), function ($q) {
                $q->where(function ($inner) {
                    $inner->where('name_en', 'like', '%' . $this->search . '%')
                          ->orWhere('name_ar', 'like', '%' . $this->search . '%');
                });
            })
            ->select('id', 'row_no', 'name_en', 'company_id', 'email', 'phone', 'currency')
            ->get()
            ->toArray();
    }

    public function updatedSearch()
    {
        $this->loadSuppliers();
    }

    /** The shared supplier dropdown posts hashed ids; keep the property as the plain id. */
    public function updatedSupplierId($value)
    {
        $this->supplierId = $value ? (string) decodeId((string) $value) : '';
    }

    public function updatedType($value)
    {
        if (!in_array($value, ['all', 'invoice', 'debit_note', 'payment', 'other'], true)) {
            $this->type = 'all';
        }
    }

    public function applyFilter()
    {
        // date fields are wire:model.live — triggers re-render automatically
    }

    public function resetFilter()
    {
        $this->startDate  = now()->subMonth(3)->startOfMonth()->format('Y-m-d');
        $this->endDate    = now()->format('Y-m-d');
        $this->search     = '';
        $this->supplierId = '';
        $this->type = 'all';
        $this->loadSuppliers();

        $this->dispatch('statement-dates-reset', startDate: $this->startDate, endDate: $this->endDate,
            supplier: $this->supplierId ? encodeId((int) $this->supplierId) : '');
    }

    public function exportExcel()
    {
        if (!$excel = $this->statementExcel()) {
            return;
        }

        return Excel::download(...$excel);
    }

    protected function statementParty(): ?array
    {
        $supplier = $this->getStatementData()['supplier'];

        return $supplier ? ['name' => $supplier->name_en, 'type' => 'supplier_statement'] : null;
    }

    protected function statementExcel(): ?array
    {
        $data = $this->getStatementData();

        if (!$data['supplier']) {
            return null;
        }

        $baseCurrency = optional(authUserCompany())->base_currency ?: 'SAR';
        $columns = ['Date', 'Voucher No', 'Type', 'Description', 'FCY Amount', 'Credit (owed)', 'Debit (paid / adjusted)', 'Balance'];

        $rows = [[
            '', 'Balance Brought Forward', '', '', '', '', '', (float)$data['openingBalance'],
        ]];

        foreach ($data['transactions'] as $txn) {
            $fcy = $txn->fcy_amount !== null
                ? $txn->currency . ' ' . number_format($txn->fcy_amount, 2, '.', '') . ' (' . $baseCurrency . ' ' . number_format($txn->exchange_rate, 4, '.', '') . ')'
                : '';
            $rows[] = [
                Carbon::parse($txn->reference_date)->format('d M Y'),
                $txn->voucher_no,
                $this->voucherTypeLabel($txn->voucher_type),
                $txn->description,
                $fcy,
                (float)$txn->base_credit > 0 ? (float)$txn->base_credit : '',
                (float)$txn->base_debit > 0 ? (float)$txn->base_debit : '',
                (float)$txn->balance,
            ];
        }

        $totalsRow = [
            '', '', '', 'CLOSING TOTALS', '',
            (float)$data['invoicedAmount'],
            (float)$data['paidAmount'],
            (float)$data['closingBalance'],
        ];

        $meta = [
            'title' => __('SUPPLIER STATEMENT'),
            'lines' => [
                'Supplier: ' . $data['supplier']->name_en . ' (' . $data['supplier']->row_no . ')',
                'Statement Period: ' . Carbon::parse($this->startDate)->format('d M Y')
                    . ' to ' . Carbon::parse($this->endDate)->format('d M Y'),
                'Generated on: ' . now()->format('d-m-Y H:i'),
            ],
            'numeric_from' => 6,
        ];

        $filename = 'SupplierStatement-' . $data['supplier']->row_no
            . '-' . $this->startDate . '_' . $this->endDate . '.xlsx';

        return [new ReportTableExport($rows, $totalsRow, $columns, $meta), $filename];
    }

    public function voucherTypeLabel(?string $type): string
    {
        return match ($type) {
            'SI' => 'Supplier Invoice',
            'PV' => 'Payment Voucher',
            'DN' => 'Debit Note',
            'OB' => 'Opening Balance',
            'JV' => 'Journal Voucher',
            'EV' => 'Expense',
            default => (string)$type,
        };
    }

    /**
     * Facts shown above the ledger: what is open and how old it is (company currency, by the bill's due date), the advance
     * paid to the supplier, and the last payment. Same "unpaid" test as the supplier list.
     */
    private function insight(int $supplierId): array
    {
        $companyId = companyId();
        $today = now()->startOfDay();
        $open = DB::table('supplier_invoices')->where('company_id', $companyId)->where('supplier_id', $supplierId)
            ->where('status', \App\Enums\SupplierInvoiceEnum::APPROVED->value)->whereNull('deleted_at')
            ->whereColumn('paid_amount', '<', 'grand_total')
            ->get(['due_at', 'grand_total', 'paid_amount', 'base_grand_total']);

        $buckets = ['current' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'over90' => 0.0];
        $overdue = 0.0;
        foreach ($open as $i) {
            $gt = (float) $i->grand_total;
            $amount = $gt > 0 ? ($gt - (float) $i->paid_amount) * (float) $i->base_grand_total / $gt : 0.0;
            $days = $i->due_at ? (int) Carbon::parse($i->due_at)->startOfDay()->diffInDays($today, false) : 0;
            $key = $days <= 0 ? 'current' : ($days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : ($days <= 90 ? 'd90' : 'over90')));
            $buckets[$key] += $amount;
            if ($days > 0) {
                $overdue += $amount;
            }
        }

        $payments = DB::table('payments')->where('company_id', $companyId)->where('supplier_id', $supplierId)->whereNull('deleted_at')
            ->where('status', \App\Enums\PaymentEnum::APPROVED->value);
        $last = (clone $payments)->orderByDesc('payment_date')->orderByDesc('id')->first(['row_no', 'payment_date', 'currency', 'grand_total']);
        $advance = (float) (clone $payments)->selectRaw('COALESCE(SUM(advance_amount - advance_used), 0) n')->value('n');

        return [
            'open_count' => $open->count(),
            'overdue'    => round($overdue, 2),
            'buckets'    => array_map(fn ($v) => round($v, 2), $buckets),
            'advance'    => max(round($advance, 2), 0),
            'last_payment' => $last ? [
                'no' => $last->row_no, 'currency' => $last->currency, 'amount' => round((float) $last->grand_total, 2),
                'date' => $last->payment_date ? Carbon::parse($last->payment_date)->format('d-m-Y') : null,
            ] : null,
        ];
    }

    /** The ledger filter group of a voucher type. */
    private function typeGroup(?string $voucherType): string
    {
        return match ($voucherType) {
            'SI' => 'invoice',
            'DN' => 'debit_note',
            'PV' => 'payment',
            default => 'other',
        };
    }

    /* ─────────────────────────────── data ─────────────────────────────── */

    private function getStatementData(): array
    {
        $empty = [
            'supplier'       => null,
            'openingBalance' => 0,
            'invoicedAmount' => 0,
            'paidAmount'     => 0,
            'closingBalance' => 0,
            'transactions'   => collect(),
        ];

        if (empty($this->supplierId)) {
            return $empty;
        }

        $companyId = auth()->user()->company_id ?? 1;

        $supplier = Supplier::where('id', $this->supplierId)
            ->select('id', 'row_no', 'name_en', 'company_id', 'email', 'phone', 'currency', 'contact_person', 'vat_number', 'credit_limit', 'credit_days', 'address1_en', 'city_en')
            ->first();

        if (!$supplier) {
            return $empty;
        }

        // ── Opening balance: AP entries before the start date ──
        $openingQuery = DB::table('finance_subs as fs')
            ->join('finance as f', 'fs.finance_id', '=', 'f.id')
            ->where('fs.supplier_id', $this->supplierId)
            ->where('fs.company_id', $companyId)
            ->where('fs.account_id', self::AP_ACCOUNT_ID)
            ->where('fs.reference_date', '<', $this->startDate)
            ->where('f.is_approved', 1);

        $openingDebit  = (clone $openingQuery)->sum('fs.base_debit');
        $openingCredit = (clone $openingQuery)->sum('fs.base_credit');
        // AP is a liability → CR = invoice posted, DR = payment made
        $openingBalance = (float) $openingCredit - (float) $openingDebit;

        // ── Period transactions: the payable (2110) lines, so every movement counts — invoices, payments, debit notes,
        //    opening balances, exchange differences — and the running balance is what is owed (the voucher headers used
        //    before have debit = credit, which made a debit note move nothing) ──
        $transactions = DB::table('finance_subs as fs')
            ->join('finance as f', 'fs.finance_id', '=', 'f.id')
            ->leftJoin('jobs as j', 'fs.job_id', '=', 'j.id')
            ->where('fs.company_id', $companyId)
            ->where('fs.supplier_id', $this->supplierId)
            ->where('fs.account_id', self::AP_ACCOUNT_ID)
            ->where('f.is_approved', 1)
            ->whereBetween('fs.reference_date', [$this->startDate, $this->endDate])
            ->select('fs.id', 'fs.reference_date', 'fs.voucher_no', 'fs.voucher_type', 'fs.reference_no', 'j.row_no as job_number',
                DB::raw('COALESCE(fs.description, f.narration) as description'), 'fs.currency', 'fs.exchange_rate',
                'fs.debit', 'fs.credit', 'fs.base_debit', 'fs.base_credit')
            ->orderBy('fs.reference_date')
            ->orderBy('fs.id')
            ->get();

        $baseCurrency = optional(authUserCompany())->base_currency ?: 'SAR';

        // Running balance (what is owed: a credit raises it, a debit lowers it)
        $runningBalance = $openingBalance;
        $transactions = $transactions->map(function ($txn) use (&$runningBalance, $baseCurrency) {
            $runningBalance += (float) $txn->base_credit - (float) $txn->base_debit;
            $txn->balance = $runningBalance;
            // FCY column only when the line's own currency differs from the company's
            $isForeign = $txn->currency && $txn->currency !== $baseCurrency && ((float) $txn->credit + (float) $txn->debit) > 0;
            $txn->fcy_amount = $isForeign ? abs((float) $txn->credit - (float) $txn->debit) : null;

            return $txn;
        });

        $invoicedAmount = $transactions->sum('base_credit');
        $paidAmount     = $transactions->sum('base_debit');
        $closingBalance = $openingBalance + $invoicedAmount - $paidAmount;

        $supplier->insight = $this->insight((int) $supplier->id);

        return [
            'supplier'       => $supplier,
            'openingBalance' => $openingBalance,
            'invoicedAmount' => $invoicedAmount,
            'paidAmount'     => $paidAmount,
            'closingBalance' => $closingBalance,
            'transactions'   => $transactions,
        ];
    }

    public function render()
    {
        $data = $this->getStatementData();
        $ledger = $this->type === 'all' ? $data['transactions']->values()
            : $data['transactions']->filter(fn ($t) => $this->typeGroup($t->voucher_type) === $this->type)->values();

        return view('livewire.report.finance.supplier-statement', array_merge([
            'company' => authUserCompany(),
            'ledger'       => $ledger,
            'ledgerCredit' => (float) $ledger->sum('base_credit'),
            'ledgerDebit'  => (float) $ledger->sum('base_debit'),
            'typeFilter'   => $this->type,
        ], $data));
    }
}

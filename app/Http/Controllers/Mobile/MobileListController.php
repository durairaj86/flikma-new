<?php

namespace App\Http\Controllers\Mobile;

use App\Enums\CollectionEnum;
use App\Enums\CustomerInvoiceEnum;
use App\Enums\CustomerStatusEnum;
use App\Enums\EnquiryEnum;
use App\Enums\ExpenseEnum;
use App\Enums\JobEnum;
use App\Enums\PaymentEnum;
use App\Enums\QuotationEnum;
use App\Enums\SupplierInvoiceEnum;
use App\Enums\SupplierStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Enquiry\Enquiry;
use App\Models\Finance\Collection\Collection;
use App\Models\Finance\CustomerInvoice\CustomerInvoice;
use App\Models\Finance\Expense\Expense;
use App\Models\Finance\Payment\Payment;
use App\Models\Finance\SupplierInvoice\SupplierInvoice;
use App\Models\Job\Job;
use App\Models\Quotation\Quotation;
use App\Models\Supplier\Supplier;
use App\Services\Finance\OpeningSettlement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Card lists of the app-style mobile site (the *.mobile.blade.php list pages, public/js/app-mobile.js).
 *
 * Each route sits under its module's own path ("customer/data/mobile", "sales/quotation/data/mobile" ...), so
 * CheckModulePermission gives it exactly the view right of the desktop list. Every query goes through the module's
 * company-scoped model. A row is { id, no, title, sub, amount, amount_class, status, status_class, date, meta },
 * 25 to a page; ?q= searches, ?status= filters by the status key of the chips; counts feed the chips.
 */
class MobileListController extends Controller
{
    private const PER_PAGE = 25;

    public function customers(Request $request): JsonResponse
    {
        return $this->parties($request, Customer::query(), 'customer');
    }

    public function suppliers(Request $request): JsonResponse
    {
        return $this->parties($request, Supplier::query(), 'supplier');
    }

    public function enquiries(Request $request): JsonResponse
    {
        $query = Enquiry::query()->with(['customer:id,name_en', 'prospect:id,name'])
            ->select('id', 'row_no', 'customer_id', 'prospect_id', 'shipment_mode', 'pol', 'pod', 'origin_city', 'destination_city', 'commodity', 'status', 'created_at', 'company_id');

        $this->search($query, $request, ['row_no', 'reference_no', 'commodity', 'pol', 'pod'], ['customer' => 'name_en', 'prospect' => 'name']);

        return $this->respond($request, $query, EnquiryEnum::class, 'created_at', function (Enquiry $m) {
            $status = EnquiryEnum::tryFrom((int) $m->status);
            return [
                'id' => $m->id,
                'no' => $m->row_no ?: '#' . $m->id,
                'title' => $m->customer?->name_en ?: $m->prospect?->name ?: '—',
                'sub' => $this->route($m->pol ?: $m->origin_city, $m->pod ?: $m->destination_city, $m->shipment_mode),
                'meta' => $m->commodity,
                'status' => $status?->label(),
                'status_class' => $this->tone($status?->name),
                'date' => $this->date($m->created_at),
            ];
        });
    }

    public function quotations(Request $request): JsonResponse
    {
        $query = Quotation::query()->with('customer:id,name_en', 'prospect:id,name')
            ->select('id', 'row_no', 'customer_id', 'prospect_id', 'quotation_date', 'valid_until', 'created_at', 'currency', 'grand_total', 'pol', 'pod', 'shipment_mode', 'status', 'company_id')
            ->whereNull('parent_quotation_id');

        $this->search($query, $request, ['row_no', 'subject', 'customer_ref', 'pol', 'pod'], ['customer' => 'name_en', 'prospect' => 'name']);

        return $this->respond($request, $query, QuotationEnum::class, 'quotation_date', function (Quotation $m) {
            $status = QuotationEnum::tryFrom((int) $m->status);
            return [
                'id' => $m->id,
                'no' => $m->row_no ?: '#' . $m->id,
                'title' => $m->customer?->name_en ?: $m->prospect?->name ?: '—',
                'sub' => $this->route($m->pol, $m->pod, $m->shipment_mode),
                // freight quotations often price in their carrier option lines only: no amount then, rather than 0.00
                'amount' => (float) $m->grand_total > 0 ? $this->money($m->grand_total, $m->currency) : null,
                'status' => $status?->label(),
                'status_class' => $this->tone($status?->name),
                'date' => $this->date($m->quotation_date ?: $m->created_at),
            ];
        });
    }

    public function jobs(Request $request): JsonResponse
    {
        $query = Job::query()->with('customer:id,name_en')
            ->select('id', 'row_no', 'customer_id', 'job_date', 'pol', 'pod', 'origin', 'destination', 'shipment_mode', 'eta', 'status', 'company_id');

        $this->search($query, $request, ['row_no', 'client_ref', 'hbl_number', 'awb_number', 'container_no', 'pol', 'pod'], ['customer' => 'name_en']);

        return $this->respond($request, $query, JobEnum::class, 'job_date', function (Job $m) {
            $status = JobEnum::tryFrom((int) $m->status);
            return [
                'id' => $m->id,
                'no' => $m->row_no ?: '#' . $m->id,
                'title' => $m->customer?->name_en ?: '—',
                'sub' => $this->route($m->pol ?: $m->origin, $m->pod ?: $m->destination, $m->shipment_mode),
                'meta' => $m->eta ? __('ETA') . ' ' . $this->date($m->eta) : null,
                'status' => $status?->label(),
                'status_class' => $this->tone($status?->name),
                'date' => $this->date($m->job_date),
            ];
        }, [JobEnum::TRASHED->value]);
    }

    public function customerInvoices(Request $request): JsonResponse
    {
        $query = CustomerInvoice::query()->with('customer:id,name_en')
            ->select('id', 'row_no', 'customer_id', 'job_no', 'invoice_date', 'due_at', 'currency', 'grand_total', 'paid_amount', 'status', 'company_id');

        $this->search($query, $request, ['row_no', 'job_no', 'invoice_number'], ['customer' => 'name_en']);

        return $this->respond($request, $query, CustomerInvoiceEnum::class, 'invoice_date', fn (CustomerInvoice $m) => $this->invoiceRow($m, CustomerInvoiceEnum::tryFrom((int) $m->status), $m->customer?->name_en));
    }

    public function supplierInvoices(Request $request): JsonResponse
    {
        $query = SupplierInvoice::query()->with('supplier:id,name_en')
            ->select('id', 'row_no', 'supplier_id', 'job_no', 'invoice_number', 'invoice_date', 'due_at', 'currency', 'grand_total', 'paid_amount', 'status', 'company_id');

        $this->search($query, $request, ['row_no', 'job_no', 'invoice_number'], ['supplier' => 'name_en']);

        return $this->respond($request, $query, SupplierInvoiceEnum::class, 'invoice_date', function (SupplierInvoice $m) {
            $row = $this->invoiceRow($m, SupplierInvoiceEnum::tryFrom((int) $m->status), $m->supplier?->name_en);
            $row['meta'] = trim(($m->invoice_number ? __('Bill') . ' ' . $m->invoice_number : '') . ($row['meta'] ? ' · ' . $row['meta'] : ''), ' ·') ?: null;
            return $row;
        });
    }

    public function collections(Request $request): JsonResponse
    {
        $query = Collection::query()->with('customer:id,name_en')
            ->select('id', 'row_no', 'customer_id', 'job_no', 'collection_date', 'reference_no', 'currency', 'grand_total', 'total_amount', 'status', 'company_id');

        $this->search($query, $request, ['row_no', 'reference_no', 'job_no'], ['customer' => 'name_en']);

        return $this->respond($request, $query, CollectionEnum::class, 'collection_date', function (Collection $m) {
            $status = CollectionEnum::tryFrom((int) $m->status);
            return [
                'id' => $m->id,
                'no' => $m->row_no ?: '#' . $m->id,
                'title' => $m->customer?->name_en ?: '—',
                'sub' => $m->reference_no ? __('Ref') . ' ' . $m->reference_no : ($m->job_no ?: null),
                'amount' => $this->money($m->total_amount ?: $m->grand_total, $m->currency),
                'amount_class' => 'green',
                'status' => $status?->label(),
                'status_class' => $this->tone($status?->name),
                'date' => $this->date($m->collection_date),
            ];
        });
    }

    public function payments(Request $request): JsonResponse
    {
        $query = Payment::query()->with('supplier:id,name_en')
            ->select('id', 'row_no', 'supplier_id', 'job_no', 'payment_date', 'reference_no', 'currency', 'grand_total', 'total_amount', 'status', 'company_id');

        $this->search($query, $request, ['row_no', 'reference_no', 'job_no'], ['supplier' => 'name_en']);

        return $this->respond($request, $query, PaymentEnum::class, 'payment_date', function (Payment $m) {
            $status = PaymentEnum::tryFrom((int) $m->status);
            return [
                'id' => $m->id,
                'no' => $m->row_no ?: '#' . $m->id,
                'title' => $m->supplier?->name_en ?: '—',
                'sub' => $m->reference_no ? __('Ref') . ' ' . $m->reference_no : ($m->job_no ?: null),
                'amount' => $this->money($m->total_amount ?: $m->grand_total, $m->currency),
                'amount_class' => 'red',
                'status' => $status?->label(),
                'status_class' => $this->tone($status?->name),
                'date' => $this->date($m->payment_date),
            ];
        });
    }

    public function expenses(Request $request): JsonResponse
    {
        $query = Expense::query()->with('vendor:id,name_en', 'job:id,row_no')
            ->select('id', 'row_no', 'vendor_id', 'job_id', 'posted_at', 'reference_number', 'currency', 'grand_total', 'payment_status', 'status', 'company_id');

        $this->search($query, $request, ['row_no', 'reference_number'], ['vendor' => 'name_en']);

        return $this->respond($request, $query, ExpenseEnum::class, 'posted_at', function (Expense $m) {
            $status = ExpenseEnum::tryFrom((int) $m->status);
            return [
                'id' => $m->id,
                'no' => $m->row_no ?: '#' . $m->id,
                'title' => $m->vendor?->name_en ?: __('Expense'),
                'sub' => $m->reference_number ? __('Ref') . ' ' . $m->reference_number : null,
                'meta' => $m->job?->row_no,
                'amount' => $this->money($m->grand_total, $m->currency),
                'amount_class' => 'red',
                'note' => $m->payment_status ? __(ucfirst($m->payment_status)) : null,
                'note_class' => $m->payment_status === 'paid' ? 'green' : 'amber',
                'status' => $status?->label(),
                'status_class' => $this->tone($status?->name),
                'date' => $this->date($m->posted_at),
            ];
        });
    }

    /**
     * Customers / suppliers with what they owe (customer) or what is owed to them (supplier): approved, unpaid bills plus the
     * open part of the opening balance, worked out the same way as the desktop lists' Due column.
     */
    private function parties(Request $request, Builder $query, string $kind): JsonResponse
    {
        $bills = $kind === 'customer' ? 'customer_invoices' : 'supplier_invoices';
        $table = $kind === 'customer' ? 'customers' : 'suppliers';
        $approved = $kind === 'customer' ? CustomerInvoiceEnum::APPROVED->value : SupplierInvoiceEnum::APPROVED->value;
        $enum = $kind === 'customer' ? CustomerStatusEnum::class : SupplierStatusEnum::class;

        $query->select('id', 'row_no', 'name_en', 'name_ar', 'phone', 'email', 'city_en', 'country', 'currency', 'status', 'company_id')
            ->selectSub(function ($sub) use ($bills, $table, $kind, $approved) {
                $sub->from($bills)
                    ->whereColumn("$bills.{$kind}_id", "$table.id")
                    ->where('status', $approved)
                    ->whereColumn('paid_amount', '<', 'grand_total')
                    ->whereNull('deleted_at')
                    ->where('company_id', companyId())
                    ->selectRaw('COALESCE(SUM(grand_total - paid_amount), 0) + ' . OpeningSettlement::outstandingSql($kind, $table));
            }, 'due_amount');

        $this->search($query, $request, ['name_en', 'name_ar', 'row_no', 'phone', 'email', 'vat_number', 'contact_person']);

        $currency = \DB::table('companies')->where('id', companyId())->value('base_currency') ?: 'SAR';
        // the card above the list: what every customer owes / what is owed to every supplier, before search and status
        $total = (float) \DB::query()->fromSub((clone $query)->toBase(), 't')->where('due_amount', '>', 0)->sum('due_amount');
        $summary = ['label' => $kind === 'customer' ? __('You will get') : __('You will give'), 'amount' => $this->money($total, $currency), 'class' => $kind === 'customer' ? 'red' : 'green'];

        return $this->respond($request, $query, $enum, 'name_en', function ($m) use ($kind, $currency) {
            $status = ($kind === 'customer' ? CustomerStatusEnum::tryFrom((int) $m->status) : SupplierStatusEnum::tryFrom((int) $m->status));
            $due = (float) $m->due_amount;
            return [
                'id' => $m->id,
                'no' => $m->row_no ?: '#' . $m->id,
                'title' => $m->name_en ?: $m->name_ar,
                'sub' => collect([$m->city_en, $m->country])->filter()->implode(', ') ?: ($m->phone ?: null),
                'initials' => $this->initials($m->name_en ?: $m->name_ar),
                'amount' => $this->money(abs($due), $currency),
                'amount_class' => $due > 0.004 ? ($kind === 'customer' ? 'red' : 'green') : 'muted',
                'amount_label' => $due > 0.004 ? ($kind === 'customer' ? __('You will get') : __('You will give')) : null,
                'status' => $status ? ucfirst($status->label()) : null,
                'status_class' => $this->tone($status?->name),
            ];
        }, [], 'asc', $summary);
    }

    /** Sales / purchase invoice card: amount with the unpaid part as the note under it. */
    private function invoiceRow($m, $status, ?string $party): array
    {
        $unpaid = max(0, (float) $m->grand_total - (float) $m->paid_amount);
        $overdue = $status?->name === 'APPROVED' && $unpaid > 0.004 && $m->due_at && Carbon::parse($m->due_at)->isPast();
        return [
            'id' => $m->id,
            'no' => $m->row_no ?: '#' . $m->id,
            'title' => $party ?: '—',
            'sub' => $m->job_no ?: null,
            'meta' => null,
            'amount' => $this->money($m->grand_total, $m->currency),
            'note' => $status?->name === 'APPROVED' ? ($unpaid > 0.004 ? __('Bal') . ' ' . $this->money($unpaid) : __('Paid')) : null,
            'note_class' => $overdue ? 'red' : ($unpaid > 0.004 ? 'amber' : 'green'),
            'status' => $overdue ? __('Overdue') : $status?->label(),
            'status_class' => $overdue ? 'danger' : $this->tone($status?->name),
            'date' => $this->date($m->invoice_date) . ($m->due_at ? ' · ' . __('Due') . ' ' . $this->date($m->due_at) : ''),
        ];
    }

    /**
     * Filter by ?status (an enum case name, lower case), page the rows, and return them with a count per status for the chips.
     * Statuses in $hidden (e.g. trashed jobs) are left out of "all" and of the chips.
     */
    private function respond(Request $request, Builder $query, string $enum, string $orderBy, callable $map, array $hidden = [], string $direction = 'desc', ?array $summary = null): JsonResponse
    {
        $counts = (clone $query)->toBase()->reorder()->select('status')->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $chips = [['key' => 'all', 'label' => __('All'), 'count' => (int) $counts->except($hidden)->sum()]];
        foreach ($enum::cases() as $case) {
            if (in_array($case->value, $hidden, true)) continue;
            $chips[] = ['key' => strtolower($case->name), 'label' => ucfirst($case->label()), 'count' => (int) ($counts[$case->value] ?? 0)];
        }

        $status = strtolower((string) $request->query('status', 'all'));
        $case = collect($enum::cases())->first(fn ($c) => strtolower($c->name) === $status);
        if ($case) {
            $query->where('status', $case->value);
        } elseif ($hidden) {
            $query->whereNotIn('status', $hidden);
        }

        $page = max(1, (int) $request->query('page', 1));
        $items = $query->orderBy($orderBy, $direction)->orderBy('id', $direction)
            ->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE + 1)->get();

        return response()->json([
            'rows' => $items->take(self::PER_PAGE)->map($map)->values(),
            'next' => $items->count() > self::PER_PAGE ? $page + 1 : null,
            'chips' => $chips,
            'summary' => $summary,
        ]);
    }

    /** ?q= over the given columns, and over a column of the given relations ("customer" => "name_en"). */
    private function search(Builder $query, Request $request, array $columns, array $relations = []): void
    {
        $term = trim((string) $request->query('q', ''));
        if ($term === '') return;
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';
        $query->where(function ($w) use ($columns, $relations, $like) {
            foreach ($columns as $column) {
                $w->orWhere($column, 'like', $like);
            }
            foreach ($relations as $relation => $column) {
                $w->orWhereHas($relation, fn ($r) => $r->where($column, 'like', $like));
            }
        });
    }

    private function route(?string $from, ?string $to, ?string $mode): ?string
    {
        $line = trim(($from ?: '') . ($from || $to ? ' → ' : '') . ($to ?: ''), ' →');
        return trim(($mode ? strtoupper($mode) . ($line ? ' · ' : '') : '') . $line) ?: null;
    }

    private function money($amount, ?string $currency = null): string
    {
        return number_format((float) $amount, 2) . ($currency ? ' ' . $currency : '');
    }

    private function date($value): ?string
    {
        return $value ? Carbon::parse($value)->translatedFormat('d M Y') : null;
    }

    private function initials(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string) $name)) ?: [];
        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1) . mb_substr($parts[1] ?? '', 0, 1)) ?: '?';
    }

    /** Status name → the colour class of the status pill. */
    private function tone(?string $name): string
    {
        return match ($name) {
            'APPROVED', 'CONFIRMED', 'ACCEPTED', 'COMPLETED', 'CONVERTED', 'VERIFIED', 'QUOTATION' => 'success',
            'PENDING', 'DRAFT', 'SENT', 'REVISED' => 'warning',
            'CANCELLED', 'REJECTED', 'BLOCKED', 'EXPIRED', 'TRASHED' => 'danger',
            default => 'muted',
        };
    }
}

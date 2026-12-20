<?php

namespace App\Http\Controllers\Common;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ctrl K › records: finds customers, suppliers, enquiries, quotations, jobs and the finance documents by number, reference or
 * party name. Live queries on the real tables (nothing to keep in sync), always on the user's company, never soft-deleted rows,
 * and only the record types the user may view.
 */
class GlobalSearchController extends Controller
{
    private const PER_TYPE = 5;
    private const MAX_TOTAL = 30;

    /**
     * label / icon, list page (the right needed is the one of that page), columns searched, party table the documents belong to,
     * and the link: {id} is the row id.
     */
    private function types(): array
    {
        return [
            'customers' => ['Customer', 'bi-person', '/customers', ['name_en', 'name_ar', 'row_no', 'vat_number', 'email', 'phone'], null, '/customers/{id}'],
            'suppliers' => ['Supplier / Agent', 'bi-building', '/suppliers', ['name_en', 'name_ar', 'row_no', 'vat_number', 'email', 'phone'], null, '/suppliers/{id}'],
            'enquiries' => ['Enquiry', 'bi-question-circle', '/sales/enquiries', ['row_no', 'reference_no', 'module_link_no'], 'customer', '/sales/enquiries?open={id}'],
            'quotations' => ['Quotation', 'bi-file-earmark-text', '/sales/quotations', ['row_no', 'quotation_no'], 'customer', '/sales/quotations?open={id}'],
            'jobs' => ['Job', 'bi-truck', '/operation/jobs', ['row_no', 'job_no', 'awb_number', 'hbl_number', 'container_no', 'shipping_ref', 'client_ref', 'bayan_no', 'tracking_number'], 'customer', '/operation/jobs?open={id}'],
            'customer_invoices' => ['Customer invoice', 'bi-receipt', '/invoice/customer', ['row_no', 'invoice_number', 'invoice_no', 'other_invoice_no', 'job_no'], 'customer', '/invoice/customer?open={id}'],
            'supplier_invoices' => ['Supplier invoice', 'bi-receipt-cutoff', '/invoice/supplier', ['row_no', 'invoice_number', 'invoice_no', 'job_no'], 'supplier', '/invoice/supplier?open={id}'],
            'proforma_invoices' => ['Proforma invoice', 'bi-file-earmark-ruled', '/invoice/proforma', ['row_no', 'reference_no', 'job_no'], 'customer', '/invoice/proforma?open={id}'],
            'collections' => ['Collection', 'bi-cash-coin', '/transaction/collections', ['row_no', 'collection_no', 'reference_no', 'job_no'], 'customer', '/transaction/collections?open={id}'],
            'payments' => ['Payment', 'bi-wallet2', '/transaction/payments', ['row_no', 'reference_no', 'job_no'], 'supplier', '/transaction/payments?open={id}'],
            'expenses' => ['Expense', 'bi-bag', '/finance/expense', ['row_no', 'reference_number', 'unique_number'], null, '/finance/expense?open={id}'],
        ];
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2 || mb_strlen($q) > 60) {
            return response()->json([]);
        }
        $like = '%' . addcslashes($q, '\\%_') . '%';
        $companyId = (int) companyId();
        $user = $request->user();
        $out = [];

        foreach ($this->types() as $table => [$label, $icon, $listUrl, $cols, $party, $link]) {
            if (!isSuperUser($user)) {
                $module = resolveModuleFromPath(ltrim($listUrl, '/'));
                if ($module && !userCan($module, 'view', $user)) {
                    continue;
                }
            }

            $query = DB::table("{$table} as t")->where('t.company_id', $companyId)->whereNull('t.deleted_at');
            $partyName = $party === 'customer' ? 'c' : ($party === 'supplier' ? 's' : null);
            if ($party === 'customer') {
                $query->leftJoin('customers as c', 'c.id', '=', 't.customer_id');
            } elseif ($party === 'supplier') {
                $query->leftJoin('suppliers as s', 's.id', '=', 't.supplier_id');
            }
            $query->where(function ($w) use ($cols, $like, $partyName) {
                foreach ($cols as $col) {
                    $w->orWhere("t.{$col}", 'like', $like);
                }
                if ($partyName) {   // "acme" finds Acme's documents too
                    $w->orWhere("{$partyName}.name_en", 'like', $like)->orWhere("{$partyName}.name_ar", 'like', $like);
                }
            });

            $select = ['t.id', 't.row_no'];
            if (in_array($table, ['customers', 'suppliers'], true)) {
                array_push($select, 't.name_en', 't.name_ar');
            } elseif ($partyName) {
                array_push($select, "{$partyName}.name_en as party_en", "{$partyName}.name_ar as party_ar");
            }

            foreach ($query->orderByDesc('t.id')->limit(self::PER_TYPE)->get($select) as $r) {
                $out[] = [
                    'type' => __($label),
                    'icon' => $icon,
                    'title' => in_array($table, ['customers', 'suppliers'], true) ? ($r->name_en ?: $r->name_ar) : $r->row_no,
                    'subtitle' => in_array($table, ['customers', 'suppliers'], true) ? $r->row_no : ($r->party_en ?: ($r->party_ar ?? '')),
                    'url' => url(str_replace('{id}', (string) $r->id, $link)),
                ];
            }
            if (count($out) >= self::MAX_TOTAL) {
                break;
            }
        }

        return response()->json(array_slice($out, 0, self::MAX_TOTAL));
    }
}

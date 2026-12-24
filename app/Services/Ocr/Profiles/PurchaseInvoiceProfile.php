<?php

namespace App\Services\Ocr\Profiles;

use App\Services\Ocr\Contracts\DocumentProfile;
use App\Services\Ocr\Support\Normalizer;

/**
 * A supplier's bill: issuer, numbers and references, dates, totals and line items.
 * Used by Supplier Invoice; pass other expected types for supplier debit notes,
 * provisional invoices etc.
 */
class PurchaseInvoiceProfile implements DocumentProfile
{
    public function __construct(
        private string $feature = 'Scan Supplier Bill',
        private array $expectedTypes = ['tax_invoice', 'simplified_tax_invoice', 'commercial_invoice', 'receipt'],
    ) {
    }

    public function feature(): string
    {
        return $this->feature;
    }

    public function expectedTypes(): array
    {
        return $this->expectedTypes;
    }

    public function instructions(): string
    {
        return <<<'TXT'
The issuer is the supplier.
- "supplier_name", "supplier_email", "supplier_phone", "supplier_address", "supplier_city": the issuer's details as printed (English if both languages are shown).
- "supplier_tax_number": the ISSUER's VAT / tax registration number - the one in the header next to the issuer, NOT the buyer's VAT number.
- "invoice_number": the document's own number ("Invoice No.", "Bill No.", "Tax Invoice No."). Not the e-invoice number, not a reference.
- "e_invoice_number": e-invoice / ZATCA / IRN number if printed separately, else empty.
- "supplier_reference": "Supplier's Ref." / "Our Ref." / job or file number of the supplier, else empty.
- "buyer_reference": the buyer's order / PO number, B/L, container or job reference printed on the document, else empty.
- "invoice_date": the document date. "due_date": the payment due date, empty if not printed.
- "payment_terms": e.g. "CASH", "30 days", empty if not printed.
- "currency": the document currency.
- "subtotal": total BEFORE VAT. "tax_total": total VAT (0 if none). "grand_total": total payable including VAT.
- "line_items": one object per charged line:
    - "description": item / service name (English if both languages are shown)
    - "quantity": number (1 if not printed)
    - "unit": unit of measure as printed (pcs, NOS, kg, box ...). Empty if not printed - do NOT guess.
    - "unit_price": price per unit AFTER any line discount and BEFORE VAT
    - "tax_rate": the line's VAT % (15 for 15%). If the line shows none but the document has one VAT rate for everything, use that rate; 0 if no VAT is charged. Never guess a rate that is not printed.
    - "amount": the line total BEFORE VAT as printed
TXT;
    }

    public function properties(): array
    {
        $string = ['type' => 'STRING'];
        $number = ['type' => 'NUMBER'];

        return [
            'supplier_name' => $string, 'supplier_email' => $string, 'supplier_phone' => $string,
            'supplier_address' => $string, 'supplier_city' => $string, 'supplier_tax_number' => $string,
            'invoice_number' => $string, 'e_invoice_number' => $string, 'supplier_reference' => $string, 'buyer_reference' => $string,
            'invoice_date' => $string, 'due_date' => $string, 'payment_terms' => $string, 'currency' => $string,
            'subtotal' => $number, 'tax_total' => $number, 'grand_total' => $number,
            'line_items' => [
                'type' => 'ARRAY',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'description' => $string, 'quantity' => $number, 'unit' => $string,
                        'unit_price' => $number, 'tax_rate' => $number, 'amount' => $number,
                    ],
                    'required' => ['description', 'quantity', 'unit', 'unit_price', 'tax_rate', 'amount'],
                ],
            ],
        ];
    }

    public function required(): array
    {
        return ['supplier_name', 'supplier_tax_number', 'invoice_number', 'invoice_date', 'due_date', 'currency', 'subtotal', 'tax_total', 'grand_total', 'line_items'];
    }

    public function normalize(array $raw, array &$warnings): array
    {
        $supplierName = Normalizer::text($raw['supplier_name'] ?? '') ?: Normalizer::text($raw['issuer_name'] ?? '');
        $taxNumber = Normalizer::digits(Normalizer::text($raw['supplier_tax_number'] ?? ''));

        // The buyer's block is easy to mistake for the supplier on bilingual layouts.
        $company = authUserCompany();
        if ($company && (Normalizer::sameTaxNumber($taxNumber, $company->vat_number) || ($supplierName !== '' && mb_strtolower($supplierName) === mb_strtolower((string) $company->name)))) {
            $warnings[] = __('The supplier read from the document is your own company. Please select the supplier yourself.');
            $supplierName = '';
            $taxNumber = '';
        }

        $invoiceDate = Normalizer::date($raw['invoice_date'] ?? '');
        if (!$invoiceDate) {
            $warnings[] = __('Invoice date not found on the document; today is used.');
            $invoiceDate = now()->format('Y-m-d');
        }

        // Cash bills rarely print a due date: it is the invoice date.
        $paymentTerms = Normalizer::text($raw['payment_terms'] ?? '');
        $dueDate = Normalizer::date($raw['due_date'] ?? '');
        if (!$dueDate && preg_match('/cash|immediate|on receipt|نقد/iu', $paymentTerms)) {
            $dueDate = $invoiceDate;
        }

        $subtotal = Normalizer::number($raw['subtotal'] ?? 0);
        $taxTotal = Normalizer::number($raw['tax_total'] ?? 0);
        $lines = $this->lines($raw['line_items'] ?? [], $subtotal, $taxTotal, $warnings);

        return [
            'supplier_name' => $supplierName,
            'supplier_email' => Normalizer::text($raw['supplier_email'] ?? ''),
            'supplier_phone' => Normalizer::digits(Normalizer::text($raw['supplier_phone'] ?? '')),
            'supplier_address' => Normalizer::text($raw['supplier_address'] ?? ''),
            'supplier_city' => Normalizer::text($raw['supplier_city'] ?? ''),
            'supplier_tax_number' => $taxNumber,
            'invoice_number' => Normalizer::digits(Normalizer::text($raw['invoice_number'] ?? '')),
            'e_invoice_number' => Normalizer::digits(Normalizer::text($raw['e_invoice_number'] ?? '')),
            'supplier_reference' => Normalizer::digits(Normalizer::text($raw['supplier_reference'] ?? '')),
            'buyer_reference' => Normalizer::digits(Normalizer::text($raw['buyer_reference'] ?? '')),
            'invoice_date' => $invoiceDate,
            'due_date' => $dueDate,
            'payment_terms' => $paymentTerms,
            'currency' => Normalizer::currency($raw['currency'] ?? ''),
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'grand_total' => Normalizer::number($raw['grand_total'] ?? 0),
            'line_items' => $lines,
        ];
    }

    private function lines(array $rawLines, float $subtotal, float $taxTotal, array &$warnings): array
    {
        $lines = [];
        foreach ($rawLines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $description = Normalizer::text($line['description'] ?? '');
            $quantity = Normalizer::number($line['quantity'] ?? 1, 1) ?: 1;
            $amount = Normalizer::number($line['amount'] ?? 0);
            $unitPrice = Normalizer::number($line['unit_price'] ?? 0) ?: ($amount ? round($amount / $quantity, 4) : 0);
            if ($description === '' && $unitPrice == 0) {
                continue;
            }
            $lines[] = [
                'description' => $description,
                'quantity' => $quantity,
                'unit' => Normalizer::text($line['unit'] ?? ''),
                'unit_price' => $unitPrice,
                'tax_rate' => Normalizer::number($line['tax_rate'] ?? 0),
            ];
        }

        if (!$lines) {
            $warnings[] = __('No line items were found on the document. Please add them yourself.');

            return [];
        }

        // VAT printed only in the totals: carry the document rate onto the lines.
        if ($taxTotal > 0 && $subtotal > 0 && collect($lines)->every(fn ($l) => $l['tax_rate'] == 0)) {
            $rate = round($taxTotal / $subtotal * 100, 2);
            foreach ([15, 5, 0] as $standard) {
                if (abs($rate - $standard) < 0.2) {
                    $rate = $standard;
                }
            }
            foreach ($lines as &$l) {
                $l['tax_rate'] = $rate;
            }
            unset($l);
        }

        $lineSum = collect($lines)->sum(fn ($l) => $l['quantity'] * $l['unit_price']);
        if ($subtotal > 0 && abs($lineSum - $subtotal) > max(1, $subtotal * 0.01)) {
            $warnings[] = __('The lines add up to :lines but the document subtotal is :subtotal. Please check the lines.', [
                'lines' => number_format($lineSum, 2), 'subtotal' => number_format($subtotal, 2),
            ]);
        }

        return $lines;
    }
}

<?php

namespace App\Services\Ocr\Profiles;

use App\Services\Ocr\Contracts\DocumentProfile;
use App\Services\Ocr\Support\Normalizer;

/** A paid receipt or small bill for the Expense module: vendor, totals, category and lines. */
class ExpenseReceiptProfile implements DocumentProfile
{
    public function feature(): string
    {
        return 'Scan Expense Receipt';
    }

    public function expectedTypes(): array
    {
        return ['receipt', 'simplified_tax_invoice', 'tax_invoice', 'commercial_invoice'];
    }

    public function instructions(): string
    {
        return <<<'TXT'
The issuer is the vendor / merchant.
- "vendor_name", "vendor_email", "vendor_phone", "vendor_address", "vendor_city", "vendor_tax_number": the issuer's details as printed, else empty.
- "reference_number": receipt / invoice number printed on the document, else empty.
- "expense_date": the document date.
- "subtotal": total BEFORE tax. "tax_amount": total tax (0 if none).
- "tax_rate": VAT percentage (15 for 15%). 0 if none is shown - never guess.
- "currency": the document currency.
- "category": short expense category (fuel, meals, office supplies, ...).
- "description": one short line describing what was bought.
- "line_items": one object per purchased line (a single object if there is only one):
    - "description": item / service as printed
    - "amount": line amount BEFORE tax
    - "tax_rate": VAT percentage for that line (0 if none shown - never guess)
TXT;
    }

    public function properties(): array
    {
        $string = ['type' => 'STRING'];
        $number = ['type' => 'NUMBER'];

        return [
            'vendor_name' => $string, 'vendor_email' => $string, 'vendor_phone' => $string, 'vendor_address' => $string,
            'vendor_city' => $string, 'vendor_tax_number' => $string, 'reference_number' => $string, 'expense_date' => $string,
            'subtotal' => $number, 'tax_amount' => $number, 'tax_rate' => $number,
            'currency' => $string, 'category' => $string, 'description' => $string,
            'line_items' => [
                'type' => 'ARRAY',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => ['description' => $string, 'amount' => $number, 'tax_rate' => $number],
                    'required' => ['description', 'amount', 'tax_rate'],
                ],
            ],
        ];
    }

    public function required(): array
    {
        return ['vendor_name', 'expense_date', 'subtotal', 'tax_amount', 'tax_rate', 'description', 'line_items'];
    }

    public function normalize(array $raw, array &$warnings): array
    {
        $subtotal = Normalizer::number($raw['subtotal'] ?? 0);
        $taxAmount = Normalizer::number($raw['tax_amount'] ?? 0);
        $taxRate = Normalizer::number($raw['tax_rate'] ?? 0);
        if ($taxRate <= 0 && $subtotal > 0 && $taxAmount > 0) {
            $taxRate = round($taxAmount / $subtotal * 100, 2);
        }

        $date = Normalizer::date($raw['expense_date'] ?? '');
        if (!$date) {
            $warnings[] = __('Date not found on the document; today is used.');
            $date = now()->format('Y-m-d');
        }

        $lines = collect($raw['line_items'] ?? [])
            ->filter(fn ($l) => is_array($l) && Normalizer::number($l['amount'] ?? 0) > 0)
            ->map(fn ($l) => [
                'description' => Normalizer::text($l['description'] ?? ''),
                'amount' => Normalizer::number($l['amount']),
                'tax_rate' => Normalizer::number($l['tax_rate'] ?? 0),
            ])->values()->all();

        return [
            'vendor_name' => Normalizer::text($raw['vendor_name'] ?? '') ?: Normalizer::text($raw['issuer_name'] ?? ''),
            'vendor_email' => Normalizer::text($raw['vendor_email'] ?? ''),
            'vendor_phone' => Normalizer::digits(Normalizer::text($raw['vendor_phone'] ?? '')),
            'vendor_address' => Normalizer::text($raw['vendor_address'] ?? ''),
            'vendor_city' => Normalizer::text($raw['vendor_city'] ?? ''),
            'vendor_tax_number' => Normalizer::digits(Normalizer::text($raw['vendor_tax_number'] ?? '')),
            'reference_number' => Normalizer::digits(Normalizer::text($raw['reference_number'] ?? '')),
            'expense_date' => $date,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'tax_rate' => $taxRate,
            'currency' => Normalizer::currency($raw['currency'] ?? ''),
            'category' => Normalizer::text($raw['category'] ?? ''),
            'description' => Normalizer::text($raw['description'] ?? ''),
            'line_items' => $lines,
        ];
    }
}

<?php

namespace App\Services\Ocr;

use App\Services\GeminiService;
use App\Services\Ocr\Contracts\DocumentProfile;
use App\Services\Ocr\Support\Normalizer;
use Illuminate\Http\UploadedFile;

/**
 * Common document scanning for every module (supplier bills, expense receipts, and
 * later arrival notices, debit notes, ...). One AI call does two things in order:
 *
 *  1. Analyse: what kind of document this is, who issued it, which language(s).
 *     Supplier documents differ a lot (bilingual Saudi tax invoices, foreign SaaS
 *     invoices, hypermarket purchase orders, shipping-line arrival notices, scanned
 *     images with no text layer), so the model classifies before it extracts.
 *  2. Extract the fields the module's DocumentProfile asks for.
 *
 * Usage: $result = app(DocumentScanner::class)->scan($file, new PurchaseInvoiceProfile());
 * The result is the profile's clean data plus `document` (the analysis) and `warnings`.
 */
class DocumentScanner
{
    public const MIME_TYPES = 'jpg,jpeg,png,webp,pdf';
    public const MAX_KB = 10240;

    /** Every type the analysis step may answer; profiles pick the ones they expect. */
    public const DOCUMENT_TYPES = [
        'tax_invoice', 'simplified_tax_invoice', 'commercial_invoice', 'proforma_invoice', 'credit_note', 'debit_note',
        'receipt', 'purchase_order', 'delivery_note', 'quotation', 'cargo_arrival_notice', 'bill_of_lading', 'statement', 'other',
    ];

    public function __construct(private GeminiService $gemini)
    {
    }

    /** @throws OcrScanException when nothing usable could be read */
    public function scan(UploadedFile $file, DocumentProfile $profile): array
    {
        $response = $this->gemini->generateVisionResponse(
            $this->prompt($profile),
            base64_encode(file_get_contents($file->getRealPath())),
            $file->getMimeType(),
            true,
            $this->schema($profile),
            $profile->feature()
        );

        if (!$response) {
            if (in_array($this->gemini->lastStatus, [429, 503], true)) {
                throw new OcrScanException(__('AI scanning is busy or has reached its limit. Please try again later, or fill the form manually.'), 503);
            }
            throw new OcrScanException(__('AI extraction failed. Please fill the form manually.'), 500);
        }

        $raw = json_decode($this->stripFences($response), true);
        if (!is_array($raw)) {
            throw new OcrScanException(__('Could not read the document clearly. Please fill the form manually.'), 422);
        }

        $warnings = [];
        $document = $this->analysis($raw, $profile, $warnings);
        $data = $profile->normalize($raw, $warnings);

        return $data + ['document' => $document, 'warnings' => array_values(array_unique($warnings))];
    }

    public static function typeLabel(string $type): string
    {
        return __(ucwords(str_replace('_', ' ', $type)));
    }

    private function analysis(array $raw, DocumentProfile $profile, array &$warnings): array
    {
        $type = in_array($raw['document_type'] ?? '', self::DOCUMENT_TYPES, true) ? $raw['document_type'] : 'other';

        if (!in_array($type, $profile->expectedTypes(), true)) {
            $warnings[] = __('This looks like a :type, not the expected document. Please check the details before saving.', ['type' => self::typeLabel($type)]);
        }
        if (($raw['is_legible'] ?? true) === false) {
            $warnings[] = __('Parts of the document are hard to read. Please check the details before saving.');
        }

        return [
            'type' => $type,
            'type_label' => self::typeLabel($type),
            'language' => Normalizer::text($raw['document_language'] ?? ''),
            'issuer' => Normalizer::text($raw['issuer_name'] ?? ''),
            'pages' => (int) ($raw['page_count'] ?? 1),
        ];
    }

    private function prompt(DocumentProfile $profile): string
    {
        $company = authUserCompany();
        $us = $company ? trim($company->name . ($company->vat_number ? ", VAT {$company->vat_number}" : '')) : '';
        $types = implode(', ', self::DOCUMENT_TYPES);
        $today = now()->format('Y-m-d');
        $ownCompany = $us !== ''
            ? "- The company using this system is \"{$us}\". It is the BUYER / recipient. Never return it as the issuer, supplier or vendor."
            : '';

        return <<<PROMPT
You read business documents for an accounting system. Work in two steps and return ONE JSON object.

STEP 1 - ANALYSE THE DOCUMENT FIRST
- "document_type": one of: {$types}.
  A "Cargo Arrival Notice" / "Arrival Notification" is cargo_arrival_notice even if it lists charges; a "Local Purchase Order" is purchase_order.
- "document_language": "en", "ar" or "bilingual".
- "issuer_name": the company that ISSUED the document - the letterhead / header at the top, the seller.
  The party under "Buyer", "Bill to", "To", "M/S", "Customer", "Consignee" or "Notify" is the RECIPIENT, never the issuer.
- "page_count": number of pages read.
- "is_legible": false if important parts are blurred, cut off or unreadable.

STEP 2 - EXTRACT THE FIELDS
{$profile->instructions()}

LAYOUT RULES (apply to every field)
- Bilingual English/Arabic documents print every value twice. Treat an English line and the Arabic line below/beside it as ONE item and use the English text. Never return the Arabic copy as an extra line item.
- Convert Arabic-Indic digits (٠١٢٣٤٥٦٧٨٩) to 0-9.
- Numeric dates are DAY first (17-12-2026 and 05/08/2026 are DD-MM-YYYY). Return every date as YYYY-MM-DD.
- Amounts are plain numbers: no currency symbol, no thousands separator. Read them from the amount columns, not from "amount in words".
- Currency: the 3-letter ISO code (SAR, USD, KWD, AED, ...). "SR", "ر.س" and "Riyal" mean SAR; "\$" means USD unless another dollar is named; "KD" means KWD.
  If no currency is printed, use the issuer's country (address, phone code): Saudi Arabia/+966 SAR, Kuwait/+965 KWD, UAE/+971 AED, Bahrain/+973 BHD, Qatar/+974 QAR, Oman/+968 OMR.
- Lines that are only headings, subtotals, totals, VAT summaries, bank details, notes or declarations are NOT line items.
- Never invent a value: use an empty string or 0 when it is not printed.
{$ownCompany}

Today's date is {$today}. Return valid JSON only.
PROMPT;
    }

    private function schema(DocumentProfile $profile): array
    {
        $analysis = [
            'document_type' => ['type' => 'STRING', 'enum' => self::DOCUMENT_TYPES],
            'document_language' => ['type' => 'STRING'],
            'issuer_name' => ['type' => 'STRING'],
            'page_count' => ['type' => 'INTEGER'],
            'is_legible' => ['type' => 'BOOLEAN'],
        ];
        $properties = $analysis + $profile->properties();

        return [
            'type' => 'OBJECT',
            'properties' => $properties,
            // Analysis keys first, so the model classifies the document before it extracts.
            'propertyOrdering' => array_keys($properties),
            'required' => array_merge(array_keys($analysis), $profile->required()),
        ];
    }

    private function stripFences(string $response): string
    {
        $response = preg_replace(['/^\s*```(?:json)?\s*/i', '/\s*```\s*$/'], '', $response);
        $start = strpos($response, '{');
        $end = strrpos($response, '}');

        return ($start !== false && $end !== false) ? substr($response, $start, $end - $start + 1) : $response;
    }
}

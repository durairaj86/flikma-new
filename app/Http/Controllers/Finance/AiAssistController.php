<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Finance\Account\Account;
use App\Models\Finance\Expense\Expense;
use App\Models\Master\Description;
use App\Models\Supplier\Supplier;
use App\Services\GeminiService;
use App\Services\Ocr\DocumentScanner;
use App\Services\Ocr\OcrScanException;
use App\Services\Ocr\Profiles\ExpenseReceiptProfile;
use App\Services\Ocr\Profiles\PurchaseInvoiceProfile;
use App\Services\Ocr\Support\MasterMatcher;
use App\Services\SequenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiAssistController extends Controller
{
    public function scanReceipt(Request $request, DocumentScanner $scanner, GeminiService $gemini): JsonResponse
    {
        $request->validate(['image' => 'required|file|mimes:' . DocumentScanner::MIME_TYPES . '|max:' . DocumentScanner::MAX_KB]);

        try {
            $scan = $scanner->scan($request->file('image'), new ExpenseReceiptProfile());
        } catch (OcrScanException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        }

        $vendorName = $scan['vendor_name'];
        $matchedSupplier = MasterMatcher::supplier($vendorName, $scan['vendor_tax_number']);

        $searchText = trim($vendorName . ' ' . $scan['category'] . ' ' . $scan['description']);
        [$matchedAccount] = $this->resolveExpenseAccount($searchText, $gemini);

        $subtotal = $scan['subtotal'];
        $taxAmount = $scan['tax_amount'];
        $taxRate = $scan['tax_rate'];

        // One row per bill line; fall back to a single row from the totals.
        $lines = collect($scan['line_items'])->map(fn ($l) => $l + ['account_id' => null, 'account_name' => null])->all();
        if (!$lines) {
            $lines = [[
                'description' => $scan['description'],
                'amount' => $subtotal,
                'tax_rate' => $taxRate,
                'account_id' => $matchedAccount?->id,
                'account_name' => $matchedAccount ? "{$matchedAccount->code} - {$matchedAccount->name}" : null,
            ]];
        } elseif (count($lines) === 1) {
            $lines[0]['account_id'] = $matchedAccount?->id;
            $lines[0]['account_name'] = $matchedAccount ? "{$matchedAccount->code} - {$matchedAccount->name}" : null;
        } else {
            $lines = $this->resolveLineAccounts($lines, $vendorName, $matchedAccount, $gemini);
        }

        return response()->json([
            'line_items' => $lines,
            'vendor_name' => $vendorName,
            'vendor_email' => $scan['vendor_email'],
            'vendor_phone' => $scan['vendor_phone'],
            'vendor_address' => $scan['vendor_address'],
            'vendor_city' => $scan['vendor_city'],
            'vendor_tax_number' => $scan['vendor_tax_number'],
            'supplier_id' => $matchedSupplier ? encodeId($matchedSupplier->id) : null,
            'supplier_name' => $matchedSupplier?->name_en,
            'reference_number' => $scan['reference_number'],
            'expense_date' => $scan['expense_date'],
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'tax_rate' => $taxRate,
            'currency' => $scan['currency'],
            'account_id' => $matchedAccount?->id,
            'account_name' => $matchedAccount ? "{$matchedAccount->code} - {$matchedAccount->name}" : null,
            'description' => $scan['description'],
            'document' => $scan['document'],
            'warnings' => $scan['warnings'],
        ]);
    }
    public function saveScannedSupplier(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|string|email',
            'phone' => 'nullable|string',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:120',
            'tax_number' => 'nullable|string|max:100',
            'currency' => 'nullable|string|size:3',
        ]);

        $existing = Supplier::where('company_id', companyId())
            ->where(function ($q) use ($data) {
                $q->whereRaw('LOWER(name_en) = ?', [strtolower($data['name'])]);
                if (!empty($data['email'])) {
                    $q->orWhereRaw('LOWER(email) = ?', [strtolower($data['email'])]);
                }
            })
            ->first();

        if ($existing) {
            return response()->json([
                'status' => 'success',
                'supplier_id' => encodeId($existing->id),
                'party' => ['id' => encodeId($existing->id), 'name' => $existing->name_en],
            ]);
        }

        $supplier = new Supplier();
        $supplier->unique_row_no = sprintf('%03d', (Supplier::withTrashed()->max('unique_row_no') ?? 26000) + 1);
        $supplier->row_no = 'SP' . $supplier->unique_row_no;
        $supplier->user_id = auth()->id();
        $supplier->company_id = companyId();
        $supplier->name_en = $data['name'];
        $supplier->name_ar = $data['name'];
        $supplier->currency = $data['currency'] ?? (auth()->user()->company->currency ?? 'SAR');
        $supplier->business_type = !empty($data['tax_number']) ? 'registered' : 'unregistered';
        $supplier->vat_number = $data['tax_number'] ?? null;
        $supplier->country = $data['country'] ?? (auth()->user()->company->country ?? 'SA');
        $supplier->email = $data['email'] ?? null;
        $supplier->phone = $data['phone'] ?? null;
        $supplier->address1_en = $data['address'] ?? null;
        $supplier->city_en = $data['city'] ?? null;
        $supplier->save();

        return response()->json([
            'status' => 'success',
            'supplier_id' => encodeId($supplier->id),
            'party' => ['id' => encodeId($supplier->id), 'name' => $supplier->name_en],
        ]);
    }

    /**
     * Create a Description master record from an unmatched scanned bill line (or
     * return the existing one when the name is already there).
     */
    public function saveScannedDescription(Request $request): JsonResponse
    {
        $data = $request->validate(['description' => 'required|string|max:128']);
        $name = trim($data['description']);

        $existing = Description::where(function ($q) {
            $q->where('company_id', companyId())->orWhereNull('company_id');
        })->whereRaw('LOWER(description) = ?', [strtolower($name)])->first();

        if (!$existing) {
            $existing = new Description();
            $existing->user_id = auth()->id();
            $existing->company_id = companyId();
            $existing->description = $name;
            $existing->description_local = $name;
            $existing->save();
        }

        return response()->json([
            'status' => 'success',
            'description' => ['id' => $existing->id, 'name' => $existing->description],
        ]);
    }

    /**
     * Scan a supplier bill (photo or PDF) and return the supplier, header fields
     * and line items so the supplier-invoice form can be pre-filled. Reading is done
     * by the common App\Services\Ocr layer; this maps the result to our masters.
     */
    public function scanSupplierBill(Request $request, DocumentScanner $scanner): JsonResponse
    {
        $request->validate(['image' => 'required|file|mimes:' . DocumentScanner::MIME_TYPES . '|max:' . DocumentScanner::MAX_KB]);

        try {
            $scan = $scanner->scan($request->file('image'), new PurchaseInvoiceProfile());
        } catch (OcrScanException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        }

        $matchedSupplier = MasterMatcher::supplier($scan['supplier_name'], $scan['supplier_tax_number']);

        $scan['line_items'] = collect($scan['line_items'])->map(function ($line) {
            $matchedDescription = MasterMatcher::description($line['description']);
            $matchedUnit = MasterMatcher::unit($line['unit']);

            return [
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'tax_rate' => $line['tax_rate'],
                'unit_text' => $line['unit'] ?: null,
                'matched_unit_id' => $matchedUnit?->id,
                'matched_unit_name' => $matchedUnit?->unit_name,
                'matched_description_id' => $matchedDescription?->id,
                'matched_description_name' => $matchedDescription?->description,
            ];
        })->values();

        return response()->json(['supplier_id' => $matchedSupplier ? encodeId($matchedSupplier->id) : null] + $scan);
    }

    /** One Gemini call picks an account per line; lines it can't place fall back to the receipt-level account. */
    private function resolveLineAccounts(array $lines, string $vendor, ?object $fallback, GeminiService $gemini): array
    {
        $accounts = Account::active()->where('is_posting', 1)->get(['id', 'code', 'name']);
        $map = [];
        if ($accounts->isNotEmpty()) {
            $accountList = $accounts->map(fn ($a) => "{$a->id}: {$a->code} - {$a->name}")->implode("\n");
            $lineList = collect($lines)->map(fn ($l, $i) => "{$i}: {$l['description']}")->implode("\n");
            $prompt = "Accounts:\n{$accountList}\n\nFor each expense line (vendor: \"{$vendor}\") pick the best account id.\nLines:\n{$lineList}\nReturn ONLY JSON: {\"lines\": [{\"index\": <n>, \"account_id\": <id>}]}";
            $response = $gemini->generateResponse($prompt, true, 0.1, 'Expense Line Accounts');
            $decoded = $response ? json_decode($this->sanitizeJsonResponse($response), true) : null;
            foreach (($decoded['lines'] ?? []) as $m) {
                if (isset($m['index'], $m['account_id'])) {
                    $map[(int) $m['index']] = $accounts->firstWhere('id', (int) $m['account_id']);
                }
            }
        }
        foreach ($lines as $i => &$l) {
            $acc = $map[$i] ?? $fallback;
            $l['account_id'] = $acc?->id;
            $l['account_name'] = $acc ? "{$acc->code} - {$acc->name}" : null;
        }

        return $lines;
    }

    public function suggestExpenseCategory(Request $request, GeminiService $gemini): JsonResponse
    {
        $searchText = $request->input('description') . ' ' . $request->input('vendor');
        [$matched] = $this->resolveExpenseAccount($searchText, $gemini);
        
        return response()->json([
            'account_id' => $matched?->id,
            'account_name' => $matched ? "{$matched->code} - {$matched->name}" : null,
        ]);
    }

    private function resolveExpenseAccount(string $searchText, GeminiService $gemini): array
    {
        $accounts = Account::active()->where('is_posting', 1)->get(['id', 'code', 'name']);
        if ($accounts->isEmpty()) return [null, 'none'];

        $accountList = $accounts->map(fn ($a) => "{$a->id}: {$a->code} - {$a->name}")->implode("\n");
        $prompt = "Pick the best matching account from this list:\n{$accountList}\nFor: \"{$searchText}\"\nReturn ONLY JSON: {\"account_id\": <id>}";
        
        $response = $gemini->generateResponse($prompt, true, 0.1, 'Expense Category Suggestion');
        $decoded = $response ? json_decode($this->sanitizeJsonResponse($response), true) : null;
        
        $matched = ($decoded && isset($decoded['account_id'])) ? $accounts->firstWhere('id', (int) $decoded['account_id']) : null;
        return [$matched, $matched ? 'ai' : 'none'];
    }

    private function sanitizeJsonResponse(string $response): string
    {
        $response = trim($response);
        $response = preg_replace('/^```(?:json)?\s*/i', '', $response);
        $response = preg_replace('/\s*```$/', '', $response);
        $start = strpos($response, '{');
        $end = strrpos($response, '}');
        return ($start !== false && $end !== false) ? substr($response, $start, $end - $start + 1) : $response;
    }
}

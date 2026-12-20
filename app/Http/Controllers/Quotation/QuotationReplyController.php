<?php

namespace App\Http\Controllers\Quotation;

use App\Http\Controllers\Controller;
use App\Models\Quotation\QuotationReply;
use App\Services\Crm\QuotationReplyApply;
use Illuminate\Validation\ValidationException;

/** A customer's email reply to a quotation (read by Auto Mail Detect): a person applies it to the quotation or dismisses it. */
class QuotationReplyController extends Controller
{
    public function apply($id, QuotationReplyApply $service)
    {
        $reply = QuotationReply::findOrFail($id);
        try {
            $message = $service->apply($reply);
        } catch (ValidationException $e) {
            return response()->json(['status' => 'error', 'message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['status' => 'success', 'message' => $message, 'quotation_id' => $reply->quotation_id]);
    }

    public function dismiss($id, QuotationReplyApply $service)
    {
        $reply = QuotationReply::findOrFail($id);
        $service->dismiss($reply);

        return response()->json(['status' => 'success', 'message' => __('Reply dismissed.'), 'quotation_id' => $reply->quotation_id]);
    }
}

<?php

namespace App\Services\Crm;

use App\Enums\QuotationEnum;
use App\Models\Crm\CrmActivity;
use App\Models\Quotation\Quotation;
use App\Models\Quotation\QuotationReply;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A person applies a customer's email reply to its quotation, the same way the accept / reject link in the quotation email works:
 *  - accept:   the quotation is accepted by the customer (status Accepted) and the salesperson gets "convert to a job"
 *  - cancel:   the customer's rejection is recorded and the salesperson gets a call-back (the quotation itself stays as it is)
 *  - revise:   the requested changes become a call-back for the salesperson, who revises the quotation
 *  - question / other: a call-back with what the customer wrote
 */
class QuotationReplyApply
{
    public function apply(QuotationReply $reply): string
    {
        if ($reply->status !== QuotationReply::PENDING) {
            throw ValidationException::withMessages(['reply' => __('This reply has already been handled.')]);
        }
        $quotation = Quotation::findOrFail($reply->quotation_id);
        $companyId = (int) $quotation->company_id;
        $now = CrmActivity::localNowNaive($companyId);
        $at = $reply->received_at ?: $now;
        $note = trim(($reply->summary ?: '') . ($reply->requested_changes ? "\n" . __('Changes asked') . ': ' . $reply->requested_changes : ''));
        $owner = $quotation->followUpOwnerId();
        $open = (int) $quotation->status === QuotationEnum::PENDING->value;

        if ($reply->decision === 'accept' && !$open && (int) $quotation->status !== QuotationEnum::ACCEPTED->value) {
            throw ValidationException::withMessages(['reply' => __('Only a pending quotation can be accepted. This one is :status.', ['status' => QuotationEnum::tryFrom((int) $quotation->status)?->label()])]);
        }

        DB::transaction(function () use ($reply, $quotation, $companyId, $now, $at, $note, $owner) {
            switch ($reply->decision) {
                case 'accept':
                    $quotation->customer_status = Quotation::CUSTOMER_ACCEPTED;
                    $quotation->customer_response_note = $note ?: null;
                    $quotation->customer_response_at = $at;
                    $quotation->status = QuotationEnum::ACCEPTED->value;   // logged as "Confirmed" by CrmAutoLog, like the online acceptance
                    $quotation->save();
                    if ($owner) {
                        CrmActivity::plan($companyId, 'quotation', $quotation->id, 'follow_up_due', $now,
                            'The customer accepted by email: convert the quotation to a job' . ($note ? "\n\"{$note}\"" : ''), $owner);
                    }
                    break;
                case 'cancel':
                    $quotation->customer_status = Quotation::CUSTOMER_REJECTED;
                    $quotation->customer_response_note = $note ?: null;
                    $quotation->customer_response_at = $at;
                    $quotation->save();
                    CrmActivity::record($companyId, 'quotation', $quotation->id, 'negotiating', 'The customer declined the quotation by email.' . ($note ? "\n\"{$note}\"" : ''));
                    if ($owner) {
                        CrmActivity::plan($companyId, 'quotation', $quotation->id, 'call_back_due', $now,
                            'The customer declined by email: call them, revise the quotation or close it' . ($note ? "\n\"{$note}\"" : ''), $owner);
                    }
                    break;
                case 'revise':
                    CrmActivity::record($companyId, 'quotation', $quotation->id, 'negotiating', 'The customer asked for a revision by email.' . ($note ? "\n\"{$note}\"" : ''));
                    if ($owner) {
                        CrmActivity::plan($companyId, 'quotation', $quotation->id, 'call_back_due', $now,
                            'The customer asked for changes by email: revise the quotation' . ($note ? "\n\"{$note}\"" : ''), $owner);
                    }
                    break;
                default:
                    if ($owner) {
                        CrmActivity::plan($companyId, 'quotation', $quotation->id, 'call_back_due', $now,
                            'The customer replied by email about the quotation' . ($note ? "\n\"{$note}\"" : ''), $owner);
                    }
            }
            $reply->update(['status' => QuotationReply::APPLIED, 'handled_by' => auth()->id(), 'handled_at' => now()]);
        });

        return match ($reply->decision) {
            'accept' => __('The quotation is marked as accepted by the customer.'),
            'cancel' => __('The customer\'s rejection is recorded and a call-back is planned.'),
            'revise' => __('A call-back to revise the quotation is planned.'),
            default => __('A call-back is planned.'),
        };
    }

    public function dismiss(QuotationReply $reply): void
    {
        if ($reply->status === QuotationReply::PENDING) {
            $reply->update(['status' => QuotationReply::DISMISSED, 'handled_by' => auth()->id(), 'handled_at' => now()]);
        }
    }
}

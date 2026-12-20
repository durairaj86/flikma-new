<?php

namespace App\Models\Quotation;

use App\Traits\CompanyScopeTrait;
use Illuminate\Database\Eloquent\Model;

/** A customer's email answer to a quotation (see the create migration). Applied or dismissed by a person, never on its own. */
class QuotationReply extends Model
{
    use CompanyScopeTrait;

    public const PENDING = 'pending';
    public const APPLIED = 'applied';
    public const DISMISSED = 'dismissed';

    public const DECISIONS = ['accept', 'revise', 'cancel', 'question', 'other'];

    protected $fillable = [
        'quotation_id', 'decision', 'confidence', 'summary', 'requested_changes', 'from_email', 'from_name', 'subject',
        'received_at', 'status', 'handled_by', 'handled_at',
    ];

    protected $casts = ['received_at' => 'datetime', 'handled_at' => 'datetime', 'confidence' => 'float'];

    public function quotation(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** Label of what the customer wants, for the screen. */
    public function decisionLabel(): string
    {
        return __(match ($this->decision) {
            'accept' => 'Customer accepts',
            'revise' => 'Customer asks for a revision',
            'cancel' => 'Customer declines',
            'question' => 'Customer has a question',
            default => 'Customer replied',
        });
    }
}

<?php

namespace Durai\TeamChat\Events;

use Durai\TeamChat\Models\Message;
use Illuminate\Foundation\Events\Dispatchable;

/** Fired after a message is saved; $recipientIds = the other people in the chat. Hook e-mail / push / bell from the app. */
class MessageSent
{
    use Dispatchable;

    public function __construct(public Message $message, public array $recipientIds)
    {
    }
}

<?php

namespace App\Services\Mail;

/** Reads unread mail from the configured mailbox, whatever provider it uses. */
interface MailReader
{
    /**
     * Unread messages, newest first.
     *
     * @return array<int, array{id:string, internet_message_id:?string, subject:string, from_email:?string,
     *     from_name:?string, received_at:?string, body:?string, preview:?string, attachments:array, web_link:?string}>
     */
    public function messages(array $settings, int $limit = 25): array;

    /** Mark one email as read after it has been handled. */
    public function markAsRead(array $settings, string $messageId): bool;

    /** Check the credentials without creating anything. */
    public function test(array $settings): array;
}

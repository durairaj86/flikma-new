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

    /**
     * One email of the mailbox by the id Flikma remembered (mail_messages.message_id: the Internet Message-ID, else the provider's id),
     * to show it again later: null when it is no longer there. Attachments are names and sizes only.
     *
     * @return array{subject:string, from_email:?string, from_name:?string, to:string, cc:string, received_at:?string, body:string,
     *     is_html:bool, is_read:?bool, web_link:?string, attachments:array<int, array{name:string, size:?int}>}|null
     */
    public function find(array $settings, string $messageId): ?array;

    /** Mark one email as read after it has been handled. */
    public function markAsRead(array $settings, string $messageId): bool;

    /** Check the credentials without creating anything. */
    public function test(array $settings): array;
}

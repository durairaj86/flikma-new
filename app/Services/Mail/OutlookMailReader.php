<?php

namespace App\Services\Mail;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads unread mail from an Outlook / Microsoft 365 mailbox through the Microsoft Graph API.
 *
 * The company registers an application in Microsoft Entra ID (Azure AD) and grants it the
 * application permission Mail.Read with admin consent; the app then reads the configured
 * mailbox without a person signing in. Basic-auth IMAP is no longer offered by Microsoft 365,
 * so the Graph API is the supported way to read a mailbox from a server.
 */
class OutlookMailReader implements MailReader
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';
    private const LOGIN = 'https://login.microsoftonline.com';

    /** Access token per tenant / client / mailbox, so one run signs in once. */
    private array $tokens = [];

    /**
     * Unread messages, newest first, with file attachments (name, content type, base64 content).
     *
     * @return array<int, array{id:string, internet_message_id:?string, subject:string, from_email:?string,
     *     from_name:?string, received_at:?string, body:?string, preview:?string, attachments:array, web_link:?string}>
     */


    public function messages(array $settings, int $limit = 25): array
    {
        $token = $this->accessToken($settings);

        $base = self::GRAPH . '/users/' . rawurlencode((string) $settings['mailbox']);
        $folder = $this->folderSegment((string) ($settings['folder'] ?? 'inbox'));

        // Build filters
        $filters = [];

        // Read unread emails only (default: true)
        if (($settings['unread_only'] ?? true) === true) {
            $filters[] = 'isRead eq false';
        }

        // Sender email addresses (supports one or multiple emails)
        $senderEmails = $settings['sender_emails'] ?? [];

        // Backward-friendly support for a single sender_email
        if (empty($senderEmails) && !empty($settings['sender_email'])) {
            $senderEmails = [$settings['sender_email']];
        }

        if (is_string($senderEmails)) {
            $senderEmails = [$senderEmails];
        }

        $senderEmails = array_values(array_filter(array_map(
            fn ($email) => trim((string) $email),
            (array) $senderEmails
        )));

        if (!empty($senderEmails)) {
            $senderFilters = [];

            foreach ($senderEmails as $email) {
                $email = str_replace("'", "''", $email);

                $senderFilters[] = "from/emailAddress/address eq '{$email}'";
            }

            // Match any configured sender
            $filters[] = '(' . implode(' or ', $senderFilters) . ')';
        }

        // Optional subject filter
        if (!empty($settings['subject_filter'])) {
            $subject = str_replace(
                "'",
                "''",
                trim((string) $settings['subject_filter'])
            );

            $filters[] = "contains(subject,'{$subject}')";
        }

        $query = [
            '$select' => 'id,internetMessageId,conversationId,subject,from,receivedDateTime,body,bodyPreview,isRead,hasAttachments,webLink',
            '$top' => max(1, min(100, $limit)),
        ];
        // Graph refuses a sort together with a subject filter ("too complex"); the list is sorted below anyway
        if (empty($settings['subject_filter'])) {
            $query['$orderby'] = 'receivedDateTime desc';
        }

        if (!empty($filters)) {
            $query['$filter'] = implode(' and ', $filters);
        }

        $response = Http::withToken($token)
            ->timeout(45)
            ->acceptJson()
            ->get($base . '/mailFolders/' . $folder . '/messages', $query);

        if (!$response->successful()) {
            throw new RuntimeException(
                $this->errorMessage(
                    'Outlook read failed',
                    $response->status(),
                    $response->json()
                )
            );
        }

        $messages = [];

        foreach ((array) $response->json('value', []) as $row) {
            $messages[] = [
                'id' => (string) ($row['id'] ?? ''),
                'internet_message_id' => $row['internetMessageId'] ?? null,
                'conversation_id' => $row['conversationId'] ?? null,
                'mailbox' => (string) $settings['mailbox'],
                'subject' => (string) ($row['subject'] ?? ''),
                'from_email' => $row['from']['emailAddress']['address'] ?? null,
                'from_name' => $row['from']['emailAddress']['name'] ?? null,
                'received_at' => $row['receivedDateTime'] ?? null,
                'body' => $row['body']['content'] ?? null,
                'preview' => $row['bodyPreview'] ?? null,
                'attachments' => [],
                'web_link' => $row['webLink'] ?? null,
                'has_attachments' => (bool) ($row['hasAttachments'] ?? false),
            ];
        }

        // Sort newest first
        usort(
            $messages,
            fn ($a, $b) => strcmp(
                (string) $b['received_at'],
                (string) $a['received_at']
            )
        );

        // Fetch attachments
        foreach ($messages as $i => $message) {
            if ($message['has_attachments'] && $message['id'] !== '') {
                $messages[$i]['attachments'] = $this->attachments(
                    $token,
                    $base,
                    $message['id']
                );
            }

            unset($messages[$i]['has_attachments']);
        }

        return $messages;
    }

    public function messagesOld(array $settings, int $limit = 25): array
    {
        $token = $this->accessToken($settings);
        $base = self::GRAPH . '/users/' . rawurlencode((string) $settings['mailbox']);
        $folder = $this->folderSegment((string) ($settings['folder'] ?? 'inbox'));

        /*$response = Http::withToken($token)
            ->acceptJson()
            ->get('https://graph.microsoft.com/v1.0/users/' .
                rawurlencode($settings['mailbox']) .
                '/mailFolders/inbox/messages', [
                '$select' => 'id,subject,from,receivedDateTime',
                '$top' => 5,
            ]);

        Log::info('Outlook Graph test', [
            'status' => $response->status(),
            'body' => $response->json(),
        ]);*/

        $response = Http::withToken($token)->timeout(45)->acceptJson()->get($base . '/mailFolders/' . $folder . '/messages', [
            '$select' => 'id,internetMessageId,subject,from,receivedDateTime,body,bodyPreview,isRead,hasAttachments,webLink',
            '$filter' => 'isRead eq false',
            '$top' => max(1, min(100, $limit)),
        ]);

        if (!$response->successful()) {
            throw new RuntimeException($this->errorMessage('Outlook read failed', $response->status(), $response->json()));
        }

        $messages = [];
        foreach ((array) $response->json('value', []) as $row) {
            $messages[] = [
                'id' => (string) ($row['id'] ?? ''),
                'internet_message_id' => $row['internetMessageId'] ?? null,
                'subject' => (string) ($row['subject'] ?? ''),
                'from_email' => $row['from']['emailAddress']['address'] ?? null,
                'from_name' => $row['from']['emailAddress']['name'] ?? null,
                'received_at' => $row['receivedDateTime'] ?? null,
                'body' => $row['body']['content'] ?? null,
                'preview' => $row['bodyPreview'] ?? null,
                'attachments' => [],
                'web_link' => $row['webLink'] ?? null,
                'has_attachments' => (bool) ($row['hasAttachments'] ?? false),
            ];
        }

        // The filter endpoint does not guarantee the order when it is combined with other options.
        usort($messages, fn ($a, $b) => strcmp((string) $b['received_at'], (string) $a['received_at']));

        foreach ($messages as $i => $message) {
            if ($message['has_attachments'] && $message['id'] !== '') {
                $messages[$i]['attachments'] = $this->attachments($token, $base, $message['id']);
            }
            unset($messages[$i]['has_attachments']);
        }

        return $messages;
    }

    /** Mark one email as read after it has been handled. */
    public function find(array $settings, string $messageId): ?array
    {
        if ($messageId === '') {
            return null;
        }
        $token = $this->accessToken($settings);
        $base = self::GRAPH . '/users/' . rawurlencode((string) $settings['mailbox']);
        $select = 'id,subject,from,toRecipients,ccRecipients,receivedDateTime,body,isRead,webLink,hasAttachments';

        // remembered by its Internet Message-ID (<...@...>): searched in every folder of the mailbox; else it is Graph's own id
        if (str_contains($messageId, '@')) {
            $response = Http::withToken($token)->timeout(30)->acceptJson()->get($base . '/messages', [
                '$filter' => "internetMessageId eq '" . str_replace("'", "''", $messageId) . "'", '$select' => $select, '$top' => 1,
            ]);
            $row = $response->successful() ? ($response->json('value')[0] ?? null) : null;
        } else {
            $response = Http::withToken($token)->timeout(30)->acceptJson()->get($base . '/messages/' . rawurlencode($messageId), ['$select' => $select]);
            $row = $response->successful() ? $response->json() : null;
        }
        if (!$response->successful() && $response->status() !== 404) {
            throw new RuntimeException($this->errorMessage('Outlook read failed', $response->status(), $response->json()));
        }
        if (!$row) {
            return null;
        }

        $list = fn ($people) => collect((array) $people)->map(fn ($p) => trim(($p['emailAddress']['name'] ?? '') . ' <' . ($p['emailAddress']['address'] ?? '') . '>'))->implode(', ');
        $attachments = [];
        if (!empty($row['hasAttachments'])) {
            $a = Http::withToken($token)->timeout(30)->acceptJson()
                ->get($base . '/messages/' . rawurlencode((string) $row['id']) . '/attachments', ['$select' => 'name,size,isInline']);
            foreach ($a->successful() ? (array) $a->json('value', []) : [] as $item) {
                if (empty($item['isInline'])) {
                    $attachments[] = ['name' => (string) ($item['name'] ?? 'attachment'), 'size' => $item['size'] ?? null];
                }
            }
        }

        return [
            'subject' => (string) ($row['subject'] ?? ''),
            'from_email' => $row['from']['emailAddress']['address'] ?? null,
            'from_name' => $row['from']['emailAddress']['name'] ?? null,
            'to' => $list($row['toRecipients'] ?? []),
            'cc' => $list($row['ccRecipients'] ?? []),
            'received_at' => $row['receivedDateTime'] ?? null,
            'body' => (string) ($row['body']['content'] ?? ''),
            'is_html' => strtolower((string) ($row['body']['contentType'] ?? '')) === 'html',
            'is_read' => isset($row['isRead']) ? (bool) $row['isRead'] : null,
            'web_link' => $row['webLink'] ?? null,
            'attachments' => $attachments,
        ];
    }

    public function recipients(array $settings, array $conversationIds): array
    {
        $conversationIds = array_values(array_unique(array_filter($conversationIds)));
        if (!$conversationIds) {
            return [];
        }
        $token = $this->accessToken($settings);
        $base = self::GRAPH . '/users/' . rawurlencode((string) $settings['mailbox']);
        $list = fn ($people) => collect((array) $people)->map(fn ($p) => trim(($p['emailAddress']['name'] ?? '') . ' <' . ($p['emailAddress']['address'] ?? '') . '>'))->implode(', ');

        $out = [];
        foreach (array_slice($conversationIds, 0, 20) as $conversationId) {
            $response = Http::withToken($token)->timeout(20)->acceptJson()->get($base . '/messages', [
                '$filter' => "conversationId eq '" . str_replace("'", "''", $conversationId) . "'",
                '$select' => 'internetMessageId,toRecipients,ccRecipients', '$top' => 100,
            ]);
            foreach ($response->successful() ? (array) $response->json('value', []) : [] as $row) {
                if (!empty($row['internetMessageId'])) {
                    $out[$row['internetMessageId']] = ['to' => $list($row['toRecipients'] ?? []), 'cc' => $list($row['ccRecipients'] ?? [])];
                }
            }
        }

        return $out;
    }

    public function markAsRead(array $settings, string $messageId): bool
    {
        if ($messageId === '') {
            return false;
        }
        $token = $this->accessToken($settings);
        $base = self::GRAPH . '/users/' . rawurlencode((string) $settings['mailbox']);

        $response = Http::withToken($token)->timeout(20)->acceptJson()
            ->patch($base . '/messages/' . rawurlencode($messageId), ['isRead' => true]);

        return $response->successful();
    }

    /** Check the credentials without creating anything. */
    public function test(array $settings): array
    {
        if (!MailSettings::isConfigured($settings)) {
            return ['ok' => false, 'message' => __('Outlook is not configured yet. Fill the mailbox, tenant, client and secret first.')];
        }

        try {
            $token = $this->accessToken($settings);
            $base = self::GRAPH . '/users/' . rawurlencode((string) $settings['mailbox']);
            $folder = $this->folderSegment((string) ($settings['folder'] ?? 'inbox'));
            $response = Http::withToken($token)->timeout(30)->acceptJson()
                ->get($base . '/mailFolders/' . $folder . '/messages', ['$select' => 'id,subject', '$top' => 1]);

            if (!$response->successful()) {
                return ['ok' => false, 'message' => $this->errorMessage('Outlook connection failed', $response->status(), $response->json())];
            }

            return ['ok' => true, 'message' => __('Outlook connection works. The mailbox can be read.')];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }


    private function accessToken(array $settings): string
    {
        if (!MailSettings::isConfigured($settings)) {
            throw new RuntimeException(
                __('Outlook is not configured yet.')
            );
        }

        $tenantId = (string) $settings['tenant_id'];
        $clientId = (string) $settings['client_id'];
        $clientSecret = (string) $settings['client_secret'];
        $mailbox = (string) $settings['mailbox'];

        $key = implode('|', [$tenantId, $clientId, $mailbox]);

        if (!empty($this->tokens[$key])) {
            return $this->tokens[$key];
        }

        $response = Http::asForm()
            ->timeout(30)
            ->acceptJson()
            ->post(
                self::LOGIN . '/' . rawurlencode($tenantId)
                . '/oauth2/v2.0/token',
                [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'scope' => 'https://graph.microsoft.com/.default',
                    'grant_type' => 'client_credentials',
                ]
            );

        $data = $response->json();

        /*Log::info('Microsoft OAuth response', [
            'status' => $response->status(),
            'content_type' => $response->header('Content-Type'),
            'body' => $response->json(),
        ]);*/

        if (
            !$response->successful() ||
            !is_array($data) ||
            empty($data['access_token'])
        ) {
            $error = is_array($data)
                ? ($data['error_description'] ?? $data['error'] ?? null)
                : null;

            throw new RuntimeException(
                $this->errorMessage(
                    'Outlook token request failed',
                    $response->status(),
                    $data
                ) . ($error ? ' - ' . Str::limit($error, 300) : '')
            );
        }

        return $this->tokens[$key] = (string) $data['access_token'];
    }


    private function attachments(string $token, string $base, string $messageId): array
    {
        try {
            $response = Http::withToken($token)->timeout(45)->acceptJson()
                ->get($base . '/messages/' . rawurlencode($messageId) . '/attachments');
        } catch (\Throwable $e) {
            return [];
        }

        if (!$response->successful()) {
            return [];
        }

        $attachments = [];
        foreach ((array) $response->json('value', []) as $item) {
            $type = (string) ($item['@odata.type'] ?? '');
            if ($type !== '#microsoft.graph.fileAttachment' || empty($item['contentBytes']) || !empty($item['isInline'])) {
                continue;
            }
            if ((int) ($item['size'] ?? 0) > 15 * 1024 * 1024) {
                continue;
            }
            $attachments[] = [
                'name' => (string) ($item['name'] ?? 'attachment'),
                'content_type' => $item['contentType'] ?? null,
                'size' => $item['size'] ?? null,
                'content_bytes' => (string) $item['contentBytes'],
            ];
        }

        return $attachments;
    }

    private function folderSegment(string $folder): string
    {
        $folder = trim($folder) ?: 'inbox';
        $wellKnown = ['inbox', 'drafts', 'sentitems', 'deleteditems', 'junkemail', 'archive'];

        return in_array(strtolower($folder), $wellKnown, true) ? strtolower($folder) : rawurlencode($folder);
    }

    private function errorMessage(string $prefix, int $status, mixed $body): string
    {
        $message = is_array($body) ? ($body['error']['message'] ?? $body['error_description'] ?? null) : null;
        if (!$message && is_string($body) && $body !== '') {
            $message = $body;
        }

        return trim($prefix . ' (HTTP ' . $status . ')' . ($message ? ': ' . Str::limit(strip_tags((string) $message), 300) : ''));
    }
}

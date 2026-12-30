<?php

namespace App\Services\Mail;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads unread mail from an IMAP mailbox. Used for Gmail, Zoho Mail and any other
 * IMAP server. Authentication is either a username + password / app password, or
 * OAuth2 with a refresh token (Gmail, Zoho and custom providers).
 */
class ImapMailReader implements MailReader
{
    private const TIMEOUT = 30;

    private const MAX_MESSAGE_BYTES = 25 * 1024 * 1024;

    /** Access token per provider / client / token URL / refresh token. */
    private array $tokens = [];

    private int $tag = 0;

    public function messages(array $settings, int $limit = 25): array
    {
        $stream = $this->connect($settings);

        try {
            $this->selectFolder($stream, $settings);
            $uids = $this->searchUnseen($stream);
            $uids = array_slice($uids, -max(1, min(100, $limit)));

            $messages = [];
            foreach (array_reverse($uids) as $uid) {
                [$raw, $internalDate] = $this->fetchRaw($stream, (int) $uid);
                if ($raw === '') {
                    continue;
                }
                $messages[] = $this->parseMessage($raw, (string) $uid, $internalDate);
            }

            usort($messages, fn ($a, $b) => strcmp((string) $b['received_at'], (string) $a['received_at']));

            return $messages;
        } finally {
            $this->logout($stream);
        }
    }

    public function find(array $settings, string $messageId): ?array
    {
        $messageId = trim($messageId, '<> ');
        if ($messageId === '') {
            return null;
        }
        $stream = $this->connect($settings);

        try {
            $this->selectFolder($stream, $settings);
            // remembered by its Message-ID header, else by its UID in the folder
            if (str_contains($messageId, '@')) {
                $result = $this->command($stream, 'UID SEARCH HEADER Message-ID ' . $this->quote($messageId));
                $uid = 0;
                foreach ($result['lines'] as $line) {
                    if (preg_match('/^\*\s+SEARCH\s+(\d+)/i', $line, $m)) {
                        $uid = (int) $m[1];
                    }
                }
            } else {
                $uid = (int) $messageId;
            }
            if ($uid <= 0) {
                return null;
            }
            [$raw, $internalDate] = $this->fetchRaw($stream, $uid);
            if ($raw === '') {
                return null;
            }
            $m = $this->parseMessage($raw, (string) $uid, $internalDate);
            $headers = $this->parseEntity($raw)['headers'];
            $flags = $this->command($stream, 'UID FETCH ' . $uid . ' (FLAGS)');

            return [
                'subject' => $m['subject'], 'from_email' => $m['from_email'], 'from_name' => $m['from_name'],
                'to' => $this->decodeHeader($this->header($headers, 'To')), 'cc' => $this->decodeHeader($this->header($headers, 'Cc')),
                'received_at' => $m['received_at'], 'body' => (string) $m['body'],
                'is_html' => (bool) preg_match('/<(html|body|div|p|br|table)\b/i', (string) $m['body']),
                'is_read' => (bool) preg_grep('/\\\\Seen/i', $flags['lines']),
                'web_link' => null,
                'attachments' => array_map(fn ($a) => ['name' => $a['name'], 'size' => $a['size']], $m['attachments']),
            ];
        } finally {
            $this->logout($stream);
        }
    }

    /** IMAP has no conversations to ask for: a list shows no recipients (one email opened still shows them, see find()). */
    public function recipients(array $settings, array $conversationIds): array
    {
        return [];
    }

    public function markAsRead(array $settings, string $messageId): bool
    {
        $uid = (int) $messageId;
        if ($uid <= 0) {
            return false;
        }

        $stream = $this->connect($settings);

        try {
            $this->selectFolder($stream, $settings);
            $this->command($stream, 'UID STORE ' . $uid . ' +FLAGS (\\Seen)');

            return true;
        } catch (\Throwable $e) {
            return false;
        } finally {
            $this->logout($stream);
        }
    }

    public function test(array $settings): array
    {
        if (!MailSettings::isConfigured($settings)) {
            return ['ok' => false, 'message' => __('The mailbox is not configured yet. Fill the provider fields first.')];
        }

        try {
            $stream = $this->connect($settings);
            try {
                $this->selectFolder($stream, $settings);
                $uids = $this->searchUnseen($stream);
            } finally {
                $this->logout($stream);
            }

            return ['ok' => true, 'message' => __('Mailbox connection works. Found :n unread email(s).', ['n' => count($uids)])];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    private function connect(array $settings): mixed
    {
        $host = trim((string) ($settings['imap_host'] ?? ''));
        if ($host === '') {
            throw new RuntimeException(__('IMAP host is missing.'));
        }
        $host = preg_replace('#^(ssl|tls|tcp)://#i', '', $host);

        $encryption = strtolower((string) ($settings['imap_encryption'] ?? 'ssl'));
        if (!in_array($encryption, ['ssl', 'tls', 'none'], true)) {
            $encryption = 'ssl';
        }
        $port = (int) ($settings['imap_port'] ?? 0) ?: ($encryption === 'ssl' ? 993 : 143);
        $verify = ($settings['imap_validate_cert'] ?? 'on') === 'on';

        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => $verify,
                'verify_peer_name' => $verify,
                'allow_self_signed' => !$verify,
            ],
        ]);

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $errno = 0;
        $errstr = '';
        $stream = @stream_socket_client($remote, $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if (!$stream) {
            throw new RuntimeException(__('IMAP connection failed: :error', ['error' => $errstr ?: ('#' . $errno)]));
        }
        stream_set_timeout($stream, self::TIMEOUT);

        $greeting = $this->readLine($stream);
        if (!str_starts_with(strtoupper($greeting), '* OK') && !str_starts_with(strtoupper($greeting), '* PREAUTH')) {
            $this->close($stream);

            throw new RuntimeException(__('IMAP server refused the connection: :message', ['message' => Str::limit($greeting, 200)]));
        }

        if ($encryption === 'tls') {
            $this->command($stream, 'STARTTLS');
            $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (!stream_socket_enable_crypto($stream, true, $method)) {
                $this->close($stream);

                throw new RuntimeException(__('Could not start TLS on the IMAP connection.'));
            }
        }

        if (!str_starts_with(strtoupper($greeting), '* PREAUTH')) {
            try {
                $this->authenticate($stream, $settings);
            } catch (\Throwable $e) {
                $this->close($stream);

                throw $e;
            }
        }

        return $stream;
    }

    private function authenticate(mixed $stream, array $settings): void
    {
        $username = $this->username($settings);

        if (($settings['auth_type'] ?? 'password') !== 'oauth') {
            $this->command($stream, 'LOGIN ' . $this->quote($username) . ' ' . $this->quote((string) ($settings['imap_password'] ?? '')));

            return;
        }

        $token = $this->accessToken($settings);
        $payload = base64_encode("user={$username}\1auth=Bearer {$token}\1\1");
        $tag = $this->nextTag();
        $this->write($stream, $tag . " AUTHENTICATE XOAUTH2\r\n");

        while (true) {
            $line = $this->readLine($stream);
            if (str_starts_with($line, '+')) {
                $this->write($stream, $payload . "\r\n");
                $result = $this->readResponse($stream, $tag, true);
                if (!$result['ok']) {
                    throw new RuntimeException($this->errorText(__('IMAP sign-in failed'), $result));
                }

                return;
            }
            if (str_starts_with($line, $tag . ' ')) {
                $status = strtoupper(substr($line, strlen($tag) + 1, 3));
                if ($status === 'OK') {
                    return;
                }

                throw new RuntimeException(__('IMAP sign-in failed: :message', ['message' => Str::limit($line, 300)]));
            }
        }
    }

    private function accessToken(array $settings): string
    {
        $url = trim((string) ($settings['oauth_token_url'] ?? ''));
        if ($url === '') {
            throw new RuntimeException(__('OAuth token URL is missing.'));
        }

        $key = implode('|', [
            (string) ($settings['provider'] ?? ''),
            (string) ($settings['oauth_client_id'] ?? ''),
            $url,
            (string) ($settings['oauth_refresh_token'] ?? ''),
        ]);
        if (!empty($this->tokens[$key])) {
            return $this->tokens[$key];
        }

        $response = Http::asForm()->timeout(self::TIMEOUT)->acceptJson()->post($url, [
            'grant_type' => 'refresh_token',
            'client_id' => (string) ($settings['oauth_client_id'] ?? ''),
            'client_secret' => (string) ($settings['oauth_client_secret'] ?? ''),
            'refresh_token' => (string) ($settings['oauth_refresh_token'] ?? ''),
        ]);

        if (!$response->successful() || !$response->json('access_token')) {
            throw new RuntimeException($this->errorMessage(__('OAuth sign-in failed'), $response->status(), $response->json()));
        }

        return $this->tokens[$key] = (string) $response->json('access_token');
    }

    private function selectFolder(mixed $stream, array $settings): void
    {
        $folder = trim((string) ($settings['folder'] ?? 'inbox')) ?: 'inbox';
        $folder = strcasecmp($folder, 'inbox') === 0 ? 'INBOX' : $folder;

        $this->command($stream, 'SELECT ' . $this->quote($folder));
    }

    private function searchUnseen(mixed $stream): array
    {
        $result = $this->command($stream, 'UID SEARCH UNSEEN');
        $uids = [];

        foreach ($result['lines'] as $line) {
            if (preg_match('/^\*\s+SEARCH\b(.*)$/i', $line, $matches)) {
                foreach (preg_split('/\s+/', trim($matches[1])) ?: [] as $uid) {
                    if (ctype_digit($uid)) {
                        $uids[] = (int) $uid;
                    }
                }
            }
        }

        return $uids;
    }

    private function fetchRaw(mixed $stream, int $uid): array
    {
        $result = $this->command($stream, 'UID FETCH ' . $uid . ' (UID INTERNALDATE BODY.PEEK[])');
        $raw = (string) ($result['literals'][0] ?? '');
        if ($raw === '' || strlen($raw) > self::MAX_MESSAGE_BYTES) {
            return ['', null];
        }

        $internalDate = null;
        foreach ($result['lines'] as $line) {
            if (preg_match('/INTERNALDATE\s+"([^"]+)"/i', $line, $matches)) {
                $timestamp = strtotime($matches[1]);
                if ($timestamp !== false) {
                    $internalDate = date('c', $timestamp);
                }
                break;
            }
        }

        return [$raw, $internalDate];
    }

    private function parseMessage(string $raw, string $uid, ?string $internalDate): array
    {
        $entity = $this->parseEntity($raw);
        $headers = $entity['headers'];
        [$fromEmail, $fromName] = $this->parseAddress($this->header($headers, 'From'));

        $body = '';
        $htmlBody = null;
        $textBody = null;
        $attachments = [];

        foreach ($this->leafParts($raw) as $part) {
            if ($part['is_attachment']) {
                $content = $part['content'];
                if ($content === '' || strlen($content) > 15 * 1024 * 1024) {
                    continue;
                }
                $attachments[] = [
                    'name' => $part['filename'] ?: 'attachment',
                    'content_type' => $part['content_type'],
                    'size' => strlen($content),
                    'content_bytes' => base64_encode($content),
                ];
                continue;
            }

            if ($htmlBody === null && str_starts_with($part['content_type'], 'text/html')) {
                $htmlBody = $part['content'];
            } elseif ($textBody === null && str_starts_with($part['content_type'], 'text/plain')) {
                $textBody = $part['content'];
            }
        }
        $body = $htmlBody ?? $textBody ?? '';

        $preview = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($body))), 500, '');

        $receivedAt = $internalDate;
        if (!$receivedAt) {
            $dateHeader = $this->header($headers, 'Date');
            $timestamp = $dateHeader !== '' ? strtotime($dateHeader) : false;
            $receivedAt = $timestamp !== false ? date('c', $timestamp) : null;
        }

        return [
            'id' => $uid,
            'internet_message_id' => trim($this->header($headers, 'Message-ID'), '<>') ?: null,
            'subject' => $this->decodeHeader($this->header($headers, 'Subject')),
            'from_email' => $fromEmail,
            'from_name' => $this->decodeHeader($fromName),
            'received_at' => $receivedAt,
            'body' => $body,
            'preview' => $preview,
            'attachments' => $attachments,
            'web_link' => null,
        ];
    }

    /** Split a raw message into its headers and body. */
    private function parseEntity(string $raw): array
    {
        if (preg_match('/\r?\n\r?\n/', $raw, $matches, PREG_OFFSET_CAPTURE)) {
            $position = $matches[0][1];

            return [
                'headers' => $this->parseHeaders(substr($raw, 0, $position)),
                'body' => substr($raw, $position + strlen($matches[0][0])),
            ];
        }

        return ['headers' => $this->parseHeaders($raw), 'body' => ''];
    }

    private function parseHeaders(string $block): array
    {
        $headers = [];
        $last = null;

        foreach (preg_split('/\r\n|\n|\r/', $block) ?: [] as $line) {
            if ($line === '') {
                $last = null;
                continue;
            }

            if (($line[0] === ' ' || $line[0] === "\t") && $last !== null) {
                $headers[$last] = trim($headers[$last] . ' ' . trim($line));
                continue;
            }

            $position = strpos($line, ':');
            if ($position === false) {
                continue;
            }

            $name = strtolower(trim(substr($line, 0, $position)));
            $value = trim(substr($line, $position + 1));
            if ($name === '') {
                continue;
            }

            $headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . $value : $value;
            $last = $name;
        }

        return $headers;
    }

    private function header(array $headers, string $name, string $default = ''): string
    {
        return (string) ($headers[strtolower($name)] ?? $default);
    }

    /** @return array<int, array{content_type:string, content:string, is_attachment:bool, filename:string}> */
    private function leafParts(string $raw): array
    {
        $entity = $this->parseEntity($raw);
        [$contentType, $params] = $this->parseContentType($this->header($entity['headers'], 'Content-Type', 'text/plain'));

        if (str_starts_with($contentType, 'multipart/') && filled($params['boundary'] ?? null)) {
            $parts = [];
            $chunks = explode('--' . $params['boundary'], $entity['body']);
            array_shift($chunks);

            foreach ($chunks as $chunk) {
                if (str_starts_with($chunk, '--')) {
                    break;
                }
                $chunk = preg_replace('/^\r?\n/', '', $chunk, 1);
                $chunk = preg_replace('/\r?\n$/', '', $chunk, 1);
                if (trim((string) $chunk) === '') {
                    continue;
                }
                $parts = array_merge($parts, $this->leafParts((string) $chunk));
            }

            return $parts;
        }

        $disposition = strtolower($this->header($entity['headers'], 'Content-Disposition'));
        $filename = $this->attachmentFilename($disposition, $params);
        $isAttachment = str_starts_with($disposition, 'attachment')
            || ($filename !== '' && !str_starts_with($contentType, 'text/'));

        $content = $this->decodeTransfer(
            $entity['body'],
            strtolower($this->header($entity['headers'], 'Content-Transfer-Encoding'))
        );
        if (!$isAttachment) {
            $content = $this->convertCharset($content, $params['charset'] ?? null);
        }

        return [[
            'content_type' => $contentType,
            'content' => $content,
            'is_attachment' => $isAttachment,
            'filename' => $filename,
        ]];
    }

    private function parseContentType(string $value): array
    {
        $chunks = array_map('trim', explode(';', $value));
        $type = strtolower((string) array_shift($chunks)) ?: 'text/plain';
        $params = [];

        foreach ($chunks as $chunk) {
            if (!str_contains($chunk, '=')) {
                continue;
            }
            [$key, $param] = explode('=', $chunk, 2);
            $params[strtolower(trim($key))] = trim(trim($param), '"');
        }

        return [$type, $params];
    }

    private function attachmentFilename(string $disposition, array $params): string
    {
        $filename = '';

        if (preg_match('/filename\*\s*=\s*([^;]+)/i', $disposition, $matches)) {
            $value = trim($matches[1], '"');
            if (str_contains($value, "''")) {
                [$charset, , $encoded] = explode("''", $value, 3);
                $filename = $this->convertCharset(rawurldecode($encoded), $charset ?: null);
            } else {
                $filename = rawurldecode($value);
            }
        } elseif (preg_match('/filename\s*=\s*([^;]+)/i', $disposition, $matches)) {
            $filename = trim($matches[1], '"');
        } elseif (!empty($params['name'])) {
            $filename = $params['name'];
        }

        return $this->decodeHeader($filename);
    }

    private function decodeTransfer(string $body, string $encoding): string
    {
        if ($encoding === 'base64') {
            $decoded = base64_decode($body, true);

            return $decoded !== false ? $decoded : (string) base64_decode($body);
        }

        if ($encoding === 'quoted-printable') {
            return quoted_printable_decode($body);
        }

        return $body;
    }

    private function convertCharset(string $content, ?string $charset): string
    {
        $charset = trim((string) $charset);
        if ($charset === '' || strtoupper($charset) === 'UTF-8') {
            return $content;
        }

        if (function_exists('iconv')) {
            $converted = @iconv($charset, 'UTF-8//IGNORE', $content);
            if ($converted !== false) {
                return $converted;
            }
        }

        if (function_exists('mb_convert_encoding')) {
            try {
                return mb_convert_encoding($content, 'UTF-8', $charset);
            } catch (\Throwable $e) {
                // keep the original bytes
            }
        }

        return $content;
    }

    private function parseAddress(string $from): array
    {
        $from = trim($from);
        $email = null;
        $name = '';

        if (preg_match('/<([^>]+)>/', $from, $matches)) {
            $email = trim($matches[1]);
            $name = trim(str_replace($matches[0], '', $from));
        } elseif (filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $email = $from;
        } elseif (preg_match('/[^\s<>]+@[^\s<>]+/', $from, $matches)) {
            $email = trim($matches[0], '<>');
            $name = trim(str_replace($matches[0], '', $from));
        }

        return [filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : null, $name];
    }

    private function decodeHeader(string $value): string
    {
        if (function_exists('iconv_mime_decode')) {
            $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if ($decoded !== false) {
                return $decoded;
            }
        }
        if (function_exists('mb_decode_mimeheader')) {
            return mb_decode_mimeheader($value);
        }

        return $value;
    }

    private function username(array $settings): string
    {
        $username = trim((string) ($settings['imap_username'] ?? ''));

        return $username !== '' ? $username : trim((string) ($settings['mailbox'] ?? ''));
    }

    private function command(mixed $stream, string $command): array
    {
        $tag = $this->nextTag();
        $this->write($stream, $tag . ' ' . $command . "\r\n");
        $result = $this->readResponse($stream, $tag);
        if (!$result['ok']) {
            throw new RuntimeException($this->errorText(__('IMAP command failed'), $result));
        }

        return $result;
    }

    private function readResponse(mixed $stream, string $tag, bool $auth = false): array
    {
        $lines = [];
        $literals = [];

        while (true) {
            $line = $this->readLine($stream);

            if ($auth && str_starts_with($line, '+')) {
                // XOAUTH2 failure: the server sends a challenge and waits for an empty response.
                $this->write($stream, "\r\n");
                $lines[] = $line;
                continue;
            }

            $lines[] = $line;

            if (preg_match('/\{(\d+)\}$/', $line, $matches)) {
                $literals[] = $this->readBytes($stream, (int) $matches[1]);
            }

            if (str_starts_with($line, $tag . ' ')) {
                $status = strtoupper(substr($line, strlen($tag) + 1, 3));

                return [
                    'ok' => $status === 'OK',
                    'status' => $status,
                    'lines' => $lines,
                    'literals' => $literals,
                    'message' => $line,
                ];
            }
        }
    }

    private function readLine(mixed $stream): string
    {
        $line = fgets($stream);
        if ($line === false) {
            $this->throwReadError($stream);
        }

        return rtrim($line, "\r\n");
    }

    private function readBytes(mixed $stream, int $length): string
    {
        $data = '';
        $deadline = time() + self::TIMEOUT;

        while (strlen($data) < $length) {
            $chunk = fread($stream, min(8192, $length - strlen($data)));
            if ($chunk === false || $chunk === '') {
                if (feof($stream) || time() > $deadline) {
                    $this->throwReadError($stream);
                }
                usleep(1000);
                continue;
            }
            $data .= $chunk;
        }

        return $data;
    }

    private function throwReadError(mixed $stream): never
    {
        $meta = stream_get_meta_data($stream);
        if (!empty($meta['timed_out'])) {
            throw new RuntimeException(__('IMAP read timed out.'));
        }

        throw new RuntimeException(__('The IMAP connection was closed.'));
    }

    private function write(mixed $stream, string $data): void
    {
        $written = fwrite($stream, $data);
        if ($written === false || $written < strlen($data)) {
            throw new RuntimeException(__('Could not write to the IMAP connection.'));
        }
    }

    private function logout(mixed $stream): void
    {
        try {
            $this->command($stream, 'LOGOUT');
        } catch (\Throwable $e) {
            // the connection may already be closed
        }
        $this->close($stream);
    }

    private function close(mixed $stream): void
    {
        if (is_resource($stream)) {
            @fclose($stream);
        }
    }

    private function nextTag(): string
    {
        return 'A' . str_pad((string) ++$this->tag, 4, '0', STR_PAD_LEFT);
    }

    private function quote(string $value): string
    {
        $value = str_replace(["\r", "\n"], '', $value);

        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    private function errorText(string $prefix, array $result): string
    {
        $line = trim((string) ($result['message'] ?? ''));
        $line = preg_replace('/^A\d+\s+(OK|NO|BAD)\s*/i', '', $line);

        return trim($prefix . ($line !== '' ? ': ' . Str::limit($line, 300) : ''));
    }

    private function errorMessage(string $prefix, int $status, mixed $body): string
    {
        $message = is_array($body)
            ? ($body['error_description'] ?? $body['error'] ?? $body['message'] ?? null)
            : null;
        if (is_array($message)) {
            $message = json_encode($message);
        }
        if (!$message && is_string($body) && $body !== '') {
            $message = $body;
        }

        return trim($prefix . ' (HTTP ' . $status . ')' . ($message ? ': ' . Str::limit(strip_tags((string) $message), 300) : ''));
    }
}

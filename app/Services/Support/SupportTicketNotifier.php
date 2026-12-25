<?php

namespace App\Services\Support;

use App\Models\Admin\Setting;
use App\Models\Support\SupportTicket;
use App\Services\Mail\EmailQueueService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Sends a new ticket on to the support team: an email to services.support.email (through the email queue, screenshot and images attached)
 * a Slack message (SlackAlert 'tickets' channel) and a Crisp conversation (REST API, plugin token). Neither may stop the ticket from being saved: failures are logged on the ticket.
 */
class SupportTicketNotifier
{
    private const CRISP_API = 'https://api.crisp.chat/v1/website/';

    public function __construct(private EmailQueueService $mail)
    {
    }

    /** Company / user names for a stored ticket (Admin resends to Crisp); load company and user first. */
    public static function contextFor(SupportTicket $ticket): array
    {
        return [
            'company' => $ticket->company?->name ?: ('#' . $ticket->company_id),
            'user' => $ticket->user?->name ?: ('#' . $ticket->user_id),
            'email' => (string) $ticket->user?->email,
        ];
    }

    public function email(SupportTicket $ticket, array $context): void
    {
        try {
            $attachments = [];
            foreach ($ticket->imagePaths() as $i => $path) {
                if (!Storage::disk('local')->exists($path)) {
                    continue;
                }
                $label = $path === $ticket->screenshot_path ? 'screenshot' : 'image-' . ($i + ($ticket->screenshot_path ? 0 : 1));
                $attachments[] = [
                    'path' => Storage::disk('local')->path($path),
                    'name' => $ticket->number . '-' . $label . '.' . pathinfo($path, PATHINFO_EXTENSION),
                    'mime' => Storage::disk('local')->mimeType($path),
                ];
            }

            $email = $this->mail->enqueue(
                config('services.support.email'),
                '[' . $ticket->number . '] ' . SupportTicket::TYPES[$ticket->type] . ': ' . $ticket->title . ' - ' . $context['company'],
                'emails.support.ticket',
                ['ticket' => $this->payload($ticket, $context)],
                [
                    'type' => 'support-ticket',
                    'company_id' => $ticket->company_id,
                    'related_type' => SupportTicket::class,
                    'related_id' => $ticket->id,
                    'attachments' => $attachments ?: null,
                    'from_name' => 'Flikma Support Ticket',
                ]
            );
            $ticket->forceFill(['email_queue_id' => $email->id])->save();
        } catch (\Throwable $e) {
            Log::error('Support ticket ' . $ticket->id . ': email not queued: ' . $e->getMessage());
        }
    }

    /** Posts to the Slack "Support tickets" channel (Admin > Settings > Slack alerts), after the response. */
    public function slack(SupportTicket $ticket, array $context): void
    {
        \App\Services\SlackAlert::newTicket($ticket, $context, $this->payload($ticket, $context)['image_urls']);
    }

    /** Opens a Crisp conversation as the user, with the company, page and image links on it. */
    public function crisp(SupportTicket $ticket, array $context): void
    {
        $identifier = config('services.crisp.identifier');
        $key = config('services.crisp.key');
        $websiteId = config('services.crisp.website_id') ?: (Setting::websiteChat()['crisp_website_id'] ?? '');

        if (!$identifier || !$key || !$websiteId) {
            $ticket->forceFill(['crisp_status' => 'skipped', 'crisp_error' => 'Crisp is not set up (CRISP_IDENTIFIER / CRISP_KEY / website id).'])->save();
            return;
        }

        try {
            $http = fn () => Http::withBasicAuth($identifier, $key)->withHeaders(['X-Crisp-Tier' => 'plugin'])->acceptJson()->timeout(10);
            $base = self::CRISP_API . $websiteId . '/conversation';

            $sessionId = $http()->post($base)->throw()->json('data.session_id');
            if (!$sessionId) {
                throw new \RuntimeException('Crisp returned no session id.');
            }

            $data = $this->payload($ticket, $context);
            $http()->patch($base . '/' . $sessionId . '/meta', array_filter([
                'nickname' => $context['user'] . ' (' . $context['company'] . ')',
                'email' => filter_var($context['email'], FILTER_VALIDATE_EMAIL) ? $context['email'] : null,
                'subject' => '[' . $ticket->number . '] ' . $ticket->title,
                'segments' => ['ticket', $ticket->type],
                'data' => array_filter([
                    'ticket' => $ticket->number,
                    'company' => $context['company'],
                    'company_id' => (string) $ticket->company_id,
                    'page' => mb_substr((string) $ticket->page_url, 0, 255),
                ]),
            ]))->throw();

            $lines = [
                SupportTicket::TYPES[$ticket->type] . ' ' . $ticket->number . ': ' . $ticket->title,
                '',
                $ticket->description,
                '',
                'Company: ' . $context['company'] . ' (#' . $ticket->company_id . ')',
                'User: ' . $context['user'] . ($context['email'] ? ' <' . $context['email'] . '>' : ''),
                'Page: ' . $ticket->page_url,
            ];
            foreach (array_slice($data['errors'], 0, 5) as $err) {
                $lines[] = 'Error: ' . $err;
            }
            foreach ($data['image_urls'] as $label => $url) {
                $lines[] = $label . ': ' . $url;
            }

            $http()->post($base . '/' . $sessionId . '/message', [
                'type' => 'text',
                'from' => 'user',
                'origin' => 'urn:flikma:ticket:0',
                'content' => implode("\n", $lines),
            ])->throw();

            $ticket->forceFill(['crisp_session_id' => $sessionId, 'crisp_status' => 'sent', 'crisp_error' => null])->save();
        } catch (\Throwable $e) {
            Log::error('Support ticket ' . $ticket->id . ': Crisp failed: ' . $e->getMessage());
            $ticket->forceFill(['crisp_status' => 'failed', 'crisp_error' => mb_substr($e->getMessage(), 0, 500)])->save();
        }
    }

    /** Plain values for the email view (stored as JSON in the queue) and the Crisp message. */
    private function payload(SupportTicket $ticket, array $context): array
    {
        return [
            'number' => $ticket->number,
            'type' => SupportTicket::TYPES[$ticket->type],
            'title' => $ticket->title,
            'description' => $ticket->description,
            'company' => $context['company'],
            'company_id' => $ticket->company_id,
            'user' => $context['user'],
            'email' => $context['email'],
            'page_url' => $ticket->page_url,
            'page_title' => $ticket->page_title,
            'errors' => array_values(array_map(
                fn ($e) => trim(($e['kind'] ?? '') . ': ' . ($e['message'] ?? '')),
                $ticket->error_details ?? []
            )),
            'user_agent' => $ticket->user_agent,
            'image_urls' => $this->imageUrls($ticket),
            'raised_at' => $ticket->created_at?->format('d M Y, h:i A'),
        ];
    }

    /** Signed links (60 days) to the screenshot and each added image, keyed by a label: Screenshot, Image 1, Image 2 ... */
    private function imageUrls(SupportTicket $ticket): array
    {
        $urls = [];
        foreach ($ticket->imagePaths() as $n => $path) {
            $label = $path === $ticket->screenshot_path ? 'Screenshot' : 'Image ' . ($n + ($ticket->screenshot_path ? 0 : 1));
            $urls[$label] = URL::temporarySignedRoute('support-tickets.screenshot', now()->addDays(60), ['ticket' => $ticket->id, 'n' => $n]);
        }

        return $urls;
    }
}

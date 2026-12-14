<?php

namespace App\Modules\WhatsApp\Infrastructure;

use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppNotConfiguredException;
use App\Modules\WhatsApp\Domain\Exceptions\WhatsAppRequestFailedException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * One WhatsApp number through 360dialog's Cloud API proxy
 * (https://waba-v2.360dialog.io). Same message payloads as Meta's Cloud API,
 * but authenticated with the number's own `D360-API-KEY` and without the
 * phone-number id in the path. Used for "coexistence" numbers that stay on
 * the WhatsApp Business app on the phone.
 *
 * Webhooks from 360dialog carry no Meta signature: they are authenticated by
 * the secret token in their URL (see Dialog360WebhookController).
 */
class Dialog360Gateway implements WhatsAppGateway
{
    public const BASE_URL = 'https://waba-v2.360dialog.io';

    public function __construct(
        private readonly ?string $apiKey,
        private readonly ?string $phoneNumber = null,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function canReceiveWebhooks(): bool
    {
        return $this->isConfigured();
    }

    public function phoneNumberId(): ?string
    {
        return filled($this->phoneNumber) ? $this->phoneNumber : null;
    }

    public function using(?string $phoneNumberId): static
    {
        return $this; // one key = one number
    }

    public function verifyToken(): ?string
    {
        return null;
    }

    public function validSignature(string $rawBody, ?string $signatureHeader): bool
    {
        return false;
    }

    public function sendText(string $toWaId, string $body): array
    {
        return $this->sendMessage([
            'to' => $toWaId,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $body],
        ]);
    }

    public function sendTemplate(string $toWaId, string $name, string $language, array $bodyParams = []): array
    {
        $template = ['name' => $name, 'language' => ['code' => $language]];

        if ($bodyParams !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(fn (string $value) => ['type' => 'text', 'text' => $value], array_values($bodyParams)),
            ]];
        }

        return $this->sendMessage(['to' => $toWaId, 'type' => 'template', 'template' => $template]);
    }

    public function sendInteractive(string $toWaId, array $interactive): array
    {
        return $this->sendMessage(['to' => $toWaId, 'type' => 'interactive', 'interactive' => $interactive]);
    }

    public function sendMedia(string $toWaId, string $kind, string $link, ?string $caption = null): array
    {
        $type = $kind === 'video' ? 'video' : 'image';
        $media = ['link' => $link];
        if (filled($caption)) {
            $media['caption'] = $caption;
        }

        return $this->sendMessage(['to' => $toWaId, 'type' => $type, $type => $media]);
    }

    public function sendVoice(string $toWaId, string $link): array
    {
        return $this->sendMessage(['to' => $toWaId, 'type' => 'audio', 'audio' => ['link' => $link, 'voice' => true]]);
    }

    public function sendDocument(string $toWaId, string $link, string $filename, ?string $caption = null): array
    {
        return $this->sendMessage(['to' => $toWaId, 'type' => 'document', 'document' => array_filter(['link' => $link, 'filename' => $filename, 'caption' => filled($caption) ? $caption : null])]);
    }

    public function markRead(string $waMessageId): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        try {
            $this->send(fn (PendingRequest $http) => $http->post($this->url('messages'), [
                'messaging_product' => 'whatsapp',
                'status' => 'read',
                'message_id' => $waMessageId,
            ]), 'mark_read');
        } catch (WhatsAppRequestFailedException) {
            // Cosmetic, already logged.
        }
    }

    public function downloadMedia(string $mediaId): array
    {
        $this->ensureConfigured();

        $meta = $this->send(fn (PendingRequest $http) => $http->get($this->url($mediaId)), 'media_lookup')->json();
        $url = $meta['url'] ?? null;

        if (! is_string($url) || $url === '') {
            throw new WhatsAppRequestFailedException('Media URL missing from the 360dialog response.');
        }

        $file = $this->send(fn (PendingRequest $http) => $http->get(self::proxiedMediaUrl($url)), 'media_download');

        return [
            'content' => $file->body(),
            'mime' => (string) ($meta['mime_type'] ?? ($file->header('Content-Type') ?: 'application/octet-stream')),
        ];
    }

    /**
     * Meta's media URL (lookaside.fbsbx.com) must be fetched through
     * 360dialog's host with the API key: same path and query, new host.
     */
    public static function proxiedMediaUrl(string $url): string
    {
        $url = str_replace('\\', '', $url);
        $parts = parse_url($url);
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        return self::BASE_URL.$path;
    }

    public function listTemplates(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $response = $this->send(fn (PendingRequest $http) => $http->get($this->url('v1/configs/templates')), 'list_templates');

        return collect($response->json('waba_templates', $response->json('data', [])))
            ->filter(fn ($t) => is_array($t) && strtoupper((string) ($t['status'] ?? '')) === 'APPROVED')
            ->map(function (array $t) {
                $body = collect($t['components'] ?? [])->first(fn ($c) => strtoupper((string) ($c['type'] ?? '')) === 'BODY');
                preg_match_all('/\{\{\d+\}\}/', (string) ($body['text'] ?? ''), $matches);

                return [
                    'name' => (string) $t['name'],
                    'language' => (string) ($t['language'] ?? ''),
                    'status' => 'APPROVED',
                    'body_params' => count(array_unique($matches[0])),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Points this number's webhook at our URL (360dialog "customer-level"
     * webhook: every message and status of the number).
     *
     * @throws WhatsAppRequestFailedException
     */
    public function configureWebhook(string $url): void
    {
        $this->ensureConfigured();
        $this->send(fn (PendingRequest $http) => $http->post($this->url('v1/configs/webhook'), ['url' => $url]), 'configure_webhook');
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array{id: string}
     */
    private function sendMessage(array $message): array
    {
        $this->ensureConfigured();

        $response = $this->send(fn (PendingRequest $http) => $http->post($this->url('messages'), [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            ...$message,
        ]), 'send_'.$message['type']);

        $id = $response->json('messages.0.id');

        if (! is_string($id) || $id === '') {
            Log::warning('whatsapp.360dialog.unexpected_response', ['operation' => 'send_'.$message['type']]);
            throw new WhatsAppRequestFailedException('360dialog accepted the request but returned no message id.');
        }

        return ['id' => $id];
    }

    /** @param callable(PendingRequest): Response $call */
    private function send(callable $call, string $operation): Response
    {
        try {
            $response = $call(Http::withHeaders(['D360-API-KEY' => (string) $this->apiKey])->acceptJson()->timeout(20));
        } catch (ConnectionException $e) {
            Log::warning('whatsapp.360dialog.connection_failed', ['operation' => $operation, 'message' => $e->getMessage()]);

            throw new WhatsAppRequestFailedException('Could not reach 360dialog.', null, $e);
        }

        if ($response->failed()) {
            $error = $response->json('error', []);
            $error = is_array($error) ? $error : ['message' => (string) $error];
            $message = (string) ($error['error_user_msg'] ?? $error['message'] ?? $response->json('meta.developer_message') ?? 'Unknown 360dialog error.');
            $code = $error['code'] ?? $response->status();

            Log::warning('whatsapp.360dialog.request_failed', [
                'operation' => $operation,
                'http_status' => $response->status(),
                'code' => $code,
                'message' => $message,
            ]);

            throw new WhatsAppRequestFailedException($message, is_int($code) || is_string($code) ? $code : null);
        }

        return $response;
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw WhatsAppNotConfiguredException::make();
        }
    }

    private function url(string $path): string
    {
        return self::BASE_URL.'/'.ltrim($path, '/');
    }
}

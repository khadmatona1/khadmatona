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
 * One WhatsApp number through YCloud (https://api.ycloud.com/v2), the BSP
 * used for "coexistence" with the WhatsApp Business app on the phone (free
 * plan, Meta's prices passed through).
 *
 * YCloud addresses a number by its E.164 phone number, not Meta's Phone
 * Number ID: for a YCloud row, whatsapp_numbers.phone_number_id holds the
 * number's digits (e.g. 212660628693) and is used as the "from".
 *
 * Inbound media comes as a YCloud download link; YCloudWebhookController
 * stores that link as the media "id", and downloadMedia() fetches it with the
 * API key (only on YCloud's own host).
 */
class YCloudGateway implements WhatsAppGateway
{
    public const BASE_URL = 'https://api.ycloud.com/v2';

    /** Events the CRM needs; the echo ones are messages typed on the phone. */
    public const EVENTS = [
        'whatsapp.inbound_message.received',
        'whatsapp.message.updated',
        'whatsapp.smb.message.echoes',
    ];

    public function __construct(
        private readonly ?string $apiKey,
        private readonly ?string $phoneDigits = null,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->apiKey) && filled($this->phoneDigits);
    }

    public function canReceiveWebhooks(): bool
    {
        return $this->isConfigured();
    }

    public function phoneNumberId(): ?string
    {
        return filled($this->phoneDigits) ? $this->phoneDigits : null;
    }

    public function using(?string $phoneNumberId): static
    {
        return $this;
    }

    public function verifyToken(): ?string
    {
        return null;
    }

    public function validSignature(string $rawBody, ?string $signatureHeader): bool
    {
        return false;
    }

    /**
     * `YCloud-Signature: t=<unix>,s=<hex>` = HMAC-SHA256("<t>.<raw body>", secret).
     */
    public static function validWebhookSignature(string $rawBody, ?string $header, ?string $secret, int $toleranceSeconds = 600): bool
    {
        if (blank($header) || blank($secret)) {
            return false;
        }

        $parts = [];
        foreach (explode(',', (string) $header) as $piece) {
            [$k, $v] = array_pad(explode('=', trim($piece), 2), 2, '');
            $parts[$k] = $v;
        }

        $t = $parts['t'] ?? '';
        $s = $parts['s'] ?? '';

        if (! ctype_digit($t) || $s === '' || abs(time() - (int) $t) > $toleranceSeconds) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $t.'.'.$rawBody, (string) $secret), strtolower($s));
    }

    public function sendText(string $toWaId, string $body): array
    {
        return $this->sendMessage($toWaId, ['type' => 'text', 'text' => ['body' => $body, 'preview_url' => false]]);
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

        return $this->sendMessage($toWaId, ['type' => 'template', 'template' => $template]);
    }

    public function sendInteractive(string $toWaId, array $interactive): array
    {
        return $this->sendMessage($toWaId, ['type' => 'interactive', 'interactive' => $interactive]);
    }

    public function sendMedia(string $toWaId, string $kind, string $link, ?string $caption = null): array
    {
        $type = $kind === 'video' ? 'video' : 'image';
        $media = ['link' => $link];
        if (filled($caption)) {
            $media['caption'] = $caption;
        }

        return $this->sendMessage($toWaId, ['type' => $type, $type => $media]);
    }

    public function sendVoice(string $toWaId, string $link): array
    {
        return $this->sendMessage($toWaId, ['type' => 'audio', 'audio' => ['link' => $link, 'voice' => true]]);
    }

    public function sendDocument(string $toWaId, string $link, string $filename, ?string $caption = null): array
    {
        return $this->sendMessage($toWaId, ['type' => 'document', 'document' => array_filter(['link' => $link, 'filename' => $filename, 'caption' => filled($caption) ? $caption : null])]);
    }

    public function markRead(string $waMessageId): void
    {
        // YCloud marks read by its own inbound id, not the wamid we keep:
        // blue ticks are cosmetic, skipped.
    }

    public function downloadMedia(string $mediaId): array
    {
        $this->ensureConfigured();

        // The "id" of a YCloud inbound media is its download link.
        $host = parse_url($mediaId, PHP_URL_HOST);
        if (! is_string($host) || ! preg_match('/(^|\.)ycloud\.com$/', $host) || parse_url($mediaId, PHP_URL_SCHEME) !== 'https') {
            throw new WhatsAppRequestFailedException('Media link is not a YCloud link.');
        }

        $file = $this->send(fn (PendingRequest $http) => $http->withOptions(['allow_redirects' => true])->get($mediaId), 'media_download');

        return [
            'content' => $file->body(),
            'mime' => (string) ($file->header('Content-Type') ?: 'application/octet-stream'),
        ];
    }

    public function listTemplates(): array
    {
        if (! filled($this->apiKey)) {
            return [];
        }

        $response = $this->send(fn (PendingRequest $http) => $http->get($this->url('whatsapp/templates'), ['limit' => 100]), 'list_templates');

        return collect($response->json('items', []))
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
            ->unique(fn ($t) => $t['name'].'|'.$t['language'])
            ->values()
            ->all();
    }

    /**
     * Creates (or updates) the webhook endpoint pointing at our URL.
     *
     * @return array{id: string, secret: ?string, events: array<int, string>}
     *
     * @throws WhatsAppRequestFailedException
     */
    public function configureWebhook(string $url, ?string $existingEndpointId = null): array
    {
        if (! filled($this->apiKey)) {
            throw WhatsAppNotConfiguredException::make();
        }

        // The phone-echo event is newer: if YCloud refuses it, keep at least messages + statuses.
        $attempts = [self::EVENTS, array_values(array_diff(self::EVENTS, ['whatsapp.smb.message.echoes']))];

        foreach ($attempts as $i => $events) {
            $body = ['url' => $url, 'enabledEvents' => $events, 'description' => 'Khadmatona CRM', 'status' => 'active'];

            try {
                if (filled($existingEndpointId)) {
                    $response = $this->send(fn (PendingRequest $http) => $http->patch($this->url('webhookEndpoints/'.rawurlencode((string) $existingEndpointId)), $body), 'update_webhook');

                    return ['id' => (string) $existingEndpointId, 'secret' => $response->json('secret'), 'events' => $events];
                }

                $response = $this->send(fn (PendingRequest $http) => $http->post($this->url('webhookEndpoints'), $body), 'create_webhook');
            } catch (WhatsAppRequestFailedException $e) {
                if ($i === 0) {
                    continue;
                }

                throw $e;
            }

            $id = $response->json('id');

            if (! is_string($id) || $id === '') {
                throw new WhatsAppRequestFailedException('YCloud created no webhook endpoint.');
            }

            return ['id' => $id, 'secret' => $response->json('secret'), 'events' => $events];
        }

        throw new WhatsAppRequestFailedException('YCloud refused the webhook endpoint.');
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array{id: string}
     */
    private function sendMessage(string $toWaId, array $message): array
    {
        $this->ensureConfigured();

        $response = $this->send(fn (PendingRequest $http) => $http->post($this->url('whatsapp/messages/sendDirectly'), [
            'from' => '+'.$this->phoneDigits,
            'to' => '+'.ltrim($toWaId, '+'),
            ...$message,
        ]), 'send_'.$message['type']);

        if (strtolower((string) $response->json('status')) === 'failed') {
            throw new WhatsAppRequestFailedException((string) ($response->json('errorMessage') ?: $response->json('errorCode') ?: 'YCloud could not send the message.'), $response->json('errorCode'));
        }

        // The wamid is what status webhooks and phone echoes refer to.
        $id = $response->json('wamid') ?: $response->json('id');

        if (! is_string($id) || $id === '') {
            Log::warning('whatsapp.ycloud.unexpected_response', ['operation' => 'send_'.$message['type']]);
            throw new WhatsAppRequestFailedException('YCloud accepted the request but returned no message id.');
        }

        return ['id' => $id];
    }

    /** @param callable(PendingRequest): Response $call */
    private function send(callable $call, string $operation): Response
    {
        try {
            $response = $call(Http::withHeaders(['X-API-Key' => (string) $this->apiKey])->acceptJson()->timeout(20));
        } catch (ConnectionException $e) {
            Log::warning('whatsapp.ycloud.connection_failed', ['operation' => $operation, 'message' => $e->getMessage()]);

            throw new WhatsAppRequestFailedException('Could not reach YCloud.', null, $e);
        }

        if ($response->failed()) {
            $error = $response->json('error', []);
            $error = is_array($error) ? $error : ['message' => (string) $error];
            $message = (string) ($error['message'] ?? $response->json('message') ?? 'Unknown YCloud error.');
            $code = $error['code'] ?? $error['status'] ?? $response->status();

            Log::warning('whatsapp.ycloud.request_failed', [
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

<?php

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Modules\WhatsApp\Application\Jobs\ProcessWhatsAppWebhook;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use App\Modules\WhatsApp\Infrastructure\YCloudGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Webhook of a number connected through YCloud. Authenticated twice: the
 * random token in the URL picks the number, and the `YCloud-Signature`
 * header (HMAC with the endpoint secret YCloud gave us) proves the sender.
 *
 * YCloud events are translated into Meta's Cloud API webhook shape so the
 * one InboundWebhookProcessor handles every provider:
 * - whatsapp.inbound_message.received -> messages
 * - whatsapp.smb.message.echoes / whatsapp.echo_message.created -> smb_message_echoes
 *   (what the commercial typed in the WhatsApp Business app on the phone)
 * - whatsapp.message.updated -> statuses
 */
class YCloudWebhookController
{
    public function __invoke(Request $request, string $token): JsonResponse
    {
        $number = WhatsAppNumber::where('provider', WhatsAppNumber::PROVIDER_YCLOUD)->where('webhook_token', $token)->first();

        if (! $number || ! hash_equals((string) $number->webhook_token, $token)) {
            Log::warning('whatsapp.ycloud.webhook_rejected', ['reason' => 'unknown_token']);

            throw new AccessDeniedHttpException;
        }

        if (filled($number->webhook_secret)
            && ! YCloudGateway::validWebhookSignature($request->getContent(), $request->header('YCloud-Signature'), $number->webhook_secret)) {
            Log::warning('whatsapp.ycloud.webhook_rejected', ['reason' => 'invalid_signature', 'number_id' => $number->id]);

            throw new AccessDeniedHttpException;
        }

        $event = $request->json()->all();
        $payload = self::toCloudApi($event, (string) $number->phone_number_id);

        $number->forceFill(['last_webhook_at' => now()])->saveQuietly();

        if ($payload !== null) {
            ProcessWhatsAppWebhook::dispatch($payload);
        }

        return response()->json(['success' => true]);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>|null Meta's webhook shape, or null for an event the CRM ignores.
     */
    public static function toCloudApi(array $event, string $phoneDigits): ?array
    {
        $type = (string) ($event['type'] ?? '');
        $digits = fn ($v) => preg_replace('/\D/', '', (string) $v);
        $value = ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $phoneDigits, 'display_phone_number' => $phoneDigits]];

        if ($type === 'whatsapp.inbound_message.received') {
            $m = $event['whatsappInboundMessage'] ?? null;
            if (! is_array($m)) {
                return null;
            }

            // Messages sent to another number of the same YCloud account are not for this one.
            if (filled($m['to'] ?? null) && $digits($m['to']) !== $phoneDigits) {
                return null;
            }

            $from = $digits($m['from'] ?? '');
            $value['contacts'] = [['wa_id' => $from, 'profile' => ['name' => $m['customerProfile']['name'] ?? null]]];
            $value['messages'] = [self::message($m, ['from' => $from])];

            return self::wrap('messages', $value);
        }

        if (in_array($type, ['whatsapp.smb.message.echoes', 'whatsapp.echo_message.created'], true)) {
            $m = $event['whatsappMessage'] ?? $event['whatsappSmbMessageEcho'] ?? $event['whatsappInboundMessage'] ?? null;
            if (! is_array($m)) {
                return null;
            }

            if (filled($m['from'] ?? null) && $digits($m['from']) !== $phoneDigits) {
                return null;
            }

            $value['message_echoes'] = [self::message($m, ['from' => $phoneDigits, 'to' => $digits($m['to'] ?? '')])];

            return self::wrap('smb_message_echoes', $value);
        }

        if ($type === 'whatsapp.message.updated') {
            $m = $event['whatsappMessage'] ?? null;
            if (! is_array($m) || blank($m['wamid'] ?? null)) {
                return null;
            }

            $status = strtolower((string) ($m['status'] ?? ''));
            $at = $m['readTime'] ?? $m['deliverTime'] ?? $m['sendTime'] ?? $m['updateTime'] ?? null;
            $value['statuses'] = [array_filter([
                'id' => (string) $m['wamid'],
                'status' => $status === 'undelivered' ? 'failed' : $status,
                'timestamp' => $at ? (string) strtotime((string) $at) : null,
                'errors' => filled($m['errorCode'] ?? null) || filled($m['errorMessage'] ?? null)
                    ? [['code' => $m['errorCode'] ?? null, 'message' => $m['errorMessage'] ?? null]]
                    : null,
            ], fn ($v) => $v !== null)];

            return self::wrap('messages', $value);
        }

        return null;
    }

    /**
     * One YCloud message in Meta's message shape (same type/text/media keys).
     *
     * @param  array<string, mixed>  $m
     * @param  array<string, string>  $extra
     * @return array<string, mixed>
     */
    private static function message(array $m, array $extra): array
    {
        $type = (string) ($m['type'] ?? 'unsupported');
        $time = $m['sendTime'] ?? $m['createTime'] ?? null;

        $raw = $extra + [
            'id' => (string) ($m['wamid'] ?? $m['id'] ?? ''),
            'timestamp' => $time ? (string) strtotime((string) $time) : (string) time(),
            'type' => $type,
        ];

        if ($type === 'text') {
            $raw['text'] = ['body' => $m['text']['body'] ?? $m['body'] ?? null];
        }

        if (in_array($type, ['image', 'video', 'audio', 'document', 'sticker'], true) && is_array($m[$type] ?? null)) {
            $media = $m[$type];
            // The download link stands in for Meta's media id (see YCloudGateway::downloadMedia).
            $raw[$type] = array_filter([
                'id' => $media['link'] ?? null,
                'mime_type' => $media['mime_type'] ?? null,
                'caption' => $media['caption'] ?? null,
                'filename' => $media['filename'] ?? null,
            ], fn ($v) => $v !== null);
        }

        foreach (['location', 'button', 'interactive', 'reaction', 'contacts', 'referral', 'context'] as $key) {
            if (isset($m[$key]) && is_array($m[$key])) {
                $raw[$key] = $m[$key];
            }
        }

        // YCloud's context names the replied-to message "id" or "message_id".
        if (isset($raw['context']) && ! isset($raw['context']['id']) && isset($raw['context']['message_id'])) {
            $raw['context']['id'] = $raw['context']['message_id'];
        }

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private static function wrap(string $field, array $value): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => 'ycloud', 'changes' => [['field' => $field, 'value' => $value]]]]];
    }
}

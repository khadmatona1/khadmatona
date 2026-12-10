<?php

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Modules\WhatsApp\Application\Jobs\ProcessWhatsAppWebhook;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Webhook of a number connected through 360dialog. 360dialog doesn't sign
 * deliveries with Meta's app secret, so the long random token in the URL
 * (one per number, never shown to commercials) is what authenticates it.
 * The payload is Meta's Cloud API format, processed like Meta's own webhook.
 */
class Dialog360WebhookController
{
    public function __invoke(Request $request, string $token): JsonResponse
    {
        $number = strlen($token) >= 32
            ? WhatsAppNumber::where('provider', WhatsAppNumber::PROVIDER_360DIALOG)->where('webhook_token', $token)->first()
            : null;

        if (! $number || ! hash_equals((string) $number->webhook_token, $token)) {
            Log::warning('whatsapp.360dialog.webhook_rejected', ['reason' => 'unknown_token']);

            throw new AccessDeniedHttpException;
        }

        $payload = $request->json()->all();
        $this->learnNumber($number, $payload);

        ProcessWhatsAppWebhook::dispatch($payload);

        return response()->json(['success' => true]);
    }

    /**
     * The first delivery tells us Meta's Phone Number ID (and the display
     * number) of the 360dialog number: routing and replies rely on it.
     *
     * @param  array<string, mixed>  $payload
     */
    private function learnNumber(WhatsAppNumber $number, array $payload): void
    {
        $metadata = $payload['entry'][0]['changes'][0]['value']['metadata'] ?? [];
        $phoneNumberId = is_array($metadata) ? (string) ($metadata['phone_number_id'] ?? '') : '';
        $updates = ['last_webhook_at' => now()];

        if ($phoneNumberId !== '' && preg_match('/^\d{6,30}$/', $phoneNumberId) && $number->phone_number_id !== $phoneNumberId) {
            if ($number->phone_number_id === null) {
                $updates['phone_number_id'] = $phoneNumberId;
            } else {
                Log::warning('whatsapp.360dialog.phone_number_id_mismatch', ['number_id' => $number->id]);
            }
        }

        if (blank($number->display_phone) && filled($metadata['display_phone_number'] ?? null)) {
            $updates['display_phone'] = substr((string) $metadata['display_phone_number'], 0, 32);
        }

        try {
            $number->forceFill($updates)->save();
        } catch (UniqueConstraintViolationException) {
            Log::warning('whatsapp.360dialog.phone_number_id_taken', ['number_id' => $number->id]);
            $number->forceFill(['last_webhook_at' => now()])->saveQuietly();
        }
    }
}

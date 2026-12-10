<?php

namespace App\Modules\WhatsApp\Infrastructure;

use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use Illuminate\Support\Facades\Schema;

/**
 * The gateway the module uses: picks, per business number, who carries the
 * message.
 *
 * - A number saved in whatsapp_numbers with provider "360dialog" goes through
 *   360dialog with that number's own API key.
 * - Anything else goes through Meta's Cloud API (MetaCloudApiGateway, the
 *   WHATSAPP_* env config).
 * - With no number given (a new conversation, a template list) the default is
 *   the Meta number when it is configured, else the first 360dialog number.
 */
class RoutingWhatsAppGateway implements WhatsAppGateway
{
    private ?string $sender = null;

    private ?bool $hasProviderColumn = null;

    public function __construct(private readonly MetaCloudApiGateway $meta) {}

    public function isConfigured(): bool
    {
        return $this->meta->isConfigured() || $this->firstDialog360() !== null;
    }

    public function canReceiveWebhooks(): bool
    {
        return $this->meta->canReceiveWebhooks()
            || ($this->hasNumbersTable() && WhatsAppNumber::dialog360()->whereNotNull('webhook_configured_at')->exists());
    }

    public function phoneNumberId(): ?string
    {
        if ($this->sender !== null) {
            return $this->sender;
        }

        return $this->meta->phoneNumberId() ?? $this->firstDialog360()?->phone_number_id;
    }

    public function using(?string $phoneNumberId): static
    {
        $copy = clone $this;
        $copy->sender = filled($phoneNumberId) ? $phoneNumberId : null;

        return $copy;
    }

    /** The real gateway for the current sender. */
    public function target(): WhatsAppGateway
    {
        if ($this->sender !== null) {
            $number = $this->dialog360For($this->sender);

            return $number ? self::forNumber($number) : $this->meta->using($this->sender);
        }

        if ($this->meta->isConfigured()) {
            return $this->meta;
        }

        $first = $this->firstDialog360();

        return $first ? self::forNumber($first) : $this->meta;
    }

    public static function forNumber(WhatsAppNumber $number): Dialog360Gateway
    {
        return new Dialog360Gateway($number->api_key, $number->phone_number_id);
    }

    public function verifyToken(): ?string
    {
        return $this->meta->verifyToken();
    }

    public function validSignature(string $rawBody, ?string $signatureHeader): bool
    {
        return $this->meta->validSignature($rawBody, $signatureHeader);
    }

    public function sendText(string $toWaId, string $body): array
    {
        return $this->target()->sendText($toWaId, $body);
    }

    public function sendTemplate(string $toWaId, string $name, string $language, array $bodyParams = []): array
    {
        return $this->target()->sendTemplate($toWaId, $name, $language, $bodyParams);
    }

    public function sendMedia(string $toWaId, string $kind, string $link, ?string $caption = null): array
    {
        return $this->target()->sendMedia($toWaId, $kind, $link, $caption);
    }

    public function markRead(string $waMessageId): void
    {
        $this->target()->markRead($waMessageId);
    }

    public function downloadMedia(string $mediaId): array
    {
        return $this->target()->downloadMedia($mediaId);
    }

    public function listTemplates(): array
    {
        return $this->target()->listTemplates();
    }

    private function dialog360For(string $phoneNumberId): ?WhatsAppNumber
    {
        if (! $this->hasNumbersTable()) {
            return null;
        }

        return WhatsAppNumber::dialog360()->where('phone_number_id', $phoneNumberId)->first();
    }

    private function firstDialog360(): ?WhatsAppNumber
    {
        if (! $this->hasNumbersTable()) {
            return null;
        }

        return WhatsAppNumber::dialog360()->orderBy('id')->first();
    }

    /** Before the provider migration has run (deploy window), behave like Meta only. */
    private function hasNumbersTable(): bool
    {
        return $this->hasProviderColumn ??= Schema::hasColumn('whatsapp_numbers', 'provider');
    }
}

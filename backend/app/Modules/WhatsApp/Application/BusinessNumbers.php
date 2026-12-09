<?php

namespace App\Modules\WhatsApp\Application;

use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;

/**
 * Which WhatsApp Business numbers are ours: the configured default
 * (WHATSAPP_PHONE_NUMBER_ID) plus every number linked to a commercial in
 * whatsapp_numbers, all reachable with the same system-user token.
 */
class BusinessNumbers
{
    public function __construct(private readonly WhatsAppGateway $gateway) {}

    public function isKnown(?string $phoneNumberId): bool
    {
        if (! filled($phoneNumberId)) {
            return false;
        }

        return $phoneNumberId === $this->gateway->phoneNumberId()
            || WhatsAppNumber::where('phone_number_id', $phoneNumberId)->exists();
    }

    /** The commercial who answers on that number, if one is linked. */
    public function ownerOf(?string $phoneNumberId): ?int
    {
        if (! filled($phoneNumberId)) {
            return null;
        }

        $userId = WhatsAppNumber::where('phone_number_id', $phoneNumberId)->value('user_id');

        return $userId !== null ? (int) $userId : null;
    }

    /** The number a user writes from when they start a conversation: their own, else the default. */
    public function numberOf(?int $userId): ?string
    {
        $own = $userId !== null ? WhatsAppNumber::where('user_id', $userId)->orderBy('id')->value('phone_number_id') : null;

        return $own ?: $this->gateway->phoneNumberId();
    }
}

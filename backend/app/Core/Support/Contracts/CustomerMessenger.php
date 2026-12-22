<?php

namespace App\Core\Support\Contracts;

/** Sends one automatic WhatsApp message to a customer, without the caller knowing the provider. */
interface CustomerMessenger
{
    public const SENT = 'sent';

    /** The customer hasn't written in the last 24h and no approved template can be used. */
    public const WINDOW_CLOSED = 'window_closed';

    public const NOT_CONFIGURED = 'not_configured';

    public const INVALID_PHONE = 'invalid_phone';

    public const FAILED = 'failed';

    /**
     * Free text while the customer's 24h window is open, else the approved
     * template when one is given. Never throws for a delivery problem.
     *
     * @param  array{name: string, language: string, params: array<int, string>}|null  $template
     * @return self::* What happened.
     */
    public function send(string $phone, string $customerName, string $text, ?array $template = null): string;
}

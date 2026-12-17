<?php

namespace App\Modules\WhatsApp\Domain\Support;

/**
 * Which property a client's WhatsApp message is about: the site's WhatsApp
 * buttons put "BIEN: <id>" and the property's link (…/properties/<id>) in the
 * prefilled message, and a client may also paste a property link themselves.
 */
final class PropertyReference
{
    public static function detect(?string ...$texts): ?int
    {
        foreach ($texts as $text) {
            if ($text === null || $text === '') {
                continue;
            }
            if (preg_match('/\bBIEN\s*[:#]\s*(\d{1,10})\b/iu', $text, $m)
                || preg_match('~/properties/(\d{1,10})\b~i', $text, $m)) {
                return (int) $m[1] ?: null;
            }
        }

        return null;
    }
}

<?php

namespace App\Modules\WhatsApp\Domain\Support;

/**
 * Where a WhatsApp lead came from, so the CRM can show and separate them.
 *
 * - meta: a Click-to-WhatsApp ad (Meta attaches a "referral" to the first
 *   message) or a message tagged REF: META / FB / IG.
 * - google, tiktok, site: the prefilled message of our tracking links
 *   ("REF: GG" from /wa-google, "REF: TT" from /wa-tiktok, "REF: SITE" from
 *   the site's WhatsApp button).
 * - direct: none of these (wrote to the number directly, or unknown).
 */
final class LeadSource
{
    public const SOURCES = ['meta', 'google', 'tiktok', 'site', 'direct'];

    /** @param  array<string, mixed>|null  $referral */
    public static function detect(?string $body, ?array $referral = null): string
    {
        if (is_array($referral) && $referral !== []) {
            return 'meta';
        }

        if ($body !== null && preg_match('/REF\s*:\s*([A-Z]+)/i', $body, $m)) {
            return match (strtoupper($m[1])) {
                'GG', 'GOOGLE', 'YT', 'YOUTUBE' => 'google',
                'SITE', 'WEB' => 'site',
                'TT', 'TIKTOK' => 'tiktok',
                'META', 'FB', 'IG' => 'meta',
                default => 'direct',
            };
        }

        return 'direct';
    }
}

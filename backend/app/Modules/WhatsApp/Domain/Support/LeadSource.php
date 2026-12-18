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
 * - team: our team wrote first (from the phone app or the CRM): a contact
 *   we reached out to, not an inbound lead.
 * - direct: none of these (wrote to the number directly, or unknown).
 */
final class LeadSource
{
    public const SOURCES = ['meta', 'google', 'tiktok', 'site', 'team', 'direct'];

    /** Sources a later ad or tracked link may replace (they say nothing about an ad). */
    public const WEAK = ['direct', 'team'];

    /**
     * The message WhatsApp prefills when someone taps a Meta ad or a Facebook /
     * Instagram post or listing. Kept when Meta sends no referral (e.g. a
     * boosted post, an organic post's WhatsApp button, Marketplace).
     */
    private const META_GREETINGS = [
        '/can i get more info(rmation)? on this/i',
        '/puis-je en savoir plus (à|a) ce sujet/iu',
        '/je vous contacte (à|a) propos de cette annonce/iu',
        '/هل يمكنني الحصول على مزيد من المعلومات/u',
        '/me (puedes|podr(í|i)as) dar m(á|a)s informaci(ó|o)n/iu',
    ];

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

        if ($body !== null) {
            foreach (self::META_GREETINGS as $pattern) {
                if (preg_match($pattern, $body)) {
                    return 'meta';
                }
            }
        }

        return 'direct';
    }
}

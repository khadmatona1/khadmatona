<?php

namespace App\Modules\WhatsApp\Application\Agent;

/**
 * Spellings that make the ElevenLabs voice say Darija real-estate words the
 * Moroccan way (chosen by ear by the owner). Only the audio changes; the CRM
 * keeps the text as written.
 */
class SpokenDarija
{
    /** Written word => spelling sent to the voice. Longer forms first. */
    private const WORDS = [
        'للكرا' => 'للكْراء',
        'الكرا' => 'الكْراء',
        'لكرا' => 'لكْراء',
        'كرا' => 'كْراء',
        'للشرا' => 'للشّراء',
        'الشرا' => 'الشّراء',
        'لشرا' => 'لشّراء',
        'شرا' => 'شّراء',
    ];

    public static function forVoice(string $text): string
    {
        foreach (self::WORDS as $written => $spoken) {
            // Whole words only: not inside كراتي, شراب...
            $text = (string) preg_replace('/(?<![\p{L}\p{Mn}])'.preg_quote($written, '/').'(?![\p{L}\p{Mn}])/u', $spoken, $text);
        }

        return $text;
    }
}

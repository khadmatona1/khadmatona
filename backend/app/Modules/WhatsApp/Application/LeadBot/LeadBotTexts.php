<?php

namespace App\Modules\WhatsApp\Application\LeadBot;

use App\Modules\WhatsApp\Domain\Models\BotSettings;

/**
 * The texts the lead bot sends, editable by the owner from the dashboard.
 * Each falls back to its LeadBotScript default when not changed (or emptied).
 * `{name}` in a thank-you text is replaced by the customer's name.
 */
class LeadBotTexts
{
    /** Shown in this order on the dashboard page. key => [label, help, default] */
    public const EDITABLE = [
        'welcome' => ['Message de bienvenue', 'Premier message à un nouveau client, avec les boutons نشري / نكري / نبيع.', LeadBotScript::WELCOME],
        'ask_type' => ['Question : type de bien', 'Achat ou location.', LeadBotScript::ASK_TYPE],
        'ask_type_sell' => ['Question : type de bien (vente)', 'Quand le client veut vendre.', LeadBotScript::ASK_TYPE_SELL],
        'ask_zone' => ['Question : quartier', 'Achat ou location.', LeadBotScript::ASK_ZONE],
        'ask_zone_sell' => ['Question : quartier (vente)', 'Quand le client veut vendre.', LeadBotScript::ASK_ZONE_SELL],
        'ask_zone_text' => ['Question : autre quartier', 'Quand il choisit « حي آخر ».', LeadBotScript::ASK_ZONE_TEXT],
        'ask_budget_buy' => ['Question : budget (achat)', '', LeadBotScript::ASK_BUDGET_BUY],
        'ask_budget_rent' => ['Question : loyer (location)', '', LeadBotScript::ASK_BUDGET_RENT],
        'matches_intro' => ['Avant les biens proposés', 'Le bot envoie jusqu’à 3 biens du site qui correspondent au budget, avec leur lien.', LeadBotScript::MATCHES_INTRO],
        'matches_outro' => ['Après les biens proposés', '', LeadBotScript::MATCHES_OUTRO],
        'ask_name' => ['Question : nom et téléphone', 'Dernière question.', LeadBotScript::ASK_NAME],
        'price_asked' => ['Réponse quand on demande le prix', 'Ex. « بشحال؟ ». Ensuite le bot attend le nom et le téléphone.', LeadBotScript::PRICE_ASKED],
        'done' => ['Remerciement (journée)', '{name} = le nom du client.', LeadBotScript::DONE],
        'done_evening' => ['Remerciement (soir, après 19h)', '{name} = le nom du client.', LeadBotScript::DONE_EVENING],
        'reminder' => ['Relance (client qui ne répond plus)', 'Mis avant la question en attente, après 1h et 22h.', LeadBotScript::REMINDER],
        'retry' => ['Réponse pas comprise', 'Mis avant la question, une seule fois.', LeadBotScript::RETRY],
        'ask_intent' => ['Question : acheter / louer / vendre (répétée)', 'Utilisée dans les relances.', LeadBotScript::ASK_INTENT],
    ];

    /** WhatsApp's limit for a message with buttons/list is 1024 characters. */
    public const MAX_LENGTH = 1000;

    public function get(string $key, ?string $name = null): string
    {
        $custom = BotSettings::current()->texts[$key] ?? null;
        $text = is_string($custom) && trim($custom) !== '' ? $custom : (self::EDITABLE[$key][2] ?? '');

        if (str_contains($text, '{name}')) {
            $text = filled($name)
                ? str_replace('{name}', (string) $name, $text)
                : trim(preg_replace('/\s*\{name\}/u', '', $text) ?? $text);
        }

        return $text;
    }
}

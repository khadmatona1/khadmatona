<?php

namespace App\Modules\AdsManager\Application;

use App\Models\User;
use App\Modules\AdsManager\Infrastructure\MetaAdsClient;
use App\Modules\AdsManager\Infrastructure\MetaAdsException;

/**
 * Instant forms (Lead Ads) created from Khadmatona: the form is made on the
 * Page with a Page token (pages_manage_ads) and the Page is subscribed to the
 * app's `leadgen` webhook (pages_manage_metadata), so every lead lands in
 * ads_prospects for the team to qualify.
 */
class LeadFormService
{
    public const SERVICES = [
        'vente' => 'Vendre un bien',
        'achat' => 'Acheter un bien',
        'location' => 'Louer un bien',
        'airbnb' => 'Gestion Airbnb / location courte durée',
        'investissement' => 'Investir à Marrakech',
    ];

    /** Darija (Arabic script) wording; option keys stay the same so prospects map identically. */
    public const SERVICES_AR = [
        'vente' => 'بيع عقار',
        'achat' => 'شراء عقار',
        'location' => 'كراء',
        'airbnb' => 'تسيير Airbnb / كراء قصير',
        'investissement' => 'استثمار فمراكش',
    ];

    private const TEXTS = [
        'fr' => [
            'locale' => 'FR_FR', 'question' => 'Quel est votre projet ?', 'privacy' => 'Politique de confidentialité',
            'intro' => 'Laissez votre numéro : un conseiller Khadmatona vous rappelle rapidement.',
            'thanks_title' => 'Merci !', 'thanks' => 'Un conseiller Khadmatona Group vous contacte très vite.', 'button' => 'Voir nos biens',
        ],
        'ar' => [
            'locale' => 'AR_AR', 'question' => 'شنو الخدمة اللي بغيتي؟', 'privacy' => 'سياسة الخصوصية',
            'intro' => 'خلي سميتك ورقم الهاتف ديالك، ومستشار من Khadmatona Group غادي يتواصل معاك فأقرب وقت.',
            'thanks_title' => 'شكراً ✅', 'thanks' => 'توصلنا بالمعلومات ديالك. فريق Khadmatona Group غادي يتواصل معاك قريباً عبر واتساب.', 'button' => 'شوف العقارات ديالنا',
        ],
    ];

    public function __construct(private readonly MetaAdsClient $meta, private readonly MetaConnectionService $connections) {}

    /**
     * @param  array{page_id: string, name: string, privacy_url: string, intro?: ?string, thank_you?: ?string, language?: ?string}  $data
     * @return array{id: string, name: string, subscribed: bool}
     */
    public function create(array $data, User $user): array
    {
        $t = self::TEXTS[$data['language'] ?? 'fr'] ?? self::TEXTS['fr'];
        $services = ($data['language'] ?? 'fr') === 'ar' ? self::SERVICES_AR : self::SERVICES;
        $pageToken = $this->pageToken($data['page_id']);
        $form = $this->call(fn () => $this->meta->post("{$data['page_id']}/leadgen_forms", $pageToken, [
            'name' => $data['name'],
            'locale' => $t['locale'],
            'block_display_for_non_targeted_viewer' => true,
            'questions' => [
                ['type' => 'FULL_NAME'],
                ['type' => 'PHONE'],
                ['type' => 'CITY'],
                ['type' => 'CUSTOM', 'key' => 'service', 'label' => $t['question'],
                    'options' => array_map(fn ($k, $v) => ['key' => $k, 'value' => $v], array_keys($services), $services)],
            ],
            'context_card' => ['title' => 'Khadmatona Group', 'style' => 'PARAGRAPH_STYLE',
                'content' => [$data['intro'] ?? $t['intro']]],
            'privacy_policy' => ['url' => $data['privacy_url'], 'link_text' => $t['privacy']],
            'thank_you_page' => ['title' => $t['thanks_title'], 'body' => $data['thank_you'] ?? $t['thanks'],
                'button_type' => 'VIEW_WEBSITE', 'button_text' => $t['button'], 'website_url' => 'https://khadmatona.com/properties'],
        ]));
        $subscribed = $this->subscribeLeads($data['page_id'], $pageToken);
        AdsLog::record($user, 'lead_form', "Formulaire instantané « {$data['name']} » créé".($subscribed ? ' · réception des leads activée' : ''), 'page', null, ['form_id' => $form['id'] ?? null]);

        return ['id' => (string) $form['id'], 'name' => $data['name'], 'subscribed' => $subscribed];
    }

    /** Subscribes the Page to the app's leadgen webhook. */
    public function subscribeLeads(string $pageId, ?string $pageToken = null): bool
    {
        $pageToken ??= $this->pageToken($pageId);
        $res = $this->call(fn () => $this->meta->post("{$pageId}/subscribed_apps", $pageToken, ['subscribed_fields' => 'leadgen']));

        return (bool) ($res['success'] ?? false);
    }

    private function pageToken(string $pageId): string
    {
        $token = $this->connections->requireConnection()->access_token;
        $page = $this->call(fn () => $this->meta->get($pageId, $token, ['fields' => 'access_token']));
        if (empty($page['access_token'])) {
            throw new AdsException("Meta ne donne pas l'accès à cette Page : reconnectez Facebook en acceptant les autorisations de la Page (pages_manage_ads, pages_manage_metadata).", 403, 'page_token');
        }

        return (string) $page['access_token'];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function call(callable $call): mixed
    {
        try {
            return $call();
        } catch (MetaAdsException $e) {
            throw new AdsException($e->getMessage(), $e->kind === 'permission' ? 403 : 502, 'meta_'.$e->kind);
        }
    }
}

<?php

namespace App\Modules\AdsManager\Application;

use App\Models\User;
use App\Modules\AdsManager\Domain\Models\Ad;
use App\Modules\AdsManager\Domain\Models\AdAccount;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Domain\Models\AdChangeRequest;
use App\Modules\AdsManager\Domain\Models\AdSet;
use App\Modules\AdsManager\Infrastructure\MetaAdsClient;
use App\Modules\AdsManager\Infrastructure\MetaAdsException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Khadmatona -> Meta. Every object is created PAUSED; activation and budget
 * increases need an Admin AND an explicit confirmation of the amount
 * (confirm_budget_cents must equal the budget being spent). A Media Buyer's
 * activation / increase becomes a change request the Admin approves.
 */
class CampaignService
{
    private const OBJECTIVES = [
        'messages' => ['OUTCOME_ENGAGEMENT', 'CONVERSATIONS'],
        'leads' => ['OUTCOME_LEADS', 'LEAD_GENERATION'],
        'traffic' => ['OUTCOME_TRAFFIC', 'LINK_CLICKS'],
        'awareness' => ['OUTCOME_AWARENESS', 'REACH'],
    ];

    private const DESTINATIONS = [
        'whatsapp' => ['WHATSAPP', 'WHATSAPP_MESSAGE', 'WHATSAPP', 'https://api.whatsapp.com/send'],
        'messenger' => ['MESSENGER', 'MESSAGE_PAGE', 'MESSENGER', 'https://fb.com/messenger_doc/'],
        'instagram_direct' => ['INSTAGRAM_DIRECT', 'INSTAGRAM_MESSAGE', 'INSTAGRAM_DIRECT', 'https://www.instagram.com/'],
    ];

    public function __construct(
        private readonly MetaAdsClient $meta,
        private readonly MetaConnectionService $connections,
        private readonly AdsSyncService $sync,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated by CampaignController::store
     */
    public function create(array $data, User $user): AdCampaign
    {
        $token = $this->connections->requireConnection()->access_token;
        $account = AdAccount::findOrFail($data['account_id']);
        [$objective, $goal] = self::OBJECTIVES[$data['objective']];
        $budgetCents = (int) round(((float) $data['budget']) * 100);
        $housing = (bool) ($data['housing'] ?? true);

        $campaignParams = [
            'name' => $data['name'],
            'objective' => $objective,
            'status' => 'PAUSED',
            'special_ad_categories' => $housing ? ['HOUSING'] : [],
            'buying_type' => 'AUCTION',
            'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP',
            $data['budget_type'] === 'lifetime' ? 'lifetime_budget' : 'daily_budget' => $budgetCents,
        ];
        if ($housing) {
            $campaignParams['special_ad_category_country'] = [strtoupper((string) ($data['country'] ?? 'MA'))];
        }

        $created = $this->call(fn () => $this->meta->post("{$account->external_id}/campaigns", $token, $campaignParams));
        $campaign = AdCampaign::create([
            'account_id' => $account->id,
            'external_id' => (string) $created['id'],
            'name' => $data['name'],
            'objective' => $objective,
            'status' => 'PAUSED',
            'effective_status' => 'PAUSED',
            'special_ad_categories' => $campaignParams['special_ad_categories'],
            'daily_budget_cents' => $data['budget_type'] === 'lifetime' ? null : $budgetCents,
            'lifetime_budget_cents' => $data['budget_type'] === 'lifetime' ? $budgetCents : null,
            'start_time' => isset($data['start_time']) ? Carbon::parse($data['start_time']) : null,
            'stop_time' => isset($data['end_time']) ? Carbon::parse($data['end_time']) : null,
            'service' => $data['service'] ?? null,
            'allocation' => $data['allocation'] ?? 'agency',
            'property_id' => $data['property_id'] ?? null,
            'created_in_app' => true,
            'created_by' => $user->id,
            'synced_at' => now(),
        ]);
        AdsLog::record($user, 'create', "Campagne « {$campaign->name} » créée en pause", 'campaign', $campaign->id, ['budget_cents' => $budgetCents, 'budget_type' => $data['budget_type']]);

        // The rest may still fail (targeting, creative...): the campaign stays, paused, with the error shown.
        try {
            $adset = $this->createAdSet($campaign, $account, $token, $data, $goal, $housing);
            $creativeId = $this->createCreative($account, $token, $data);
            $ad = $this->call(fn () => $this->meta->post("{$account->external_id}/ads", $token, [
                'name' => $data['ad_name'] ?? $data['name'].' – Publicité',
                'adset_id' => $adset->external_id,
                'creative' => ['creative_id' => $creativeId],
                'status' => 'PAUSED',
            ]));
            Ad::create([
                'campaign_id' => $campaign->id,
                'adset_id' => $adset->id,
                'external_id' => (string) $ad['id'],
                'name' => $data['ad_name'] ?? $data['name'].' – Publicité',
                'status' => 'PAUSED',
                'effective_status' => 'PAUSED',
                'creative_external_id' => $creativeId,
                'creative_type' => $data['creative']['source'] === 'social_post' || $data['creative']['source'] === 'page_post' ? 'post' : ($data['creative']['media_type'] ?? 'image'),
                'title' => $data['creative']['title'] ?? null,
                'body' => $data['creative']['message'] ?? null,
                'thumbnail_url' => $data['creative']['thumbnail_url'] ?? $data['creative']['image_url'] ?? null,
                'call_to_action' => self::DESTINATIONS[$data['destination']][1] ?? ($data['creative']['cta'] ?? null),
                'launched_at' => now(),
            ]);
        } catch (AdsException $e) {
            AdsLog::record($user, 'create_partial', "Campagne « {$campaign->name} » : création incomplète", 'campaign', $campaign->id, ['error' => $e->getMessage()]);

            throw new AdsException("La campagne a été créée en pause, mais Meta a refusé la suite : {$e->getMessage()}", 422, 'partial_create');
        }

        return $campaign->fresh();
    }

    /** @param  array<string, mixed>  $data */
    private function createAdSet(AdCampaign $campaign, AdAccount $account, string $token, array $data, string $goal, bool $housing): AdSet
    {
        $targeting = $this->targeting($data, $housing);
        $params = [
            'name' => $data['adset_name'] ?? $data['name'].' – Ensemble',
            'campaign_id' => $campaign->external_id,
            'billing_event' => 'IMPRESSIONS',
            'optimization_goal' => $goal,
            'targeting' => $targeting,
            'status' => 'PAUSED',
            'promoted_object' => ['page_id' => $data['page_id']],
        ];
        if (isset(self::DESTINATIONS[$data['destination']])) {
            $params['destination_type'] = self::DESTINATIONS[$data['destination']][0];
        } elseif ($data['destination'] === 'lead_form') {
            $params['destination_type'] = 'ON_AD';
        } elseif ($data['destination'] === 'website') {
            $params['destination_type'] = 'WEBSITE';
            unset($params['promoted_object']);
        }
        if ($data['objective'] === 'awareness') {
            unset($params['promoted_object'], $params['destination_type']);
        }
        if (! empty($data['start_time'])) {
            $params['start_time'] = Carbon::parse($data['start_time'])->toIso8601String();
        }
        if (! empty($data['end_time'])) {
            $params['end_time'] = Carbon::parse($data['end_time'])->toIso8601String();
        }

        $res = $this->call(fn () => $this->meta->post("{$account->external_id}/adsets", $token, $params));

        return AdSet::create([
            'campaign_id' => $campaign->id,
            'external_id' => (string) $res['id'],
            'name' => $params['name'],
            'status' => 'PAUSED',
            'effective_status' => 'PAUSED',
            'optimization_goal' => $goal,
            'destination_type' => $params['destination_type'] ?? null,
            'targeting' => $targeting,
            'start_time' => isset($params['start_time']) ? Carbon::parse($params['start_time']) : null,
            'end_time' => isset($params['end_time']) ? Carbon::parse($params['end_time']) : null,
        ]);
    }

    /**
     * Housing ads (special category): no age/gender narrowing and a radius of
     * at least 15 km - enforced here before Meta has to refuse it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function targeting(array $data, bool $housing): array
    {
        $loc = $data['location'] ?? ['type' => 'country', 'country' => 'MA'];
        $geo = ($loc['type'] ?? 'country') === 'radius'
            ? ['custom_locations' => [[
                'latitude' => (float) $loc['latitude'],
                'longitude' => (float) $loc['longitude'],
                'radius' => max($housing ? 15 : 1, (int) ($loc['radius_km'] ?? 15)),
                'distance_unit' => 'kilometer',
            ]]]
            : ['countries' => [strtoupper((string) ($loc['country'] ?? 'MA'))]];

        $targeting = ['geo_locations' => $geo, 'age_min' => 18, 'age_max' => 65, 'targeting_automation' => ['advantage_audience' => 0]];
        if (! empty($data['locales'])) {
            $targeting['locales'] = array_map('intval', $data['locales']);
        }
        if (($data['placements'] ?? 'auto') === 'manual' && ! empty($data['positions'])) {
            $map = [
                'facebook_feed' => ['facebook', 'facebook_positions', 'feed'], 'facebook_reels' => ['facebook', 'facebook_positions', 'facebook_reels'],
                'facebook_stories' => ['facebook', 'facebook_positions', 'story'], 'instagram_feed' => ['instagram', 'instagram_positions', 'stream'],
                'instagram_reels' => ['instagram', 'instagram_positions', 'reels'], 'instagram_stories' => ['instagram', 'instagram_positions', 'story'],
                'messenger_inbox' => ['messenger', 'messenger_positions', 'messenger_home'],
            ];
            foreach ($data['positions'] as $position) {
                if (! isset($map[$position])) {
                    continue;
                }
                [$platform, $key, $value] = $map[$position];
                $targeting['publisher_platforms'][] = $platform;
                $targeting[$key][] = $value;
            }
            $targeting['publisher_platforms'] = array_values(array_unique($targeting['publisher_platforms'] ?? []));
            $targeting['device_platforms'] = ['mobile', 'desktop'];
        }

        return $targeting;
    }

    /** @param  array<string, mixed>  $data */
    private function createCreative(AdAccount $account, string $token, array $data): string
    {
        $c = $data['creative'];
        $name = ($data['name'] ?? 'Creative').' – Creative';

        if (in_array($c['source'], ['social_post', 'page_post'], true)) {
            $params = ['name' => $name, 'object_story_id' => $c['object_story_id']];
        } else {
            $dest = self::DESTINATIONS[$data['destination']] ?? null;
            $cta = match (true) {
                $dest !== null => ['type' => $dest[1], 'value' => ['app_destination' => $dest[2]]],
                $data['destination'] === 'lead_form' => ['type' => $c['cta'] ?? 'SIGN_UP', 'value' => ['lead_gen_form_id' => $c['lead_form_id']]],
                default => ['type' => $c['cta'] ?? 'LEARN_MORE', 'value' => ['link' => $c['link'] ?? 'https://khadmatona.com']],
            };
            $link = $dest[3] ?? ($c['link'] ?? 'https://khadmatona.com');
            $story = ['page_id' => $data['page_id']];
            if (! empty($data['instagram_id'])) {
                $story['instagram_user_id'] = $data['instagram_id'];
            }

            if (($c['media_type'] ?? 'image') === 'video') {
                $video = $this->call(fn () => $this->meta->post("{$account->external_id}/advideos", $token, ['file_url' => $c['video_url'], 'name' => $name]));
                $thumb = $c['thumbnail_url'] ?? null;
                if (! $thumb) {
                    $thumb = (string) ($this->call(fn () => $this->meta->get((string) $video['id'], $token, ['fields' => 'picture']))['picture'] ?? '');
                }
                $story['video_data'] = array_filter([
                    'video_id' => (string) $video['id'], 'image_url' => $thumb, 'message' => $c['message'] ?? null,
                    'title' => $c['title'] ?? null, 'link_description' => $c['description'] ?? null, 'call_to_action' => $cta,
                ]);
                if ($dest !== null || $data['destination'] === 'website') {
                    $story['video_data']['call_to_action']['value']['link'] = $link;
                }
            } else {
                $story['link_data'] = array_filter([
                    'link' => $link, 'message' => $c['message'] ?? null, 'name' => $c['title'] ?? null,
                    'description' => $c['description'] ?? null, 'picture' => $c['image_url'] ?? null, 'call_to_action' => $cta,
                ]);
            }
            $params = ['name' => $name, 'object_story_spec' => $story];
        }

        $res = $this->call(fn () => $this->meta->post("{$account->external_id}/adcreatives", $token, $params));

        return (string) $res['id'];
    }

    /**
     * ACTIVE needs an Admin and the exact budget echoed back; anyone else gets
     * a pending change request. PAUSED is always allowed to campaign managers.
     */
    public function setStatus(AdCampaign $campaign, string $status, User $user, ?int $confirmBudgetCents): array
    {
        if ($status === 'ACTIVE') {
            if (! AdsAccess::isAdmin($user)) {
                return ['request' => $this->request($campaign, 'activate', ['budget_cents' => $this->budget($campaign)], $user)];
            }
            $this->assertConfirmed($campaign, $confirmBudgetCents, $this->budget($campaign));
        }

        $this->applyStatus($campaign, $status, $user);

        return ['campaign' => $campaign->fresh()];
    }

    private function applyStatus(AdCampaign $campaign, string $status, User $user): void
    {
        $token = $this->connections->requireConnection()->access_token;
        $this->call(fn () => $this->meta->post($campaign->external_id, $token, ['status' => $status]));
        // A campaign built here was created with paused children: activating it activates them too.
        if ($status === 'ACTIVE' && $campaign->created_in_app) {
            foreach ($campaign->adsets()->where('status', 'PAUSED')->get() as $adset) {
                $this->call(fn () => $this->meta->post($adset->external_id, $token, ['status' => 'ACTIVE']));
                $adset->update(['status' => 'ACTIVE']);
            }
            foreach ($campaign->ads()->where('status', 'PAUSED')->get() as $ad) {
                $this->call(fn () => $this->meta->post($ad->external_id, $token, ['status' => 'ACTIVE']));
                $ad->update(['status' => 'ACTIVE']);
            }
        }
        $campaign->update(['status' => $status, 'effective_status' => $status === 'ACTIVE' ? 'IN_PROCESS' : 'PAUSED']);
        $budget = $this->budget($campaign);
        AdsLog::record($user, $status === 'ACTIVE' ? 'activate' : 'pause',
            ($status === 'ACTIVE' ? 'Activation' : 'Mise en pause')." de « {$campaign->name} »".($status === 'ACTIVE' ? ' · budget confirmé '.number_format($budget / 100, 2, ',', ' ') : ''),
            'campaign', $campaign->id, ['budget_cents' => $budget]);
    }

    public function setAdStatus(Ad $ad, string $status, User $user): Ad
    {
        if ($status === 'ACTIVE' && ! AdsAccess::isAdmin($user)) {
            throw new AdsException("Seul l'administrateur peut activer une publicité.", 403, 'forbidden');
        }
        $token = $this->connections->requireConnection()->access_token;
        $this->call(fn () => $this->meta->post($ad->external_id, $token, ['status' => $status]));
        $ad->update(['status' => $status]);
        AdsLog::record($user, $status === 'ACTIVE' ? 'activate_ad' : 'pause_ad', ($status === 'ACTIVE' ? 'Activation' : 'Mise en pause')." de la publicité « {$ad->name} »", 'ad', $ad->id);

        return $ad;
    }

    public function updateBudget(AdCampaign $campaign, int $newCents, User $user, ?int $confirmBudgetCents): array
    {
        $current = $this->budget($campaign);
        if ($current === 0) {
            throw new AdsException("Cette campagne n'a pas de budget au niveau campagne (budget défini par ensemble de publicités dans Meta).", 422, 'adset_budget');
        }
        if ($newCents > $current) {
            if (! AdsAccess::isAdmin($user)) {
                return ['request' => $this->request($campaign, 'budget', ['from_cents' => $current, 'to_cents' => $newCents], $user)];
            }
            $this->assertConfirmed($campaign, $confirmBudgetCents, $newCents);
        }
        $this->applyBudget($campaign, $newCents, $user);

        return ['campaign' => $campaign->fresh()];
    }

    private function applyBudget(AdCampaign $campaign, int $newCents, User $user): void
    {
        $token = $this->connections->requireConnection()->access_token;
        $field = $campaign->lifetime_budget_cents ? 'lifetime_budget' : 'daily_budget';
        $old = $this->budget($campaign);
        $this->call(fn () => $this->meta->post($campaign->external_id, $token, [$field => $newCents]));
        $campaign->update([$field.'_cents' => $newCents]);
        AdsLog::record($user, 'budget', "Budget de « {$campaign->name} » : ".number_format($old / 100, 2, ',', ' ').' → '.number_format($newCents / 100, 2, ',', ' '),
            'campaign', $campaign->id, ['from_cents' => $old, 'to_cents' => $newCents, 'field' => $field]);
    }

    public function duplicateCampaign(AdCampaign $campaign, User $user): array
    {
        $token = $this->connections->requireConnection()->access_token;
        $res = $this->call(fn () => $this->meta->post("{$campaign->external_id}/copies", $token, [
            'deep_copy' => true, 'status_option' => 'PAUSED', 'rename_options' => ['rename_suffix' => ' – Copie'],
        ]));
        AdsLog::record($user, 'duplicate', "Campagne « {$campaign->name} » dupliquée (en pause)", 'campaign', $campaign->id, ['copy' => $res['copied_campaign_id'] ?? null]);
        $this->sync->syncAccount($this->connections->requireConnection(), $campaign->account, 7);

        return ['copied_campaign_id' => $res['copied_campaign_id'] ?? null];
    }

    public function duplicateAd(Ad $ad, User $user): array
    {
        $token = $this->connections->requireConnection()->access_token;
        $res = $this->call(fn () => $this->meta->post("{$ad->external_id}/copies", $token, ['status_option' => 'PAUSED']));
        AdsLog::record($user, 'duplicate_ad', "Publicité « {$ad->name} » dupliquée (en pause)", 'ad', $ad->id, ['copy' => $res['copied_ad_id'] ?? null]);
        $this->sync->syncAccount($this->connections->requireConnection(), $ad->campaign->account, 7);

        return ['copied_ad_id' => $res['copied_ad_id'] ?? null];
    }

    /** @param  array<string, mixed>  $data */
    public function updateAllocation(AdCampaign $campaign, array $data, User $user): AdCampaign
    {
        $campaign->update([
            'allocation' => $data['allocation'],
            'property_id' => in_array($data['allocation'], ['property', 'owner'], true) ? ($data['property_id'] ?? null) : null,
            'service' => $data['service'] ?? $campaign->service,
        ]);
        AdsLog::record($user, 'allocation', "Affectation Finance de « {$campaign->name} » : {$data['allocation']}", 'campaign', $campaign->id, $data);

        return $campaign;
    }

    public function decide(AdChangeRequest $request, bool $approve, User $user, ?int $confirmBudgetCents): AdChangeRequest
    {
        if ($request->status !== 'pending') {
            throw new AdsException('Cette demande a déjà été traitée.', 409, 'already_decided');
        }
        $campaign = $request->campaign;
        if ($approve) {
            if ($request->type === 'activate') {
                $this->assertConfirmed($campaign, $confirmBudgetCents, $this->budget($campaign));
                $this->applyStatus($campaign, 'ACTIVE', $user);
            } else {
                $to = (int) ($request->payload['to_cents'] ?? 0);
                $this->assertConfirmed($campaign, $confirmBudgetCents, $to);
                $this->applyBudget($campaign, $to, $user);
            }
        }
        $request->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $user->id, 'decided_at' => now()]);
        AdsLog::record($user, $approve ? 'approve' : 'reject', ($approve ? 'Demande approuvée' : 'Demande refusée')." ({$request->type}) pour « {$campaign->name} »", 'campaign', $campaign->id);

        return $request;
    }

    public function budget(AdCampaign $campaign): int
    {
        return (int) ($campaign->daily_budget_cents ?? $campaign->lifetime_budget_cents ?? 0);
    }

    /** @param  array<string, mixed>  $payload */
    private function request(AdCampaign $campaign, string $type, array $payload, User $user): AdChangeRequest
    {
        $existing = AdChangeRequest::where('campaign_id', $campaign->id)->where('type', $type)->where('status', 'pending')->first();
        if ($existing) {
            $existing->update(['payload' => $payload, 'requested_by' => $user->id]);

            return $existing;
        }
        $request = AdChangeRequest::create(['campaign_id' => $campaign->id, 'type' => $type, 'payload' => $payload, 'requested_by' => $user->id]);
        AdsLog::record($user, 'request_'.$type, ($type === 'activate' ? "Demande d'activation" : 'Demande de hausse de budget')." pour « {$campaign->name} »", 'campaign', $campaign->id, $payload);

        return $request;
    }

    private function assertConfirmed(AdCampaign $campaign, ?int $confirmed, int $expected): void
    {
        if ($confirmed === null || $confirmed !== $expected) {
            throw new AdsException('Confirmez explicitement le budget ('.number_format($expected / 100, 2, ',', ' ').' '.$campaign->account->currency.') avant activation.', 422, 'budget_not_confirmed');
        }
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
            if ($e->isTokenProblem()) {
                DB::table('ads_connections')->update(['status' => 'needs_reconnect', 'last_error' => $e->getMessage()]);
            }

            throw new AdsException($e->getMessage(), $e->kind === 'permission' ? 403 : 502, 'meta_'.$e->kind);
        }
    }
}

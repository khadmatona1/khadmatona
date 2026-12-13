<?php

use App\Models\User;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use App\Modules\WhatsApp\Application\InboundWebhookProcessor;
use App\Modules\WhatsApp\Domain\Events\WhatsAppMessageReceived;
use App\Modules\WhatsApp\Domain\Models\Message;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['Admin', 'Manager', 'Commercial', 'SeniorCommercial', 'Owner', 'MediaBuyer'] as $role) {
        Role::findOrCreate($role);
    }
    config(['services.meta_social.app_id' => 'app', 'services.meta_social.app_secret' => 'secret', 'services.meta_social.api_version' => 'v26.0']);
    $this->admin = tap(User::factory()->create(['name' => 'Abdelwahad']))->assignRole('Admin');
    $this->buyer = tap(User::factory()->create(['name' => 'Ayoub']))->assignRole('MediaBuyer');
    $this->agent = tap(User::factory()->create(['name' => 'Khadija']))->assignRole('Commercial');
    $this->other = tap(User::factory()->create(['name' => 'Fatima']))->assignRole('Commercial');
    $this->today = now()->toDateString();
    $this->posts = [];

    $graph = 'graph.facebook.com/v26.0/';
    Http::fake(function (HttpRequest $request) use ($graph) {
        $url = $request->url();
        if ($request->method() === 'POST') {
            $this->posts[] = ['url' => $url, 'data' => $request->data()];
        }
        $path = explode('?', substr($url, strpos($url, $graph) + strlen($graph)))[0];

        return match (true) {
            $path === 'oauth/access_token' => Http::response(['access_token' => str_repeat('u', 40), 'expires_in' => 5184000]),
            $path === 'me/permissions' => Http::response(['data' => [
                ['permission' => 'ads_management', 'status' => 'granted'], ['permission' => 'ads_read', 'status' => 'granted'],
                ['permission' => 'business_management', 'status' => 'granted'], ['permission' => 'leads_retrieval', 'status' => 'declined'],
            ]]),
            $path === 'me/businesses' => Http::response(['data' => [['id' => '900', 'name' => 'Khadmatona Group']]]),
            $path === 'me/adaccounts' => Http::response(['data' => [
                ['id' => 'act_1', 'name' => 'Khadmatona Ads', 'currency' => 'MAD', 'account_status' => 1, 'spend_cap' => '3000000', 'amount_spent' => '100000'],
                ['id' => 'act_2', 'name' => 'Khadmatona Intl', 'currency' => 'USD', 'account_status' => 1],
            ]]),
            $path === 'me/accounts' => Http::response(['data' => [['id' => 'page1', 'name' => 'Khadmatona Group', 'instagram_business_account' => ['id' => 'ig1', 'username' => 'khadmatona.group']]]]),
            $path === '900/owned_whatsapp_business_accounts' => Http::response(['data' => [['id' => 'waba1', 'name' => 'WA']]]),
            $path === 'waba1/phone_numbers' => Http::response(['data' => [['id' => 'wa1', 'display_phone_number' => '+212 600-000418', 'verified_name' => 'Khadmatona']]]),
            str_ends_with($path, '/adspixels') => Http::response(['data' => str_starts_with($path, 'act_1') ? [['id' => 'px1', 'name' => 'Pixel site']] : []]),
            $path === 'act_1/campaigns' && $request->method() === 'GET' => Http::response(['data' => [
                ['id' => 'c1', 'name' => 'Hivernage – Vente', 'objective' => 'OUTCOME_ENGAGEMENT', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'daily_budget' => '15000', 'special_ad_categories' => ['HOUSING']],
                ['id' => 'c2', 'name' => 'Villa Targa', 'objective' => 'OUTCOME_ENGAGEMENT', 'status' => 'PAUSED', 'effective_status' => 'PAUSED', 'daily_budget' => '8000'],
            ]]),
            $path === 'act_1/adsets' && $request->method() === 'GET' => Http::response(['data' => [['id' => 's1', 'name' => 'Set', 'campaign_id' => 'c1', 'status' => 'ACTIVE']]]),
            $path === 'act_1/ads' && $request->method() === 'GET' => Http::response(['data' => [
                ['id' => 'a1', 'name' => 'Vidéo Hivernage', 'adset_id' => 's1', 'campaign_id' => 'c1', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'created_time' => '2026-11-02T10:00:00+0000',
                    'creative' => ['id' => 'cr1', 'object_type' => 'VIDEO', 'body' => 'Visitez ce 3 chambres', 'thumbnail_url' => 'https://x/t.jpg']],
                ['id' => 'a2', 'name' => 'Photo Targa', 'campaign_id' => 'c2', 'status' => 'PAUSED', 'effective_status' => 'DISAPPROVED',
                    'ad_review_feedback' => ['global' => ['HOUSING' => 'Catégorie spéciale manquante']], 'creative' => ['id' => 'cr2', 'object_type' => 'SHARE']],
            ]]),
            $path === 'act_1/insights' => Http::response(['data' => [
                ['ad_id' => 'a1', 'campaign_id' => 'c1', 'date_start' => $this->today, 'publisher_platform' => 'facebook', 'spend' => '300.00', 'impressions' => '20000', 'reach' => '9000', 'clicks' => '300',
                    'actions' => [['action_type' => 'onsite_conversion.messaging_conversation_started_7d', 'value' => '12']]],
                ['ad_id' => 'a1', 'campaign_id' => 'c1', 'date_start' => $this->today, 'publisher_platform' => 'instagram', 'spend' => '100.00', 'impressions' => '10000', 'reach' => '5000', 'clicks' => '100',
                    'actions' => [['action_type' => 'onsite_conversion.messaging_conversation_started_7d', 'value' => '4']]],
                ['ad_id' => 'a2', 'campaign_id' => 'c2', 'date_start' => $this->today, 'publisher_platform' => 'facebook', 'spend' => '600.00', 'impressions' => '30000', 'reach' => '12000', 'clicks' => '200', 'actions' => []],
            ]]),
            str_starts_with($path, 'act_2/') => Http::response(['data' => []]),
            $path === 'act_1/campaigns' => Http::response(['id' => uniqid('new_c')]),
            $path === 'act_1/adsets' => Http::response(['id' => uniqid('new_s')]),
            $path === 'act_1/adcreatives' => Http::response(['id' => uniqid('new_cr')]),
            $path === 'act_1/ads' => Http::response(['id' => uniqid('new_a')]),
            $path === 'cr2' && $request->method() === 'GET' => Http::response(['id' => 'cr2', 'call_to_action_type' => 'WHATSAPP_MESSAGE', 'thumbnail_url' => 'https://x/targa.jpg', 'object_story_spec' => ['page_id' => 'page1',
                'link_data' => ['image_hash' => 'hash_targa', 'message' => 'Villa Targa, 4 chambres', 'name' => 'Villa Targa', 'link' => 'https://api.whatsapp.com/send']]]),
            $path === 'cr1' && $request->method() === 'GET' => Http::response(['id' => 'cr1', 'object_story_spec' => ['video_data' => ['video_id' => 'v1']]]),
            $path === 'page1' && $request->method() === 'GET' => Http::response(['id' => 'page1', 'access_token' => 'page-token']),
            $path === 'page1/leadgen_forms' && $request->method() === 'POST' => Http::response(['id' => 'form42']),
            $path === 'page1/leadgen_forms' && $request->method() === 'GET' => Http::response(['data' => [['id' => 'form42', 'name' => 'Prospects', 'status' => 'ACTIVE']]]),
            $path === 'form42/leads' => Http::response(['data' => [['id' => 'lead88', 'created_time' => now()->toIso8601String(), 'ad_id' => 'a1', 'adset_id' => 's1', 'campaign_id' => 'c1', 'form_id' => 'form42', 'platform' => 'fb',
                'field_data' => [['name' => 'full_name', 'values' => ['Salma B.']], ['name' => 'phone_number', 'values' => ['+212 6 61 23 45 67']]]]]]),
            str_ends_with($path, '/copies') => Http::response(['copied_campaign_id' => 'c9']),
            $path === 'lead77' => Http::response(['id' => 'lead77', 'created_time' => now()->toIso8601String(), 'ad_id' => 'a1', 'adset_id' => 's1', 'campaign_id' => 'c1',
                'field_data' => [['name' => 'full_name', 'values' => ['Julien M.']], ['name' => 'phone_number', 'values' => ['+33 6 12 34 56 51']]]]),
            default => Http::response(['success' => true]),
        };
    });

    $this->connect = function () {
        $this->actingAs($this->admin)->postJson('/api/v1/ads/connection/token', ['access_token' => str_repeat('t', 40)])->assertOk();
        DB::table('ads_accounts')->where('external_id', 'act_2')->update(['fx_rate_to_mad' => 10]);
    };
    $this->syncNow = function () {
        ($this->connect)();
        $this->actingAs($this->admin)->postJson('/api/v1/ads/sync')->assertOk();
    };
    $this->inbound = function (string $phone, ?array $referral = null, ?int $assignee = null) {
        $conversationId = DB::table('whatsapp_conversations')->where('wa_id', ltrim($phone, '+'))->value('id') ?? DB::table('whatsapp_conversations')->insertGetId([
            'wa_id' => ltrim($phone, '+'), 'phone' => $phone, 'contact_name' => 'Client '.$phone, 'assigned_user_id' => $assignee,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $message = Message::create([
            'conversation_id' => $conversationId, 'direction' => 'inbound', 'sender_type' => 'customer', 'wa_message_id' => uniqid('wamid'),
            'type' => 'text', 'body' => 'Bonjour', 'payload' => $referral ? ['referral' => $referral] : null, 'status' => 'received', 'occurred_at' => now(),
        ]);
        WhatsAppMessageReceived::dispatch($message);

        return AdProspect::where('conversation_id', $conversationId)->first();
    };
    $this->dash = fn () => $this->actingAs($this->admin)->getJson("/api/v1/ads/dashboard?from={$this->today}&to={$this->today}")->assertOk()->json('data');
});

test('the Facebook login callback accepts the state even when the cache returns the user id as a string (Redis)', function () {
    $url = $this->actingAs($this->admin)->getJson('/api/v1/ads/connection/auth-url')->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    // RedisStore gives numbers back as strings.
    Cache::put('ads.oauth.'.hash('sha256', $query['state']), (string) $this->admin->id, 600);

    $status = $this->actingAs($this->admin)->postJson('/api/v1/ads/connection/callback', ['code' => 'abc', 'state' => $query['state']])->assertOk()->json('data');
    expect($status['connected'])->toBeTrue()->and($status['connection']['token_type'])->toBe('user');
    // Single use.
    $this->actingAs($this->admin)->postJson('/api/v1/ads/connection/callback', ['code' => 'abc', 'state' => $query['state']])->assertStatus(422);
});

test('the admin connects Meta with a system token and sees accounts, assets and permissions', function () {
    // Only the scopes enabled on the Meta app are asked and listed (META_ADS_SCOPES).
    expect(\App\Modules\AdsManager\Infrastructure\MetaAdsClient::scopes())->not->toContain('leads_retrieval');
    config(['services.meta_social.ads_scopes' => 'ads_management, ads_read,leads_retrieval']);
    $this->actingAs($this->buyer)->postJson('/api/v1/ads/connection/token', ['access_token' => str_repeat('t', 40)])->assertStatus(403);
    ($this->connect)();

    $status = $this->actingAs($this->buyer)->getJson('/api/v1/ads/connection')->assertOk()->json('data');
    expect($status['connected'])->toBeTrue()
        ->and($status['connection']['business_name'])->toBe('Khadmatona Group')
        ->and(collect($status['accounts'])->pluck('currency')->all())->toEqualCanonicalizing(['MAD', 'USD'])
        ->and(collect($status['assets'])->pluck('type')->sort()->values()->all())->toBe(['instagram', 'page', 'pixel', 'whatsapp'])
        ->and(collect($status['permissions'])->firstWhere('name', 'leads_retrieval')['granted'])->toBeFalse()
        ->and(collect($status['permissions'])->firstWhere('name', 'ads_management')['granted'])->toBeTrue();
    // The token is never returned.
    expect(json_encode($status))->not->toContain(str_repeat('t', 40));
    $this->actingAs($this->agent)->getJson('/api/v1/ads/connection')->assertStatus(403);
});

test('sync mirrors campaigns, ads and per-platform insights; Meta and CRM figures stay separate', function () {
    ($this->syncNow)();
    expect(AdCampaign::count())->toBe(2);
    $d = ($this->dash)();
    expect($d['meta'])->toMatchArray(['spend_mad_cents' => 100000, 'impressions' => 60000, 'clicks' => 600, 'conversations' => 16, 'active_campaigns' => 1, 'cpc_cents' => 167])
        ->and($d['platforms'])->toMatchArray(['facebook' => 90000, 'instagram' => 10000])
        ->and($d['crm']['prospects'])->toBe(0)
        ->and($d['crm']['cost_per_qualified_cents'])->toBeNull();

    $fb = $this->actingAs($this->admin)->getJson("/api/v1/ads/dashboard?from={$this->today}&to={$this->today}&platform=instagram")->json('data.meta');
    expect($fb['spend_mad_cents'])->toBe(10000);
});

test('click-to-WhatsApp referrals attribute prospects; others stay unattributed and phones are deduplicated', function () {
    ($this->syncNow)();
    $p = ($this->inbound)('+212612345678', ['source_type' => 'ad', 'source_id' => 'a1', 'ctwa_clid' => 'clid1', 'source_url' => 'https://fb.me/x', 'headline' => 'Hivernage']);
    expect($p->campaign_id)->toBe(AdCampaign::where('external_id', 'c1')->value('id'))
        ->and($p->ad_external_id)->toBe('a1')->and($p->creative_external_id)->toBe('cr1')->and($p->attribution_source)->toBe('ctwa');

    ($this->inbound)('+212612345678'); // second message, same person
    expect(AdProspect::count())->toBe(1);

    $organic = ($this->inbound)('+212699999999');
    expect($organic->ad_external_id)->toBeNull();

    $d = ($this->dash)();
    expect($d['crm'])->toMatchArray(['prospects' => 1, 'unattributed' => 1, 'messages_received' => 2, 'pending' => 1]);
    $list = $this->actingAs($this->admin)->getJson('/api/v1/ads/prospects?attribution=unattributed')->json('data.items');
    expect($list)->toHaveCount(1)->and($list[0]['attributed'])->toBeFalse()->and($list[0]['campaign_name'])->toBeNull();
});

test('qualification drives the CRM figures, cost per qualified lead, funnel and ROAS', function () {
    ($this->syncNow)();
    $p1 = ($this->inbound)('+212611111111', ['source_type' => 'ad', 'source_id' => 'a1', 'ctwa_clid' => 'k1'], $this->agent->id);
    $p2 = ($this->inbound)('+212622222222', ['source_type' => 'ad', 'source_id' => 'a1', 'ctwa_clid' => 'k2'], $this->agent->id);

    $this->actingAs($this->agent)->putJson("/api/v1/ads/prospects/{$p2->id}", ['status' => 'disqualified'])->assertStatus(422);
    $this->actingAs($this->agent)->putJson("/api/v1/ads/prospects/{$p2->id}", ['status' => 'disqualified', 'disqualification_reason' => 'budget'])->assertOk();
    $this->actingAs($this->other)->putJson("/api/v1/ads/prospects/{$p1->id}", ['status' => 'qualified'])->assertStatus(403);
    $this->actingAs($this->agent)->putJson("/api/v1/ads/prospects/{$p1->id}", ['status' => 'qualified', 'qualification' => ['transaction' => 'purchase', 'budget' => '2 400 000', 'location' => 'Hivernage']])
        ->assertOk()->assertJsonPath('data.qualification.location', 'Hivernage');
    $this->actingAs($this->agent)->putJson("/api/v1/ads/prospects/{$p1->id}", ['status' => 'converted', 'revenue' => 20000])->assertOk();

    $d = ($this->dash)();
    expect($d['crm'])->toMatchArray(['prospects' => 2, 'qualified' => 1, 'disqualified' => 1, 'appointments' => 1, 'visits' => 1, 'converted' => 1, 'revenue_cents' => 2000000, 'qualification_rate' => 50])
        ->and($d['crm']['cost_per_qualified_cents'])->toBe(100000)
        ->and($d['crm']['roas'])->toEqual(20)
        ->and(collect($d['funnel'])->pluck('count', 'key')->all())->toMatchArray(['conversations' => 16, 'prospects' => 2, 'qualified' => 1, 'converted' => 1]);

    $campaign = collect($d['campaigns'])->firstWhere('external_id', 'c1');
    expect($campaign)->toMatchArray(['prospects' => 2, 'qualified' => 1, 'cost_per_qualified_cents' => 40000]);

    $agents = $this->actingAs($this->admin)->getJson("/api/v1/ads/agents?from={$this->today}&to={$this->today}")->assertOk()->json('data');
    expect($agents[0])->toMatchArray(['name' => 'Khadija', 'assigned' => 2, 'qualified' => 1, 'converted' => 1, 'conversion_rate' => 50]);
    $this->actingAs($this->agent)->getJson('/api/v1/ads/dashboard')->assertStatus(403);
});

test('creatives are ranked on commercial quality only with enough volume', function () {
    ($this->syncNow)();
    ($this->inbound)('+212633333333', ['source_type' => 'ad', 'source_id' => 'a1', 'ctwa_clid' => 'z']);
    $creatives = $this->actingAs($this->buyer)->getJson("/api/v1/ads/creatives?from={$this->today}&to={$this->today}")->assertOk()->json('data');
    $video = collect($creatives)->firstWhere('key', 'cr1');
    expect($video)->toMatchArray(['type' => 'video', 'spend_mad_cents' => 40000, 'conversations' => 16, 'prospects' => 1, 'cost_per_message_cents' => 2500, 'reliable' => false, 'commercial_score' => null]);
});

test('new campaigns are created paused with the housing category; activation needs the admin and the exact budget', function () {
    ($this->connect)();
    $account = DB::table('ads_accounts')->where('external_id', 'act_1')->value('id');
    $payload = [
        'account_id' => $account, 'name' => 'Guéliz – Location', 'objective' => 'messages', 'destination' => 'whatsapp', 'service' => 'rental', 'allocation' => 'service',
        'budget_type' => 'daily', 'budget' => 150, 'housing' => true, 'page_id' => 'page1', 'instagram_id' => 'ig1',
        'location' => ['type' => 'radius', 'latitude' => 31.63, 'longitude' => -7.99, 'radius_km' => 5], 'placements' => 'auto',
        'creative' => ['source' => 'upload', 'media_type' => 'image', 'image_url' => 'https://khadmatona.com/a.jpg', 'message' => 'Appartement meublé', 'title' => 'Guéliz'],
    ];
    $this->actingAs($this->agent)->postJson('/api/v1/ads/campaigns', $payload)->assertStatus(403);
    $id = $this->actingAs($this->buyer)->postJson('/api/v1/ads/campaigns', $payload)->assertOk()->assertJsonPath('data.status', 'PAUSED')->json('data.id');

    $campaignPost = collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'act_1/campaigns'));
    $adsetPost = collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'act_1/adsets'));
    $adPost = collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'act_1/ads'));
    expect($campaignPost['data'])->toMatchArray(['status' => 'PAUSED', 'daily_budget' => 15000, 'special_ad_categories' => '["HOUSING"]'])
        ->and(json_decode($adsetPost['data']['targeting'], true)['geo_locations']['custom_locations'][0]['radius'])->toBe(15) // housing minimum
        ->and($adsetPost['data']['status'])->toBe('PAUSED')->and($adPost['data']['status'])->toBe('PAUSED');

    // Media buyer: activation becomes a request.
    $this->actingAs($this->buyer)->patchJson("/api/v1/ads/campaigns/{$id}/status", ['status' => 'ACTIVE'])->assertOk()->assertJsonPath('data.request.type', 'activate');
    expect(AdCampaign::find($id)->status)->toBe('PAUSED');

    // Admin: no confirmation, wrong amount -> refused; exact amount -> active (children too).
    $this->actingAs($this->admin)->patchJson("/api/v1/ads/campaigns/{$id}/status", ['status' => 'ACTIVE'])->assertStatus(422)->assertJsonPath('code', 'budget_not_confirmed');
    $this->actingAs($this->admin)->patchJson("/api/v1/ads/campaigns/{$id}/status", ['status' => 'ACTIVE', 'confirm_budget_cents' => 99])->assertStatus(422);
    $requestId = DB::table('ads_change_requests')->value('id');
    $this->actingAs($this->admin)->postJson("/api/v1/ads/requests/{$requestId}/decide", ['approve' => true, 'confirm_budget_cents' => 15000])->assertOk()->assertJsonPath('data.status', 'approved');
    expect(AdCampaign::find($id)->status)->toBe('ACTIVE')
        ->and(collect($this->posts)->filter(fn ($p) => ($p['data']['status'] ?? null) === 'ACTIVE')->count())->toBe(3)
        ->and(DB::table('ads_action_logs')->where('action', 'activate')->value('summary'))->toContain('budget confirmé');
});

test('budget increases need the admin; decreases and pauses are applied for a media buyer', function () {
    ($this->syncNow)();
    $c = AdCampaign::where('external_id', 'c1')->first();
    $this->actingAs($this->buyer)->patchJson("/api/v1/ads/campaigns/{$c->id}/budget", ['budget_cents' => 20000])->assertOk()->assertJsonPath('data.request.type', 'budget');
    expect($c->fresh()->daily_budget_cents)->toBe(15000);
    $this->actingAs($this->buyer)->patchJson("/api/v1/ads/campaigns/{$c->id}/budget", ['budget_cents' => 10000])->assertOk();
    expect($c->fresh()->daily_budget_cents)->toBe(10000);
    $this->actingAs($this->admin)->patchJson("/api/v1/ads/campaigns/{$c->id}/budget", ['budget_cents' => 30000, 'confirm_budget_cents' => 30000])->assertOk();
    expect($c->fresh()->daily_budget_cents)->toBe(30000);
    $this->actingAs($this->buyer)->patchJson("/api/v1/ads/campaigns/{$c->id}/status", ['status' => 'PAUSED'])->assertOk();
    expect($c->fresh()->status)->toBe('PAUSED');
    $this->actingAs($this->buyer)->postJson("/api/v1/ads/campaigns/{$c->id}/duplicate")->assertOk()->assertJsonPath('data.copied_campaign_id', 'c9');
    expect(collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'c1/copies'))['data']['status_option'])->toBe('PAUSED');
});

test('lead ads webhooks are signature-checked and attributed to their ad', function () {
    ($this->syncNow)();
    $body = json_encode(['entry' => [['changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => 'lead77']]]]]]);
    $this->call('POST', '/api/v1/webhooks/meta-ads', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad'], $body)->assertStatus(403);
    $this->call('POST', '/api/v1/webhooks/meta-ads', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'secret')], $body)->assertOk();
    $p = AdProspect::firstOrFail();
    expect($p)->toMatchArray(['name' => 'Julien M.', 'phone' => '+33612345651', 'channel' => 'lead_form', 'attribution_source' => 'lead_ads', 'attribution_ref' => 'lead77', 'ad_external_id' => 'a1']);
});

test('alerts are argued from real figures and never act on their own', function () {
    ($this->syncNow)();
    $alerts = collect($this->actingAs($this->admin)->getJson('/api/v1/ads/alerts')->assertOk()->json('data'));
    expect($alerts->pluck('type'))->toContain('spend_without_qualified', 'rejected')
        ->and($alerts->firstWhere('type', 'spend_without_qualified')['why'])->toContain('600 DH')
        ->and($alerts->firstWhere('type', 'rejected')['why'])->toContain('HOUSING');
    expect(collect($this->posts)->filter(fn ($p) => isset($p['data']['status']) || isset($p['data']['daily_budget']))->count())->toBe(0);
});

test('conversions API sends hashed, deduplicated events only when enabled', function () {
    ($this->syncNow)();
    $this->actingAs($this->admin)->putJson('/api/v1/ads/connection/settings', ['capi_enabled' => true, 'capi_dataset_id' => 'ds1'])->assertOk();
    $p = ($this->inbound)('+212644444444', ['source_type' => 'ad', 'source_id' => 'a1', 'ctwa_clid' => 'q']);
    $this->actingAs($this->admin)->putJson("/api/v1/ads/prospects/{$p->id}", ['status' => 'qualified'])->assertOk();
    $this->actingAs($this->admin)->putJson("/api/v1/ads/prospects/{$p->id}", ['status' => 'contacted'])->assertOk();
    $this->actingAs($this->admin)->putJson("/api/v1/ads/prospects/{$p->id}", ['status' => 'qualified'])->assertOk();
    $events = collect($this->posts)->filter(fn ($x) => str_ends_with($x['url'], 'ds1/events'))->map(fn ($x) => json_decode($x['data']['data'], true)[0]);
    expect($events->pluck('event_name')->all())->toBe(['Lead', 'QualifiedLead'])
        ->and($events->first()['user_data']['ph'][0])->toBe(hash('sha256', '212644444444'))
        ->and($events->first()['event_id'])->toBe("kh-{$p->id}-Lead");
});

test('finance view reconciles Meta spend with ad invoices without double counting', function () {
    ($this->syncNow)();
    $c = AdCampaign::where('external_id', 'c1')->first();
    $this->actingAs($this->buyer)->patchJson("/api/v1/ads/campaigns/{$c->id}/allocation", ['allocation' => 'service', 'service' => 'sale'])->assertOk();
    $f = $this->actingAs($this->admin)->getJson("/api/v1/ads/finance?from={$this->today}&to={$this->today}")->assertOk()->json('data');
    expect(collect($f['months'])->last())->toMatchArray(['meta_spend_mad_cents' => 100000, 'finance_invoices_cents' => 0])
        ->and($f['allocation'])->toMatchArray(['service' => 40000, 'agency' => 60000])
        ->and(DB::table('finance_expenses')->count())->toBe(0);
});

test('the WhatsApp webhook keeps the click-to-WhatsApp referral and attributes the prospect', function () {
    ($this->syncNow)();
    config(['services.whatsapp.phone_number_id' => null]);
    app(InboundWebhookProcessor::class)->process(['entry' => [['changes' => [['field' => 'messages', 'value' => [
        'contacts' => [['wa_id' => '212655555555', 'profile' => ['name' => 'Samira']]],
        'messages' => [['id' => 'wamid.X1', 'from' => '212655555555', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Bonjour'],
            'referral' => ['source_url' => 'https://www.instagram.com/p/x', 'source_id' => 'a1', 'source_type' => 'ad', 'headline' => 'Hivernage', 'ctwa_clid' => 'ARAkw']]],
    ]]]]]]);
    expect(Message::where('wa_message_id', 'wamid.X1')->value('payload'))->toMatchArray(['referral' => ['source_url' => 'https://www.instagram.com/p/x', 'source_id' => 'a1', 'source_type' => 'ad', 'headline' => 'Hivernage', 'ctwa_clid' => 'ARAkw']]);
    $p = AdProspect::where('phone', '+212655555555')->firstOrFail();
    expect($p)->toMatchArray(['name' => 'Samira', 'ad_external_id' => 'a1', 'attribution_ref' => 'ARAkw', 'platform' => 'instagram']);
});


test('test campaigns reuse existing ad visuals, target one city with an age range and stay paused', function () {
    ($this->syncNow)();
    $account = DB::table('ads_accounts')->where('external_id', 'act_1')->value('id');
    $photo = DB::table('ads_ads')->where('external_id', 'a2')->value('id');
    $video = DB::table('ads_ads')->where('external_id', 'a1')->value('id');
    DB::table('ads_ads')->where('id', $photo)->update(['creative_type' => 'image']);

    $options = $this->actingAs($this->admin)->getJson('/api/v1/ads/options?page_id=page1')->assertOk()->json('data');
    expect(collect($options['reusable_ads'])->pluck('id')->all())->toBe([$photo]);

    $payload = [
        'account_id' => $account, 'name' => 'TEST Prospects', 'objective' => 'leads', 'destination' => 'lead_form', 'allocation' => 'agency',
        'budget_type' => 'daily', 'budget' => 3, 'housing' => false, 'age_min' => 25, 'age_max' => 60,
        'start_time' => now()->addHour()->toIso8601String(), 'end_time' => now()->addDays(3)->addHour()->toIso8601String(),
        'page_id' => 'page1', 'instagram_id' => 'ig1', 'location' => ['type' => 'city', 'city_key' => '1402781', 'city_name' => 'Marrakech'], 'placements' => 'auto',
        'creative' => ['source' => 'existing_ads', 'source_ad_ids' => [$photo], 'lead_form_id' => 'form9'],
    ];
    $id = $this->actingAs($this->admin)->postJson('/api/v1/ads/campaigns', $payload)->assertOk()->assertJsonPath('data.status', 'PAUSED')->json('data.id');

    $campaignPost = collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'act_1/campaigns'));
    $adsetPost = collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'act_1/adsets'));
    $creativePost = collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'act_1/adcreatives'));
    $targeting = json_decode($adsetPost['data']['targeting'], true);
    $story = json_decode($creativePost['data']['object_story_spec'], true);
    expect($campaignPost['data'])->toMatchArray(['status' => 'PAUSED', 'daily_budget' => 300, 'special_ad_categories' => '[]'])
        ->and($targeting['geo_locations'])->toBe(['cities' => [['key' => '1402781']]])
        ->and([$targeting['age_min'], $targeting['age_max']])->toBe([25, 60])
        ->and($adsetPost['data'])->toMatchArray(['optimization_goal' => 'LEAD_GENERATION', 'destination_type' => 'ON_AD', 'status' => 'PAUSED'])
        ->and($adsetPost['data']['end_time'])->not->toBeEmpty()
        ->and($story['link_data'])->toMatchArray(['image_hash' => 'hash_targa', 'message' => 'Villa Targa, 4 chambres'])
        ->and($story['link_data']['call_to_action'])->toBe(['type' => 'SIGN_UP', 'value' => ['lead_gen_form_id' => 'form9']]);
    $ad = DB::table('ads_ads')->where('campaign_id', $id)->first();
    expect($ad->name)->toBe('Photo Targa – TEST Prospects')->and($ad->status)->toBe('PAUSED')->and($ad->thumbnail_url)->toBe('https://x/targa.jpg');

    // Housing keeps Meta's imposed 18-65 whatever is asked.
    $this->posts = [];
    $this->actingAs($this->admin)->postJson('/api/v1/ads/campaigns', ['housing' => true, 'objective' => 'messages', 'destination' => 'whatsapp', 'name' => 'TEST Messages',
        'location' => ['type' => 'city', 'city_key' => '1402781', 'radius_km' => 5]] + $payload)->assertOk();
    $targeting = json_decode(collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'act_1/adsets'))['data']['targeting'], true);
    expect([$targeting['age_min'], $targeting['age_max']])->toBe([18, 65])->and($targeting['geo_locations']['cities'][0]['radius'])->toBe(15);

    // Same destination as the source ad (WhatsApp): the creative is shared, no new one is created.
    $this->posts = [];
    $id = $this->actingAs($this->admin)->postJson('/api/v1/ads/campaigns', ['objective' => 'messages', 'destination' => 'whatsapp', 'name' => 'TEST WhatsApp',
        'creative' => ['source' => 'existing_ads', 'source_ad_ids' => [$photo]]] + $payload)->assertOk()->json('data.id');
    expect(collect($this->posts)->filter(fn ($p) => str_ends_with($p['url'], 'act_1/adcreatives'))->count())->toBe(0)
        ->and(json_decode(collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'act_1/ads'))['data']['creative'], true))->toBe(['creative_id' => 'cr2'])
        ->and(DB::table('ads_ads')->where('campaign_id', $id)->value('creative_external_id'))->toBe('cr2');

    // A video ad has no reusable image: the campaign stays paused and the error is explained.
    $this->actingAs($this->admin)->postJson('/api/v1/ads/campaigns', ['creative' => ['source' => 'existing_ads', 'source_ad_ids' => [$video], 'lead_form_id' => 'form9']] + $payload)
        ->assertStatus(422)->assertJsonPath('code', 'partial_create');
});

test('the instant form is created on the Page with its token and the Page receives the leads webhook', function () {
    ($this->connect)();
    $payload = ['page_id' => '1303825469485935', 'name' => 'Khadmatona – Prospects', 'privacy_url' => 'https://khadmatona.com/confidentialite'];
    $this->actingAs($this->agent)->postJson('/api/v1/ads/lead-forms', $payload)->assertStatus(403);
    $this->actingAs($this->admin)->postJson('/api/v1/ads/lead-forms', ['page_id' => 'page1'] + $payload)->assertOk()
        ->assertJsonPath('data.id', 'form42')->assertJsonPath('data.subscribed', true);

    $form = collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'page1/leadgen_forms'));
    $sub = collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'page1/subscribed_apps'));
    expect(collect(json_decode($form['data']['questions'], true))->pluck('type')->all())->toBe(['FULL_NAME', 'PHONE', 'CITY', 'CUSTOM'])
        ->and(json_decode($form['data']['privacy_policy'], true)['url'])->toBe('https://khadmatona.com/confidentialite')
        ->and($sub['data']['subscribed_fields'])->toBe('leadgen');
});

test('the sync reads instant-form leads of the default Page without the webhook, once', function () {
    ($this->connect)();
    DB::table('ads_connections')->update(['settings' => json_encode(['default_page_id' => 'page1'])]);
    $this->actingAs($this->admin)->postJson('/api/v1/ads/sync')->assertOk()->assertJsonPath('data.leads', 1);
    $this->actingAs($this->admin)->postJson('/api/v1/ads/sync')->assertOk();

    $prospect = AdProspect::where('channel', 'lead_form')->sole();
    expect($prospect->name)->toBe('Salma B.')->and($prospect->ad_external_id)->toBe('a1')
        ->and(DB::table('ads_prospect_touches')->where('ref', 'lead88')->count())->toBe(1);
});

test('the instant form can be written in Darija with the same service keys', function () {
    ($this->connect)();
    $payload = ['page_id' => 'page1', 'name' => 'Khadmatona – Prospects', 'privacy_url' => 'https://khadmatona.com/confidentialite', 'language' => 'ar'];
    $this->actingAs($this->admin)->postJson('/api/v1/ads/lead-forms', $payload)->assertOk();

    $form = collect($this->posts)->first(fn ($p) => str_ends_with($p['url'], 'page1/leadgen_forms'));
    $service = collect(json_decode($form['data']['questions'], true))->firstWhere('type', 'CUSTOM');
    expect($form['data']['locale'])->toBe('AR_AR')
        ->and($service['label'])->toBe('شنو الخدمة اللي بغيتي؟')
        ->and(collect($service['options'])->pluck('key')->all())->toBe(['vente', 'achat', 'location', 'airbnb', 'investissement'])
        ->and(json_decode($form['data']['context_card'], true)['title'])->toBe('Khadmatona Group');
    $this->actingAs($this->admin)->postJson('/api/v1/ads/lead-forms', ['language' => 'en'] + $payload)->assertStatus(422);
});

test('a campaign deleted in Ads Manager is marked deleted at sync and leaves the list', function () {
    ($this->syncNow)();
    $gone = AdCampaign::create(['account_id' => AdCampaign::first()->account_id, 'external_id' => 'old_test', 'name' => 'Old test', 'status' => 'PAUSED']);
    ($this->syncNow)();
    expect($gone->fresh()->status)->toBe('DELETED')->and(AdCampaign::where('external_id', 'c1')->value('status'))->not->toBe('DELETED');

    $rows = $this->actingAs($this->admin)->getJson('/api/v1/ads/campaigns')->assertOk()->json('data');
    expect(collect($rows)->pluck('external_id')->all())->not->toContain('old_test')->and(array_is_list($rows))->toBeTrue();
});

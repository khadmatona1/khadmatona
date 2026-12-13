<?php

use App\Models\User;
use App\Modules\AdsManager\Domain\Models\AdAccount;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['Admin', 'Manager', 'Commercial', 'SeniorCommercial', 'Owner', 'MediaBuyer'] as $role) {
        Role::findOrCreate($role);
    }
    config([
        'services.google_ads.client_id' => 'cid.apps.googleusercontent.com', 'services.google_ads.client_secret' => 'gsecret',
        'services.google_ads.developer_token' => 'devtoken', 'services.google_ads.api_version' => 'v26', 'services.google_ads.login_customer_id' => null,
        'app.frontend_url' => 'https://khadmatona.com',
    ]);
    $this->admin = tap(User::factory()->create())->assignRole('Admin');
    $this->buyer = tap(User::factory()->create())->assignRole('MediaBuyer');
    $this->calls = [];
    $this->today = now()->toDateString();

    $base = 'googleads.googleapis.com/v26/';
    Http::fake(function (HttpRequest $request) use ($base) {
        $url = $request->url();
        if (str_contains($url, 'oauth2.googleapis.com/token')) {
            return Http::response(['access_token' => 'ya29.x', 'expires_in' => 3599, 'refresh_token' => '1//refresh', 'scope' => 'https://www.googleapis.com/auth/adwords']);
        }
        $path = substr($url, strpos($url, $base) + strlen($base));
        $this->calls[] = ['path' => $path, 'body' => $request->data(), 'login' => $request->header('login-customer-id')[0] ?? null, 'dev' => $request->header('developer-token')[0] ?? null];
        $query = (string) ($request->data()['query'] ?? '');

        return match (true) {
            $path === 'customers:listAccessibleCustomers' => Http::response(['resourceNames' => ['customers/1112223333']]),
            str_contains($query, 'FROM customer_client') => Http::response(['results' => [
                ['customerClient' => ['id' => '1112223333', 'descriptiveName' => 'Khadmatona MCC', 'manager' => true, 'level' => '0']],
                ['customerClient' => ['id' => '4445556666', 'descriptiveName' => 'Khadmatona Group', 'currencyCode' => 'USD', 'timeZone' => 'Africa/Casablanca', 'manager' => false, 'status' => 'ENABLED', 'level' => '1']],
            ]]),
            str_contains($query, 'campaign.campaign_budget') => Http::response(['results' => [['campaign' => ['campaignBudget' => 'customers/4445556666/campaignBudgets/77'], 'campaignBudget' => ['explicitlyShared' => false]]]]),
            str_contains($query, 'FROM campaign WHERE campaign.status') => Http::response(['results' => [
                ['campaign' => ['id' => '901', 'name' => 'Search | Location Marrakech', 'status' => 'ENABLED', 'primaryStatus' => 'ELIGIBLE', 'advertisingChannelType' => 'SEARCH'], 'campaignBudget' => ['amountMicros' => '50000000', 'period' => 'DAILY']],
                ['campaign' => ['id' => '902', 'name' => 'PMax | Vente', 'status' => 'PAUSED', 'primaryStatus' => 'PAUSED', 'advertisingChannelType' => 'PERFORMANCE_MAX'], 'campaignBudget' => ['amountMicros' => '30000000', 'period' => 'DAILY']],
            ]]),
            str_contains($query, 'FROM ad_group WHERE') => Http::response(['results' => [['adGroup' => ['id' => '51', 'name' => 'Appartements', 'status' => 'ENABLED', 'type' => 'SEARCH_STANDARD'], 'campaign' => ['id' => '901']]]]),
            str_contains($query, 'FROM ad_group_ad WHERE ad_group_ad.status') => Http::response(['results' => [[
                'adGroupAd' => ['status' => 'ENABLED', 'policySummary' => ['approvalStatus' => 'APPROVED'], 'ad' => ['id' => '7001', 'type' => 'RESPONSIVE_SEARCH_AD',
                    'responsiveSearchAd' => ['headlines' => [['text' => 'Appartement à louer Marrakech']], 'descriptions' => [['text' => 'Khadmatona Group vous accompagne.']]]]],
                'adGroup' => ['id' => '51'], 'campaign' => ['id' => '901'],
            ]]]),
            str_contains($query, 'FROM ad_group_ad WHERE segments.date') => Http::response(['results' => [
                ['adGroup' => ['id' => '51'], 'adGroupAd' => ['ad' => ['id' => '7001']], 'segments' => ['date' => $this->today], 'metrics' => ['costMicros' => '42500000', 'impressions' => '1200', 'clicks' => '85', 'conversions' => 6.0]],
            ]]),
            str_contains($query, 'FROM campaign WHERE campaign.id IN') => Http::response(['results' => [
                ['campaign' => ['id' => '902'], 'segments' => ['date' => $this->today], 'metrics' => ['costMicros' => '10000000', 'impressions' => '300', 'clicks' => '9', 'conversions' => 1.4]],
            ]]),
            str_ends_with($path, ':mutate') => Http::response(['results' => [['resourceName' => 'ok']]]),
            default => Http::response(['error' => ['message' => "unexpected {$path} {$query}"]], 400),
        };
    });
});

function connectGoogle($test): void
{
    $url = $test->actingAs($test->admin)->getJson('/api/v1/ads/google/connection/auth-url')->assertOk()->json('data.url');
    expect($url)->toContain('accounts.google.com')->toContain('access_type=offline')->toContain(urlencode('https://khadmatona.com/dashboard/ads/connections/google/callback'));
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $test->postJson('/api/v1/ads/google/connection/callback', ['code' => 'abc', 'state' => $q['state']])->assertOk();
}

it('reports not configured without credentials and refuses the login', function () {
    config(['services.google_ads.client_secret' => null]);
    $this->actingAs($this->admin)->getJson('/api/v1/ads/google/connection')->assertOk()->assertJsonPath('data.configured', false)->assertJsonPath('data.connected', false);
    $this->getJson('/api/v1/ads/google/connection/auth-url')->assertStatus(409);
});

it('works without a developer token (access level is on the Cloud project)', function () {
    config(['services.google_ads.developer_token' => null]);
    $this->actingAs($this->admin)->getJson('/api/v1/ads/google/connection')->assertOk()->assertJsonPath('data.configured', true);
    connectGoogle($this);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'googleads.googleapis.com') && ! $r->hasHeader('developer-token'));
});

it('connects with Google, finds the account under the manager and syncs campaigns, ads and spend', function () {
    connectGoogle($this);

    $c = AdConnection::where('platform', 'google')->firstOrFail();
    expect($c->access_token)->toBe('1//refresh')->and($c->business_name)->toBe('Khadmatona MCC');
    $account = AdAccount::where('external_id', 'customers/4445556666')->firstOrFail();
    expect($account->platform)->toBe('google')->and($account->is_selected)->toBeTrue()->and($account->currency)->toBe('USD');

    $this->getJson('/api/v1/ads/google/connection')->assertOk()
        ->assertJsonPath('data.connection.manager_id', '111-222-3333')->assertJsonPath('data.accounts.0.external_id', '444-555-6666');

    $this->postJson('/api/v1/ads/google/sync')->assertOk()->assertJsonPath('data.campaigns', 2)->assertJsonPath('data.ads', 2);

    // Calls on the advertiser go through the manager, with the developer token.
    $search = collect($this->calls)->first(fn ($x) => str_starts_with($x['path'], 'customers/4445556666/googleAds:search'));
    expect($search['login'])->toBe('1112223333')->and($search['dev'])->toBe('devtoken');

    $search = AdCampaign::where('external_id', 'google:901')->firstOrFail();
    expect($search->status)->toBe('ACTIVE')->and($search->daily_budget_cents)->toBe(5000)->and($search->objective)->toBe('SEARCH');
    expect(DB::table('ads_ads')->where('external_id', 'google:ad:51~7001')->value('title'))->toBe('Appartement à louer Marrakech');

    $rows = DB::table('ads_insights_daily')->where('platform', 'google')->get();
    expect($rows)->toHaveCount(2)
        ->and((int) $rows->sum('spend_cents'))->toBe(5250)
        ->and((int) $rows->sum('meta_leads'))->toBe(7);

    // The shared dashboard / campaigns list now include Google.
    $this->getJson('/api/v1/ads/campaigns')->assertOk()->assertJsonFragment(['name' => 'Search | Location Marrakech', 'spend_cents' => 4250]);
});

it('pauses and activates a Google campaign with the same confirmation rules', function () {
    connectGoogle($this);
    $this->postJson('/api/v1/ads/google/sync')->assertOk();
    $pmax = AdCampaign::where('external_id', 'google:902')->firstOrFail();

    $this->patchJson("/api/v1/ads/campaigns/{$pmax->id}/status", ['status' => 'ACTIVE'])->assertStatus(422);
    $this->patchJson("/api/v1/ads/campaigns/{$pmax->id}/status", ['status' => 'ACTIVE', 'confirm_budget_cents' => 3000])->assertOk();
    $mutate = collect($this->calls)->last(fn ($x) => str_ends_with($x['path'], 'campaigns:mutate'));
    expect($mutate['path'])->toBe('customers/4445556666/campaigns:mutate')
        ->and($mutate['body']['operations'][0]['update'])->toBe(['resourceName' => 'customers/4445556666/campaigns/902', 'status' => 'ENABLED']);
    expect($pmax->fresh()->status)->toBe('ACTIVE');

    // A media buyer asking to activate gets a pending request, not a Google call.
    $before = count($this->calls);
    $search = AdCampaign::where('external_id', 'google:901')->firstOrFail();
    $search->update(['status' => 'PAUSED']);
    $this->actingAs($this->buyer)->patchJson("/api/v1/ads/campaigns/{$search->id}/status", ['status' => 'ACTIVE'])->assertOk()->assertJsonPath('data.request.type', 'activate');
    expect(count($this->calls))->toBe($before);

    // Budget change goes to the campaign budget, in micros.
    $this->actingAs($this->admin)->patchJson("/api/v1/ads/campaigns/{$search->id}/budget", ['budget_cents' => 4000])->assertOk();
    $budget = collect($this->calls)->last(fn ($x) => str_ends_with($x['path'], 'campaignBudgets:mutate'));
    expect($budget['body']['operations'][0]['update'])->toBe(['resourceName' => 'customers/4445556666/campaignBudgets/77', 'amountMicros' => '40000000']);
});

it('does not build Google campaigns with the Meta builder', function () {
    connectGoogle($this);
    $account = AdAccount::where('platform', 'google')->firstOrFail();
    $this->postJson('/api/v1/ads/campaigns', [
        'account_id' => $account->id, 'name' => 'X', 'objective' => 'traffic', 'destination' => 'website', 'allocation' => 'agency',
        'budget_type' => 'daily', 'budget' => 30, 'housing' => false, 'page_id' => 'p', 'creative' => ['source' => 'upload'],
    ])->assertStatus(422);
});

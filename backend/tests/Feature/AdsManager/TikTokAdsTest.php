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
    config(['services.tiktok_ads.app_id' => '7300', 'services.tiktok_ads.secret' => 'tsecret', 'services.tiktok_ads.api_version' => 'v1.3', 'app.frontend_url' => 'https://khadmatona.com']);
    $this->admin = tap(User::factory()->create())->assignRole('Admin');
    $this->calls = [];
    $this->today = now()->toDateString();

    $base = 'business-api.tiktok.com/open_api/v1.3/';
    Http::fake(function (HttpRequest $request) use ($base) {
        $url = $request->url();
        $path = explode('?', substr($url, strpos($url, $base) + strlen($base)))[0];
        $this->calls[] = ['path' => $path, 'method' => $request->method(), 'data' => $request->data(), 'token' => $request->header('Access-Token')[0] ?? null];
        $ok = fn (array $data) => Http::response(['code' => 0, 'message' => 'OK', 'request_id' => 'r', 'data' => $data]);

        return match ($path) {
            'oauth2/access_token/' => $ok(['access_token' => 'tt-token', 'advertiser_ids' => ['7001'], 'scope' => [1, 2, 4]]),
            'oauth2/advertiser/get/' => $ok(['list' => [['advertiser_id' => '7001', 'advertiser_name' => 'Khadmatona TT']]]),
            'advertiser/info/' => $ok([['advertiser_id' => '7001', 'name' => 'Khadmatona Group TikTok', 'currency' => 'USD', 'timezone' => 'Africa/Casablanca', 'status' => 'STATUS_ENABLE']]),
            'campaign/get/' => $ok(['list' => [
                ['campaign_id' => '1801', 'campaign_name' => 'TT | Location Marrakech', 'operation_status' => 'ENABLE', 'secondary_status' => 'CAMPAIGN_STATUS_ENABLE', 'objective_type' => 'LEAD_GENERATION', 'budget_mode' => 'BUDGET_MODE_DAY', 'budget' => 20.0],
                ['campaign_id' => '1802', 'campaign_name' => 'Old', 'operation_status' => 'DELETE'],
            ], 'page_info' => ['total_page' => 1]]),
            'adgroup/get/' => $ok(['list' => [['adgroup_id' => '2801', 'campaign_id' => '1801', 'adgroup_name' => 'Marrakech 25-55', 'operation_status' => 'ENABLE', 'optimization_goal' => 'LEAD_GENERATION', 'budget_mode' => 'BUDGET_MODE_INFINITE']], 'page_info' => ['total_page' => 1]]),
            'ad/get/' => $ok(['list' => [
                ['ad_id' => '3801', 'adgroup_id' => '2801', 'campaign_id' => '1801', 'ad_name' => 'Vidéo Riad', 'ad_text' => 'Visitez ce riad', 'video_id' => 'v1', 'operation_status' => 'ENABLE', 'secondary_status' => 'AD_STATUS_DELIVERY_OK'],
                ['ad_id' => '3802', 'adgroup_id' => '2801', 'campaign_id' => '1801', 'ad_name' => 'Photo', 'image_ids' => ['i1'], 'operation_status' => 'DISABLE', 'secondary_status' => 'AD_STATUS_REJECT'],
            ], 'page_info' => ['total_page' => 1]]),
            'report/integrated/get/' => $ok(['list' => [
                ['dimensions' => ['ad_id' => '3801', 'stat_time_day' => $this->today.' 00:00:00'], 'metrics' => ['spend' => '12.34', 'impressions' => '5000', 'clicks' => '80', 'reach' => '4000', 'conversion' => '3']],
                ['dimensions' => ['ad_id' => '3802', 'stat_time_day' => $this->today.' 00:00:00'], 'metrics' => ['spend' => '0', 'impressions' => '0', 'clicks' => '0', 'reach' => '0', 'conversion' => '0']],
            ], 'page_info' => ['total_page' => 1]]),
            'campaign/status/update/', 'campaign/update/', 'ad/status/update/' => $ok([]),
            default => Http::response(['code' => 40002, 'message' => "unexpected {$path}"]),
        };
    });
});

function connectTikTok($test): void
{
    $url = $test->actingAs($test->admin)->getJson('/api/v1/ads/tiktok/connection/auth-url')->assertOk()->json('data.url');
    expect($url)->toContain('business-api.tiktok.com/portal/auth')->toContain('app_id=7300');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $test->postJson('/api/v1/ads/tiktok/connection/callback', ['code' => 'auth', 'state' => $q['state']])->assertOk();
}

it('connects TikTok, syncs campaigns, ads and spend, and controls status and budget', function () {
    connectTikTok($this);
    expect(AdConnection::where('platform', 'tiktok')->value('id'))->not->toBeNull();
    $account = AdAccount::where('external_id', 'tiktok:7001')->firstOrFail();
    expect($account->name)->toBe('Khadmatona Group TikTok')->and($account->currency)->toBe('USD')->and($account->is_selected)->toBeTrue();

    // First sync reads 90 days: TikTok caps day reports at 30 days, so 3 report calls.
    $this->postJson('/api/v1/ads/tiktok/sync')->assertOk()->assertJsonPath('data.campaigns', 1)->assertJsonPath('data.ads', 2);
    expect(collect($this->calls)->where('path', 'report/integrated/get/')->count())->toBe(3);
    $this->postJson('/api/v1/ads/tiktok/sync', ['days' => 7])->assertOk()->assertJsonPath('data.insight_rows', 1);
    expect(collect($this->calls)->firstWhere('path', 'campaign/get/')['token'])->toBe('tt-token');

    $campaign = AdCampaign::where('external_id', 'tiktok:1801')->firstOrFail();
    expect($campaign->status)->toBe('ACTIVE')->and($campaign->daily_budget_cents)->toBe(2000);
    expect(DB::table('ads_ads')->where('external_id', 'tiktok:ad:3802')->value('effective_status'))->toBe('DISAPPROVED');
    $row = DB::table('ads_insights_daily')->where('platform', 'tiktok')->first();
    expect((int) $row->spend_cents)->toBe(1234)->and((int) $row->meta_leads)->toBe(3)->and((int) $row->reach)->toBe(4000);

    $this->patchJson("/api/v1/ads/campaigns/{$campaign->id}/status", ['status' => 'PAUSED'])->assertOk();
    $call = collect($this->calls)->last(fn ($c) => $c['path'] === 'campaign/status/update/');
    expect($call['data'])->toBe(['advertiser_id' => '7001', 'campaign_ids' => ['1801'], 'operation_status' => 'DISABLE']);

    $this->patchJson("/api/v1/ads/campaigns/{$campaign->id}/budget", ['budget_cents' => 1500])->assertOk();
    $call = collect($this->calls)->last(fn ($c) => $c['path'] === 'campaign/update/');
    expect($call['data'])->toBe(['advertiser_id' => '7001', 'campaign_id' => '1801', 'budget' => 15.0]);

    $this->patchJson("/api/v1/ads/campaigns/{$campaign->id}/status", ['status' => 'ACTIVE'])->assertStatus(422);
});

it('reports not configured without the app', function () {
    config(['services.tiktok_ads.secret' => null]);
    $this->actingAs($this->admin)->getJson('/api/v1/ads/tiktok/connection')->assertOk()->assertJsonPath('data.configured', false);
    $this->getJson('/api/v1/ads/tiktok/connection/auth-url')->assertStatus(409);
});

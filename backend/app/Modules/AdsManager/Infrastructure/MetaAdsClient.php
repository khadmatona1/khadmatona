<?php

namespace App\Modules\AdsManager\Infrastructure;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Meta Marketing API (Graph API) over plain HTTP, like SocialPublishing's
 * MetaGraphApiClient, and with the same Meta app (services.meta_social).
 * Tokens travel in the Authorization header; error messages are redacted.
 */
class MetaAdsClient
{
    /** Permissions the module asks for in the Facebook login. */
    /**
     * Permissions asked at Facebook Login. Meta rejects the whole dialog when one scope is not
     * enabled on the app (use cases), so the list is configurable: META_ADS_SCOPES adds e.g.
     * leads_retrieval or whatsapp_business_management once those use cases are added to the app.
     */
    public const DEFAULT_SCOPES = 'ads_management,ads_read,business_management,pages_show_list,pages_read_engagement';

    /** @return list<string> */
    public static function scopes(): array
    {
        $raw = (string) (config('services.meta_social.ads_scopes') ?: self::DEFAULT_SCOPES);

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    public function isConfigured(): bool
    {
        return filled(config('services.meta_social.app_id')) && filled(config('services.meta_social.app_secret'));
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return "https://www.facebook.com/{$this->version()}/dialog/oauth?".http_build_query([
            'client_id' => config('services.meta_social.app_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'response_type' => 'code',
            'scope' => implode(',', self::scopes()),
        ]);
    }

    /** @return array{token: string, expires_at: ?int} */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $short = $this->request('get', 'oauth/access_token', null, [
            'client_id' => config('services.meta_social.app_id'),
            'client_secret' => config('services.meta_social.app_secret'),
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);
        $long = $this->request('get', 'oauth/access_token', null, [
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('services.meta_social.app_id'),
            'client_secret' => config('services.meta_social.app_secret'),
            'fb_exchange_token' => (string) ($short['access_token'] ?? ''),
        ]);

        return [
            'token' => (string) ($long['access_token'] ?? ''),
            'expires_at' => isset($long['expires_in']) ? time() + (int) $long['expires_in'] : null,
        ];
    }

    /** @return array{granted: list<string>, declined: list<string>} */
    public function permissions(string $token): array
    {
        $rows = $this->request('get', 'me/permissions', $token)['data'] ?? [];
        $granted = $declined = [];
        foreach ($rows as $row) {
            ($row['status'] ?? '') === 'granted' ? $granted[] = (string) $row['permission'] : $declined[] = (string) $row['permission'];
        }

        return ['granted' => $granted, 'declined' => $declined];
    }

    /** @return list<array<string, mixed>> */
    public function businesses(string $token): array
    {
        return $this->all('me/businesses', $token, ['fields' => 'id,name']);
    }

    /** @return list<array<string, mixed>> */
    public function adAccounts(string $token): array
    {
        return $this->all('me/adaccounts', $token, ['fields' => 'id,name,currency,timezone_name,account_status,spend_cap,amount_spent,business']);
    }

    /** @return list<array<string, mixed>> */
    public function pages(string $token): array
    {
        return $this->all('me/accounts', $token, ['fields' => 'id,name,instagram_business_account{id,username}']);
    }

    /** @return list<array<string, mixed>> */
    public function whatsappNumbers(string $businessId, string $token): array
    {
        $numbers = [];
        foreach ($this->all("{$businessId}/owned_whatsapp_business_accounts", $token, ['fields' => 'id,name']) as $waba) {
            foreach ($this->all("{$waba['id']}/phone_numbers", $token, ['fields' => 'id,display_phone_number,verified_name,quality_rating']) as $number) {
                $numbers[] = $number + ['waba_id' => $waba['id']];
            }
        }

        return $numbers;
    }

    /** @return list<array<string, mixed>> */
    public function pixels(string $accountId, string $token): array
    {
        return $this->all("{$accountId}/adspixels", $token, ['fields' => 'id,name,last_fired_time']);
    }

    /** @return list<array<string, mixed>> */
    public function leadForms(string $pageId, string $token): array
    {
        // The leadgen_forms edge wants a Page token (pages_manage_ads + leads_retrieval).
        return $this->all("{$pageId}/leadgen_forms", $this->pageToken($pageId, $token), ['fields' => 'id,name,status', 'limit' => 50]);
    }

    /** The Page token for a Page the user manages (falls back to the user token). */
    public function pageToken(string $pageId, string $userToken): string
    {
        return (string) ($this->request('get', $pageId, $userToken, ['fields' => 'access_token'])['access_token'] ?? '') ?: $userToken;
    }

    /**
     * Leads of one instant form created since a timestamp.
     *
     * @return list<array<string, mixed>>
     */
    public function formLeads(string $formId, string $pageToken, int $since): array
    {
        return $this->all("{$formId}/leads", $pageToken, [
            'fields' => 'id,created_time,ad_id,adset_id,campaign_id,form_id,field_data,platform',
            'filtering' => json_encode([['field' => 'time_created', 'operator' => 'GREATER_THAN', 'value' => $since]]),
            'limit' => 100,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function campaigns(string $accountId, string $token): array
    {
        return $this->all("{$accountId}/campaigns", $token, [
            'fields' => 'id,name,objective,status,effective_status,special_ad_categories,daily_budget,lifetime_budget,start_time,stop_time',
            'limit' => 100,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function adsets(string $accountId, string $token): array
    {
        return $this->all("{$accountId}/adsets", $token, [
            'fields' => 'id,name,campaign_id,status,effective_status,optimization_goal,destination_type,daily_budget,lifetime_budget,targeting,start_time,end_time',
            'limit' => 100,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function ads(string $accountId, string $token): array
    {
        return $this->all("{$accountId}/ads", $token, [
            'fields' => 'id,name,adset_id,campaign_id,status,effective_status,created_time,ad_review_feedback,'
                .'creative{id,object_type,title,body,thumbnail_url,image_url,call_to_action_type,object_story_spec,asset_feed_spec}',
            'thumbnail_width' => 400,
            'thumbnail_height' => 400,
            'limit' => 100,
        ]);
    }

    /** Daily ad-level insights. @return list<array<string, mixed>> */
    public function insights(string $accountId, string $token, string $since, string $until): array
    {
        return $this->all("{$accountId}/insights", $token, [
            'level' => 'ad',
            'time_increment' => 1,
            'breakdowns' => 'publisher_platform',
            'time_range' => json_encode(['since' => $since, 'until' => $until]),
            'fields' => 'ad_id,campaign_id,spend,impressions,reach,clicks,frequency,actions,date_start',
            'limit' => 500,
        ]);
    }

    /** @return array<string, mixed> */
    public function lead(string $leadgenId, string $token): array
    {
        return $this->request('get', $leadgenId, $token, ['fields' => 'id,created_time,ad_id,adset_id,campaign_id,form_id,field_data,platform']);
    }

    /** @param  array<string, mixed>  $params  @return array<string, mixed> */
    public function post(string $path, string $token, array $params): array
    {
        $encoded = array_map(fn ($v) => is_array($v) ? json_encode($v) : (is_bool($v) ? ($v ? 'true' : 'false') : $v), $params);

        return $this->request('post', $path, $token, $encoded);
    }

    /** @param  array<string, mixed>  $params  @return array<string, mixed> */
    public function get(string $path, string $token, array $params = []): array
    {
        return $this->request('get', $path, $token, $params);
    }

    /**
     * Follows cursor pagination (capped) and returns every row.
     *
     * @param  array<string, mixed>  $params
     * @return list<array<string, mixed>>
     */
    private function all(string $path, string $token, array $params): array
    {
        $rows = [];
        $page = $this->request('get', $path, $token, $params);
        for ($i = 0; $i < 50; $i++) {
            array_push($rows, ...($page['data'] ?? []));
            $after = $page['paging']['cursors']['after'] ?? null;
            if (! isset($page['paging']['next']) || ! $after) {
                break;
            }
            $page = $this->request('get', $path, $token, $params + ['after' => $after]);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?string $token, array $params = []): array
    {
        try {
            /** @var PendingRequest $http */
            $http = Http::acceptJson()->timeout(30);
            if ($token !== null) {
                $http = $http->withToken($token);
            }
            /** @var Response $response */
            $response = $method === 'post' ? $http->asForm()->post($this->url($path), $params) : $http->get($this->url($path), $params);
        } catch (ConnectionException) {
            Log::warning('ads.meta.connection_failed', ['path' => $this->safePath($path)]);
            throw new MetaAdsException('Meta est injoignable pour le moment. Réessayez dans quelques minutes.', 'transport');
        }

        if ($response->successful()) {
            return (array) $response->json();
        }

        $error = (array) $response->json('error', []);
        $code = (int) ($error['code'] ?? 0);
        $sub = (int) ($error['error_subcode'] ?? 0);
        $message = mb_substr((string) preg_replace('/(access_token|client_secret)=[^&\s]+/i', '$1=[redacted]',
            (string) ($error['error_user_msg'] ?? $error['message'] ?? 'Erreur Meta inconnue.')), 0, 500);

        Log::warning('ads.meta.request_failed', ['path' => $this->safePath($path), 'status' => $response->status(), 'code' => $code, 'subcode' => $sub ?: null, 'fbtrace_id' => $error['fbtrace_id'] ?? null, 'message' => $message]);

        $kind = match (true) {
            in_array($code, [102, 190], true) || in_array($sub, [458, 459, 460, 463, 464, 467], true) => 'token',
            in_array($code, [4, 17, 32, 341, 613, 80000, 80004], true) => 'throttle',
            $code === 10 || ($code >= 200 && $code <= 299) => 'permission',
            $response->serverError() => 'transport',
            default => 'rejected',
        };

        throw new MetaAdsException($message, $kind, $code);
    }

    private function safePath(string $path): string
    {
        return (string) preg_replace('/\d{6,}/', '{id}', $path);
    }

    private function url(string $path): string
    {
        return "https://graph.facebook.com/{$this->version()}/".ltrim($path, '/');
    }

    private function version(): string
    {
        return (string) (config('services.meta_social.api_version') ?: 'v26.0');
    }
}

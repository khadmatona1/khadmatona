<?php

namespace App\Modules\AdsManager\Infrastructure;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * TikTok API for Business (Marketing API v1.3) over plain REST. Auth = the
 * long-lived access token from the advertiser authorization (portal/auth ->
 * auth_code -> oauth2/access_token). Responses are always HTTP 200 with
 * {code, message, data}: code 0 = success.
 */
class TikTokAdsClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.tiktok_ads.app_id')) && filled(config('services.tiktok_ads.secret'));
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return 'https://business-api.tiktok.com/portal/auth?'.http_build_query([
            'app_id' => config('services.tiktok_ads.app_id'),
            'state' => $state,
            'redirect_uri' => $redirectUri,
        ]);
    }

    /** @return array{access_token: string, advertiser_ids: list<string>, scope: list<int|string>} */
    public function exchangeCode(string $authCode): array
    {
        $data = $this->call('post', 'oauth2/access_token/', null, [
            'app_id' => (string) config('services.tiktok_ads.app_id'),
            'secret' => (string) config('services.tiktok_ads.secret'),
            'auth_code' => $authCode,
        ]);

        return [
            'access_token' => (string) ($data['access_token'] ?? ''),
            'advertiser_ids' => array_values(array_map('strval', $data['advertiser_ids'] ?? [])),
            'scope' => array_values($data['scope'] ?? []),
        ];
    }

    /** @return list<array{advertiser_id: string, advertiser_name: string}> */
    public function advertisers(string $token): array
    {
        return array_values($this->call('get', 'oauth2/advertiser/get/', $token, [
            'app_id' => (string) config('services.tiktok_ads.app_id'),
            'secret' => (string) config('services.tiktok_ads.secret'),
        ])['list'] ?? []);
    }

    /**
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    public function advertiserInfo(array $ids, string $token): array
    {
        if ($ids === []) {
            return [];
        }

        return array_values($this->call('get', 'advertiser/info/', $token, [
            'advertiser_ids' => json_encode(array_values($ids)),
            'fields' => json_encode(['advertiser_id', 'name', 'currency', 'timezone', 'status']),
        ]) ?: []);
    }

    /** @return list<array<string, mixed>> */
    public function campaigns(string $advertiserId, string $token): array
    {
        return $this->paged('campaign/get/', $advertiserId, $token);
    }

    /** @return list<array<string, mixed>> */
    public function adgroups(string $advertiserId, string $token): array
    {
        return $this->paged('adgroup/get/', $advertiserId, $token);
    }

    /** @return list<array<string, mixed>> */
    public function ads(string $advertiserId, string $token): array
    {
        return $this->paged('ad/get/', $advertiserId, $token);
    }

    /**
     * Daily ad-level metrics. TikTok caps a day-level report at 30 days per
     * request, so longer windows are cut into chunks.
     *
     * @return list<array{dimensions: array<string, string>, metrics: array<string, string>}>
     */
    public function dailyAdReport(string $advertiserId, string $token, string $since, string $until): array
    {
        $rows = [];
        $from = new \DateTimeImmutable($since);
        $end = new \DateTimeImmutable($until);
        while ($from <= $end) {
            $to = min($from->modify('+29 days'), $end);
            $page = 1;
            do {
                $data = $this->call('get', 'report/integrated/get/', $token, [
                    'advertiser_id' => $advertiserId,
                    'report_type' => 'BASIC',
                    'data_level' => 'AUCTION_AD',
                    'dimensions' => json_encode(['ad_id', 'stat_time_day']),
                    'metrics' => json_encode(['spend', 'impressions', 'clicks', 'reach', 'conversion']),
                    'start_date' => $from->format('Y-m-d'),
                    'end_date' => $to->format('Y-m-d'),
                    'page' => $page,
                    'page_size' => 1000,
                ]);
                array_push($rows, ...($data['list'] ?? []));
                $pages = (int) data_get($data, 'page_info.total_page', 1);
                $page++;
            } while ($page <= $pages);
            $from = $to->modify('+1 day');
        }

        return $rows;
    }

    /** @param  array<string, mixed>  $body  @return array<string, mixed> */
    public function post(string $path, string $token, array $body): array
    {
        return $this->call('post', $path, $token, $body);
    }

    /** @return list<array<string, mixed>> */
    private function paged(string $path, string $advertiserId, string $token): array
    {
        $rows = [];
        $page = 1;
        do {
            $data = $this->call('get', $path, $token, ['advertiser_id' => $advertiserId, 'page' => $page, 'page_size' => 1000]);
            array_push($rows, ...($data['list'] ?? []));
            $pages = (int) data_get($data, 'page_info.total_page', 1);
            $page++;
        } while ($page <= $pages);

        return $rows;
    }

    /** @param  array<string, mixed>  $params  @return array<string, mixed> */
    private function call(string $method, string $path, ?string $token, array $params): array
    {
        try {
            $http = Http::acceptJson()->timeout(60);
            if ($token !== null) {
                $http = $http->withHeaders(['Access-Token' => $token]);
            }
            /** @var Response $response */
            $response = $method === 'post' ? $http->asJson()->post($this->url($path), $params) : $http->get($this->url($path), $params);
        } catch (ConnectionException) {
            Log::warning('ads.tiktok.connection_failed', ['path' => $path]);
            throw new TikTokAdsException('TikTok est injoignable pour le moment. Réessayez dans quelques minutes.', 'transport');
        }

        $code = (int) $response->json('code', $response->successful() ? 0 : -1);
        if ($response->successful() && $code === 0) {
            return (array) $response->json('data', []);
        }
        $message = mb_substr((string) $response->json('message', 'Erreur TikTok inconnue.'), 0, 500);
        Log::warning('ads.tiktok.request_failed', ['path' => $path, 'status' => $response->status(), 'code' => $code, 'request_id' => $response->json('request_id'), 'message' => $message]);

        $lower = strtolower($message);
        $kind = match (true) {
            in_array($code, [40104, 40105], true) || str_contains($lower, 'access token') || str_contains($lower, 'access_token') => 'token',
            in_array($code, [40001, 40002], true) || str_contains($lower, 'permission') => 'permission',
            $code === 40100 || $response->status() === 429 => 'throttle',
            $code >= 50000 || $response->serverError() => 'transport',
            default => 'rejected',
        };

        throw new TikTokAdsException($message, $kind, $code);
    }

    private function url(string $path): string
    {
        return 'https://business-api.tiktok.com/open_api/'.config('services.tiktok_ads.api_version', 'v1.3').'/'.ltrim($path, '/');
    }
}

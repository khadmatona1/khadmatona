<?php

namespace App\Modules\AdsManager\Infrastructure;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Ads API over plain REST (no SDK, like MetaAdsClient). Auth = OAuth 2
 * refresh token of the Admin's Google login; the short-lived access token is
 * cached server-side. Since Sept 2026 the API access level belongs to the
 * Google Cloud project of the OAuth client (Explorer/Basic/Standard), so the
 * developer token is optional (sent only when set, ignored by Google).
 * Customer ids are passed as digits only ("1234567890").
 */
class GoogleAdsClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/adwords';

    public function isConfigured(): bool
    {
        return filled(config('services.google_ads.client_id')) && filled(config('services.google_ads.client_secret'));
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google_ads.client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => self::SCOPE,
            // offline + consent: Google only returns a refresh token on a fresh consent.
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    /** @return array{refresh_token: string, scopes: list<string>} */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $body = $this->oauth([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ]);
        $refresh = (string) ($body['refresh_token'] ?? '');
        if ($refresh === '') {
            throw new GoogleAdsException("Google n'a pas renvoyé de jeton durable. Retirez l'accès de l'application dans votre compte Google puis reconnectez-vous.", 'token');
        }
        if (isset($body['access_token'])) {
            Cache::put($this->cacheKey($refresh), (string) $body['access_token'], max(60, (int) ($body['expires_in'] ?? 3600) - 120));
        }

        return ['refresh_token' => $refresh, 'scopes' => array_values(array_filter(explode(' ', (string) ($body['scope'] ?? ''))))];
    }

    /** Short-lived access token for a refresh token (cached ~1 h). */
    public function accessToken(string $refreshToken): string
    {
        $key = $this->cacheKey($refreshToken);
        if (is_string($cached = Cache::get($key)) && $cached !== '') {
            return $cached;
        }
        $body = $this->oauth(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
        $token = (string) ($body['access_token'] ?? '');
        Cache::put($key, $token, max(60, (int) ($body['expires_in'] ?? 3600) - 120));

        return $token;
    }

    public function forgetAccessToken(string $refreshToken): void
    {
        Cache::forget($this->cacheKey($refreshToken));
    }

    /** @return list<string> customer ids (digits) the login can open directly */
    public function accessibleCustomers(string $refreshToken): array
    {
        $names = $this->request('get', 'customers:listAccessibleCustomers', $refreshToken)['resourceNames'] ?? [];

        return array_values(array_map(fn ($n) => self::digits((string) $n), $names));
    }

    /**
     * GAQL search, every page.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $customerId, string $query, string $refreshToken, ?string $loginCustomerId = null): array
    {
        $rows = [];
        $pageToken = null;
        do {
            $body = ['query' => $query] + ($pageToken ? ['pageToken' => $pageToken] : []);
            $res = $this->request('post', 'customers/'.self::digits($customerId).'/googleAds:search', $refreshToken, $body, $loginCustomerId);
            array_push($rows, ...($res['results'] ?? []));
            $pageToken = $res['nextPageToken'] ?? null;
        } while ($pageToken);

        return $rows;
    }

    /**
     * Mutate one resource type, e.g. mutate($cid, 'campaigns', [['update' => [...], 'updateMask' => 'status']]).
     *
     * @param  list<array<string, mixed>>  $operations
     * @return array<string, mixed>
     */
    public function mutate(string $customerId, string $resource, array $operations, string $refreshToken, ?string $loginCustomerId = null): array
    {
        return $this->request('post', 'customers/'.self::digits($customerId)."/{$resource}:mutate", $refreshToken, ['operations' => $operations], $loginCustomerId);
    }

    public static function digits(string $id): string
    {
        return (string) preg_replace('/\D/', '', str_starts_with($id, 'customers/') ? explode('/', $id)[1] : $id);
    }

    /** @param  array<string, mixed>  $params  @return array<string, mixed> */
    private function oauth(array $params): array
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(20)->post('https://oauth2.googleapis.com/token', $params + [
                'client_id' => config('services.google_ads.client_id'),
                'client_secret' => config('services.google_ads.client_secret'),
            ]);
        } catch (ConnectionException) {
            throw new GoogleAdsException('Google est injoignable pour le moment. Réessayez dans quelques minutes.', 'transport');
        }
        if ($response->successful()) {
            return (array) $response->json();
        }
        $error = (string) $response->json('error', '');
        Log::warning('ads.google.oauth_failed', ['status' => $response->status(), 'error' => $error]);

        throw new GoogleAdsException(match ($error) {
            'invalid_grant' => 'La connexion Google a expiré ou a été révoquée. Reconnectez Google Ads.',
            'invalid_client', 'unauthorized_client' => 'Client OAuth Google invalide (GOOGLE_ADS_CLIENT_ID / GOOGLE_ADS_CLIENT_SECRET).',
            'redirect_uri_mismatch' => "L'adresse de retour n'est pas autorisée dans le client OAuth Google.",
            default => 'Connexion Google refusée ('.($error ?: $response->status()).').',
        }, $error === 'invalid_grant' ? 'token' : 'rejected');
    }

    /** @param  array<string, mixed>  $body  @return array<string, mixed> */
    private function request(string $method, string $path, string $refreshToken, array $body = [], ?string $loginCustomerId = null, bool $retried = false): array
    {
        $headers = [];
        if (filled($token = config('services.google_ads.developer_token'))) {
            $headers['developer-token'] = (string) $token;
        }
        if ($login = self::digits((string) ($loginCustomerId ?: config('services.google_ads.login_customer_id')))) {
            $headers['login-customer-id'] = $login;
        }
        try {
            $http = Http::acceptJson()->timeout(60)->withToken($this->accessToken($refreshToken))->withHeaders($headers);
            /** @var Response $response */
            $response = $method === 'post' ? $http->post($this->url($path), $body) : $http->get($this->url($path));
        } catch (ConnectionException) {
            Log::warning('ads.google.connection_failed', ['path' => $this->safePath($path)]);
            throw new GoogleAdsException('Google Ads est injoignable pour le moment. Réessayez dans quelques minutes.', 'transport');
        }

        if ($response->successful()) {
            return (array) $response->json();
        }

        $error = (array) $response->json('error', []);
        $detail = (array) data_get($error, 'details.0.errors.0', []);
        $code = array_values((array) ($detail['errorCode'] ?? []))[0] ?? null;
        $status = (string) ($error['status'] ?? '');
        // An access token revoked early: drop it and retry once with a fresh one.
        if ($response->status() === 401 && ! $retried && $code === null) {
            $this->forgetAccessToken($refreshToken);

            return $this->request($method, $path, $refreshToken, $body, $loginCustomerId, true);
        }
        $message = mb_substr((string) ($detail['message'] ?? $error['message'] ?? 'Erreur Google Ads inconnue.'), 0, 500);
        Log::warning('ads.google.request_failed', ['path' => $this->safePath($path), 'status' => $response->status(), 'code' => $code, 'request_id' => data_get($error, 'details.0.requestId'), 'message' => $message]);

        $kind = match (true) {
            in_array($code, ['DEVELOPER_TOKEN_NOT_APPROVED', 'DEVELOPER_TOKEN_PROHIBITED', 'DEVELOPER_TOKEN_NOT_ON_ALLOWLIST', 'CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION'], true) || str_contains($message, 'CLOUD_PROJECT_NOT_APPROVED') => 'developer_token',
            $status === 'UNAUTHENTICATED' || in_array($code, ['OAUTH_TOKEN_EXPIRED', 'OAUTH_TOKEN_REVOKED', 'OAUTH_TOKEN_INVALID'], true) => 'token',
            $status === 'PERMISSION_DENIED' => 'permission',
            $status === 'RESOURCE_EXHAUSTED' => 'throttle',
            $response->serverError() => 'transport',
            default => 'rejected',
        };
        if ($kind === 'developer_token') {
            $message = "Le projet Google Cloud n'a pas encore l'accès Google Ads API aux vrais comptes (niveau Test) : demandez l'accès Explorer ou Basic dans Google Cloud Console > Google Ads API. ".$message;
        }

        throw new GoogleAdsException($message, $kind);
    }

    private function cacheKey(string $refreshToken): string
    {
        return 'ads.google.access.'.hash('sha256', $refreshToken);
    }

    private function safePath(string $path): string
    {
        return (string) preg_replace('/\d{6,}/', '{id}', $path);
    }

    private function url(string $path): string
    {
        $version = (string) config('services.google_ads.api_version', 'v26');

        return "https://googleads.googleapis.com/{$version}/".ltrim($path, '/');
    }
}

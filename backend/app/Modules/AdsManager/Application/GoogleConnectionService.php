<?php

namespace App\Modules\AdsManager\Application;

use App\Models\User;
use App\Modules\AdsManager\Domain\Models\AdAccount;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use App\Modules\AdsManager\Infrastructure\GoogleAdsClient;
use App\Modules\AdsManager\Infrastructure\GoogleAdsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Connects Google Ads (Google login with the adwords scope) and mirrors the
 * advertiser accounts the login reaches, directly or through a Manager (MCC).
 * The refresh token is stored encrypted in ads_connections.access_token
 * (platform = google); ads_accounts.external_id = "customers/{id}".
 */
class GoogleConnectionService
{
    public const PLATFORM = 'google';

    public function __construct(private readonly GoogleAdsClient $google) {}

    public function connection(): ?AdConnection
    {
        return AdConnection::where('platform', self::PLATFORM)->first();
    }

    public function requireConnection(): AdConnection
    {
        return $this->connection() ?? throw new AdsException('Aucun compte Google Ads connecté. Connectez-le dans Ads Manager › Connexions.', 409, 'not_connected');
    }

    public function authorizationUrl(User $user): string
    {
        $this->ensureConfigured();
        $state = Str::random(40);
        Cache::put('ads.google.oauth.'.hash('sha256', $state), $user->id, 600);

        return $this->google->authorizationUrl($state, $this->redirectUri());
    }

    public function completeLogin(User $user, string $code, string $state): AdConnection
    {
        $this->ensureConfigured();
        $owner = Cache::pull('ads.google.oauth.'.hash('sha256', $state));
        if ($owner === null || (int) $owner !== (int) $user->id) {
            throw new AdsException('La session de connexion Google a expiré. Recommencez.', 422, 'invalid_oauth_state');
        }
        $token = $this->call(fn () => $this->google->exchangeCode($code, $this->redirectUri()));
        if (! in_array(GoogleAdsClient::SCOPE, $token['scopes'], true) && $token['scopes'] !== []) {
            throw new AdsException("L'autorisation « Gérer vos campagnes Google Ads » n'a pas été accordée. Recommencez en cochant la case.", 422, 'google_scope_missing');
        }

        $connection = AdConnection::firstOrNew(['platform' => self::PLATFORM]);
        $connection->fill([
            'access_token' => $token['refresh_token'],
            'token_type' => 'user',
            'token_expires_at' => null,
            'granted_scopes' => $token['scopes'] ?: [GoogleAdsClient::SCOPE],
            'status' => 'connected',
            'connected_by' => $user->id,
        ]);
        $connection->save();
        AdsLog::record($user, 'connect', 'Connexion Google Ads via Google');

        return $this->refreshAccounts($connection);
    }

    public function disconnect(User $user): void
    {
        if ($c = $this->connection()) {
            $this->google->forgetAccessToken($c->access_token);
            $c->delete();
        }
        AdsLog::record($user, 'disconnect', 'Connexion Google Ads supprimée');
    }

    /**
     * Reads every advertiser account the login reaches. A Manager account is
     * walked one level down; the manager used is kept per account because
     * Google wants it in the login-customer-id header of every call.
     */
    public function refreshAccounts(AdConnection $connection): AdConnection
    {
        $refresh = $connection->access_token;
        try {
            $found = [];
            $managers = [];
            foreach ($this->google->accessibleCustomers($refresh) as $root) {
                try {
                    $rows = $this->google->search($root, 'SELECT customer_client.id, customer_client.descriptive_name, customer_client.currency_code, '
                        .'customer_client.time_zone, customer_client.manager, customer_client.status, customer_client.level '
                        .'FROM customer_client WHERE customer_client.level <= 1', $refresh, $root);
                } catch (GoogleAdsException $e) {
                    if ($e->isTokenProblem() || $e->kind === 'developer_token') {
                        throw $e;
                    }

                    continue; // e.g. a cancelled account still listed as accessible
                }
                foreach ($rows as $row) {
                    $c = (array) ($row['customerClient'] ?? []);
                    $id = GoogleAdsClient::digits((string) ($c['id'] ?? ''));
                    if ($id === '') {
                        continue;
                    }
                    if (! empty($c['manager'])) {
                        $managers[$id] = (string) ($c['descriptiveName'] ?? $id);

                        continue;
                    }
                    // Prefer reaching an account through its manager (level 1) over directly.
                    if (! isset($found[$id]) || (int) ($c['level'] ?? 0) === 1) {
                        $found[$id] = $c + ['login' => $root];
                    }
                }
            }

            $logins = [];
            $new = 0;
            foreach ($found as $id => $c) {
                $account = AdAccount::firstOrNew(['external_id' => "customers/{$id}"]);
                $isNew = ! $account->exists;
                $account->fill([
                    'connection_id' => $connection->id,
                    'platform' => self::PLATFORM,
                    'name' => (string) ($c['descriptiveName'] ?? '') ?: self::formatId($id),
                    'currency' => strtoupper((string) ($c['currencyCode'] ?? 'MAD')),
                    'timezone' => $c['timeZone'] ?? null,
                    // Same convention as Meta: 1 = active.
                    'account_status' => ($c['status'] ?? 'ENABLED') === 'ENABLED' ? 1 : 2,
                ]);
                if ($isNew) {
                    if ($account->currency === 'MAD') {
                        $account->fx_rate_to_mad = 1; // other currencies keep the column default until the admin sets the rate
                    }
                    $account->is_selected = count($found) === 1; // several accounts: the admin picks which to follow
                    $new++;
                }
                $account->save();
                $logins[$id] = $c['login'];
            }

            $connection->settings = array_merge($connection->settings ?? [], ['login_customers' => $logins, 'managers' => $managers]);
            $managerName = $managers ? reset($managers) : null;
            $connection->business_id = $managers ? (string) array_key_first($managers) : null;
            $connection->business_name = $managerName;
            $connection->status = 'connected';
            $connection->last_error = null;
        } catch (GoogleAdsException $e) {
            $connection->status = $e->isTokenProblem() ? 'needs_reconnect' : 'error';
            $connection->last_error = $e->getMessage();
            $connection->save();

            throw new AdsException($e->getMessage(), 502, 'google_'.$e->kind);
        }
        $connection->save();

        return $connection->fresh();
    }

    /** Manager account id to send as login-customer-id for this account (null = direct access). */
    public function loginCustomerFor(AdConnection $connection, AdAccount $account): ?string
    {
        $id = GoogleAdsClient::digits($account->external_id);
        $login = $connection->setting("login_customers.{$id}");

        return $login && $login !== $id ? (string) $login : (config('services.google_ads.login_customer_id') ?: null);
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $c = $this->connection();

        return [
            'configured' => $this->google->isConfigured(),
            'connected' => $c !== null,
            'redirect_uri' => $this->redirectUri(),
            'connection' => $c ? [
                'status' => $c->status,
                'manager_id' => $c->business_id ? self::formatId($c->business_id) : null,
                'manager_name' => $c->business_name,
                'last_synced_at' => $c->last_synced_at?->toIso8601String(),
                'last_error' => $c->last_error,
                'connected_at' => $c->created_at?->toIso8601String(),
            ] : null,
            'accounts' => $c ? AdAccount::where('connection_id', $c->id)->orderBy('name')->get()->map(fn (AdAccount $a) => [
                'id' => $a->id, 'external_id' => self::formatId(GoogleAdsClient::digits($a->external_id)), 'name' => $a->name,
                'currency' => $a->currency, 'timezone' => $a->timezone, 'active' => $a->account_status === 1,
                'fx_rate_to_mad' => $a->fx_rate_to_mad, 'is_selected' => $a->is_selected, 'last_synced_at' => $a->last_synced_at?->toIso8601String(),
            ])->all() : [],
        ];
    }

    /** @param  list<array{id: int, fx_rate_to_mad?: float, is_selected?: bool}>  $accounts */
    public function updateAccounts(User $user, array $accounts): void
    {
        $c = $this->requireConnection();
        foreach ($accounts as $row) {
            AdAccount::where('id', $row['id'])->where('connection_id', $c->id)->update(array_filter([
                'fx_rate_to_mad' => $row['fx_rate_to_mad'] ?? null,
                'is_selected' => isset($row['is_selected']) ? (bool) $row['is_selected'] : null,
            ], fn ($v) => $v !== null));
        }
        AdsLog::record($user, 'settings', 'Comptes Google Ads suivis modifiés', details: ['accounts' => $accounts]);
    }

    public static function formatId(string $digits): string
    {
        return strlen($digits) === 10 ? substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6) : $digits;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    public function call(callable $call): mixed
    {
        try {
            return $call();
        } catch (GoogleAdsException $e) {
            if ($e->isTokenProblem()) {
                AdConnection::where('platform', self::PLATFORM)->update(['status' => 'needs_reconnect', 'last_error' => $e->getMessage()]);
            }

            throw new AdsException($e->getMessage(), $e->kind === 'permission' ? 403 : 502, 'google_'.$e->kind);
        }
    }

    private function ensureConfigured(): void
    {
        if (! $this->google->isConfigured()) {
            throw new AdsException("Google Ads n'est pas configuré sur le serveur (GOOGLE_ADS_CLIENT_ID / GOOGLE_ADS_CLIENT_SECRET / GOOGLE_ADS_DEVELOPER_TOKEN).", 409, 'not_configured');
        }
    }

    private function redirectUri(): string
    {
        return (string) (config('services.google_ads.redirect_uri') ?: rtrim((string) config('app.frontend_url'), '/').'/dashboard/ads/connections/google/callback');
    }
}

<?php

namespace App\Modules\AdsManager\Application;

use App\Models\User;
use App\Modules\AdsManager\Domain\Models\AdAccount;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use App\Modules\AdsManager\Infrastructure\TikTokAdsClient;
use App\Modules\AdsManager\Infrastructure\TikTokAdsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Connects TikTok Ads (advertiser authorization on business-api.tiktok.com)
 * and mirrors the advertiser accounts the authorization covers. The access
 * token (long-lived) is stored encrypted in ads_connections.access_token
 * (platform = tiktok); ads_accounts.external_id = "tiktok:{advertiser_id}".
 */
class TikTokConnectionService
{
    public const PLATFORM = 'tiktok';

    public function __construct(private readonly TikTokAdsClient $tiktok) {}

    public function connection(): ?AdConnection
    {
        return AdConnection::where('platform', self::PLATFORM)->first();
    }

    public function requireConnection(): AdConnection
    {
        return $this->connection() ?? throw new AdsException('Aucun compte TikTok Ads connecté. Connectez-le dans Ads Manager › Connexions.', 409, 'not_connected');
    }

    public function authorizationUrl(User $user): string
    {
        $this->ensureConfigured();
        $state = Str::random(40);
        Cache::put('ads.tiktok.oauth.'.hash('sha256', $state), $user->id, 600);

        return $this->tiktok->authorizationUrl($state, $this->redirectUri());
    }

    public function completeLogin(User $user, string $authCode, string $state): AdConnection
    {
        $this->ensureConfigured();
        $owner = Cache::pull('ads.tiktok.oauth.'.hash('sha256', $state));
        if ($owner === null || (int) $owner !== (int) $user->id) {
            throw new AdsException('La session de connexion TikTok a expiré. Recommencez.', 422, 'invalid_oauth_state');
        }
        $token = $this->call(fn () => $this->tiktok->exchangeCode($authCode));
        if ($token['access_token'] === '') {
            throw new AdsException("TikTok n'a pas renvoyé de jeton d'accès. Recommencez.", 502, 'tiktok_rejected');
        }

        $connection = AdConnection::firstOrNew(['platform' => self::PLATFORM]);
        $connection->fill([
            'access_token' => $token['access_token'],
            'token_type' => 'user',
            'token_expires_at' => null,
            'granted_scopes' => array_map('strval', $token['scope']),
            'status' => 'connected',
            'connected_by' => $user->id,
        ]);
        $connection->save();
        AdsLog::record($user, 'connect', 'Connexion TikTok Ads');

        return $this->refreshAccounts($connection);
    }

    public function disconnect(User $user): void
    {
        $this->connection()?->delete();
        AdsLog::record($user, 'disconnect', 'Connexion TikTok Ads supprimée');
    }

    public function refreshAccounts(AdConnection $connection): AdConnection
    {
        $token = $connection->access_token;
        try {
            $advertisers = $this->tiktok->advertisers($token);
            $info = collect($this->tiktok->advertiserInfo(array_map(fn ($a) => (string) $a['advertiser_id'], $advertisers), $token))
                ->keyBy(fn ($row) => (string) ($row['advertiser_id'] ?? ''));
            foreach ($advertisers as $row) {
                $id = (string) $row['advertiser_id'];
                $details = (array) ($info[$id] ?? []);
                $account = AdAccount::firstOrNew(['external_id' => "tiktok:{$id}"]);
                $isNew = ! $account->exists;
                $account->fill([
                    'connection_id' => $connection->id,
                    'platform' => self::PLATFORM,
                    'name' => (string) ($details['name'] ?? $row['advertiser_name'] ?? $id),
                    'currency' => strtoupper((string) ($details['currency'] ?? 'USD')),
                    'timezone' => $details['timezone'] ?? null,
                    'account_status' => in_array($details['status'] ?? 'STATUS_ENABLE', ['STATUS_ENABLE', 'STATUS_LIMIT'], true) ? 1 : 2,
                ]);
                if ($isNew) {
                    if ($account->currency === 'MAD') {
                        $account->fx_rate_to_mad = 1; // other currencies keep the column default until the admin sets the rate
                    }
                    $account->is_selected = count($advertisers) === 1;
                }
                $account->save();
            }
            $connection->status = 'connected';
            $connection->last_error = null;
        } catch (TikTokAdsException $e) {
            $connection->status = $e->isTokenProblem() ? 'needs_reconnect' : 'error';
            $connection->last_error = $e->getMessage();
            $connection->save();

            throw new AdsException($e->getMessage(), 502, 'tiktok_'.$e->kind);
        }
        $connection->save();

        return $connection->fresh();
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $c = $this->connection();

        return [
            'configured' => $this->tiktok->isConfigured(),
            'connected' => $c !== null,
            'redirect_uri' => $this->redirectUri(),
            'connection' => $c ? [
                'status' => $c->status,
                'last_synced_at' => $c->last_synced_at?->toIso8601String(),
                'last_error' => $c->last_error,
                'connected_at' => $c->created_at?->toIso8601String(),
            ] : null,
            'accounts' => $c ? AdAccount::where('connection_id', $c->id)->orderBy('name')->get()->map(fn (AdAccount $a) => [
                'id' => $a->id, 'external_id' => self::advertiserId($a), 'name' => $a->name,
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
        AdsLog::record($user, 'settings', 'Comptes TikTok Ads suivis modifiés', details: ['accounts' => $accounts]);
    }

    public static function advertiserId(AdAccount $account): string
    {
        return substr($account->external_id, strlen('tiktok:'));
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
        } catch (TikTokAdsException $e) {
            if ($e->isTokenProblem()) {
                AdConnection::where('platform', self::PLATFORM)->update(['status' => 'needs_reconnect', 'last_error' => $e->getMessage()]);
            }

            throw new AdsException($e->getMessage(), $e->kind === 'permission' ? 403 : 502, 'tiktok_'.$e->kind);
        }
    }

    private function ensureConfigured(): void
    {
        if (! $this->tiktok->isConfigured()) {
            throw new AdsException("TikTok Ads n'est pas configuré sur le serveur (TIKTOK_ADS_APP_ID / TIKTOK_ADS_SECRET).", 409, 'not_configured');
        }
    }

    private function redirectUri(): string
    {
        return (string) (config('services.tiktok_ads.redirect_uri') ?: rtrim((string) config('app.frontend_url'), '/').'/dashboard/ads/connections/tiktok/callback');
    }
}

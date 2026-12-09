<?php

namespace App\Modules\AdsManager\Application;

use App\Models\User;
use App\Modules\AdsManager\Domain\Models\AdAccount;
use App\Modules\AdsManager\Domain\Models\AdAsset;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use App\Modules\AdsManager\Infrastructure\MetaAdsClient;
use App\Modules\AdsManager\Infrastructure\MetaAdsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Connects the Meta Business Portfolio (Facebook login with the ads
 * permissions, or a system-user token pasted by the admin) and mirrors its
 * assets: ad accounts, Pages, Instagram accounts, WhatsApp numbers, pixels.
 * The token never leaves the server (encrypted column, hidden attribute).
 */
class MetaConnectionService
{
    public function __construct(private readonly MetaAdsClient $meta) {}

    public function connection(): ?AdConnection
    {
        return AdConnection::where('platform', 'meta')->first();
    }

    public function authorizationUrl(User $user): string
    {
        $this->ensureConfigured();
        $state = Str::random(40);
        Cache::put('ads.oauth.'.hash('sha256', $state), $user->id, 600);

        return $this->meta->authorizationUrl($state, $this->redirectUri());
    }

    public function completeLogin(User $user, string $code, string $state): AdConnection
    {
        $this->ensureConfigured();
        // Redis hands numeric values back as strings, so compare as ints.
        $owner = Cache::pull('ads.oauth.'.hash('sha256', $state));
        if ($owner === null || (int) $owner !== (int) $user->id) {
            throw new AdsException('La session de connexion Meta a expiré. Recommencez.', 422, 'invalid_oauth_state');
        }
        $token = $this->call(fn () => $this->meta->exchangeCode($code, $this->redirectUri()));

        return $this->store($user, $token['token'], 'user', $token['expires_at']);
    }

    public function connectWithToken(User $user, string $token): AdConnection
    {
        return $this->store($user, trim($token), 'system', null);
    }

    public function disconnect(User $user): void
    {
        $this->connection()?->delete();
        AdsLog::record($user, 'disconnect', 'Connexion Meta Ads supprimée');
    }

    /** Re-reads permissions and every asset. Ad accounts are kept (with their history) and updated in place. */
    public function refreshAssets(AdConnection $connection): AdConnection
    {
        $token = $connection->access_token;
        try {
            $perms = $this->meta->permissions($token);
            $connection->granted_scopes = $perms['granted'];
            $connection->declined_scopes = $perms['declined'];

            $business = $this->meta->businesses($token)[0] ?? null;
            $connection->business_id = $business['id'] ?? $connection->business_id;
            $connection->business_name = $business['name'] ?? $connection->business_name;

            foreach ($this->meta->adAccounts($token) as $row) {
                $account = AdAccount::firstOrNew(['external_id' => (string) $row['id']]);
                $account->fill([
                    'connection_id' => $connection->id,
                    'name' => (string) ($row['name'] ?? $row['id']),
                    'currency' => strtoupper((string) ($row['currency'] ?? 'MAD')),
                    'timezone' => $row['timezone_name'] ?? null,
                    'account_status' => isset($row['account_status']) ? (int) $row['account_status'] : null,
                    // spend_cap / amount_spent come in the account currency's minor unit.
                    'spend_cap_cents' => isset($row['spend_cap']) && (int) $row['spend_cap'] > 0 ? (int) $row['spend_cap'] : null,
                    'amount_spent_cents' => isset($row['amount_spent']) ? (int) $row['amount_spent'] : null,
                ]);
                if (! $account->exists && $account->currency === 'MAD') {
                    $account->fx_rate_to_mad = 1;
                }
                $account->save();
            }

            $seen = [];
            foreach ($this->meta->pages($token) as $page) {
                $seen[] = $this->asset($connection, 'page', (string) $page['id'], (string) $page['name']);
                if (isset($page['instagram_business_account']['id'])) {
                    $ig = $page['instagram_business_account'];
                    $seen[] = $this->asset($connection, 'instagram', (string) $ig['id'], '@'.($ig['username'] ?? $ig['id']), ['page_id' => (string) $page['id']]);
                }
            }
            if ($connection->business_id) {
                foreach ($this->optional(fn () => $this->meta->whatsappNumbers($connection->business_id, $token)) as $n) {
                    $seen[] = $this->asset($connection, 'whatsapp', (string) $n['id'], (string) ($n['display_phone_number'] ?? $n['id']), [
                        'verified_name' => $n['verified_name'] ?? null, 'quality' => $n['quality_rating'] ?? null, 'waba_id' => $n['waba_id'] ?? null,
                    ]);
                }
            }
            foreach (AdAccount::where('connection_id', $connection->id)->get() as $account) {
                foreach ($this->optional(fn () => $this->meta->pixels($account->external_id, $token)) as $px) {
                    $seen[] = $this->asset($connection, 'pixel', (string) $px['id'], (string) ($px['name'] ?? $px['id']), [
                        'last_fired_time' => $px['last_fired_time'] ?? null, 'account_id' => $account->external_id,
                    ]);
                }
            }
            AdAsset::where('connection_id', $connection->id)->whereNotIn('id', $seen)->delete();

            $connection->status = 'connected';
            $connection->last_error = null;
        } catch (MetaAdsException $e) {
            $connection->status = $e->isTokenProblem() ? 'needs_reconnect' : 'error';
            $connection->last_error = $e->getMessage();
            $connection->save();

            throw new AdsException($e->getMessage(), 502, 'meta_'.$e->kind);
        }
        $connection->save();

        return $connection->fresh();
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $c = $this->connection();
        $required = MetaAdsClient::scopes();

        return [
            'configured' => $this->meta->isConfigured(),
            'connected' => $c !== null,
            'connection' => $c ? [
                'status' => $c->status,
                'business_id' => $c->business_id,
                'business_name' => $c->business_name,
                'token_type' => $c->token_type,
                'token_expires_at' => $c->token_expires_at?->toIso8601String(),
                'last_synced_at' => $c->last_synced_at?->toIso8601String(),
                'last_error' => $c->last_error,
                'connected_at' => $c->created_at?->toIso8601String(),
                'settings' => $this->settings($c),
            ] : null,
            'permissions' => array_map(fn (string $p) => [
                'name' => $p,
                'granted' => in_array($p, $c?->granted_scopes ?? [], true),
            ], $required),
            'accounts' => $c ? AdAccount::where('connection_id', $c->id)->orderBy('name')->get()->map(fn (AdAccount $a) => [
                'id' => $a->id, 'external_id' => $a->external_id, 'name' => $a->name, 'currency' => $a->currency, 'timezone' => $a->timezone,
                'account_status' => $a->account_status, 'active' => $a->account_status === 1, 'spend_cap_cents' => $a->spend_cap_cents,
                'amount_spent_cents' => $a->amount_spent_cents, 'fx_rate_to_mad' => $a->fx_rate_to_mad, 'is_selected' => $a->is_selected,
                'last_synced_at' => $a->last_synced_at?->toIso8601String(),
            ])->all() : [],
            'assets' => $c ? AdAsset::where('connection_id', $c->id)->orderBy('type')->orderBy('name')->get()
                ->map(fn (AdAsset $a) => ['id' => $a->id, 'type' => $a->type, 'external_id' => $a->external_id, 'name' => $a->name, 'meta' => $a->meta])->all() : [],
            'platforms' => [
                ['key' => 'meta', 'name' => 'Meta (Facebook, Instagram, Messenger, WhatsApp)', 'available' => true],
                ['key' => 'tiktok', 'name' => 'TikTok Ads', 'available' => false],
                ['key' => 'snapchat', 'name' => 'Snapchat Ads', 'available' => false],
                ['key' => 'linkedin', 'name' => 'LinkedIn Ads', 'available' => false],
                ['key' => 'google', 'name' => 'Google Ads', 'available' => false],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function settings(AdConnection $c): array
    {
        return [
            'capi_enabled' => (bool) $c->setting('capi_enabled', false),
            'capi_dataset_id' => $c->setting('capi_dataset_id'),
            'alert_spend_without_qualified' => (int) $c->setting('alert_spend_without_qualified', 50000),
            'alert_max_cost_per_qualified' => (int) $c->setting('alert_max_cost_per_qualified', 30000),
            'default_page_id' => $c->setting('default_page_id'),
            'default_instagram_id' => $c->setting('default_instagram_id'),
            'default_whatsapp_id' => $c->setting('default_whatsapp_id'),
        ];
    }

    /** @param  array<string, mixed>  $values */
    public function updateSettings(User $user, array $values, array $accounts = []): void
    {
        $c = $this->requireConnection();
        $c->settings = array_merge($c->settings ?? [], $values);
        $c->save();
        foreach ($accounts as $row) {
            AdAccount::where('id', $row['id'])->update(array_filter([
                'fx_rate_to_mad' => $row['fx_rate_to_mad'] ?? null,
                'is_selected' => isset($row['is_selected']) ? (bool) $row['is_selected'] : null,
            ], fn ($v) => $v !== null));
        }
        AdsLog::record($user, 'settings', 'Paramètres Ads Manager modifiés', details: ['settings' => $values, 'accounts' => $accounts]);
    }

    public function requireConnection(): AdConnection
    {
        return $this->connection() ?? throw new AdsException('Aucun compte Meta Ads connecté. Connectez-le dans Ads Manager › Connexions.', 409, 'not_connected');
    }

    private function store(User $user, string $token, string $type, ?int $expiresAt): AdConnection
    {
        if ($token === '') {
            throw new AdsException('Token Meta vide.');
        }
        // Validate before saving anything: a bad token must not replace a working one.
        $this->call(fn () => $this->meta->permissions($token));

        $connection = AdConnection::firstOrNew(['platform' => 'meta']);
        $connection->fill([
            'access_token' => $token,
            'token_type' => $type,
            'token_expires_at' => $expiresAt ? now()->setTimestamp($expiresAt) : null,
            'status' => 'connected',
            'connected_by' => $user->id,
        ]);
        $connection->save();
        AdsLog::record($user, 'connect', $type === 'system' ? 'Connexion Meta par token système' : 'Connexion Meta via Facebook');

        return $this->refreshAssets($connection);
    }

    /** @param  array<string, mixed>  $meta */
    private function asset(AdConnection $c, string $type, string $id, string $name, array $meta = []): int
    {
        return AdAsset::updateOrCreate(['type' => $type, 'external_id' => $id], ['connection_id' => $c->id, 'name' => $name, 'meta' => $meta ?: null])->id;
    }

    /**
     * An asset list the token may not be allowed to read (e.g. WhatsApp without
     * whatsapp_business_management) is shown empty instead of failing the whole refresh.
     *
     * @param  callable(): list<array<string, mixed>>  $call
     * @return list<array<string, mixed>>
     */
    private function optional(callable $call): array
    {
        try {
            return $call();
        } catch (MetaAdsException $e) {
            if ($e->isTokenProblem()) {
                throw $e;
            }

            return [];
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
            throw new AdsException($e->getMessage(), 502, 'meta_'.$e->kind);
        }
    }

    private function ensureConfigured(): void
    {
        if (! $this->meta->isConfigured()) {
            throw new AdsException("L'application Meta n'est pas configurée (META_SOCIAL_APP_ID / META_SOCIAL_APP_SECRET).", 409, 'not_configured');
        }
    }

    private function redirectUri(): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/dashboard/ads/connections/callback';
    }
}

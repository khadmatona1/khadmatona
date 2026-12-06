<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdConnection extends Model
{
    protected $table = 'ads_connections';

    protected $fillable = ['platform', 'business_id', 'business_name', 'access_token', 'token_type', 'token_expires_at', 'granted_scopes', 'declined_scopes', 'status', 'last_error', 'last_synced_at', 'settings', 'connected_by'];

    protected $hidden = ['access_token'];

    public function accounts(): HasMany
    {
        return $this->hasMany(AdAccount::class, 'connection_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(AdAsset::class, 'connection_id');
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'token_expires_at' => 'datetime', 'granted_scopes' => 'array', 'declined_scopes' => 'array', 'last_synced_at' => 'datetime', 'settings' => 'array'];
    }
}

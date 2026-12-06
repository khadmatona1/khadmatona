<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdAccount extends Model
{
    protected $table = 'ads_accounts';

    protected $fillable = ['connection_id', 'platform', 'external_id', 'name', 'currency', 'timezone', 'account_status', 'spend_cap_cents', 'amount_spent_cents', 'fx_rate_to_mad', 'is_selected', 'last_synced_at'];

    public function campaigns(): HasMany
    {
        return $this->hasMany(AdCampaign::class, 'account_id');
    }

    protected function casts(): array
    {
        return ['fx_rate_to_mad' => 'float', 'is_selected' => 'boolean', 'last_synced_at' => 'datetime'];
    }
}

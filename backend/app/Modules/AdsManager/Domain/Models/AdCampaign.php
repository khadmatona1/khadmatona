<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdCampaign extends Model
{
    protected $table = 'ads_campaigns';

    protected $fillable = ['account_id', 'external_id', 'name', 'objective', 'status', 'effective_status', 'special_ad_categories', 'daily_budget_cents', 'lifetime_budget_cents', 'start_time', 'stop_time', 'service', 'allocation', 'property_id', 'created_in_app', 'created_by', 'synced_at'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(AdAccount::class, 'account_id');
    }

    public function adsets(): HasMany
    {
        return $this->hasMany(AdSet::class, 'campaign_id');
    }

    public function ads(): HasMany
    {
        return $this->hasMany(Ad::class, 'campaign_id');
    }

    protected function casts(): array
    {
        return ['special_ad_categories' => 'array', 'start_time' => 'datetime', 'stop_time' => 'datetime', 'created_in_app' => 'boolean', 'synced_at' => 'datetime'];
    }
}

<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdSet extends Model
{
    protected $table = 'ads_adsets';

    protected $fillable = ['campaign_id', 'external_id', 'name', 'status', 'effective_status', 'optimization_goal', 'destination_type', 'daily_budget_cents', 'lifetime_budget_cents', 'targeting', 'start_time', 'end_time'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdCampaign::class, 'campaign_id');
    }

    protected function casts(): array
    {
        return ['targeting' => 'array', 'start_time' => 'datetime', 'end_time' => 'datetime'];
    }
}

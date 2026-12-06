<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ad extends Model
{
    protected $table = 'ads_ads';

    protected $fillable = ['adset_id', 'campaign_id', 'external_id', 'name', 'status', 'effective_status', 'creative_external_id', 'creative_type', 'title', 'body', 'thumbnail_url', 'call_to_action', 'review_feedback', 'launched_at'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdCampaign::class, 'campaign_id');
    }

    public function adset(): BelongsTo
    {
        return $this->belongsTo(AdSet::class, 'adset_id');
    }

    protected function casts(): array
    {
        return ['review_feedback' => 'array', 'launched_at' => 'datetime'];
    }
}

<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class AdInsight extends Model
{
    protected $table = 'ads_insights_daily';

    protected $fillable = ['ad_id', 'campaign_id', 'date', 'platform', 'spend_cents', 'impressions', 'reach', 'clicks', 'conversations', 'meta_leads', 'frequency'];

    protected function casts(): array
    {
        return ['date' => 'date', 'frequency' => 'float'];
    }
}

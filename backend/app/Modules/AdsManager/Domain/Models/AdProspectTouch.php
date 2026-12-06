<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class AdProspectTouch extends Model
{
    protected $table = 'ads_prospect_touches';

    protected $fillable = ['prospect_id', 'source', 'ad_external_id', 'ref', 'headline', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }
}

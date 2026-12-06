<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdChangeRequest extends Model
{
    protected $table = 'ads_change_requests';

    protected $fillable = ['campaign_id', 'type', 'payload', 'status', 'requested_by', 'decided_by', 'decided_at', 'error'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdCampaign::class, 'campaign_id');
    }

    protected function casts(): array
    {
        return ['payload' => 'array', 'decided_at' => 'datetime'];
    }
}

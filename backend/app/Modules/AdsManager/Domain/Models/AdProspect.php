<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdProspect extends Model
{
    protected $table = 'ads_prospects';

    protected $fillable = ['phone', 'name', 'email', 'lead_id', 'conversation_id', 'assigned_user_id', 'platform', 'channel', 'first_contact_at', 'first_response_at', 'campaign_id', 'ad_id', 'campaign_external_id', 'adset_external_id', 'ad_external_id', 'creative_external_id', 'campaign_name', 'attribution_source', 'attribution_ref', 'attributed_at', 'status', 'disqualification_reason', 'qualification', 'service', 'revenue_cents', 'qualified_at', 'appointment_at', 'visited_at', 'converted_at', 'status_changed_at', 'capi_sent', 'form_id', 'form_answers', 'call_attempts', 'last_call_at', 'callback_at', 'assigned_at'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdCampaign::class, 'campaign_id');
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class, 'ad_id');
    }

    public function adTouches(): HasMany
    {
        return $this->hasMany(AdProspectTouch::class, 'prospect_id');
    }

    protected function casts(): array
    {
        return ['first_contact_at' => 'datetime', 'first_response_at' => 'datetime', 'attributed_at' => 'datetime', 'qualification' => 'array', 'qualified_at' => 'datetime', 'appointment_at' => 'datetime', 'visited_at' => 'datetime', 'converted_at' => 'datetime', 'status_changed_at' => 'datetime', 'capi_sent' => 'array', 'form_answers' => 'array', 'last_call_at' => 'datetime', 'callback_at' => 'datetime', 'assigned_at' => 'datetime'];
    }
}

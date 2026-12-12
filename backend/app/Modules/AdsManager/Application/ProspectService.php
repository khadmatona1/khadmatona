<?php

namespace App\Modules\AdsManager\Application;

use App\Core\Support\Phone\PhoneNumber;
use App\Models\User;
use App\Modules\AdsManager\Domain\Enums\DisqualificationReason;
use App\Modules\AdsManager\Domain\Enums\ProspectStatus;
use App\Modules\AdsManager\Domain\Models\Ad;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use App\Modules\AdsManager\Domain\Models\AdProspectTouch;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Advertising prospects, one per phone number (dedup key), linked to the
 * existing CRM lead and WhatsApp conversation when they exist.
 *
 * Attribution rule (documented in the UI): last ad touch within 28 days.
 * A prospect is credited to the latest ad that opened or re-opened the
 * conversation (click-to-WhatsApp referral, Lead Ads form, or UTM). Older
 * touches stay in ads_prospect_touches as history and get no credit. With
 * no ad reference the prospect stays "Non attribué" - never guessed.
 */
class ProspectService
{
    public const ATTRIBUTION_WINDOW_DAYS = 28;

    public function __construct(private readonly ConversionsApiService $capi) {}

    /**
     * Called for every inbound WhatsApp message (WhatsAppMessageReceived).
     *
     * @param  array<string, mixed>|null  $payload  message payload (holds `referral` for click-to-WhatsApp ads)
     */
    public function recordWhatsAppMessage(int $conversationId, ?array $payload, Carbon $occurredAt): ?AdProspect
    {
        $conversation = DB::table('whatsapp_conversations')->where('id', $conversationId)->first();
        if (! $conversation) {
            return null;
        }
        $phone = PhoneNumber::toE164('+'.ltrim((string) ($conversation->phone ?: $conversation->wa_id), '+'));
        $referral = is_array($payload['referral'] ?? null) ? $payload['referral'] : null;

        $prospect = $this->findOrCreate($phone, [
            'name' => $conversation->contact_name,
            'conversation_id' => $conversation->id,
            'lead_id' => $conversation->lead_id,
            'assigned_user_id' => $conversation->assigned_user_id,
            'channel' => 'whatsapp',
            'platform' => 'whatsapp',
            'first_contact_at' => $occurredAt,
        ]);
        $prospect->fill(array_filter([
            'conversation_id' => $prospect->conversation_id ?? $conversation->id,
            'lead_id' => $prospect->lead_id ?? $conversation->lead_id,
            'assigned_user_id' => $prospect->assigned_user_id ?? $conversation->assigned_user_id,
        ], fn ($v) => $v !== null));
        $prospect->save();

        if ($referral && ($referral['source_type'] ?? '') === 'ad' && ! empty($referral['source_id'])) {
            $this->touch($prospect, 'ctwa', (string) $referral['source_id'], (string) ($referral['ctwa_clid'] ?? $referral['source_id'].'@'.$occurredAt->timestamp),
                $occurredAt, $referral['headline'] ?? null, $this->platformFromUrl((string) ($referral['source_url'] ?? '')));
        }

        return $prospect;
    }

    /**
     * A Lead Ads form submission (leadgen webhook, already fetched from Meta).
     *
     * @param  array<string, mixed>  $lead
     */
    public function recordLeadAd(array $lead, bool $createMissing = true): ?AdProspect
    {
        $fields = collect($lead['field_data'] ?? [])->mapWithKeys(fn ($f) => [(string) ($f['name'] ?? '') => $f['values'][0] ?? null]);
        $phone = PhoneNumber::toE164((string) ($fields['phone_number'] ?? $fields['phone'] ?? ''));
        $email = $fields['email'] ?? null;
        $name = $fields['full_name'] ?? trim(($fields['first_name'] ?? '').' '.($fields['last_name'] ?? '')) ?: null;
        $at = isset($lead['created_time']) ? Carbon::parse($lead['created_time']) : now();
        // Every answer of the form, in the form's order, shown in the lead detail.
        $answers = collect($lead['field_data'] ?? [])
            ->map(fn ($f) => ['name' => (string) ($f['name'] ?? ''), 'value' => implode(', ', array_map('strval', (array) ($f['values'] ?? [])))])
            ->filter(fn ($a) => $a['name'] !== '')->values()->all();

        if (! $createMissing && ! ($phone ? AdProspect::where('phone', $phone)->exists() : ($email && AdProspect::where('email', $email)->exists()))) {
            return null;
        }
        $prospect = $this->findOrCreate($phone, [
            'name' => $name, 'email' => $email, 'channel' => 'lead_form',
            'platform' => ($lead['platform'] ?? null) === 'ig' ? 'instagram' : 'facebook', 'first_contact_at' => $at,
            'form_id' => $lead['form_id'] ?? null, 'form_answers' => $answers,
        ], $email);
        if (empty($prospect->form_answers) && $answers) {
            $prospect->forceFill(['form_answers' => $answers, 'form_id' => $prospect->form_id ?? ($lead['form_id'] ?? null)])->save();
        }
        if (! empty($lead['ad_id'])) {
            $this->touch($prospect, 'lead_ads', (string) $lead['ad_id'], (string) $lead['id'], $at, null, null, [
                'campaign' => $lead['campaign_id'] ?? null, 'adset' => $lead['adset_id'] ?? null,
            ]);
        }

        return $prospect->fresh();
    }

    /** @param  array<string, mixed>  $attributes */
    private function findOrCreate(?string $phone, array $attributes, ?string $email = null): AdProspect
    {
        $existing = $phone ? AdProspect::where('phone', $phone)->first() : ($email ? AdProspect::where('email', $email)->first() : null);
        if ($existing) {
            return $existing;
        }
        $attributes['phone'] = $phone;
        $attributes['lead_id'] ??= $phone ? $this->leadIdByPhone($phone) : null;
        if (! isset($attributes['assigned_user_id']) && $attributes['lead_id']) {
            $attributes['assigned_user_id'] = DB::table('leads')->where('id', $attributes['lead_id'])->value('commercial_id');
        }
        $attributes['status'] = ProspectStatus::New->value;
        $attributes['status_changed_at'] = now();
        try {
            return AdProspect::create($attributes);
        } catch (UniqueConstraintViolationException) {
            return AdProspect::where('phone', $phone)->firstOrFail(); // concurrent delivery
        }
    }

    /** @param  array<string, mixed>  $ids */
    private function touch(AdProspect $prospect, string $source, string $adExternalId, string $ref, Carbon $at, ?string $headline, ?string $platform, array $ids = []): void
    {
        AdProspectTouch::firstOrCreate(['prospect_id' => $prospect->id, 'source' => $source, 'ref' => $ref], [
            'ad_external_id' => $adExternalId, 'headline' => $headline ? mb_substr($headline, 0, 250) : null, 'occurred_at' => $at,
        ]);

        // Last touch wins; a touch older than the current attribution never steals it.
        if ($prospect->attributed_at && $prospect->attributed_at->gt($at)) {
            return;
        }
        $ad = Ad::where('external_id', $adExternalId)->with('campaign', 'adset')->first();
        $first = ! $prospect->campaign_external_id && ! $prospect->ad_external_id;
        $prospect->fill([
            'ad_id' => $ad?->id,
            'campaign_id' => $ad?->campaign_id,
            'ad_external_id' => $adExternalId,
            'adset_external_id' => $ad?->adset?->external_id ?? $ids['adset'] ?? null,
            'campaign_external_id' => $ad?->campaign?->external_id ?? $ids['campaign'] ?? null,
            'creative_external_id' => $ad?->creative_external_id,
            'campaign_name' => $ad?->campaign?->name,
            'attribution_source' => $source,
            'attribution_ref' => $ref,
            'attributed_at' => $at,
            'service' => $prospect->service ?? $ad?->campaign?->service,
            'platform' => $platform ?? $prospect->platform,
        ])->save();

        if ($first) {
            $this->capi->send($prospect, 'Lead');
        }
    }

    /** Links prospects whose ad was unknown at message time once the ad has been synced. */
    public function relinkUnmatched(): int
    {
        $count = 0;
        AdProspect::whereNull('ad_id')->whereNotNull('ad_external_id')->chunkById(200, function ($prospects) use (&$count) {
            foreach ($prospects as $p) {
                $ad = Ad::where('external_id', $p->ad_external_id)->with('campaign', 'adset')->first();
                if ($ad) {
                    $p->update(['ad_id' => $ad->id, 'campaign_id' => $ad->campaign_id, 'campaign_name' => $ad->campaign?->name,
                        'campaign_external_id' => $ad->campaign?->external_id, 'adset_external_id' => $ad->adset?->external_id,
                        'creative_external_id' => $ad->creative_external_id, 'service' => $p->service ?? $ad->campaign?->service]);
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * Qualification from the CRM page or the WhatsApp conversation. A prospect
     * who never answers simply stays "En cours de qualification".
     *
     * @param  array<string, mixed>  $data
     */
    public function qualify(AdProspect $prospect, array $data, User $user): AdProspect
    {
        $status = ProspectStatus::from($data['status']);
        if ($status === ProspectStatus::Disqualified && empty($data['disqualification_reason'])) {
            throw new AdsException('Choisissez un motif de non-qualification.', 422, 'reason_required');
        }
        $before = $prospect->status;
        $now = now();
        $rank = $status->rank();

        $prospect->fill([
            'status' => $status->value,
            'disqualification_reason' => $status === ProspectStatus::Disqualified ? DisqualificationReason::from($data['disqualification_reason'])->value : null,
            'qualification' => array_merge($prospect->qualification ?? [], array_intersect_key($data['qualification'] ?? [], array_flip([
                'request_type', 'transaction', 'budget', 'location', 'property_type', 'timeline', 'availability', 'comment',
            ]))),
            'service' => $data['service'] ?? $prospect->service,
            'revenue_cents' => array_key_exists('revenue', $data) ? ($data['revenue'] === null ? null : (int) round(((float) $data['revenue']) * 100)) : $prospect->revenue_cents,
            'assigned_user_id' => array_key_exists('assigned_user_id', $data) && AdsAccess::seesAllProspects($user) ? $data['assigned_user_id'] : $prospect->assigned_user_id,
        ]);
        if ($before !== $status->value) {
            $prospect->status_changed_at = $now;
        }
        if ($prospect->isDirty('assigned_user_id')) {
            $prospect->assigned_at = $prospect->assigned_user_id ? $now : null;
        }
        // Each milestone keeps the date it was first reached (the funnel counts depth reached).
        if ($rank >= 1) {
            $prospect->qualified_at ??= $now;
        }
        if ($rank >= 2) {
            $prospect->appointment_at ??= $now;
        }
        if ($rank >= 3) {
            $prospect->visited_at ??= $now;
        }
        if ($rank >= 5) {
            $prospect->converted_at ??= $now;
        }
        if (! in_array($status, [ProspectStatus::New, ProspectStatus::ToContact], true)) {
            $prospect->first_response_at ??= $now;
        }
        $prospect->save();

        if ($before !== $status->value) {
            AdsLog::record($user, 'qualify', "Prospect #{$prospect->id} : ".ProspectStatus::from($before)->label().' → '.$status->label(), 'prospect', $prospect->id);
            match (true) {
                $status === ProspectStatus::Qualified => $this->capi->send($prospect, 'QualifiedLead'),
                $status === ProspectStatus::Appointment => $this->capi->send($prospect, 'Schedule'),
                $status === ProspectStatus::Converted => $this->capi->send($prospect, 'Purchase'),
                default => null,
            };
        }

        return $prospect;
    }

    /** The first outbound WhatsApp reply after the first contact is the first response (agent KPI). */
    public function backfillFirstResponses(): void
    {
        AdProspect::whereNull('first_response_at')->whereNotNull('conversation_id')->whereNotNull('first_contact_at')
            ->chunkById(200, function ($prospects) {
                foreach ($prospects as $p) {
                    $at = DB::table('whatsapp_messages')->where('conversation_id', $p->conversation_id)->where('direction', 'outbound')
                        ->where('occurred_at', '>=', $p->first_contact_at)->min('occurred_at');
                    if ($at) {
                        $p->forceFill(['first_response_at' => Carbon::parse($at)])->saveQuietly();
                    }
                }
            });
    }

    /** @return array<string, mixed> */
    public function serialize(AdProspect $p): array
    {
        $users = DB::table('users')->whereIn('id', array_filter([$p->assigned_user_id]))->pluck('name', 'id');

        return [
            'id' => $p->id,
            'name' => $p->name,
            'phone' => $p->phone,
            'email' => $p->email,
            'lead_id' => $p->lead_id,
            'conversation_id' => $p->conversation_id,
            'channel' => $p->channel,
            'platform' => $p->platform,
            'first_contact_at' => $p->first_contact_at?->toIso8601String(),
            'first_response_at' => $p->first_response_at?->toIso8601String(),
            'assigned_user_id' => $p->assigned_user_id,
            'assigned_user_name' => $p->assigned_user_id ? ($users[$p->assigned_user_id] ?? null) : null,
            'attributed' => $p->ad_external_id !== null || $p->campaign_external_id !== null,
            'campaign_id' => $p->campaign_id,
            'campaign_name' => $p->campaign_name ?? ($p->campaign_id ? AdCampaign::whereKey($p->campaign_id)->value('name') : null),
            'ad_id' => $p->ad_id,
            'ad_name' => $p->ad_id ? Ad::whereKey($p->ad_id)->value('name') : null,
            'campaign_external_id' => $p->campaign_external_id,
            'adset_external_id' => $p->adset_external_id,
            'ad_external_id' => $p->ad_external_id,
            'creative_external_id' => $p->creative_external_id,
            'attribution_source' => $p->attribution_source,
            'attribution_ref' => $p->attribution_ref,
            'attributed_at' => $p->attributed_at?->toIso8601String(),
            'status' => $p->status,
            'status_label' => ProspectStatus::from($p->status)->label(),
            'disqualification_reason' => $p->disqualification_reason,
            'qualification' => $p->qualification ?? (object) [],
            'service' => $p->service,
            'revenue_cents' => $p->revenue_cents,
            'form_id' => $p->form_id,
            'form_answers' => $p->form_answers ?? [],
            'call_attempts' => (int) $p->call_attempts,
            'last_call_at' => $p->last_call_at?->toIso8601String(),
            'callback_at' => $p->callback_at?->toIso8601String(),
            'assigned_at' => $p->assigned_at?->toIso8601String(),
            'touches' => $p->relationLoaded('adTouches') ? $p->adTouches->sortByDesc('occurred_at')->values()->map(fn (AdProspectTouch $t) => [
                'source' => $t->source, 'ad_external_id' => $t->ad_external_id, 'headline' => $t->headline, 'occurred_at' => $t->occurred_at->toIso8601String(),
            ])->all() : null,
        ];
    }

    private function leadIdByPhone(string $e164): ?int
    {
        $key = PhoneNumber::matchKey($e164);
        if (! $key) {
            return null;
        }
        $candidates = DB::table('leads')->whereNull('deleted_at')
            ->whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '.', '') LIKE ?", ['%'.$key])
            ->orderByDesc('id')->get(['id', 'phone']);
        foreach ($candidates as $row) {
            if (PhoneNumber::toE164($row->phone) === $e164) {
                return (int) $row->id;
            }
        }

        return null;
    }

    private function platformFromUrl(string $url): ?string
    {
        return match (true) {
            str_contains($url, 'instagram.com') => 'instagram',
            str_contains($url, 'fb.me') || str_contains($url, 'facebook.com') => 'facebook',
            default => null,
        };
    }
}

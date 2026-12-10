<?php

namespace App\Modules\AdsManager\Http\Controllers;

use App\Modules\AdsManager\Application\CampaignService;
use App\Modules\AdsManager\Application\PerformanceService;
use App\Modules\AdsManager\Domain\Models\Ad;
use App\Modules\AdsManager\Domain\Models\AdCampaign;
use App\Modules\AdsManager\Domain\Models\AdChangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CampaignController extends AdsController
{
    public function __construct(private readonly CampaignService $campaigns, private readonly PerformanceService $performance) {}

    public function index(Request $request): JsonResponse
    {
        $this->requireView($request);

        return $this->guard(fn () => $this->performance->campaignRows($this->filters($request)));
    }

    public function show(Request $request, AdCampaign $campaign): JsonResponse
    {
        $this->requireView($request);
        $campaign->load(['adsets', 'ads', 'account:id,name,currency']);

        return $this->guard(fn () => [
            'campaign' => $campaign,
            'adsets' => $campaign->adsets,
            'ads' => $campaign->ads->map(fn (Ad $ad) => $ad->toArray() + [
                'rejection_reasons' => collect($ad->review_feedback['global'] ?? [])->map(fn ($v, $k) => "{$k} : {$v}")->values()->all(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireManage($request);
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:ads_accounts,id'],
            'name' => ['required', 'string', 'max:200'],
            'objective' => ['required', 'in:messages,leads,traffic,awareness'],
            'destination' => ['required', 'in:whatsapp,messenger,instagram_direct,lead_form,website',
                // Prospects: instant form, or a conversation (WhatsApp / Messenger / Direct) qualified by the team.
                Rule::when($request->input('objective') === 'leads', ['in:lead_form,whatsapp,messenger,instagram_direct'])],
            'service' => ['nullable', 'in:sale,rental,management,short_stay'],
            'allocation' => ['required', 'in:agency,property,owner,service'],
            'property_id' => ['nullable', 'integer', 'exists:properties,id', Rule::requiredIf(fn () => in_array($request->input('allocation'), ['property', 'owner'], true))],
            'budget_type' => ['required', 'in:daily,lifetime'],
            'budget' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'start_time' => ['nullable', 'date'],
            'end_time' => ['nullable', 'date', 'after:start_time', Rule::requiredIf(fn () => $request->input('budget_type') === 'lifetime')],
            'housing' => ['boolean'],
            'age_min' => ['nullable', 'integer', 'between:18,65'],
            'age_max' => ['nullable', 'integer', 'between:18,65', 'gte:age_min'],
            'country' => ['nullable', 'string', 'size:2'],
            'page_id' => ['required', 'string', 'max:40'],
            'instagram_id' => ['nullable', 'string', 'max:40'],
            'location' => ['required', 'array'],
            'location.type' => ['required', 'in:country,radius,city'],
            'location.city_key' => ['required_if:location.type,city', 'nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'location.city_name' => ['nullable', 'string', 'max:80'],
            'location.country' => ['nullable', 'string', 'size:2'],
            'location.latitude' => ['required_if:location.type,radius', 'nullable', 'numeric', 'between:-90,90'],
            'location.longitude' => ['required_if:location.type,radius', 'nullable', 'numeric', 'between:-180,180'],
            'location.radius_km' => ['nullable', 'integer', 'min:1', 'max:80'],
            'placements' => ['required', 'in:auto,manual'],
            'positions' => ['array'],
            'positions.*' => ['in:facebook_feed,facebook_reels,facebook_stories,instagram_feed,instagram_reels,instagram_stories,messenger_inbox'],
            'adset_name' => ['nullable', 'string', 'max:200'],
            'ad_name' => ['nullable', 'string', 'max:200'],
            'creative' => ['required', 'array'],
            'creative.source' => ['required', 'in:upload,social_post,page_post,existing_ads'],
            'creative.source_ad_ids' => ['required_if:creative.source,existing_ads', 'array', 'min:1', 'max:10'],
            'creative.source_ad_ids.*' => ['integer', 'distinct', 'exists:ads_ads,id'],
            'creative.media_type' => ['nullable', 'in:image,video'],
            'creative.image_url' => ['nullable', 'url', 'max:2048', Rule::requiredIf(fn () => $request->input('creative.source') === 'upload' && $request->input('creative.media_type', 'image') === 'image')],
            'creative.video_url' => ['nullable', 'url', 'max:2048', Rule::requiredIf(fn () => $request->input('creative.source') === 'upload' && $request->input('creative.media_type') === 'video')],
            'creative.thumbnail_url' => ['nullable', 'url', 'max:2048'],
            'creative.object_story_id' => ['nullable', 'string', 'max:80', 'required_if:creative.source,social_post', 'required_if:creative.source,page_post'],
            'creative.message' => ['nullable', 'string', 'max:5000'],
            'creative.title' => ['nullable', 'string', 'max:255'],
            'creative.description' => ['nullable', 'string', 'max:255'],
            'creative.cta' => ['nullable', 'string', 'max:40'],
            'creative.link' => ['nullable', 'url', 'max:2048'],
            'creative.lead_form_id' => ['nullable', 'string', 'max:40', Rule::requiredIf(fn () => $request->input('destination') === 'lead_form' && in_array($request->input('creative.source'), ['upload', 'existing_ads'], true))],
        ]);

        return $this->guard(fn () => $this->campaigns->create($data, $request->user()));
    }

    public function status(Request $request, AdCampaign $campaign): JsonResponse
    {
        $this->requireManage($request);
        $data = $request->validate(['status' => ['required', 'in:ACTIVE,PAUSED'], 'confirm_budget_cents' => ['nullable', 'integer']]);

        return $this->guard(fn () => $this->campaigns->setStatus($campaign, $data['status'], $request->user(), $data['confirm_budget_cents'] ?? null));
    }

    public function budget(Request $request, AdCampaign $campaign): JsonResponse
    {
        $this->requireManage($request);
        $data = $request->validate(['budget_cents' => ['required', 'integer', 'min:100'], 'confirm_budget_cents' => ['nullable', 'integer']]);

        return $this->guard(fn () => $this->campaigns->updateBudget($campaign, $data['budget_cents'], $request->user(), $data['confirm_budget_cents'] ?? null));
    }

    public function duplicate(Request $request, AdCampaign $campaign): JsonResponse
    {
        $this->requireManage($request);

        return $this->guard(fn () => $this->campaigns->duplicateCampaign($campaign, $request->user()));
    }

    public function allocation(Request $request, AdCampaign $campaign): JsonResponse
    {
        $this->requireManage($request);
        $data = $request->validate([
            'allocation' => ['required', 'in:agency,property,owner,service'],
            'property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'service' => ['nullable', 'in:sale,rental,management,short_stay'],
        ]);

        return $this->guard(fn () => $this->campaigns->updateAllocation($campaign, $data, $request->user()));
    }

    public function adStatus(Request $request, Ad $ad): JsonResponse
    {
        $this->requireManage($request);
        $data = $request->validate(['status' => ['required', 'in:ACTIVE,PAUSED']]);

        return $this->guard(fn () => $this->campaigns->setAdStatus($ad, $data['status'], $request->user()));
    }

    public function duplicateAd(Request $request, Ad $ad): JsonResponse
    {
        $this->requireManage($request);

        return $this->guard(fn () => $this->campaigns->duplicateAd($ad, $request->user()));
    }

    public function requests(Request $request): JsonResponse
    {
        $this->requireView($request);
        $rows = AdChangeRequest::with('campaign:id,name,daily_budget_cents,lifetime_budget_cents')->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(50)->get();
        $names = DB::table('users')->whereIn('id', $rows->pluck('requested_by'))->pluck('name', 'id');

        return $this->guard(fn () => $rows->map(fn ($r) => $r->toArray() + ['requested_by_name' => $names[$r->requested_by] ?? null])->all());
    }

    public function decide(Request $request, AdChangeRequest $changeRequest): JsonResponse
    {
        $this->requireAdmin($request);
        $data = $request->validate(['approve' => ['required', 'boolean'], 'confirm_budget_cents' => ['nullable', 'integer']]);

        return $this->guard(fn () => $this->campaigns->decide($changeRequest, $data['approve'], $request->user(), $data['confirm_budget_cents'] ?? null));
    }
}

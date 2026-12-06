<?php

namespace App\Modules\AdsManager\Http\Controllers;

use App\Modules\AdsManager\Application\AdsAccess;
use App\Modules\AdsManager\Application\PerformanceService;
use App\Modules\AdsManager\Application\ProspectService;
use App\Modules\AdsManager\Domain\Enums\DisqualificationReason;
use App\Modules\AdsManager\Domain\Enums\ProspectStatus;
use App\Modules\AdsManager\Domain\Models\AdProspect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProspectController extends AdsController
{
    public function __construct(private readonly ProspectService $prospects, private readonly PerformanceService $performance) {}

    public function index(Request $request): JsonResponse
    {
        $f = $this->filters($request);
        $extra = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', ProspectStatus::values())],
            'attribution' => ['nullable', 'in:attributed,unattributed'],
            'search' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:5', 'max:500'],
        ]);
        $q = $this->performance->prospects($f, attributedOnly: ($extra['attribution'] ?? null) === 'attributed')
            ->when(($extra['attribution'] ?? null) === 'unattributed', fn ($q) => $q->whereNull('ad_external_id')->whereNull('campaign_external_id'))
            ->when($extra['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($extra['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', '%'.preg_replace('/\D/', '', $s).'%')))
            ->orderByDesc('first_contact_at');
        $page = $q->paginate($extra['per_page'] ?? 25);

        return $this->guard(fn () => [
            'items' => collect($page->items())->map(fn ($p) => $this->prospects->serialize($p))->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, AdProspect $prospect): JsonResponse
    {
        $this->authorizeProspect($request, $prospect);

        return $this->guard(fn () => $this->prospects->serialize($prospect->load('adTouches')));
    }

    /** The qualification panel shown inside a WhatsApp conversation. */
    public function byConversation(Request $request, int $conversation): JsonResponse
    {
        $prospect = AdProspect::where('conversation_id', $conversation)->with('adTouches')->first();
        if ($prospect) {
            $this->authorizeProspect($request, $prospect);
        }

        return $this->guard(fn () => $prospect ? $this->prospects->serialize($prospect) : null);
    }

    public function update(Request $request, AdProspect $prospect): JsonResponse
    {
        $this->authorizeProspect($request, $prospect);
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', ProspectStatus::values())],
            'disqualification_reason' => ['nullable', 'in:'.implode(',', DisqualificationReason::values())],
            'qualification' => ['nullable', 'array'],
            'qualification.request_type' => ['nullable', 'string', 'max:80'],
            'qualification.transaction' => ['nullable', 'in:purchase,sale,rental,management'],
            'qualification.budget' => ['nullable', 'string', 'max:80'],
            'qualification.location' => ['nullable', 'string', 'max:160'],
            'qualification.property_type' => ['nullable', 'string', 'max:80'],
            'qualification.timeline' => ['nullable', 'string', 'max:80'],
            'qualification.availability' => ['nullable', 'string', 'max:160'],
            'qualification.comment' => ['nullable', 'string', 'max:2000'],
            'service' => ['nullable', 'in:sale,rental,management,short_stay'],
            'revenue' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        return $this->guard(fn () => $this->prospects->serialize($this->prospects->qualify($prospect, $data, $request->user())));
    }

    public function meta(): JsonResponse
    {
        return $this->guard(fn () => [
            'statuses' => array_map(fn (ProspectStatus $s) => ['value' => $s->value, 'label' => $s->label(), 'rank' => $s->rank()], ProspectStatus::cases()),
            'reasons' => array_map(fn (DisqualificationReason $r) => ['value' => $r->value, 'label' => $r->label()], DisqualificationReason::cases()),
            'attribution_rule' => 'Dernier contact publicitaire sur 28 jours : le prospect est attribué à la dernière publicité qui a ouvert ou relancé la conversation (référence click-to-WhatsApp, formulaire Lead Ads ou paramètres UTM). Les publicités vues avant restent dans l’historique sans recevoir le crédit. Sans référence publicitaire : « Non attribué ».',
        ]);
    }

    private function authorizeProspect(Request $request, AdProspect $prospect): void
    {
        $user = $request->user();
        abort_unless(AdsAccess::seesAllProspects($user) || $prospect->assigned_user_id === $user->id, 403);
    }
}

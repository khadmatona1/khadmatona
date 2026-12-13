<?php

namespace App\Modules\AdsManager\Http\Controllers;

use App\Models\User;
use App\Modules\AdsManager\Application\AdsException;
use App\Modules\AdsManager\Application\AdsSyncService;
use App\Modules\AdsManager\Application\GoogleAdsSyncService;
use App\Modules\AdsManager\Application\GoogleConnectionService;
use App\Modules\AdsManager\Application\LeadFormService;
use App\Modules\AdsManager\Application\MetaConnectionService;
use App\Modules\AdsManager\Application\ProspectService;
use App\Modules\AdsManager\Application\TikTokAdsSyncService;
use App\Modules\AdsManager\Application\TikTokConnectionService;
use App\Modules\AdsManager\Domain\Models\AdActionLog;
use App\Modules\AdsManager\Infrastructure\MetaAdsClient;
use App\Modules\AdsManager\Infrastructure\MetaAdsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConnectionController extends AdsController
{
    public function __construct(private readonly MetaConnectionService $connections, private readonly AdsSyncService $sync, private readonly ProspectService $prospects) {}

    public function status(Request $request): JsonResponse
    {
        $this->requireView($request);

        return $this->guard(fn () => $this->connections->status());
    }

    public function authUrl(Request $request): JsonResponse
    {
        $this->requireAdmin($request);

        return $this->guard(fn () => ['url' => $this->connections->authorizationUrl($request->user())]);
    }

    public function callback(Request $request): JsonResponse
    {
        $this->requireAdmin($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:2000'], 'state' => ['required', 'string', 'max:100']]);

        return $this->guard(function () use ($request, $data) {
            $this->connections->completeLogin($request->user(), $data['code'], $data['state']);

            return $this->connections->status();
        });
    }

    public function token(Request $request): JsonResponse
    {
        $this->requireAdmin($request);
        $data = $request->validate(['access_token' => ['required', 'string', 'min:20', 'max:2000']]);

        return $this->guard(function () use ($request, $data) {
            $this->connections->connectWithToken($request->user(), $data['access_token']);

            return $this->connections->status();
        });
    }

    public function refresh(Request $request): JsonResponse
    {
        $this->requireManage($request);

        return $this->guard(function () {
            $this->connections->refreshAssets($this->connections->requireConnection());

            return $this->connections->status();
        });
    }

    public function sync(Request $request): JsonResponse
    {
        $this->requireManage($request);
        $data = $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:365']]);

        return $this->guard(function () use ($data) {
            $result = $this->connections->connection() ? $this->sync->syncAll($data['days'] ?? null) : [];
            // Google Ads rides along: its failure is reported without hiding the Meta result.
            if (app(GoogleConnectionService::class)->connection()) {
                try {
                    $result['google'] = app(GoogleAdsSyncService::class)->syncAll($data['days'] ?? null);
                } catch (AdsException $e) {
                    $result['google_error'] = $e->getMessage();
                }
            }
            if (app(TikTokConnectionService::class)->connection()) {
                try {
                    $result['tiktok'] = app(TikTokAdsSyncService::class)->syncAll($data['days'] ?? null);
                } catch (AdsException $e) {
                    $result['tiktok_error'] = $e->getMessage();
                }
            }
            if ($result === []) {
                throw new AdsException('Aucune plateforme publicitaire connectée.', 409, 'not_connected');
            }
            $result['prospects_linked'] = $this->prospects->relinkUnmatched();
            $this->prospects->backfillFirstResponses();

            return $result;
        });
    }

    public function disconnect(Request $request): JsonResponse
    {
        $this->requireAdmin($request);

        return $this->guard(function () use ($request) {
            $this->connections->disconnect($request->user());

            return $this->connections->status();
        });
    }

    public function settings(Request $request): JsonResponse
    {
        $this->requireAdmin($request);
        $data = $request->validate([
            'capi_enabled' => ['sometimes', 'boolean'], 'capi_dataset_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'alert_spend_without_qualified' => ['sometimes', 'integer', 'min:0'], 'alert_max_cost_per_qualified' => ['sometimes', 'integer', 'min:0'],
            'default_page_id' => ['sometimes', 'nullable', 'string', 'max:40'], 'default_instagram_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'default_whatsapp_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'accounts' => ['sometimes', 'array'], 'accounts.*.id' => ['required', 'integer', 'exists:ads_accounts,id'],
            'accounts.*.fx_rate_to_mad' => ['sometimes', 'numeric', 'min:0.000001', 'max:100000'], 'accounts.*.is_selected' => ['sometimes', 'boolean'],
        ]);
        $accounts = $data['accounts'] ?? [];
        unset($data['accounts']);

        return $this->guard(function () use ($request, $data, $accounts) {
            $this->connections->updateSettings($request->user(), $data, $accounts);

            return $this->connections->status();
        });
    }

    /** Pages, Instagram, WhatsApp numbers, lead forms, Social Studio posts, users, properties - for the campaign form and filters. */
    public function options(Request $request, MetaAdsClient $meta): JsonResponse
    {
        $this->requireView($request);
        $status = $this->connections->status();
        $forms = [];
        $formsError = null;
        if ($request->filled('page_id') && ($c = $this->connections->connection())) {
            try {
                $forms = array_values(array_filter($meta->leadForms((string) $request->query('page_id'), $c->access_token),
                    fn ($f) => ($f['status'] ?? 'ACTIVE') === 'ACTIVE'));
            } catch (MetaAdsException $e) {
                $formsError = $e->getMessage();
            } catch (\Throwable $e) {
                report($e);
                $formsError = 'Formulaires instantanés indisponibles pour le moment.';
            }
        }
        // Image ads already on the account: their visuals and texts can be reused in a new campaign.
        $reusable = DB::table('ads_ads as a')->join('ads_campaigns as c', 'c.id', '=', 'a.campaign_id')
            ->whereNotNull('a.creative_external_id')->where('a.creative_type', 'image')
            ->orderByDesc('a.id')->limit(100)
            ->get(['a.id', 'a.name', 'a.title', 'a.body', 'a.thumbnail_url', 'a.status', 'c.name as campaign_name', 'c.id as campaign_id']);
        $posts = DB::table('social_publications as p')->join('properties as pr', 'pr.id', '=', 'p.property_id')
            ->where('p.platform', 'facebook')->where('p.status', 'published')->whereNotNull('p.platform_post_id')
            ->orderByDesc('p.published_at')->limit(50)
            ->get(['p.id', 'p.platform_post_id', 'p.caption', 'p.published_at', 'pr.title', 'pr.id as property_id']);

        return $this->guard(fn () => [
            'accounts' => $status['accounts'],
            'assets' => $status['assets'],
            'settings' => $status['connection']['settings'] ?? null,
            'lead_forms' => $forms,
            'lead_forms_error' => $formsError,
            'reusable_ads' => $reusable,
            'social_posts' => $posts,
            'users' => DB::table('users')->join('model_has_roles as mr', fn ($j) => $j->on('mr.model_id', '=', 'users.id')->where('mr.model_type', User::class))
                ->join('roles as r', 'r.id', '=', 'mr.role_id')->whereIn('r.name', ['Admin', 'Commercial', 'SeniorCommercial', 'Manager', 'MediaBuyer'])
                ->distinct()->orderBy('users.name')->get(['users.id', 'users.name']),
            'properties' => DB::table('properties')->whereNull('deleted_at')->orderByDesc('id')->limit(300)->get(['id', 'title']),
            'services' => ['sale' => 'Vente', 'rental' => 'Location', 'management' => 'Gestion locative', 'short_stay' => 'Location saisonnière'],
        ]);
    }

    /** Creates the Khadmatona instant form on the Page and turns on lead reception (webhook). */
    public function createLeadForm(Request $request, LeadFormService $forms): JsonResponse
    {
        $this->requireManage($request);
        $data = $request->validate([
            'page_id' => ['required', 'string', 'max:40', 'alpha_dash'],
            'name' => ['required', 'string', 'max:120'],
            'privacy_url' => ['required', 'url', 'max:500'],
            'intro' => ['nullable', 'string', 'max:500'],
            'thank_you' => ['nullable', 'string', 'max:300'],
            'language' => ['nullable', 'in:fr,ar'],
        ]);

        return $this->guard(fn () => $forms->create($data, $request->user()));
    }

    public function logs(Request $request): JsonResponse
    {
        $this->requireView($request);
        $logs = AdActionLog::query()->when($request->filled('campaign_id'), fn ($q) => $q->where('subject_type', 'campaign')->where('subject_id', $request->integer('campaign_id')))
            ->orderByDesc('id')->limit(100)->get();
        $names = DB::table('users')->whereIn('id', $logs->pluck('user_id')->filter())->pluck('name', 'id');

        return $this->guard(fn () => $logs->map(fn ($l) => [
            'id' => $l->id, 'action' => $l->action, 'summary' => $l->summary, 'user' => $names[$l->user_id] ?? null,
            'subject_type' => $l->subject_type, 'subject_id' => $l->subject_id, 'created_at' => $l->created_at?->toIso8601String(),
        ])->all());
    }
}

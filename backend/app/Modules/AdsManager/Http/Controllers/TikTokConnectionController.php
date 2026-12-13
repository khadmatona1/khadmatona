<?php

namespace App\Modules\AdsManager\Http\Controllers;

use App\Modules\AdsManager\Application\TikTokAdsSyncService;
use App\Modules\AdsManager\Application\TikTokConnectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** TikTok Ads connection: advertiser authorization, accounts followed, manual sync. */
class TikTokConnectionController extends AdsController
{
    public function __construct(private readonly TikTokConnectionService $connections, private readonly TikTokAdsSyncService $sync) {}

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

    public function refresh(Request $request): JsonResponse
    {
        $this->requireManage($request);

        return $this->guard(function () {
            $this->connections->refreshAccounts($this->connections->requireConnection());

            return $this->connections->status();
        });
    }

    public function accounts(Request $request): JsonResponse
    {
        $this->requireAdmin($request);
        $data = $request->validate([
            'accounts' => ['required', 'array'], 'accounts.*.id' => ['required', 'integer', 'exists:ads_accounts,id'],
            'accounts.*.fx_rate_to_mad' => ['sometimes', 'numeric', 'min:0.000001', 'max:100000'], 'accounts.*.is_selected' => ['sometimes', 'boolean'],
        ]);

        return $this->guard(function () use ($request, $data) {
            $this->connections->updateAccounts($request->user(), $data['accounts']);

            return $this->connections->status();
        });
    }

    public function sync(Request $request): JsonResponse
    {
        $this->requireManage($request);
        $data = $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:365']]);

        return $this->guard(fn () => $this->sync->syncAll($data['days'] ?? null));
    }

    public function disconnect(Request $request): JsonResponse
    {
        $this->requireAdmin($request);

        return $this->guard(function () use ($request) {
            $this->connections->disconnect($request->user());

            return $this->connections->status();
        });
    }
}

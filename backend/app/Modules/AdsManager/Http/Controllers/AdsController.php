<?php

namespace App\Modules\AdsManager\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\AdsManager\Application\AdsAccess;
use App\Modules\AdsManager\Application\AdsException;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Shared helpers: filters, role checks, AdsException -> API error. */
abstract class AdsController extends Controller
{
    /** @return array<string, mixed> */
    protected function filters(Request $request): array
    {
        $f = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'account_id' => ['nullable', 'integer'], 'campaign_id' => ['nullable', 'integer'], 'ad_id' => ['nullable', 'integer'],
            'platform' => ['nullable', 'string', 'max:20'], 'user_id' => ['nullable', 'integer'], 'service' => ['nullable', 'in:sale,rental,management,short_stay'],
        ]);
        $f['to'] ??= now()->toDateString();
        $f['from'] ??= now()->subDays(29)->toDateString();
        if ($f['from'] > $f['to']) {
            [$f['from'], $f['to']] = [$f['to'], $f['from']];
        }
        $f['viewer'] = $request->user();

        return $f;
    }

    protected function requireView(Request $request): void
    {
        abort_unless(AdsAccess::canViewAds($request->user()), 403);
    }

    protected function requireManage(Request $request): void
    {
        abort_unless(AdsAccess::canManageCampaigns($request->user()), 403);
    }

    protected function requireAdmin(Request $request): void
    {
        abort_unless(AdsAccess::isAdmin($request->user()), 403);
    }

    protected function guard(Closure $call): JsonResponse
    {
        try {
            return ApiResponse::success($call());
        } catch (AdsException $e) {
            return ApiResponse::error($e->getMessage(), [], $e->status, $e->errorCode);
        }
    }
}

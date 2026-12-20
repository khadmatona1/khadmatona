<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Application\CollaboratorBalanceService;
use App\Modules\Finance\Application\FinanceAccess;
use App\Modules\Finance\Application\FinanceOverviewService;
use App\Modules\Finance\Application\OwnerStatementService;
use App\Modules\Finance\Application\ProfitabilityService;
use App\Modules\Finance\Application\TeamFunnelService;
use App\Modules\Finance\Domain\Models\OwnerPayment;
use App\Modules\Finance\Http\Requests\PeriodRequest;
use App\Modules\Finance\Http\Requests\SaveOwnerPaymentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceInsightsController extends Controller
{
    public function overview(PeriodRequest $request, FinanceOverviewService $service): JsonResponse
    {
        return ApiResponse::success($service->report($request->from(), $request->to()));
    }

    public function collaborators(PeriodRequest $request, CollaboratorBalanceService $service): JsonResponse
    {
        return ApiResponse::success($service->balances($request->from(), $request->to(), FinanceAccess::ownScope($request->user())));
    }

    public function collaborator(PeriodRequest $request, int $user, CollaboratorBalanceService $service): JsonResponse
    {
        $own = FinanceAccess::ownScope($request->user());
        abort_if($own !== null && $own !== $user, 403);
        $balance = $service->balances($request->from(), $request->to(), $user)[0] ?? null;
        abort_if($balance === null, 404);

        return ApiResponse::success(['balance' => $balance, 'transactions' => $service->transactions($user, $request->from(), $request->to())]);
    }

    public function teamFunnel(PeriodRequest $request, TeamFunnelService $service): JsonResponse
    {
        return ApiResponse::success($service->report($request->from(), $request->to()));
    }

    public function profitability(PeriodRequest $request, ProfitabilityService $service): JsonResponse
    {
        return ApiResponse::success([
            ...$service->report($request->from(), $request->to()),
            'monthly' => $service->monthly($request->from(), $request->to()),
        ]);
    }

    public function property(PeriodRequest $request, int $property, ProfitabilityService $service): JsonResponse
    {
        $report = $service->report($request->from(), $request->to(), [$property]);

        return ApiResponse::success([
            'property' => $report['properties'][0] ?? null,
            'monthly' => $report['properties'] ? $service->monthly($request->from(), $request->to(), [$property]) : [],
        ]);
    }

    public function statements(PeriodRequest $request, OwnerStatementService $service): JsonResponse
    {
        $owner = $request->query('owner_contact_id');

        return ApiResponse::success($service->statements($request->from(), $request->to(), $owner ? (int) $owner : null));
    }

    public function storePayment(SaveOwnerPaymentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $payment = OwnerPayment::create([...$data, 'amount' => FinanceAccess::money($data['amount']), 'payment_method' => $data['payment_method'] ?? 'transfer', 'created_by' => $request->user()->id]);

        return ApiResponse::success($payment, status: 201);
    }

    public function destroyPayment(Request $request, OwnerPayment $payment): JsonResponse
    {
        $payment->delete();

        return ApiResponse::success();
    }
}

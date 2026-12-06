<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Application\AdvanceService;
use App\Modules\Finance\Application\FinanceAccess;
use App\Modules\Finance\Domain\Models\Advance;
use App\Modules\Finance\Http\Requests\SaveAdvanceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdvanceController extends Controller
{
    public function __construct(private readonly AdvanceService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:advance,return,reimbursement'], 'status' => ['nullable', 'in:pending,validated,rejected'],
            'user_id' => ['nullable', 'integer'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:5', 'max:2000'],
        ]);
        $page = $this->service->paginate($filters, $request->user());

        return ApiResponse::success([
            'items' => $this->service->serializeMany($page->items()),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function store(SaveAdvanceRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->serializeMany([$this->service->save($request->validated(), $request->user())])[0], status: 201);
    }

    public function update(SaveAdvanceRequest $request, Advance $advance): JsonResponse
    {
        return ApiResponse::success($this->service->serializeMany([$this->service->save($request->validated(), $request->user(), $advance)])[0]);
    }

    public function setStatus(Request $request, Advance $advance): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:validated,rejected,pending']]);

        return ApiResponse::success($this->service->serializeMany([$this->service->setStatus($advance, $data['status'], $request->user())])[0]);
    }

    public function destroy(Request $request, Advance $advance): JsonResponse
    {
        $user = $request->user();
        abort_unless(FinanceAccess::canManage($user) || ($advance->status === 'pending' && $advance->created_by === $user->id), 403);
        $advance->delete();

        return ApiResponse::success();
    }
}

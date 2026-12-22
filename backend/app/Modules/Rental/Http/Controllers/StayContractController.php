<?php

namespace App\Modules\Rental\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Modules\Rental\Application\StayContractService;
use App\Modules\Rental\Http\Requests\SignStayContractRequest;
use Illuminate\Http\JsonResponse;

class StayContractController
{
    public function show(string $token, StayContractService $service): JsonResponse
    {
        $contract = $service->find($token);
        $service->markOpened($contract);

        return ApiResponse::success($service->details($contract));
    }

    public function sign(SignStayContractRequest $request, StayContractService $service): JsonResponse
    {
        $contract = $service->sign(
            $request->contract(),
            $request->safe()->except(['identity_document', 'identity_document_back']),
            $request->file('identity_document'),
            $request->file('identity_document_back'),
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success($service->details($contract));
    }
}

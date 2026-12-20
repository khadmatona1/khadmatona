<?php

namespace App\Core\Auth\Http\Controllers;

use App\Core\Auth\Application\TwoFactor\TwoFactorService;
use App\Core\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TwoFactorController
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(['enabled' => $this->twoFactor->enabled($request->user())]);
    }

    public function start(Request $request): JsonResponse
    {
        abort_if($this->twoFactor->enabled($request->user()), 409, 'Already enabled.');

        return ApiResponse::success($this->twoFactor->start($request->user()));
    }

    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        return ApiResponse::success(['enabled' => true, 'recovery_codes' => $this->twoFactor->confirm($request->user(), $data['code'])]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        $this->twoFactor->disable($request->user(), $data['password']);

        return ApiResponse::success(['enabled' => false]);
    }
}

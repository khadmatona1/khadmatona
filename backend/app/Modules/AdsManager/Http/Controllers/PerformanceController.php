<?php

namespace App\Modules\AdsManager\Http\Controllers;

use App\Modules\AdsManager\Application\AlertService;
use App\Modules\AdsManager\Application\PerformanceService;
use App\Modules\AdsManager\Application\ProspectService;
use App\Modules\AdsManager\Domain\Models\AdConnection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PerformanceController extends AdsController
{
    public function __construct(private readonly PerformanceService $performance) {}

    public function dashboard(Request $request): JsonResponse
    {
        $this->requireView($request);
        $f = $this->filters($request);

        return $this->guard(fn () => $this->performance->dashboard($f) + [
            'period' => ['from' => $f['from'], 'to' => $f['to']],
            'last_synced_at' => AdConnection::where('platform', 'meta')->value('last_synced_at'),
            'connected' => AdConnection::where('platform', 'meta')->exists(),
        ]);
    }

    public function creatives(Request $request): JsonResponse
    {
        $this->requireView($request);

        return $this->guard(fn () => $this->performance->creatives($this->filters($request)));
    }

    public function agents(Request $request, ProspectService $prospects): JsonResponse
    {
        $this->requireView($request);
        $prospects->backfillFirstResponses();

        return $this->guard(fn () => $this->performance->agents($this->filters($request)));
    }

    public function alerts(Request $request, AlertService $alerts): JsonResponse
    {
        $this->requireView($request);

        return $this->guard(fn () => $alerts->alerts());
    }

    public function finance(Request $request): JsonResponse
    {
        $this->requireView($request);

        return $this->guard(fn () => $this->performance->finance($this->filters($request)));
    }
}

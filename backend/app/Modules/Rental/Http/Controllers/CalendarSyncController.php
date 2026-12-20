<?php

namespace App\Modules\Rental\Http\Controllers;

use App\Core\Support\Http\ApiResponse;
use App\Modules\Rental\Application\CalendarSyncService;
use App\Modules\Rental\Domain\Models\CalendarFeed;
use App\Modules\Rental\Domain\Models\ManagedProperty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class CalendarSyncController
{
    public function __construct(private readonly CalendarSyncService $sync) {}

    /** Public, secret-token export feed imported by Airbnb / Booking.com. */
    public function export(string $token): Response
    {
        $property = ManagedProperty::withoutGlobalScopes()->where('ical_token', $token)->firstOrFail();

        return response($this->sync->export($property), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="khadmatona-'.$property->id.'.ics"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function show(ManagedProperty $managedProperty): JsonResponse
    {
        return ApiResponse::success($this->payload($managedProperty));
    }

    public function store(Request $request, ManagedProperty $managedProperty): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(array_keys(CalendarSyncService::CHANNELS))],
            'url' => ['required', 'string', 'max:2000', 'url:https', 'regex:/^https:\/\/[^\s]+$/'],
        ]);
        $feed = $managedProperty->calendarFeeds()->create($data);
        $this->sync->sync($feed);

        return ApiResponse::success($this->payload($managedProperty), status: 201);
    }

    public function syncNow(ManagedProperty $managedProperty): JsonResponse
    {
        $managedProperty->calendarFeeds()->get()->each(fn (CalendarFeed $feed) => $this->sync->sync($feed));

        return ApiResponse::success($this->payload($managedProperty));
    }

    public function destroy(ManagedProperty $managedProperty, int $feed): JsonResponse
    {
        $managedProperty->calendarFeeds()->whereKey($feed)->firstOrFail()->delete();

        return ApiResponse::success($this->payload($managedProperty));
    }

    private function payload(ManagedProperty $property): array
    {
        $feeds = $property->calendarFeeds()->withCount('blocks')->orderBy('id')->get();

        return [
            'export_url' => $this->sync->exportUrl($property),
            'feeds' => $feeds->map(fn (CalendarFeed $f) => [
                'id' => $f->id,
                'channel' => $f->channel,
                'channel_label' => CalendarSyncService::CHANNELS[$f->channel] ?? $f->channel,
                'url_preview' => $f->maskedUrl(),
                'last_synced_at' => $f->last_synced_at?->toIso8601String(),
                'last_error' => $f->last_error,
                'blocks_count' => $f->blocks_count,
            ])->all(),
            'taken' => $this->sync->takenRanges($property),
        ];
    }
}

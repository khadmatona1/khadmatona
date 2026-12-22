<?php

namespace App\Modules\Rental\Application;

use App\Core\Notification\Notifications\SystemAlert;
use App\Core\Support\Contracts\PropertyDirectory;
use App\Models\User;
use App\Modules\Rental\Domain\Enums\ReservationStatus;
use App\Modules\Rental\Domain\Models\CalendarBlock;
use App\Modules\Rental\Domain\Models\CalendarFeed;
use App\Modules\Rental\Domain\Models\ManagedProperty;
use App\Modules\Rental\Domain\Models\Reservation;
use App\Modules\Rental\Infrastructure\Ical\IcalCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Two-way calendar sync with Airbnb / Booking.com over iCal, the way their
 * own "sync calendars" screens work:
 *  - import: each platform link is read every 15 min; the dates it says are
 *    taken become blocks that close those nights on the site's booking form;
 *  - export: one secret link per property lists our own reservations for
 *    Airbnb / Booking to import. Imported blocks are never sent back out: the
 *    platforms re-export what they import, so a relayed block would keep
 *    circulating after its stay was cancelled and the dates would stay closed.
 *    The platforms are therefore linked to each other directly.
 */
class CalendarSyncService
{
    public const CHANNELS = ['airbnb' => 'Airbnb', 'booking' => 'Booking.com', 'other' => 'Autre'];

    public function __construct(private readonly PropertyDirectory $properties) {}

    public function exportToken(ManagedProperty $property): string
    {
        if (! $property->ical_token) {
            $property->forceFill(['ical_token' => Str::random(48)])->saveQuietly();
        }

        return $property->ical_token;
    }

    public function exportUrl(ManagedProperty $property): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/rental/ical/'.$this->exportToken($property).'.ics';
    }

    /** The export feed: live reservations made here, without the imported blocks (see the class note). */
    public function export(ManagedProperty $property): string
    {
        $today = CarbonImmutable::today()->subDays(30)->toDateString();
        $events = [];
        Reservation::query()->where('rental_property_id', $property->id)
            ->where('status', '!=', ReservationStatus::Cancelled->value)
            ->whereDate('check_out_date', '>=', $today)
            ->orderBy('check_in_date')
            ->each(function (Reservation $r) use (&$events) {
                $events[] = [
                    'uid' => "khadmatona-res-{$r->id}@khadmatona.com",
                    'start' => $r->check_in_date->toDateString(),
                    'end' => $r->check_out_date->toDateString(),
                    'summary' => 'Réservé (Khadmatona)',
                ];
            });
        $title = $this->properties->titles([$property->property_id])[$property->property_id] ?? 'Logement';

        return IcalCalendar::write('Khadmatona · '.$title, $events);
    }

    /** True when an imported block takes any night of [checkIn, checkOut). */
    public function isBlocked(int $rentalPropertyId, CarbonImmutable $checkIn, CarbonImmutable $checkOut): bool
    {
        return CalendarBlock::query()->where('rental_property_id', $rentalPropertyId)
            ->whereDate('start_date', '<', $checkOut->toDateString())
            ->whereDate('end_date', '>', $checkIn->toDateString())
            ->exists();
    }

    /** @return list<array{start: string, end: string}> taken ranges from today, for the public date picker */
    public function takenRanges(ManagedProperty $property): array
    {
        $today = CarbonImmutable::today()->toDateString();
        $reservations = Reservation::query()->where('rental_property_id', $property->id)
            ->where('status', '!=', ReservationStatus::Cancelled->value)
            ->whereDate('check_out_date', '>', $today)
            ->get(['check_in_date', 'check_out_date'])
            ->map(fn ($r) => ['start' => $r->check_in_date->toDateString(), 'end' => $r->check_out_date->toDateString()]);
        $blocks = CalendarBlock::query()->where('rental_property_id', $property->id)
            ->whereDate('end_date', '>', $today)
            ->get(['start_date', 'end_date'])
            ->map(fn ($b) => ['start' => $b->start_date->toDateString(), 'end' => $b->end_date->toDateString()]);

        return $reservations->concat($blocks)->sortBy('start')->values()->all();
    }

    public function syncAll(): array
    {
        $done = ['feeds' => 0, 'errors' => 0];
        CalendarFeed::query()->with('property')->orderBy('id')->each(function (CalendarFeed $feed) use (&$done) {
            if (! $feed->property || $feed->property->trashed()) {
                return;
            }
            $done['feeds']++;
            if (! $this->sync($feed)) {
                $done['errors']++;
            }
        });

        return $done;
    }

    /** Imports one link. Returns false (and keeps the previous blocks) when the link can't be read. */
    public function sync(CalendarFeed $feed): bool
    {
        try {
            $response = Http::timeout(20)->retry(2, 500, throw: false)
                ->withHeaders(['User-Agent' => 'Khadmatona-Calendar/1.0'])
                ->get($feed->url);
            if (! $response->successful()) {
                throw new \RuntimeException('HTTP '.$response->status());
            }
            $events = IcalCalendar::parse($response->body());
        } catch (Throwable $e) {
            $this->recordError($feed, $e->getMessage());

            return false;
        }

        $today = CarbonImmutable::today()->toDateString();
        $events = array_values(array_filter($events, fn ($e) => $e['end'] > $today && ! $this->isOurOwnEvent($e['uid'])));

        $new = DB::transaction(function () use ($feed, $events) {
            $existing = $feed->blocks()->get()->keyBy('uid');
            $new = [];
            foreach ($events as $event) {
                $block = $existing->pull($event['uid']);
                if ($block) {
                    $block->fill(['start_date' => $event['start'], 'end_date' => $event['end'], 'summary' => $event['summary']]);
                    if ($block->isDirty()) {
                        $block->save();
                    }

                    continue;
                }
                $new[] = $feed->blocks()->create([
                    'rental_property_id' => $feed->rental_property_id,
                    'uid' => $event['uid'],
                    'start_date' => $event['start'],
                    'end_date' => $event['end'],
                    'summary' => $event['summary'],
                ]);
            }
            // Gone from the platform = cancelled there: free the dates here too.
            $existing->each->delete();

            return $new;
        });

        $wasFirstSync = $feed->last_synced_at === null;
        $feed->forceFill(['last_synced_at' => now(), 'last_error' => null, 'events_count' => count($events)])->save();

        $sold = collect($new)->reject(fn (CalendarBlock $b) => $this->isEcho($feed, $b));
        if (! $wasFirstSync && $sold->isNotEmpty()) {
            $this->announce($feed, $sold);
        }
        $this->warnDoubleBookings($feed, $sold);

        return true;
    }

    private function isOurOwnEvent(string $uid): bool
    {
        // Our export re-imported through a platform that echoes UIDs.
        return str_starts_with($uid, 'khadmatona-');
    }

    /**
     * True when the platform is only repeating our own stay under its own UID:
     * every night of the block is already covered by live reservations here.
     * Airbnb names its real bookings "Reserved", so those are never an echo.
     */
    private function isEcho(CalendarFeed $feed, CalendarBlock $block): bool
    {
        if ($feed->channel === 'airbnb' && str_starts_with(strtolower((string) $block->summary), 'reserved')) {
            return false;
        }

        $end = $block->end_date->toDateString();
        $coveredTo = $block->start_date->toDateString();
        $stays = Reservation::query()->where('rental_property_id', $feed->rental_property_id)
            ->where('status', '!=', ReservationStatus::Cancelled->value)
            ->whereDate('check_in_date', '<', $end)
            ->whereDate('check_out_date', '>', $coveredTo)
            ->orderBy('check_in_date')
            ->get(['check_in_date', 'check_out_date']);
        foreach ($stays as $stay) {
            if ($stay->check_in_date->toDateString() > $coveredTo) {
                return false;
            }
            $coveredTo = max($coveredTo, $stay->check_out_date->toDateString());
        }

        return $coveredTo >= $end;
    }

    private function recordError(CalendarFeed $feed, string $message): void
    {
        $first = $feed->last_error === null;
        $feed->forceFill(['last_error' => mb_substr($message, 0, 500)])->save();
        if ($first) {
            $title = $this->title($feed);
            $this->admins()->each(fn (User $u) => $u->notify(new SystemAlert(
                'Synchro '.(self::CHANNELS[$feed->channel] ?? '').' en échec · '.$title,
                'Le lien du calendrier ne répond plus ('.$message.'). Vérifiez-le dans Gestion locative > Logements.',
            )));
        }
    }

    /** @param  Collection<int, CalendarBlock>  $blocks */
    private function announce(CalendarFeed $feed, Collection $blocks): void
    {
        $title = $this->title($feed);
        foreach ($blocks as $block) {
            $this->admins()->each(fn (User $u) => $u->notify(new SystemAlert(
                'Nouvelle réservation '.(self::CHANNELS[$feed->channel] ?? '').' · '.$title,
                'Du '.$block->start_date->format('d/m/Y').' au '.$block->end_date->format('d/m/Y').' - dates fermées sur le site. Ajoutez la réservation avec le nom et le téléphone du client pour créer son lien de contrat.',
            )));
        }
    }

    /** @param  Collection<int, CalendarBlock>  $blocks */
    private function warnDoubleBookings(CalendarFeed $feed, Collection $blocks): void
    {
        foreach ($blocks as $block) {
            $clash = Reservation::query()->where('rental_property_id', $feed->rental_property_id)
                ->where('status', '!=', ReservationStatus::Cancelled->value)
                ->where('channel', '!=', $feed->channel)
                ->whereDate('check_in_date', '<', $block->end_date->toDateString())
                ->whereDate('check_out_date', '>', $block->start_date->toDateString())
                ->first();
            if ($clash) {
                $this->admins()->each(fn (User $u) => $u->notify(new SystemAlert(
                    'Double réservation · '.$this->title($feed),
                    (self::CHANNELS[$feed->channel] ?? '').' a vendu du '.$block->start_date->format('d/m').' au '.$block->end_date->format('d/m').', déjà réservé pour '.$clash->guest_name.'.',
                )));
            }
        }
    }

    private function title(CalendarFeed $feed): string
    {
        $propertyId = $feed->property?->property_id;

        return $propertyId ? ($this->properties->titles([$propertyId])[$propertyId] ?? 'Logement') : 'Logement';
    }

    /** @return Collection<int, User> */
    private function admins(): Collection
    {
        return User::role('Admin')->where('is_active', true)->get();
    }
}

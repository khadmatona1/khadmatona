<?php

use App\Models\User;
use App\Modules\Property\Domain\Models\Property;
use App\Modules\Rental\Domain\Models\CalendarBlock;
use App\Modules\Rental\Domain\Models\ManagedProperty;
use App\Modules\Rental\Domain\Models\Reservation;
use App\Modules\Rental\Infrastructure\Ical\IcalCalendar;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

const AIRBNB_URL = 'https://www.airbnb.com/calendar/ical/123456.ics?s=secretsecret';

function airbnbIcs(array $events): string
{
    $out = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Airbnb Inc//Hosting Calendar 1.0//EN\r\n";
    foreach ($events as [$uid, $start, $end]) {
        $out .= "BEGIN:VEVENT\r\nDTEND;VALUE=DATE:{$end}\r\nDTSTART;VALUE=DATE:{$start}\r\nUID:{$uid}\r\nSUMMARY:Reserved\r\nDESCRIPTION:Reservation URL: https://www.airbnb.com/hosting/\r\n reservations/details/HM123\r\nEND:VEVENT\r\n";
    }

    return $out."END:VCALENDAR\r\n";
}

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
    foreach (['Admin', 'Commercial', 'SeniorCommercial'] as $role) {
        Role::findOrCreate($role);
    }
    $this->admin = tap(User::factory()->create())->assignRole('Admin');
    $this->property = Property::factory()->create(['approval_status' => 'approved', 'status' => 'disponible']);
    $this->managed = ManagedProperty::create(['property_id' => $this->property->id, 'commission_rate_bp' => 2000]);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.random_int(1, 254)]);
});

afterEach(fn () => $this->travelBack());

test('the iCal reader handles Airbnb and Booking.com feeds', function () {
    $events = IcalCalendar::parse(airbnbIcs([['a1@airbnb.com', '20261224', '20261227']]));
    expect($events)->toBe([['uid' => 'a1@airbnb.com', 'start' => '2026-12-24', 'end' => '2026-12-27', 'summary' => 'Reserved']]);

    $booking = "BEGIN:VCALENDAR\nBEGIN:VEVENT\nDTSTART:20270102T150000Z\nDTEND:20270105T110000Z\nUID:b1\nSUMMARY:CLOSED - Not available\nEND:VEVENT\nEND:VCALENDAR";
    expect(IcalCalendar::parse($booking)[0])->toMatchArray(['start' => '2027-01-02', 'end' => '2027-01-05']);

    expect(fn () => IcalCalendar::parse('<html>login</html>'))->toThrow(InvalidArgumentException::class);
});

test('an Airbnb link closes its dates on the public booking form, and a cancellation frees them', function () {
    Http::fake(['airbnb.com/*' => Http::sequence()
        ->push(airbnbIcs([['a1@airbnb.com', '20261224', '20261227'], ['old@airbnb.com', '20261101', '20261105']]))
        ->push(airbnbIcs([]))]);

    $this->actingAs($this->admin)->postJson("/api/v1/rental/properties/{$this->managed->id}/calendars", ['channel' => 'airbnb', 'url' => AIRBNB_URL])
        ->assertCreated()
        ->assertJsonPath('data.feeds.0.channel', 'airbnb')
        ->assertJsonPath('data.feeds.0.blocks_count', 1) // the past stay is ignored
        ->assertJsonMissing(['url' => AIRBNB_URL]);

    $this->getJson("/api/v1/rental/booking/{$this->property->id}?check_in_date=2026-12-25&check_out_date=2026-12-28")
        ->assertOk()->assertJsonPath('data.available', false)
        ->assertJsonPath('data.taken.0', ['start' => '2026-12-24', 'end' => '2026-12-27']);
    $this->getJson("/api/v1/rental/booking/{$this->property->id}?check_in_date=2026-12-27&check_out_date=2026-12-29")
        ->assertJsonPath('data.available', true); // same-day turnover

    $this->postJson('/api/v1/rental/booking-requests', [
        'property_id' => $this->property->id, 'request_key' => (string) Str::uuid(), 'guest_name' => 'Guest',
        'guest_phone' => '+212612345678', 'guests_count' => 2, 'check_in_date' => '2026-12-23', 'check_out_date' => '2026-12-25', 'consent' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('check_in_date');

    // Cancelled on Airbnb -> gone from their feed -> dates free again here.
    $this->artisan('rental:sync-calendars')->assertSuccessful();
    expect(CalendarBlock::count())->toBe(0);
    $this->getJson("/api/v1/rental/booking/{$this->property->id}?check_in_date=2026-12-25&check_out_date=2026-12-28")
        ->assertJsonPath('data.available', true);
});

test('the export link lists only our own live reservations, never the imported blocks', function () {
    Http::fake(['airbnb.com/*' => Http::response(airbnbIcs([['a1@airbnb.com', '20261224', '20261227']]))]);
    $this->actingAs($this->admin)->postJson("/api/v1/rental/properties/{$this->managed->id}/calendars", ['channel' => 'airbnb', 'url' => AIRBNB_URL])->assertCreated();
    $stay = Reservation::create([
        'rental_property_id' => $this->managed->id, 'property_id' => $this->property->id, 'guest_name' => 'Direct Guest',
        'guests_count' => 2, 'channel' => 'direct', 'check_in_date' => '2027-01-10', 'check_out_date' => '2027-01-12',
        'total_amount' => 100000, 'commission_rate_bp' => 2000, 'status' => 'confirmed',
    ]);

    $url = $this->actingAs($this->admin)->getJson("/api/v1/rental/properties/{$this->managed->id}/calendars")->json('data.export_url');
    $path = parse_url($url, PHP_URL_PATH);

    $ics = $this->get($path)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
    expect($ics)->toContain('DTSTART;VALUE=DATE:20270110')
        ->not->toContain('DTSTART;VALUE=DATE:20261224')
        ->not->toContain('Direct Guest');
    expect(IcalCalendar::parse($ics))->toHaveCount(1);

    // Cancelled here -> gone from the feed -> Airbnb / Booking open the dates again.
    $this->actingAs($this->admin)->patchJson("/api/v1/rental/reservations/{$stay->id}/cancel")->assertOk();
    expect(IcalCalendar::parse($this->get($path)->getContent()))->toHaveCount(0);

    $this->get('/api/v1/rental/ical/'.str_repeat('x', 48).'.ics')->assertNotFound();
});

test('a platform repeating our own stay raises no alert, a real clash still does', function () {
    $closed = fn (array $events) => str_replace('SUMMARY:Reserved', 'SUMMARY:CLOSED - Not available', airbnbIcs($events));
    Http::fake(['ical.booking.com/*' => Http::sequence()
        ->push($closed([]))
        ->push($closed([['echo@booking.com', '20270110', '20270114']]))
        ->push($closed([['echo@booking.com', '20270110', '20270114'], ['clash@booking.com', '20270113', '20270116']]))]);
    foreach ([['2027-01-10', '2027-01-12'], ['2027-01-12', '2027-01-14']] as [$in, $out]) {
        Reservation::create([
            'rental_property_id' => $this->managed->id, 'property_id' => $this->property->id, 'guest_name' => 'Direct Guest',
            'guests_count' => 2, 'channel' => 'direct', 'check_in_date' => $in, 'check_out_date' => $out,
            'total_amount' => 100000, 'commission_rate_bp' => 2000, 'status' => 'confirmed',
        ]);
    }
    $alerts = fn () => $this->admin->notifications()->where('data->type', 'system_alert')->count();
    $this->actingAs($this->admin)->postJson("/api/v1/rental/properties/{$this->managed->id}/calendars", ['channel' => 'booking', 'url' => 'https://ical.booking.com/v1/export?t=abc'])->assertCreated();

    $this->artisan('rental:sync-calendars')->assertSuccessful();
    expect(CalendarBlock::count())->toBe(1)->and($alerts())->toBe(0);

    $this->artisan('rental:sync-calendars')->assertSuccessful();
    expect($alerts())->toBe(2); // new booking + double booking
});

test('a broken link keeps the previous blocks and rings the admins once', function () {
    Http::fake(['airbnb.com/*' => Http::sequence()
        ->push(airbnbIcs([['a1@airbnb.com', '20261224', '20261227']]))
        ->push('Not found', 404)->push('Not found', 404)->push('Not found', 404)
        ->push('Not found', 404)->push('Not found', 404)->push('Not found', 404)]);
    $this->actingAs($this->admin)->postJson("/api/v1/rental/properties/{$this->managed->id}/calendars", ['channel' => 'airbnb', 'url' => AIRBNB_URL])->assertCreated();

    $this->artisan('rental:sync-calendars')->assertSuccessful();
    $this->artisan('rental:sync-calendars')->assertSuccessful();

    expect(CalendarBlock::count())->toBe(1)
        ->and($this->admin->notifications()->where('data->type', 'system_alert')->count())->toBe(1);
});

test('a commercial cannot add a calendar link and links must be https', function () {
    $commercial = tap(User::factory()->create())->assignRole('Commercial');
    $this->actingAs($commercial)->postJson("/api/v1/rental/properties/{$this->managed->id}/calendars", ['channel' => 'airbnb', 'url' => AIRBNB_URL])->assertStatus(404); // not assigned to her
    $this->actingAs($this->admin)->postJson("/api/v1/rental/properties/{$this->managed->id}/calendars", ['channel' => 'airbnb', 'url' => 'http://10.0.0.1/x.ics'])->assertUnprocessable();
});

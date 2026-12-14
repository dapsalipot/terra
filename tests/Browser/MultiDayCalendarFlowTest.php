<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A three-day trip has to appear on all three days, in both calendars.
 *
 * The old behaviour keyed every square off `starts_at`, so a trip vanished from the calendar the
 * moment it began — the days a host is actually out leading it were blank. The counting is unit
 * tested; what is checked here is that the squares render, and that the repeated chip says which
 * day it is rather than reading as three unrelated departures.
 */
class MultiDayCalendarFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    /** A three-day departure starting mid-month, so the run cannot straddle the grid edge. */
    private function threeDayDeparture(): array
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline', 'name' => 'Ridgeline']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        $trip = Trip::factory()->published()->create([
            'host_id' => $host->id, 'title' => 'Mount Pulag Traverse', 'price' => 2000,
        ]);

        // The 10th of next month: far enough from either end that all three days sit in one grid.
        $start = now()->addMonth()->startOfMonth()->addDays(9)->setTime(5, 0);

        $departure = TripDeparture::factory()->for($trip)->create([
            'capacity' => 10,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addDays(2)->setTime(16, 0),
        ]);

        return [$host, $departure, $start];
    }

    public function test_the_host_calendar_shows_the_trip_on_every_day_it_runs(): void
    {
        [$host, , $start] = $this->threeDayDeparture();

        $this->browse(function (Browser $browser) use ($host, $start) {
            $browser->loginAs($host)
                ->visit('/host')
                ->waitFor('@month-next')
                ->click('@month-next')
                ->waitForText('Mount Pulag Traverse');

            // Three squares carry it, and each says which day of the run it is — without that,
            // the same chip three times reads as three separate trips.
            $browser->assertSee('Day 1/3')
                ->assertSee('Day 2/3')
                ->assertSee('Day 3/3');

            $chips = $browser->script(
                "return document.body.innerText.split('Mount Pulag Traverse').length - 1"
            )[0];

            $this->assertGreaterThanOrEqual(3, $chips, 'The trip is not on all three of its days.');
            unset($start);
        });
    }

    public function test_a_joiner_sees_their_trip_on_every_day_of_it_too(): void
    {
        [, $departure] = $this->threeDayDeparture();

        $joiner = User::factory()->create(['role' => 'joiner', 'name' => 'Mika Ramos']);
        $reservation = Reservation::factory()->for($departure, 'departure')->create([
            'joiner_id' => $joiner->id, 'status' => 'confirmed', 'party_size' => 1,
            'contact_first_name' => 'Mika', 'contact_last_name' => 'Ramos', 'contact_email' => 'mika@example.com',
        ]);
        ReservationParticipant::factory()->for($reservation)->create([
            'position' => 0, 'first_name' => 'Mika', 'last_name' => 'Ramos', 'birthday' => '1995-02-11',
        ]);

        $this->browse(function (Browser $browser) use ($joiner) {
            $browser->loginAs($joiner)
                ->visit('/my-trips')
                ->waitFor('@calendar')
                ->click('@cal-next')
                ->pause(400);

            $marked = $browser->script(
                "return document.querySelectorAll('[dusk=\"calendar\"] [data-has-trip]').length"
            )[0];

            /*
             * Falls back to counting the title if the grid does not carry a data flag — the
             * claim under test is "more than one day is marked", and either shape can carry it.
             */
            if ($marked === 0) {
                $marked = $browser->script(
                    "return document.querySelector('[dusk=\"calendar\"]').innerText.split('Pulag').length - 1"
                )[0];
            }

            $this->assertGreaterThan(1, $marked, 'The joiner calendar marked only one day of a three-day trip.');
        });
    }

    /** A phone's square is about 44px wide: the day's number and the chip in the other corner cannot both sit along its top. */
    public function test_no_chip_covers_a_day_number(): void
    {
        [$host, $departure, $start] = $this->threeDayDeparture();

        // A second trip on the first of those days, so one square carries the "+1" chip as well as the "2/3" kind.
        $other = TripDeparture::factory()->for(Trip::factory()->published()->create(['host_id' => $host->id]))->create([
            'capacity' => 10, 'starts_at' => $start, 'ends_at' => null,
        ]);

        foreach (range(1, 2) as $n) {
            TripDeparture::factory()->for(Trip::factory()->published()->create(['host_id' => $host->id]))->create([
                'capacity' => 10, 'starts_at' => $start->copy()->addDays(10), 'ends_at' => null,
            ]);
        }

        $joiner = User::factory()->create(['role' => 'joiner', 'name' => 'Mika Ramos']);
        foreach ([$departure, $other] as $booked) {
            Reservation::factory()->for($booked, 'departure')->create([
                'joiner_id' => $joiner->id, 'status' => 'confirmed', 'party_size' => 1,
            ]);
        }

        $this->browse(function (Browser $browser) use ($joiner) {
            // A phone, the narrowest screen with the trip's name on the square, and the width where the calendar shares the page with
            // the side column. Device emulation, not a window resize: headless Chrome stops a window at 500px.
            foreach ([[360, 800, true], [390, 844, true], [640, 800, false], [1024, 768, false]] as [$width, $height, $phone]) {
                $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $joiner, $width, $phone) {
                    $browser->loginAs($joiner)
                        ->visit('/my-trips')
                        ->waitFor('@calendar')
                        ->click('@cal-next')
                        ->pause(400);

                    [$chips, $covered, $counts] = $browser->script(<<<'JS'
const meet = (a, b) => a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
let chips = 0;
const covered = Array.from(document.querySelectorAll('[dusk="calendar"] a[dusk^="cal-day-"]')).flatMap(tile => {
  const [day, ...others] = tile.querySelectorAll(':scope > span.rounded-full');
  chips += others.length;
  return others.filter(chip => meet(day.getBoundingClientRect(), chip.getBoundingClientRect())).map(chip => tile.getAttribute('dusk') + ' ' + chip.textContent.trim());
});
// A free square's count of trips: it sits beside the number itself, so the number's own text is what is measured.
let counts = 0;
document.querySelectorAll('[dusk="calendar"] button[dusk^="cal-free-"]').forEach(tile => {
  const badge = Array.from(tile.querySelectorAll(':scope > span.absolute.rounded-full')).find(e => e.offsetParent);
  if (!badge) return;
  counts++;
  const text = document.createRange();
  text.selectNodeContents(Array.from(tile.querySelectorAll(':scope > span.flex > span:first-child')).find(e => e.offsetParent));
  if (meet(text.getBoundingClientRect(), badge.getBoundingClientRect())) covered.push(tile.getAttribute('dusk') + ' ' + badge.textContent.trim());
});
return [chips, covered, counts];
JS)[0];


                    $this->assertSame(3, $chips, 'Expected a chip on each of the three squares.');
                    // Free squares only carry a count below the width where the square is laid out in full.
                    $this->assertSame($phone ? 1 : 0, $counts, 'Expected one counted free square on a phone.');
                    $this->assertSame([], $covered, "At {$width}px a chip covers the day number: ".implode(', ', $covered));
                });
            }
        });
    }
}

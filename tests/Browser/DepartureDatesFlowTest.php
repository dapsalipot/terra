<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\User;
use Carbon\CarbonInterface;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A departure's dates are one field that opens one calendar, shared by the whole list: the first day, then the last.
 */
class DepartureDatesFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    private function host(): User
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);

        return $host;
    }

    /** The wizard on its dates step, as the host sees it. */
    private function datesStep(Browser $browser, User $host): Browser
    {
        $browser->loginAs($host)->visit('/host/trips/create')->waitFor('@wizard-next');
        $browser->script('window.Livewire.all()[0].$wire.set("step", 4)');

        return $browser->waitFor('@dep-0-dates')->pause(300);
    }

    /** The first and last day a row holds in the form itself, as "first|last" (either may be empty). */
    private function held(Browser $browser, int $row): string
    {
        return $browser->script(sprintf('const wire = window.Livewire.all()[0].$wire; return wire.$get("departures.%1$d.starts_at") + "|" + wire.$get("departures.%1$d.ends_at")', $row))[0];
    }

    /** What the field says for these days, worded as the page words them: the dates over the weekdays and the length. */
    private function said(CarbonInterface $first, ?CarbonInterface $last = null): array
    {
        $last ??= $first;
        $run = $first->toDateString() !== $last->toDateString();
        $days = (int) round($first->copy()->startOfDay()->diffInDays($last->copy()->startOfDay())) + 1;

        $dates = match (true) {
            ! $run => $first->format('j M'),
            $first->format('Y-m') === $last->format('Y-m') => $first->format('j').' – '.$last->format('j M'),
            default => $first->format('j M').' – '.$last->format('j M'),
        };

        return [
            $dates.($last->year === now()->year ? '' : ' '.$last->year),
            $first->format('D').($run ? ' – '.$last->format('D') : '').' · '.$days.' '.($days === 1 ? 'day' : 'days'),
        ];
    }

    private function press(Browser $browser, string ...$keys): void
    {
        foreach ($keys as $key) {
            $browser->driver->switchTo()->activeElement()->sendKeys($key);
            $browser->pause(200);
        }
    }

    public function test_a_host_picks_a_range_in_one_field(): void
    {
        $host = $this->host();
        $first = now()->addDays(10);
        $last = now()->addDays(12);

        $this->browse(function (Browser $browser) use ($host, $first, $last) {
            $this->datesStep($browser, $host)->assertSee('Pick dates');
            $this->pickDates($browser, 'dep-0-dates', $first->toDateString(), $last->toDateString());

            [$dates, $meta] = $this->said($first, $last);
            $browser->assertSeeIn('@dep-0-dates', $dates)->assertSeeIn('@dep-0-dates', $meta)->assertDontSee('Pick dates')
                // one field for the pair, not two date boxes
                ->assertScript('document.querySelectorAll("input[type=date]").length', 0);
            $this->assertSame($first->toDateString().'|'.$last->toDateString(), $this->held($browser, 0));
            $browser->logout();
        });
    }

    public function test_a_trip_of_one_day_is_its_first_day_and_done(): void
    {
        $host = $this->host();
        $day = now()->addDays(10);

        $this->browse(function (Browser $browser) use ($host, $day) {
            $this->datesStep($browser, $host);
            $this->pickDates($browser, 'dep-0-dates', $day->toDateString());

            [$dates, $meta] = $this->said($day);
            $browser->assertSeeIn('@dep-0-dates', $dates)->assertSeeIn('@dep-0-dates', $meta);
            $this->assertSame($day->toDateString().'|', $this->held($browser, 0));
            $browser->logout();
        });
    }

    public function test_escape_drops_a_pick_that_was_not_finished(): void
    {
        $host = $this->host();

        $this->browse(function (Browser $browser) use ($host) {
            $this->datesStep($browser, $host)->click('@dep-0-dates')->waitFor('@date-sheet')->pause(300);
            $browser->click('@day-'.now()->addDays(5)->toDateString());
            $this->press($browser, WebDriverKeys::ESCAPE);

            $browser->waitUntilMissing('@date-sheet')->assertSee('Pick dates');
            $this->assertSame('|', $this->held($browser, 0), 'a first day with no last was kept');
            $browser->logout();
        });
    }

    public function test_the_keyboard_picks_the_dates(): void
    {
        $host = $this->host();
        $tomorrow = now()->addDay();

        $this->browse(function (Browser $browser) use ($host, $tomorrow) {
            $this->datesStep($browser, $host)->click('@dep-0-dates')->waitFor('@date-sheet')->pause(500);

            // it opens on the first day that can be picked, and the arrows walk the days: left and right by one, up and down by a week
            $browser->assertScript('document.activeElement.dataset.day', $tomorrow->toDateString());
            $this->press($browser, WebDriverKeys::ARROW_LEFT);
            // the day before the first one that can be picked is not one, so the arrow stays where it was
            $browser->assertScript('document.activeElement.dataset.day', $tomorrow->toDateString());
            $this->press($browser, WebDriverKeys::ARROW_RIGHT, WebDriverKeys::ARROW_LEFT, WebDriverKeys::ENTER, WebDriverKeys::ARROW_DOWN);
            $browser->assertScript('document.activeElement.dataset.day', $tomorrow->copy()->addWeek()->toDateString());
            $this->press($browser, WebDriverKeys::ENTER);

            $browser->waitUntilMissing('@date-sheet')->pause(300);
            $this->assertSame($tomorrow->toDateString().'|'.$tomorrow->copy()->addWeek()->toDateString(), $this->held($browser, 0));
            $browser->assertScript('document.activeElement.getAttribute("dusk")', 'dep-0-dates');
            $browser->logout();
        });
    }

    public function test_adding_a_departure_opens_the_calendar_on_it_and_a_row_can_be_removed(): void
    {
        $host = $this->host();
        $firstRun = [now()->addDays(10), now()->addDays(12)];
        $secondRun = [now()->addDays(20), now()->addDays(23)];

        $this->browse(function (Browser $browser) use ($host, $firstRun, $secondRun) {
            $this->datesStep($browser, $host);
            $this->pickDates($browser, 'dep-0-dates', $firstRun[0]->toDateString(), $firstRun[1]->toDateString());

            // a new row has no dates, so the calendar opens on it without another tap
            $browser->click('@add-departure')->waitFor('@date-sheet')->pause(300);
            $this->chooseDates($browser, $secondRun[0]->toDateString(), $secondRun[1]->toDateString());

            $this->assertSame($firstRun[0]->toDateString().'|'.$firstRun[1]->toDateString(), $this->held($browser, 0));
            $this->assertSame($secondRun[0]->toDateString().'|'.$secondRun[1]->toDateString(), $this->held($browser, 1));
            $browser->assertSeeIn('@dep-1-dates', $this->said(...$secondRun)[0]);

            // the first goes, and the second takes its place with its own dates, not the first's words
            $browser->click('@dep-0-remove')->waitUntilMissing('@dep-1-dates');
            $browser->assertSeeIn('@dep-0-dates', $this->said(...$secondRun)[0])->assertDontSeeIn('@dep-0-dates', $this->said(...$firstRun)[0]);
            $this->assertSame($secondRun[0]->toDateString().'|'.$secondRun[1]->toDateString(), $this->held($browser, 0));
            $browser->assertMissing('@dep-0-remove');
            $browser->logout();
        });
    }

    public function test_many_departures_stay_short_and_easy_to_hit_on_a_phone(): void
    {
        $host = $this->host();

        $this->browse(function (Browser $browser) use ($host) {
            $browser->resize(390, 844);
            $this->datesStep($browser, $host);
            $browser->script('window.Livewire.all()[0].$wire.set("departures", '.json_encode(array_fill(0, 5, ['starts_at' => '', 'ends_at' => '', 'capacity' => 12])).')');
            $browser->waitFor('@dep-4-dates')->pause(300);

            $size = $browser->script(<<<'JS'
                const box = (dusk) => document.querySelector(`[dusk="${dusk}"]`).getBoundingClientRect();
                return {
                    row: box('dep-0-dates').height,
                    // the top of the first field to the top of the fifth, over four gaps
                    step: (box('dep-4-dates').top - box('dep-0-dates').top) / 4,
                    capacity: box('dep-0-capacity').height,
                    removeWidth: box('dep-1-remove').width,
                    removeHeight: box('dep-1-remove').height,
                    overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                };
            JS)[0];

            // one line a schedule: five of them fit a phone's screen, where two date boxes each ran past it
            $this->assertLessThanOrEqual(62, $size['step'], 'a schedule takes more than a line of the page');
            $this->assertGreaterThanOrEqual(44, $size['row']);
            $this->assertGreaterThanOrEqual(44, $size['capacity']);
            $this->assertGreaterThanOrEqual(44, $size['removeWidth']);
            $this->assertGreaterThanOrEqual(44, $size['removeHeight']);
            $this->assertSame(0, (int) $size['overflow'], 'the page scrolls sideways');
            $browser->logout()->resize(1920, 1080);
        });
    }
}

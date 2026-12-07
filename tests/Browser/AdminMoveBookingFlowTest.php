<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The admin's Bookings tab: find a booking, open the dialog, pick another date of its trip and move it. The dialog rises in from
 * opacity 0, so its text is waited for rather than read the moment it is in the page.
 */
class AdminMoveBookingFlowTest extends DuskTestCase
{
    use DatabaseTruncation;

    /** @return array{0: Reservation, 1: TripDeparture} a confirmed booking on the first of a trip's two dates, and the second */
    private function booking(): array
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'trailco', 'name' => 'Trail Collective']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP']);
        $trip = Trip::factory()->published()->create(['host_id' => $host->id, 'title' => 'Pulag Sunrise Trek', 'price' => 1500]);
        $from = TripDeparture::factory()->for($trip)->create(['capacity' => 6, 'starts_at' => now()->addWeek()]);
        $to = TripDeparture::factory()->for($trip)->create(['capacity' => 6, 'starts_at' => now()->addWeeks(3)]);

        $booking = Reservation::factory()->for($from, 'departure')->confirmed()->create([
            'joiner_id' => null, 'contact_first_name' => 'Maria', 'contact_last_name' => 'Santos', 'contact_email' => 'maria@example.com',
        ]);

        return [$booking, $to];
    }

    public function test_an_admin_finds_a_booking_and_moves_it_to_another_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$booking, $to] = $this->booking();

        $this->browse(function (Browser $browser) use ($admin, $booking, $to) {
            $browser->loginAs($admin)
                ->resize(1440, 900)
                ->visit('/admin?tab=bookings')
                ->waitFor('@admin-booking-'.$booking->id)
                ->type('@admin-search', 'Maria')
                ->waitFor('@move-booking-'.$booking->id)
                ->click('@move-booking-'.$booking->id)
                ->waitFor('@move-dialog')
                ->waitForTextIn('@move-dialog', 'Move to another date')
                ->waitForTextIn('@move-dialog', $to->starts_at->format('D, j M Y'))
                // nothing is picked yet: the button asks for a date
                ->click('@confirm-move')
                ->waitForTextIn('@move-dialog', 'Pick a date.')
                ->click('@move-date-'.$to->id)
                ->type('@move-reason', 'The host moved the climb')
                ->click('@confirm-move')
                ->waitUntilMissing('@move-dialog')
                ->waitForText('Booking moved to');

            $browser->resize(1920, 1080);
        });

        $this->assertSame($to->id, $booking->fresh()->trip_departure_id);
    }

    public function test_escape_puts_the_dialog_away_with_nothing_moved(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$booking] = $this->booking();
        $from = $booking->trip_departure_id;

        $this->browse(function (Browser $browser) use ($admin, $booking) {
            $browser->loginAs($admin)
                ->resize(1440, 900)
                ->visit('/admin?tab=bookings')
                ->waitFor('@move-booking-'.$booking->id)
                ->click('@move-booking-'.$booking->id)
                ->waitFor('@move-dialog')
                ->waitForTextIn('@move-dialog', 'Move to another date')
                ->tap(fn (Browser $page) => $page->driver->getKeyboard()->pressKey(WebDriverKeys::ESCAPE)->releaseKey(WebDriverKeys::ESCAPE))
                ->waitUntilMissing('@move-dialog');

            $browser->resize(1920, 1080);
        });

        $this->assertSame($from, $booking->fresh()->trip_departure_id);
    }

    public function test_the_dialog_fits_a_phone_and_its_buttons_are_big_enough_to_tap(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$booking, $to] = $this->booking();

        $this->browse(function (Browser $browser) use ($admin, $booking, $to) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $admin, $booking, $to) {
                $browser->loginAs($admin)
                    ->visit('/admin?tab=bookings')
                    ->waitFor('@move-booking-'.$booking->id)
                    ->click('@move-booking-'.$booking->id)
                    ->waitFor('@move-dialog')
                    ->waitForTextIn('@move-dialog', $to->starts_at->format('D, j M Y'))
                    ->waitUntil("document.getAnimations().every(a => a.playState !== 'running')")
                    ->assertVisible('@confirm-move');

                $this->assertTrue($browser->script("var r = document.querySelector('[dusk=confirm-move]').getBoundingClientRect(); return r.height >= 44 && r.bottom <= innerHeight && document.documentElement.scrollWidth <= innerWidth;")[0]);
            });
        });
    }
}

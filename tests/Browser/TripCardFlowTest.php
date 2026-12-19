<?php

namespace Tests\Browser;

use App\Models\HostProfile;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\WatchesSharing;
use Tests\DuskTestCase;

/** The trip pictures drawn in a real browser: who gets which, how they come out, and that a photo never leaves. */
class TripCardFlowTest extends DuskTestCase
{
    use DatabaseTruncation;
    use WatchesSharing;

    private const CANVAS = 'document.querySelector("[dusk=card-canvas]")';

    private const PINE = '44,56,38,255';

    private const CREAM = '247,244,236,255';

    /** The lowest contrast of the foot's dimmest words (#e6e1d2) against the picture at its left margin, where nothing is written. */
    private const LOWEST_CONTRAST = <<<'JS'
const c = document.querySelector('[dusk=card-canvas]').getContext('2d');
const lum = (d) => [0.2126, 0.7152, 0.0722].reduce((sum, weight, i) => {
    const v = d[i] / 255;
    return sum + weight * (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
}, 0);
return Math.min(...[1270, 1350, 1430, 1510, 1590, 1670, 1750, 1830, 1900].map(
    (y) => (lum([230, 225, 210]) + 0.05) / (lum(c.getImageData(20, y, 1, 1).data) + 0.05),
));
JS;

    /** How many pixels in the side margins of the top 1690 rows are anything but pine. */
    private const STRAYS = <<<'JS'
const c = document.querySelector('[dusk=card-canvas]').getContext('2d');
let strays = 0;
for (const x of [0, 1040]) {
    const { data } = c.getImageData(x, 0, 40, 1690);
    for (let i = 0; i < data.length; i += 4) if (data[i] !== 44 || data[i + 1] !== 56 || data[i + 2] !== 38 || data[i + 3] !== 255) strays++;
}
return strays;
JS;

    /** The tallest run of rows, between the place and the figures of the poster, that hold any cream: the height of the title's letters. */
    private const TITLE_HEIGHT = <<<'JS'
const c = document.querySelector('[dusk=card-canvas]').getContext('2d');
const { data, width } = c.getImageData(80, 1150, 920, 250);
let run = 0;
let best = 0;
for (let y = 0; y < 250; y++) {
    let hit = false;
    for (let x = 0; x < width && ! hit; x++) {
        const i = (y * width + x) * 4;
        hit = data[i] >= 240 && data[i + 1] >= 238 && data[i + 2] >= 228;
    }
    run = hit ? run + 1 : 0;
    best = Math.max(best, run);
}
return best;
JS;

    /** How many rows around the photo look's caption hold any of its light letters: the height of its capitals. */
    private const CAPTION_HEIGHT = <<<'JS'
const c = document.querySelector('[dusk=card-canvas]').getContext('2d');
const { data, width } = c.getImageData(80, 1250, 920, 60);
let rows = 0;
for (let y = 0; y < 60; y++) {
    for (let x = 0; x < width; x++) {
        const i = (y * width + x) * 4;
        if (data[i] >= 200 && data[i + 1] >= 195 && data[i + 2] >= 180) { rows++; break; }
    }
}
return rows;
JS;

    /** How many pixels, between the poster's title and its foot, are anything but pine. */
    private const LOWER_POSTER = <<<'JS'
const c = document.querySelector('[dusk=card-canvas]').getContext('2d');
const { data } = c.getImageData(0, 1300, 1080, 390);
let drawn = 0;
for (let i = 0; i < data.length; i += 4) if (data[i] !== 44 || data[i + 1] !== 56 || data[i + 2] !== 38) drawn++;
return drawn;
JS;

    /** Whether the poster's top line, __TEXT__, was drawn whole: its right end is where the whole text ends at the biggest size that fits. */
    private const TOP_LINE_WHOLE = <<<'JS'
const text = __TEXT__;
const probe = document.createElement('canvas').getContext('2d');
probe.letterSpacing = '4px';
let size = 40;
probe.font = `600 ${size}px Geist, sans-serif`;
while (size > 12 && probe.measureText(text).width > 920) { size -= 2; probe.font = `600 ${size}px Geist, sans-serif`; }
const expected = 80 + probe.measureText(text).width - 4;
const { data } = document.querySelector('[dusk=card-canvas]').getContext('2d').getImageData(0, 90, 1080, 60);
let right = 0;
for (let i = 0; i < data.length; i += 4) if (data[i] !== 44 || data[i + 1] !== 56 || data[i + 2] !== 38) right = Math.max(right, (i / 4) % 1080);
return Math.abs(right - expected) < 14;
JS;

    /** The lowest row, below the place and its region on the photo look, that holds any of its light letters. */
    private const LOWEST_WORDS = <<<'JS'
const c = document.querySelector('[dusk=card-canvas]').getContext('2d');
const { data, width } = c.getImageData(80, 1550, 920, 370);
let lowest = 0;
for (let y = 0; y < 370; y++) {
    for (let x = 0; x < width; x++) {
        const i = (y * width + x) * 4;
        if (data[i] >= 200 && data[i + 1] >= 195 && data[i + 2] >= 180) { lowest = 1550 + y; break; }
    }
}
return lowest;
JS;

    /**
     * Draws the poster with a title and a name that end in a long run of emoji, a little longer each time, and gives back every
     * text drawn that ends in half a character. Every string measures 10px for each UTF-16 unit: whether a broken half of an
     * emoji is wider or narrower than the whole of it depends on the fonts of the device, and the cut must be whole on any.
     */
    private const EMOJI_SWEEP = <<<'JS'
const done = arguments[arguments.length - 1];
const base = (0, eval)(document.querySelector('[x-data^=shareTrip]').getAttribute('x-data').slice('shareTrip('.length, -1));
const drawn = [];
const fillText = CanvasRenderingContext2D.prototype.fillText;
const measureText = CanvasRenderingContext2D.prototype.measureText;
CanvasRenderingContext2D.prototype.fillText = function (text, ...rest) { drawn.push(text); return fillText.call(this, text, ...rest); };
CanvasRenderingContext2D.prototype.measureText = (text) => ({ width: text.length * 10 });

(async () => {
    for (const emoji of ['🌄', '👨‍👩‍👧']) {
        for (let k = 1; k <= 6; k++) {
            const card = { ...base, title: `${'Wx '.repeat(40)}${'i'.repeat(k)} ${emoji.repeat(40)}`, top: `HOSTED BY ${'I'.repeat(k)}${emoji.repeat(40)} · 14 DEC 2026` };
            const copy = document.createElement('div');
            copy.setAttribute('x-data', `shareTrip(${JSON.stringify(card)})`);
            copy.innerHTML = '<canvas x-ref="canvas"></canvas>';
            document.body.append(copy);
            await new Promise((resolve) => setTimeout(resolve));
            if (! copy._x_dataStack) Alpine.initTree(copy);
            await Alpine.$data(copy).draw();
            copy.remove();
        }
    }

    CanvasRenderingContext2D.prototype.fillText = fillText;
    CanvasRenderingContext2D.prototype.measureText = measureText;
    done(drawn.filter((text) => /[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]|\u200D…/.test(text)).map((text) => JSON.stringify(text)));
})();
JS;

    public function test_a_free_host_gets_the_poster_and_the_photo_look(): void
    {
        [$host, $trip] = $this->hostWithTrip();

        $this->browse(function (Browser $browser) use ($host, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]')
                    ->assertScript(self::CANVAS.'.width', 1080)
                    ->assertScript(self::CANVAS.'.height', 1920)
                    ->assertScript($this->pixel(5, 5), self::PINE)
                    ->assertScript($this->pixel(20, 1800), self::CREAM)
                    ->assertScript('document.querySelector("[dusk=card-style-poster]").disabled', false)
                    ->assertScript('document.querySelector("[dusk=card-style-photo]").disabled', false)
                    ->assertScript('document.querySelector("[dusk=card-style-sticker]").disabled', true)
                    ->assertScript('document.querySelector("[dusk=card-send]").disabled', false)
                    ->assertAttribute('[data-card-ready]', 'data-card-file', "joinr-{$trip->slug}-poster.png");
            });
        });
    }

    public function test_a_premium_poster_ends_in_the_logo_alone(): void
    {
        [$host, $trip] = $this->hostWithTrip();
        $host->turnPremiumOn();

        $this->browse(function (Browser $browser) use ($host, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]')
                    ->assertScript($this->pixel(20, 1800), self::PINE);
            });
        });
    }

    public function test_the_photo_look_reads_over_a_white_photo_and_the_photo_stays_on_the_device(): void
    {
        [$host, $trip] = $this->hostWithTrip();
        [$white, $broken] = $this->photos();

        $this->browse(function (Browser $browser) use ($host, $trip, $white, $broken) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip, $white, $broken) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $this->watchRequests($browser);

                // Before a photo is picked it asks for one, and there is nothing to share yet.
                $this->tap($browser, 'card-style-photo')->waitUntilMissing('[data-card-ready]')
                    ->assertScript('document.querySelector("[dusk=card-send]").disabled', true);

                $browser->attach('@card-photo', $white)->waitFor('[data-card-ready="photo"]')
                    ->assertAttribute('[data-card-ready]', 'data-card-file', "joinr-{$trip->slug}-photo.png");
                $this->assertGreaterThanOrEqual(4.5, $browser->script(self::LOWEST_CONTRAST)[0]);

                $browser->attach('@card-photo', $broken)
                    ->waitForText("That picture couldn't be opened. Try another one.")
                    ->assertPresent('[data-card-ready="photo"]');
                $this->assertNothingSent($browser);
            });
        });
    }

    public function test_a_photo_that_loads_late_never_replaces_a_later_pick(): void
    {
        [$host, $trip] = $this->hostWithTrip();
        [$white, $broken, $red] = $this->photos();

        $this->browse(function (Browser $browser) use ($host, $trip, $white, $broken, $red) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip, $white, $broken, $red) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $this->holdPhotos($browser);

                // Three photos are picked one after another, the red one last, and finish the other way round: red, then white, then the one that cannot be opened.
                $this->tap($browser, 'card-style-photo');
                $browser->attach('@card-photo', $white)->attach('@card-photo', $broken)->attach('@card-photo', $red);

                $this->finishPhoto($browser, 2)->waitFor('[data-card-ready="photo"]')
                    ->assertScript($this->redAtTop(), true);

                $this->finishPhoto($browser, 0)->waitFor('[data-card-ready="photo"]')
                    ->assertScript($this->redAtTop(), true);

                $this->finishPhoto($browser, 1)->waitFor('[data-card-ready="photo"]')
                    ->assertDontSee("That picture couldn't be opened")
                    ->assertScript($this->redAtTop(), true);
            });
        });
    }

    public function test_choosing_the_poster_while_a_photo_loads_keeps_the_poster(): void
    {
        [$host, $trip] = $this->hostWithTrip();
        [$white] = $this->photos();

        $this->browse(function (Browser $browser) use ($host, $trip, $white) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip, $white) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $this->holdPhotos($browser);

                $this->tap($browser, 'card-style-photo');
                $browser->attach('@card-photo', $white);
                $this->tap($browser, 'card-style-poster')->waitFor('[data-card-ready="poster"]');

                $this->finishPhoto($browser, 0)->waitFor('[data-card-ready]')
                    ->assertPresent('[data-card-ready="poster"]')
                    ->assertScript($this->pixel(5, 5), self::PINE);
            });
        });
    }

    public function test_a_share_that_fails_offers_a_save_button_instead_of_saving_by_itself(): void
    {
        [$host, $trip] = $this->hostWithTrip();

        $this->browse(function (Browser $browser) use ($host, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $file = "joinr-{$trip->slug}-poster.png";

                // Closing the share menu is not a failure.
                $this->stubShare($browser, 'cancel');
                $this->tap($browser, 'card-send');
                $this->waitForShareAnswer($browser);
                $this->assertSaved($browser, []);
                $this->waitForPaint($browser);
                $browser->assertMissing('@card-save');

                // When it fails, the tap that opened it is spent and a browser may refuse a save nobody tapped for: the viewer taps again.
                $this->stubShare($browser, 'fail');
                $this->tap($browser, 'card-send');
                $this->waitForShareAnswer($browser);
                $this->assertSaved($browser, []);
                $this->tap($browser->waitFor('@card-save'), 'card-save');
                $this->assertSaved($browser, [$file]);

                // Where there is no share menu, the one tap saves, and the offer to save is gone.
                $this->stubShare($browser, 'none');
                $this->tap($browser, 'card-send');
                $this->assertSaved($browser, [$file, $file]);
                $this->waitForPaint($browser);
                $browser->assertMissing('@card-save');
            });
        });
    }

    public function test_the_trips_own_photo_is_offered_only_when_the_host_uploaded_one(): void
    {
        Storage::disk('public')->put('trips/dusk-card.jpg', file_get_contents(public_path('images/stock/pulag-summit.jpg')));
        [$host, $trip] = $this->hostWithTrip([], ['cover_photo' => 'trips/dusk-card.jpg']);
        [$bareHost, $bare] = $this->hostWithTrip([], ['cover_photo' => null], 'Bare Host');

        $this->browse(function (Browser $browser) use ($host, $trip, $bareHost, $bare) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip, $bareHost, $bare) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $this->tap($browser, 'card-style-photo')->waitFor('@card-cover');
                $this->tap($browser, 'card-cover')->waitFor('[data-card-ready="photo"]')
                    ->assertScript('document.querySelector("[dusk=card-send]").disabled', false);

                $browser->loginAs($bareHost)->visit("/t/{$bare->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $this->tap($browser, 'card-style-photo')->waitFor('@card-photo')->assertMissing('@card-cover');
            });
        });
    }

    public function test_a_very_long_title_stays_inside_the_margins(): void
    {
        [$host, $trip] = $this->hostWithTrip([], ['title' => str_repeat('Long ', 24)]);

        $this->browse(function (Browser $browser) use ($host, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');

                $this->assertSame(0, $browser->script(self::STRAYS)[0], 'something is drawn in the side margins');
            });
        });
    }

    public function test_an_ordinary_host_name_is_not_cut_short_and_a_bare_trip_still_fills_the_poster(): void
    {
        [$host, $trip] = $this->hostWithTrip(false);

        $this->browse(function (Browser $browser) use ($host, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');

                $line = 'HOSTED BY RIDGELINE CLUB · 14 DEC 2026';
                $this->assertTrue($browser->script(str_replace('__TEXT__', json_encode($line, JSON_UNESCAPED_UNICODE), self::TOP_LINE_WHOLE))[0], 'the host name was cut short');
                $this->assertGreaterThan(0, $browser->script(self::LOWER_POSTER)[0], 'a poster with no figures leaves its lower half empty');
            });
        });
    }

    public function test_a_long_title_stays_readable_on_both_looks(): void
    {
        [$host, $trip] = $this->hostWithTrip([], ['title' => 'Mount Pulag Sunrise Climb With Overnight Camping']);
        [$white] = $this->photos();

        $this->browse(function (Browser $browser) use ($host, $trip, $white) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip, $white) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $this->assertGreaterThanOrEqual(40, $browser->script(self::TITLE_HEIGHT)[0], 'the poster shrank the title to fit one line');

                $this->tap($browser, 'card-style-photo')->attach('@card-photo', $white)->waitFor('[data-card-ready="photo"]');
                $this->assertGreaterThanOrEqual(22, $browser->script(self::CAPTION_HEIGHT)[0], 'the photo look shrank its caption to fit');
            });
        });
    }

    public function test_premium_gets_a_small_see_through_sticker(): void
    {
        [$host, $trip] = $this->hostWithTrip();
        $host->turnPremiumOn();

        $this->browse(function (Browser $browser) use ($host, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $this->tap($browser, 'card-style-sticker')->waitFor('[data-card-ready="sticker"]')
                    ->assertScript(self::CANVAS.'.width', 760)
                    ->assertScript(self::CANVAS.'.height', 600)
                    ->assertAttribute('[data-card-ready]', 'data-card-file', "joinr-{$trip->slug}-sticker.png")
                    ->assertScript($this->solid(0).' > 5000', true);

                foreach ([[5, 5], [755, 5], [5, 595], [755, 595]] as [$x, $y]) {
                    $browser->assertScript(self::CANVAS.".getContext(\"2d\").getImageData({$x}, {$y}, 1, 1).data[3]", 0);
                }

                // Back to a story picture, it takes its own size again.
                $this->tap($browser, 'card-style-poster')->waitFor('[data-card-ready="poster"]')
                    ->assertScript(self::CANVAS.'.width', 1080)
                    ->assertScript(self::CANVAS.'.height', 1920);
            });
        });
    }

    public function test_the_dark_tone_draws_dark_text(): void
    {
        [$host, $trip] = $this->hostWithTrip();
        $host->turnPremiumOn();

        $this->browse(function (Browser $browser) use ($host, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]')->assertMissing('@card-tone-dark');
                $this->tap($browser, 'card-style-sticker')->waitFor('@card-tone-dark')->waitUntil($this->solid(1).' > 200');

                $this->tap($browser, 'card-tone-dark')->waitUntil($this->solid(1).' < 100');
                $this->tap($browser, 'card-tone-light')->waitUntil($this->solid(1).' > 200');
            });
        });
    }

    public function test_a_free_viewer_sees_the_sticker_locked_with_the_premium_note(): void
    {
        [$host, $trip] = $this->hostWithTrip();

        $this->browse(function (Browser $browser) use ($host, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]')
                    ->assertScript('document.querySelector("[dusk=card-style-sticker]").disabled', true)
                    ->assertSeeIn('@card-style-sticker', 'Premium')
                    ->assertSee('Premium adds the stats sticker.')
                    ->assertMissing('@card-tone-light')
                    ->assertMissing('@card-tone-dark');

                // Even asked for outright, the picture stays what it was.
                $browser->script('Alpine.$data(document.querySelector("[x-data^=shareTrip]")).choose("sticker")');
                $browser->assertScript(self::CANVAS.'.width', 1080)->assertPresent('[data-card-ready="poster"]');
            });
        });
    }

    public function test_a_name_or_title_cut_short_never_ends_in_half_an_emoji(): void
    {
        [$host, $trip] = $this->hostWithTrip();

        $this->browse(function (Browser $browser) use ($host, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');

                $this->assertSame([], $browser->driver->executeAsyncScript(self::EMOJI_SWEEP), 'a cut left half an emoji');
            });
        });
    }

    public function test_a_bare_trip_ends_its_photo_look_under_the_place_not_at_the_foot(): void
    {
        [$host, $trip] = $this->hostWithTrip();
        [$bareHost, $bare] = $this->hostWithTrip(false, [], 'Bare Host');
        [$white] = $this->photos();

        $this->browse(function (Browser $browser) use ($host, $trip, $bareHost, $bare, $white) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip, $bareHost, $bare, $white) {
                $browser->loginAs($bareHost)->visit("/t/{$bare->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $this->tap($browser, 'card-style-photo');
                $browser->attach('@card-photo', $white)->waitFor('[data-card-ready="photo"]');
                $this->assertLessThan(1700, $browser->script(self::LOWEST_WORDS)[0], 'a trip with no figures strands its last line at the foot');

                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $this->tap($browser, 'card-style-photo');
                $browser->attach('@card-photo', $white)->waitFor('[data-card-ready="photo"]');
                $this->assertGreaterThan(1790, $browser->script(self::LOWEST_WORDS)[0], 'a trip with figures keeps its last line at the foot');
            });
        });
    }

    public function test_a_place_with_no_province_draws_without_an_outline_or_an_error(): void
    {
        $abroad = Place::factory()->create(['name' => 'Mount Fuji', 'country' => 'Japan']);
        [$host, $trip] = $this->hostWithTrip([], ['title' => str_repeat('Long ', 24)], 'Ridgeline Club', $abroad);
        [$white] = $this->photos();

        $this->browse(function (Browser $browser) use ($host, $trip, $white) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $host, $trip, $white) {
                $browser->loginAs($host)->visit("/t/{$trip->slug}")->waitFor('@card-open');
                $browser->script('window.cardErrors = []; addEventListener("error", (e) => cardErrors.push(e.message)); addEventListener("unhandledrejection", (e) => cardErrors.push(String(e.reason)));');

                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]');
                $this->assertSame(0, $browser->script(self::STRAYS)[0], 'something is drawn in the side margins');

                $this->tap($browser, 'card-style-photo')->attach('@card-photo', $white)->waitFor('[data-card-ready="photo"]');
                $browser->assertScript('cardErrors.length', 0);
            });
        });
    }

    public function test_a_guest_opens_their_finished_booking_and_gets_the_poster(): void
    {
        [, $trip] = $this->hostWithTrip();
        $trip->departure->update(['status' => 'completed', 'starts_at' => '2026-11-14', 'ends_at' => '2026-11-14']);
        $booking = Reservation::factory()->confirmed()->create(['trip_departure_id' => $trip->departure->id, 'joiner_id' => null, 'contact_first_name' => 'Mika', 'party_size' => 2]);

        $this->browse(function (Browser $browser) use ($booking, $trip) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $booking, $trip) {
                $browser->visit("/r/{$booking->public_token}")->waitFor('@card-open');
                $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]')
                    ->assertScript(self::CANVAS.'.width', 1080)
                    ->assertScript(self::CANVAS.'.height', 1920)
                    ->assertScript($this->pixel(5, 5), self::PINE)
                    ->assertScript('document.querySelector("[dusk=card-style-sticker]").disabled', true)
                    ->assertAttribute('[data-card-ready]', 'data-card-file', "joinr-{$trip->slug}-poster.png");
            });
        });
    }

    public function test_a_finished_booking_stamps_the_picture_terracotta_when_scanned_and_cream_when_not(): void
    {
        [, $trip] = $this->hostWithTrip();
        $trip->departure->update(['status' => 'completed', 'starts_at' => '2026-11-14', 'ends_at' => '2026-11-14']);
        $joiner = User::factory()->create(['role' => 'joiner']);
        $joiner->turnPremiumOn(); // for the sticker
        $booking = Reservation::factory()->confirmed()->create(['trip_departure_id' => $trip->departure->id, 'joiner_id' => $joiner->id, 'party_size' => 1]);
        [$white] = $this->photos();

        $this->browse(function (Browser $browser) use ($joiner, $booking, $white) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $joiner, $booking, $white) {
                // Just inside each disc's left edge, clear of its rings and words.
                $spots = ['poster' => [753, 315], 'photo' => [78, 340], 'sticker' => [313, 672]];

                foreach (['247,244,236,255' => false, '188,75,38,255' => true] as $disc => $scanned) {
                    if ($scanned) {
                        ReservationParticipant::factory()->create(['reservation_id' => $booking->id, 'checked_in_at' => now()]);
                    }

                    $browser->loginAs($joiner)->visit("/r/{$booking->public_token}")->waitFor('@card-open');
                    $this->tap($browser, 'card-open')->waitFor('[data-card-ready="poster"]')
                        ->assertScript($this->pixel(...$spots['poster']), $disc);
                    $this->assertSame(0, $browser->script(self::STRAYS)[0], 'the stamp reaches the side margins');
                    $browser->screenshot('card-stamp-poster-'.(int) $scanned);
                    $this->tap($browser, 'card-style-photo')->attach('@card-photo', $white)->waitFor('[data-card-ready="photo"]')
                        ->assertScript($this->pixel(...$spots['photo']), $disc);
                    $browser->screenshot('card-stamp-photo-'.(int) $scanned);
                    $this->tap($browser, 'card-style-sticker')->waitFor('[data-card-ready="sticker"]')
                        ->assertScript($this->pixel(...$spots['sticker']), $disc);
                    $browser->screenshot('card-stamp-sticker-'.(int) $scanned);
                }
            });
        });
    }

    /**
     * Draws the sticker with its longest date line, without the stamp and with it, and counts the solid pixels of the words and
     * the logo that the stamp changed.
     */
    private const COVERED_BY_STAMP = <<<'JS'
const done = arguments[arguments.length - 1];
const base = (0, eval)(document.querySelector('[x-data^=shareTrip]').getAttribute('x-data').slice('shareTrip('.length, -1));
const card = { ...base, premium: true, date: '30 DEC – 2 JAN 2027', joiners: 12, figures: base.figures.filter(({ label }) => label !== 'With') };
const draw = async (stamp) => {
    const copy = document.createElement('div');
    copy.setAttribute('x-data', `shareTrip(${JSON.stringify({ ...card, stamp })})`);
    copy.innerHTML = '<canvas x-ref="canvas"></canvas>';
    document.body.append(copy);
    await new Promise((resolve) => setTimeout(resolve));
    if (! copy._x_dataStack) Alpine.initTree(copy);
    const picture = Alpine.$data(copy);
    picture.style = 'sticker';
    await picture.draw();
    const canvas = copy.querySelector('canvas');
    const { data } = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height);
    copy.remove();

    return data;
};

(async () => {
    const bare = await draw(null);
    const stamped = await draw({ name: 'Mount Pulag', when: 'DEC 2026', inked: true, tilt: -8 });
    let covered = 0;
    for (let i = 0; i < bare.length; i += 4) {
        if (bare[i + 3] > 200 && [0, 1, 2, 3].some((part) => stamped[i + part] !== bare[i + part])) covered++;
    }
    done(covered);
})();
JS;

    public function test_the_stamp_covers_no_words_on_the_sticker(): void
    {
        [, $trip] = $this->hostWithTrip();
        $trip->departure->update(['status' => 'completed', 'starts_at' => '2026-11-14', 'ends_at' => '2026-11-14']);
        $joiner = User::factory()->create(['role' => 'joiner']);
        $booking = Reservation::factory()->confirmed()->create(['trip_departure_id' => $trip->departure->id, 'joiner_id' => $joiner->id]);

        $this->browse(function (Browser $browser) use ($joiner, $booking) {
            $this->onScreen($browser, 390, 844, true, function () use ($browser, $joiner, $booking) {
                $browser->loginAs($joiner)->visit("/r/{$booking->public_token}")->waitFor('@card-open');

                $this->assertSame(0, $browser->driver->executeAsyncScript(self::COVERED_BY_STAMP), 'the stamp is drawn over words');
            });
        });
    }

    /** Tapped from the middle of the screen, since a phone's tab bar covers the foot of it. */
    private function tap(Browser $browser, string $dusk): Browser
    {
        $browser->script("document.querySelector('[dusk=\"{$dusk}\"]').scrollIntoView({ block: 'center' })");

        return $browser->click("@{$dusk}");
    }

    /** How many pixels of the picture are nearly solid (0), and their mean red (1), as a JS expression. */
    private function solid(int $part): string
    {
        return '(() => { '.<<<'JS'
const c = document.querySelector('[dusk=card-canvas]');
const { data } = c.getContext('2d').getImageData(0, 0, c.width, c.height);
let count = 0;
let red = 0;
for (let i = 0; i < data.length; i += 4) if (data[i + 3] > 200) { count++; red += data[i]; }
return [count, count ? red / count : 255];
JS.' })()['.$part.']';
    }

    /** The picture's pixel at (x, y), as "r,g,b,a". */
    private function pixel(int $x, int $y): string
    {
        return '[...'.self::CANVAS.".getContext(\"2d\").getImageData({$x}, {$y}, 1, 1).data].join()";
    }

    /**
     * A host with a published one-day trip to Mount Pulag in Benguet, its stop carrying `$trail` (none at all if false).
     *
     * @return array{0: User, 1: Trip}
     */
    private function hostWithTrip(array|false $trail = [], array $attributes = [], string $name = 'Ridgeline Club', ?Place $place = null): array
    {
        $host = User::factory()->create(['role' => 'host', 'name' => $name]);
        HostProfile::factory()->for($host)->create();
        $place ??= Place::factory()->inProvince('benguet')->create(['name' => 'Mount Pulag']);
        $trip = Trip::factory()->published()->create($attributes + ['host_id' => $host->id, 'title' => 'Pulag Sunrise Climb', 'place_id' => $place->id]);
        $trip->syncDestinations([['place_id' => $place->id, 'days' => ['']]]);
        if ($trail !== false) {
            $trip->destinations()->sole()->hikeDetail()->create($trail ?: ['masl' => 2922, 'distance_km' => 14.2, 'elevation_gain_m' => 1100, 'duration_hours' => 9, 'difficulty' => 4]);
        }
        TripDeparture::factory()->create(['trip_id' => $trip->id, 'starts_at' => '2026-12-14', 'ends_at' => '2026-12-14']);

        return [$host, $trip];
    }

    /** @return array{0: string, 1: string, 2: string} a pure white photo, the worst case under words, a file no browser opens, and a plain red photo */
    private function photos(): array
    {
        File::ensureDirectoryExists($dir = storage_path('framework/testing/share'));
        $image = imagecreatetruecolor(1200, 1600);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagepng($image, $white = "{$dir}/white.png");
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
        imagepng($image, $red = "{$dir}/red.png");
        file_put_contents($broken = "{$dir}/broken.jpg", 'not a picture');

        return [$white, $broken, $red];
    }

    /** Whether the picture's top middle is the red photo (a white one is nearly white there, the poster pine). */
    private function redAtTop(): string
    {
        return '(() => { const [r, g, b] = '.self::CANVAS.'.getContext("2d").getImageData(540, 20, 1, 1).data; return r > 100 && g < 80 && b < 80; })()';
    }
}

<?php

namespace Tests\Browser;

use App\Models\Place;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\File;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\WatchesSharing;
use Tests\DuskTestCase;

/** The share pictures drawn in a real browser: who gets which, how they come out, and that a photo never leaves. */
class SharePictureFlowTest extends DuskTestCase
{
    use DatabaseTruncation;
    use WatchesSharing;

    private const CANVAS = 'document.querySelector("[dusk=share-canvas]")';

    /** The lowest contrast of the cream words against the picture at its left margin, where nothing is written. */
    private const LOWEST_CONTRAST = <<<'JS'
const c = document.querySelector('[dusk=share-canvas]').getContext('2d');
const lum = (d) => [0.2126, 0.7152, 0.0722].reduce((sum, weight, i) => {
    const v = d[i] / 255;
    return sum + weight * (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
}, 0);
return Math.min(...[1400, 1480, 1560, 1640, 1720, 1800, 1880].map(
    (y) => (lum([247, 244, 236]) + 0.05) / (lum(c.getImageData(20, y, 1, 1).data) + 0.05),
));
JS;

    public function test_a_free_joiner_gets_the_poster_only(): void
    {
        $joiner = $this->joinerWith(['cebu' => 2, 'aklan' => 3, 'surigao-del-norte' => 4, 'benguet' => 20]);

        $this->browse(function (Browser $browser) use ($joiner) {
            $browser->loginAs($joiner)->resize(390, 844)->visit('/my-map')->waitFor('@share-open');
            $this->tap($browser, 'share-open')->waitFor('[data-share-ready="poster"]')
                ->assertScript(self::CANVAS.'.width', 1080)
                ->assertScript(self::CANVAS.'.height', 1920)
                ->assertScript('[...'.self::CANVAS.'.getContext("2d").getImageData(5, 5, 1, 1).data].join()', '44,56,38,255')
                ->assertScript('document.querySelector("[dusk=share-style-photo]").disabled', true)
                ->assertScript('document.querySelector("[dusk=share-style-sticker]").disabled', true)
                ->assertScript('document.querySelector("input[type=file]")', null);
        });
    }

    public function test_premium_makes_all_three_and_the_photo_stays_on_the_device(): void
    {
        $joiner = $this->joinerWith(
            ['cebu' => 2, 'aklan' => 3, 'surigao-del-norte' => 4, 'benguet' => 20],
            ['masl' => 2926, 'elevation_gain_m' => 985],
        );
        $joiner->turnPremiumOn();
        [$white, $broken] = $this->photos();

        $this->browse(function (Browser $browser) use ($joiner, $white, $broken) {
            $browser->loginAs($joiner)->resize(390, 844)->visit('/my-map')->waitFor('@share-open');
            $this->tap($browser, 'share-open')->waitFor('[data-share-ready="poster"]');

            $this->tap($browser, 'share-style-sticker')->waitFor('[data-share-ready="sticker"]')
                ->assertScript(self::CANVAS.'.getContext("2d").getImageData(5, 5, 1, 1).data[3]', 0);

            $this->tap($browser, 'share-style-photo')->attach('@share-photo', public_path('images/stock/pulag-climb.jpg'))
                ->waitFor('[data-share-ready="photo"]');

            // Cleared first, so the wait is for the white photo's drawing and not the one before it.
            $browser->script(self::CANVAS.'.getContext("2d").clearRect(0, 0, 1080, 1920)');
            $browser->attach('@share-photo', $white)
                ->waitUntil(self::CANVAS.'.getContext("2d").getImageData(5, 5, 1, 1).data[3] === 255')
                ->waitFor('[data-share-ready="photo"]');
            $this->assertGreaterThanOrEqual(4.5, $browser->script(self::LOWEST_CONTRAST)[0]);

            $browser->assertScript('performance.getEntriesByType("resource").filter((e) => e.name.includes("upload-file")).length', 0)
                ->attach('@share-photo', $broken)
                ->waitForText("That picture couldn't be opened. Try another one.")
                ->assertPresent('[data-share-ready="photo"]');
        });
    }

    public function test_a_share_that_fails_offers_a_save_button_instead_of_saving_by_itself(): void
    {
        $joiner = $this->joinerWith(['cebu' => 2]);

        $this->browse(function (Browser $browser) use ($joiner) {
            $browser->loginAs($joiner)->resize(390, 844)->visit('/my-map')->waitFor('@share-open');
            $this->tap($browser, 'share-open')->waitFor('[data-share-ready="poster"]');
            $file = 'joinr-philippines-poster.png';

            // Closing the share menu is not a failure.
            $this->stubShare($browser, 'cancel');
            $this->tap($browser, 'share-send');
            $this->waitForShareAnswer($browser);
            $this->assertSaved($browser, []);
            $this->waitForPaint($browser);
            $browser->assertMissing('@share-save');

            // When it fails, the tap that opened it is spent and a browser may refuse a save nobody tapped for: the viewer taps again.
            $this->stubShare($browser, 'fail');
            $this->tap($browser, 'share-send');
            $this->waitForShareAnswer($browser);
            $this->assertSaved($browser, []);
            $this->tap($browser->waitFor('@share-save'), 'share-save');
            $this->assertSaved($browser, [$file]);

            // Where there is no share menu, the one tap saves, and the offer to save is gone.
            $this->stubShare($browser, 'none');
            $this->tap($browser, 'share-send');
            $this->assertSaved($browser, [$file, $file]);
            $this->waitForPaint($browser);
            $browser->assertMissing('@share-save');
        });
    }

    /** Every trip makes a province a shade deeper, on the map page and in the picture, up to five. */
    public function test_each_trip_deepens_a_province_on_the_map_and_the_picture(): void
    {
        $joiner = $this->joinerWith(['cebu' => 2, 'palawan' => 3]);
        $this->trip($joiner, 'cebu', 20);
        $this->trip($joiner, 'palawan', 21);
        $this->trip($joiner, 'palawan', 22);
        $joiner->turnPremiumOn(); // so that every trip counts

        $this->browse(function (Browser $browser) use ($joiner) {
            $fill = fn (string $province) => "getComputedStyle(document.querySelector('[data-province={$province}]')).fill";

            // waited for, as the map fills its provinces in as the page opens
            $browser->loginAs($joiner)->resize(390, 844)->visit('/my-map')->waitFor('@share-open')
                ->waitUntil($fill('cebu')." === 'rgb(221, 132, 97)'")      // 2 trips
                ->waitUntil($fill('palawan')." === 'rgb(201, 96, 58)'");   // 3 trips
            $this->tap($browser, 'share-open')->waitFor('[data-share-ready="poster"]');

            $painted = $browser->script(<<<'JS'
const { data } = document.querySelector('[dusk=share-canvas]').getContext('2d').getImageData(0, 0, 1080, 1920);
return [[221, 132, 97], [201, 96, 58]].map(([r, g, b]) => {
    let n = 0;
    for (let i = 0; i < data.length; i += 4) if (data[i] === r && data[i + 1] === g && data[i + 2] === b) n++;
    return n;
});
JS)[0];
            $this->assertGreaterThan(50, $painted[0], 'The picture does not paint 2 trips in the second shade.');
            $this->assertGreaterThan(50, $painted[1], 'The picture does not paint 3 trips in the third shade.');
        });
    }

    /** Tapped from the middle of the screen, since a phone's tab bar covers the foot of it. */
    private function tap(Browser $browser, string $dusk): Browser
    {
        $browser->script("document.querySelector('[dusk=\"{$dusk}\"]').scrollIntoView({ block: 'center' })");

        return $browser->click("@{$dusk}");
    }

    /** A joiner with a finished one-day trip in each province, that many days ago, with this trail detail on each. */
    private function joinerWith(array $trips, array $trail = []): User
    {
        $joiner = User::factory()->create(['role' => 'joiner', 'name' => 'Mika Ramos']);

        foreach ($trips as $province => $daysAgo) {
            $this->trip($joiner, $province, $daysAgo, $trail);
        }

        return $joiner;
    }

    private function trip(User $joiner, string $province, int $daysAgo, array $trail = []): void
    {
        $trip = Trip::factory()->published()->create(['place_id' => Place::factory()->inProvince($province)]);
        $trip->syncDestinations([['place_id' => $trip->place_id, 'days' => ['']]]);
        if ($trail) {
            $trip->destinations()->sole()->hikeDetail()->create($trail);
        }
        $day = now()->subDays($daysAgo);
        Reservation::factory()->confirmed()->create([
            'trip_departure_id' => TripDeparture::factory()->for($trip)->create(['starts_at' => $day, 'ends_at' => $day])->id,
            'joiner_id' => $joiner->id,
        ]);
    }

    /** @return array{0: string, 1: string} a pure white photo, the worst case under words, and a file no browser opens */
    private function photos(): array
    {
        File::ensureDirectoryExists($dir = storage_path('framework/testing/share'));
        $image = imagecreatetruecolor(1200, 1600);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagepng($image, $white = "{$dir}/white.png");
        file_put_contents($broken = "{$dir}/broken.jpg", 'not a picture');

        return [$white, $broken];
    }
}

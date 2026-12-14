<?php

namespace Tests;

use Closure;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Collection;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;

abstract class DuskTestCase extends BaseTestCase
{
    /** Set once the driver is up, so only the first test class starts it. */
    private static bool $driverStarted = false;

    /**
     * Run in the page with $browser->script(), this makes every screen frame come 60ms late, as on a busy phone. Alpine shows an element
     * on a later frame, and x-trap starts on a timer of its own, so a pop-up focused or placed too early only shows up this way.
     */
    protected const SLOW_FRAMES = <<<'JS'
    const frame = window.requestAnimationFrame.bind(window);
    window.requestAnimationFrame = (callback) => setTimeout(() => frame(callback), 60);
    JS;

    /**
     * Prepare for Dusk test execution.
     *
     * One ChromeDriver for the whole run, not one per test class.
     *
     * startChromeDriver() registers an afterClass hook that stops the driver at the end of every
     * class, so each class started a fresh process on port 9515 straight after the last one was
     * killed — and the first test of the next class sometimes connected before the old process had
     * released the port. A full run failed three or four tests every time, always the first test of
     * a class, and every one of them passed when run alone. Starting the process ourselves and
     * stopping it when PHP exits removes the restart, and with it the race.
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        if (static::runningInSail() || self::$driverStarted) {
            return;
        }

        static::$chromeProcess = static::buildChromeProcess(['--port=9515']);
        static::$chromeProcess->start();
        register_shutdown_function(static fn () => static::stopChromeDriver());

        self::waitForDriver();
        self::$driverStarted = true;
    }

    /** Block until the driver accepts connections, so the first test never races its own start-up. */
    private static function waitForDriver(): void
    {
        for ($i = 0; $i < 50; $i++) {
            if (@stream_socket_client('tcp://127.0.0.1:9515', $errno, $errstr, 0.2)) {
                return;
            }

            usleep(100_000);
        }
    }

    /** Attaches a screenshot of a payment and waits for it to land: the submit button is off while it uploads. */
    protected function attachProof(Browser $browser): Browser
    {
        return $browser->attach('@proof', base_path('tests/fixtures/proof.png'))
            ->waitUntil('!! document.querySelector(\'[dusk="proof"]\').closest("[x-data]").querySelector("img")');
    }

    /** An exact screen size: headless Chrome will not make a window narrower than 500px. */
    protected function onScreen(Browser $browser, int $width, int $height, bool $phone, Closure $check): void
    {
        $devTools = new ChromeDevToolsDriver($browser->driver);
        $devTools->execute('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => $phone]);

        try {
            $check();
        } finally {
            $devTools->execute('Emulation.clearDeviceMetricsOverride');
        }
    }

    /**
     * Choose a departure's dates the way a host does: open the row's dates field and take its days in the calendar. `$field` is the
     * row's hook, such as dep-0-dates. A trip of one day is the first day alone, which is finished with Done.
     */
    protected function pickDates(Browser $browser, string $field, string $first, ?string $last = null): void
    {
        // The sheet rises with a short keyframe, and a tap that lands mid-rise lands on the wrong day.
        $browser->click('@'.$field)->waitFor('@date-sheet')->pause(300);

        $this->chooseDates($browser, $first, $last);
    }

    /**
     * With the calendar already open: tap the first day and then the last, or Done, and wait for the calendar to close. The calendar
     * draws six weeks, a few days of the next month among them, so it is only turned to a month when the day is not on show.
     */
    protected function chooseDates(Browser $browser, string $first, ?string $last = null): void
    {
        foreach (array_filter([$first, $last]) as $day) {
            for ($turned = 0; $browser->element('@day-'.$day) === null && $turned < 24; $turned++) {
                $browser->click('@cal-next')->pause(60);
            }

            $browser->click('@day-'.$day);
        }

        if ($last === null) {
            $browser->click('@cal-done');
        }

        $browser->waitUntilMissing('@date-sheet');
    }

    /**
     * WebDriver scrolls a button to the very bottom edge of the screen, which on a phone is under the fixed tab bar. The
     * page leaves room under its last element for the bar, so a thumb reaches it; the click is what needs the help.
     */
    protected function centre(Browser $browser, string $dusk): Browser
    {
        $browser->script("document.querySelector('[dusk=\"{$dusk}\"]').scrollIntoView({ block: 'center' })");

        return $browser;
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments(collect([
            $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=1920,1080',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
            '--no-sandbox',
        ])->unless($this->hasHeadlessDisabled(), function (Collection $items) {
            return $items->merge([
                '--disable-gpu',
                '--headless=new',
            ]);
        })->all());

        // Chrome warns that a test password was in a leak with a box of its own, which takes the focus: every click on the page after it
        // is lost, with no error. So no password manager in the test browser.
        $options->setExperimentalOption('prefs', [
            'credentials_enable_service' => false,
            'profile.password_manager_enabled' => false,
            'profile.password_manager_leak_detection' => false,
        ]);

        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $options
            )
        );
    }
}

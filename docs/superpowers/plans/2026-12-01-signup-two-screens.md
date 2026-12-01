# Two-Screen Phone Sign-up Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Below 1024px, sign-up becomes a full first screen (one step at a time, picked by tab or swipe) with a bottom tray for each step's features, followed by the form.

**Architecture:** A new `signup-tour/intro` Blade component draws the first screen and its four trays, ahead of the unchanged desktop columns in `register.blade.php`. One Alpine component, `signupIntro`, holds the step and the open tray. The tray follows the codebase's own dialog pattern (`role="dialog" aria-modal="true"`), with Livewire's bundled `x-trap.inert.noscroll` for focus and scroll lock.

**Tech Stack:** Laravel 12, Livewire 3.8 + Volt, Alpine (bundled with Livewire), Tailwind 3.4, Pest 3, Dusk.

**Spec:** `docs/superpowers/specs/2026-12-01-signup-two-screens-design.md`

**Visual reference:** the approved mock-up, `.superpowers/sdd/2026-12-01-signup-two-screens/mockup-ba.js` (sizes and spacing), and its pictures `chosen-*.png`.

## Global Constraints

- No new dependency and no new photos. Wide screens (1024px and up) look and behave as before; so do the log-in pages.
- On a 375×667 phone the first screen fits without scrolling, for every step of both sides.
- Nothing moves by itself on phones. Less motion is respected. Buttons are at least 44px. Text passes WCAG AA.
- Exactly one `h1`. Copy, word for word: "Join ka na", "Register Now", "See all features", "Already have an account?", "Log in". "joinr.ph" written so; "joiner" never explained.
- Drawn screens stay `aria-hidden` with their "Example" label; the map keeps its CC BY credit, and its link stays tappable.
- Closed or short lines never promise more than the free plan gives.
- Commits: `feat:`/`fix:`/`docs:`, lowercase subject, no attribution lines.
- Tests: only those for files touched (the user's standing rule). Rebuild assets before any Dusk run; check first that no other `artisan serve`, chromedriver or Dusk is running and that no `.env.backup` exists; run Dusk in the foreground and confirm `exit 0` inside the out-file.

## Review Focus

1. A rejected sign-up redraws the page: the first screen's tabs, cards and trays (and the wide panel's tabs) must still work afterwards. → Task 3
2. A tablet turned to landscape, or a window widened past 1024px, with a tray open: the tray closes and the page scrolls again. → Task 2
3. Leaving the page with a tray open (Back, or any navigation): the next page is not left scroll-locked. → Task 2
4. A swipe that starts at the screen edge (the phone's Back gesture), or a mostly vertical drag over the card: the step does not change. → Task 3
5. A phone held sideways (667×375): Register Now stays in reach on the first screen and in the tray, whose list scrolls above it. → Task 2

---

### Task 1: The first screen, with the form as the second

**Files:**
- Create: `resources/views/components/signup-tour/intro.blade.php`, `resources/views/components/signup-tour/role-switch.blade.php`
- Modify: `resources/views/livewire/pages/auth/register.blade.php`, `resources/views/components/auth/form-column.blade.php`, `resources/js/signup-tour.js`, `resources/js/app.js`, `resources/css/app.css`
- Move out (no longer used): `resources/views/components/signup-tour/rows.blade.php` → `.superpowers/sdd/2026-12-01-signup-two-screens/replaced/`
- Test: `tests/Feature/SignupTourTest.php`, `tests/Browser/SignupTourFlowTest.php`, `tests/Browser/SignUpFlowTest.php`, `tests/Browser/MobileNavTest.php`

**Interfaces:**
- Consumes: `SignupTour::STEPS[$role]` (`key, tab, title, summary, icon, features, premium?`), `x-signup-tour.screens.{role}-{key}`.
- Produces:
  - `<x-signup-tour.role-switch name="role" />`: props `name`, `about` (default `true`: the descriptions). The two radios keep `wire:model.live="role"` and today's classes. The form uses `name="role"`; the first screen `name="intro-role"` with `:about="false"`, inside a `fieldset` whose legend is `sr-only` "I'm signing up as a".
  - `<x-signup-tour.intro :role="$side" :line="$line" />`: `section[data-signup-intro]`, `lg:hidden`, first child of the page grid. Inside: home logo, "Join ka na" (a `p`), `$line`, the switch, then **the stage**: `div[data-signup-stage]` with `wire:key="signup-intro-{role}" wire:ignore x-data="signupIntro(4)"`. The stage holds, in order: a tablist (buttons, each the step's icon in its colour over its `tab` name, `dusk="intro-tab-{key}"`, ids `intro-tab-{key}`, `aria-controls="intro-step-{key}"`, roving tabindex, arrow/Home/End keys), `div[data-tour="cards"]`, four dots (`aria-hidden`), and a `sticky bottom-0` foot with `a[dusk="register-now"][href="#signup-form"]` (`x-on:click.prevent="toForm()"`) and the Log in link (`wire:navigate`).
  - Each card: `div#intro-step-{key}[role=tabpanel][data-tour-step={key}][dusk="intro-card-{key}"]`, `x-show="step === i"`, `x-cloak` when `i > 0`; drawing in `.signup-intro-drawing`, `[data-tour-title]`, `[data-tour-summary]`, and `button[dusk="intro-more-{key}"][aria-haspopup="dialog"]` reading "See all features" plus `sr-only` " of {title}". The button's `after:absolute after:inset-0` covers the card (`relative`); `[&_figcaption_a]:relative [&_figcaption_a]:z-10` keeps the credit link tappable.
  - `signupIntro(count)` in `signup-tour.js` (replaces `signupRows`, registered in `app.js`): `step: 0`, `count`, `pick(index)` (wraps), `go(index)` (pick, then focus that tab), `toForm()` (scroll `#signup-form` into view, smooth unless reduced motion, then focus its `h1` with `preventScroll`; no history entry).
  - `<x-auth.form-column>` passes its attributes to its outer `div`. `compact` (sign-up only) now means the second screen: no logo, `justify-start pt-6 pb-8 max-lg:min-h-screen max-lg:border-t max-lg:border-ink/10 lg:justify-center lg:py-8`. Without `compact` the output is as today.
  - `register.blade.php`: one `$line` used by both screens; the form column gets `id="signup-form"`; the `h1` gets `tabindex="-1" focus:outline-none` and is `text-[22px] leading-7` on phones; the form's free line is `max-lg:hidden`; the rows are gone.
  - `app.css`: `.signup-intro { min-height: 100vh; min-height: 100svh; }` and `.signup-intro-drawing { font-size: 12px; font-size: clamp(10px, 1.7svh, 15.5px); }` (the second line of each wins where `svh` is known). Short screens use `[@media(max-height:720px)]:` variants, with the mock-up's values.

- [ ] **Step 1: Write the failing tests.** In `SignupTourTest.php`: change the two-placement lists, Premium, drawing and credit tests from `['panel', 'rows']` to `['panel']` for lists and Premium, and to `['panel', 'cards']` for drawings and credit; replace the two rows tests with:

```php
it('shows each step on the first screen with its one line and a button for all its features', function (string $role, array $lines) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());
    $cards = $xpath->query("//*[@data-tour='cards']//*[@role='tabpanel'][@data-tour-step]");

    expect($cards->length)->toBe(4)
        ->and($xpath->query("//*[@data-tour='cards']//ul[@data-tour-features]")->length)->toBe(0);

    foreach ($cards as $i => $card) {
        $more = $xpath->query(".//button[starts-with(normalize-space(), 'See all features')]", $card);

        expect(trim($xpath->query('.//*[@data-tour-summary]', $card)->item(0)->textContent))->toBe($lines[$i])
            ->and($more->length)->toBe(1)
            ->and($more->item(0)->getAttribute('aria-haspopup'))->toBe('dialog');
    }
})->with([['joiner', JOINER_LINES], ['host', HOST_LINES]]);

it('puts the phone\'s first screen before the form, with Register Now leading to it', function () {
    $html = $this->get('/register?role=host')->assertOk()->getContent();
    $xpath = tourXPath($html);

    expect(strpos($html, 'data-signup-intro'))->toBeLessThan(strpos($html, 'id="signup-form"'))
        ->and($xpath->query('//*[@data-signup-intro]//a[@dusk="register-now"][@href="#signup-form"]')->length)->toBe(1)
        ->and($xpath->query('//*[@id="signup-form"]//h1[@tabindex="-1"]')->length)->toBe(1)
        ->and($xpath->query("//*[@data-tour='rows' or @data-tour-bar]")->length)->toBe(0);

    // two radio groups on the page, one choice
    foreach (['role', 'intro-role'] as $name) {
        $radios = $xpath->query("//input[@type='radio'][@name='{$name}']");
        expect($radios->length)->toBe(2);

        foreach ($radios as $radio) {
            expect($radio->getAttribute('wire:model.live'))->toBe('role');
        }
    }
});
```

In `SignupTourFlowTest.php`: remove the row helpers and the tests that need rows (closed tour, phone header, one row open, rejected keeps row, narrow phone, keyboard walk, Back, without `:has()`, arrow keys; Task 3 brings back the last five in their new form). Change `input[value=…]` to `input[name=role][value=…]` here, in `SignUpFlowTest` and in `MobileNavTest`. Add:

```php
/** Picks a step on the phone's first screen, and waits until only its card shows. */
private function pickCard(Browser $browser, string $key): Browser
{
    return $browser->click("@intro-tab-{$key}")->waitUntil(self::SHOWN_CARDS." === '{$key}'");
}

private const SHOWN_CARDS = "[...document.querySelectorAll('[data-tour=cards] [role=tabpanel]')].filter((card) => card.getClientRects().length).map((card) => card.dataset.tourStep).join()";

/** Whether the element is wholly on screen with nothing over its middle. */
private function inSight(Browser $browser, string $dusk): bool
{
    return $browser->script("const el = document.querySelector('[dusk={$dusk}]'); const box = el.getBoundingClientRect(); return box.height > 0 && box.top >= -1 && box.bottom <= innerHeight + 1 && el.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2))")[0];
}

/** Waits until Register Now has brought the form to the top and moved the focus to its heading. */
private function atTheForm(Browser $browser): Browser
{
    return $browser->waitUntil("Math.abs(document.getElementById('signup-form').getBoundingClientRect().top) <= 2")
        ->waitUntil("document.activeElement === document.querySelector('#signup-form h1')");
}

public function test_every_step_s_first_screen_fits_with_register_now_in_sight(): void
{
    $this->browse(function (Browser $browser) {
        foreach ([[390, 844], [375, 667]] as [$width, $height]) {
            $this->onScreen($browser, $width, $height, true, function () use ($browser, $width, $height) {
                foreach (['joiner', 'host'] as $role) {
                    $browser->visit("/register?role={$role}")->waitFor('@register-now')->waitUntil('document.fonts.status === "loaded"');

                    foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
                        $this->pickCard($browser, $key);
                        $screen = $browser->script("return document.querySelector('[data-signup-intro]').offsetHeight")[0];
                        $where = "{$role} {$key} at {$width}x{$height}";

                        $this->assertLessThanOrEqual($height + 1, $screen, "{$where}: the first screen is {$screen}px");
                        $this->assertTrue($this->inSight($browser, 'register-now'), "{$where}: Register Now is out of sight");
                        $this->assertTrue($this->inSight($browser, "intro-more-{$key}"), "{$where}: the card's button is out of sight");
                        $this->assertSame([], $browser->script("return [...document.querySelectorAll('[data-signup-intro] [role=tab], [dusk=register-now], [dusk=intro-more-{$key}]')].filter((el) => el.getClientRects().length && el.offsetHeight < 44).map((el) => el.getAttribute('dusk'))")[0], "{$where}: a button under 44px");
                    }
                }
            });
        }
    });
}

public function test_register_now_scrolls_to_the_form(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            $browser->visit('/register')->waitFor('@register-now');
            $entries = $browser->script('return history.length')[0];
            $browser->click('@register-now');
            $this->atTheForm($browser)->assertScript('history.length', $entries);
        });
    });
}

public function test_the_first_screen_s_tabs_and_sides(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            $browser->visit('/register')->waitFor('@intro-tab-find');
            $this->pickCard($browser, 'day')->keys('@intro-tab-day', '{arrow_right}')->assertFocused('@intro-tab-map')
                // nothing moves by itself
                ->pause(7000)->assertScript(self::SHOWN_CARDS, 'map')
                // the other side starts at its first step, and the form's switch follows
                ->click('label:has(input[name=intro-role][value=host])')->waitFor('@intro-tab-page')
                ->waitUntil(self::SHOWN_CARDS." === 'page'")
                ->assertScript("document.querySelector('input[name=role][value=host]').checked", true)
                ->keys('input[name=intro-role][value=host]', '{arrow_left}')->waitFor('@intro-tab-find')
                ->assertScript("document.querySelector('input[name=role][value=joiner]').checked", true);
        });
    });
}
```

- [ ] **Step 2: Run them to see them fail.** `php artisan test tests/Feature/SignupTourTest.php` and `.superpowers/sdd/dusk.sh <ws>/dusk-1-red.txt --filter 'SignupTourFlowTest'`. Expected: the two new Pest tests fail (no cards); the new Dusk tests time out waiting for `@register-now` or `@intro-tab-find`.
- [ ] **Step 3: Implement** the files and interfaces above, then `npm run build` (Herd node).
- [ ] **Step 4: Run to see them pass.** `php artisan test tests/Feature/SignupTourTest.php tests/Feature/RoleSignupTest.php`; `dusk.sh <ws>/dusk-1.txt --filter 'SignupTourFlowTest|SignUpFlowTest|test_a_guest_is_invited_to_host'`. Expected: all pass, `exit 0`.
- [ ] **Step 5: Commit** `feat: give phones a full first screen before the sign-up form`.

### Task 2: The tray

**Files:**
- Create: `resources/views/components/signup-tour/tray.blade.php`
- Modify: `resources/views/components/signup-tour/intro.blade.php`, `resources/js/signup-tour.js`
- Test: `tests/Feature/SignupTourTest.php`, `tests/Browser/SignupTourFlowTest.php`, `tests/Browser/ContrastAuditTest.php`

**Interfaces:**
- Consumes: Task 1's stage and `signupIntro`; `x-signup-tour.features`.
- Produces:
  - `<x-signup-tour.tray :step="$step" :role="$role" :index="$i" :tint="$tint" />`, one per step, inside `div[data-tour="trays"]` in the stage. Root: `fixed inset-0 z-50 lg:hidden`, `role="dialog" aria-modal="true" aria-labelledby="tray-title-{key}"`, `data-tour-step`, `dusk="tray-{key}"`, `x-show="tray === i"`, `x-cloak`, `x-trap.inert.noscroll.noreturn="tray === i"`. Inside: a scrim (`bg-ink/55`, `aria-hidden`, closes) and a sheet (`max-w-md`, `max-h-[94%]`, rounded top) of three parts: a top (`dusk="tray-drag-{key}"`, `touch-none`: grab bar, icon, `h2#tray-title-{key}[data-tour-title]`, close `button[aria-label="Close"][dusk="tray-close-{key}"]`, 44px), a scrolling middle (`overflow-y-auto overscroll-contain`: the drawing at `text-[12px]` / `text-[10.5px]` on short screens, then the features), and a foot with `a[dusk="tray-register-now-{key}"][href="#signup-form"]` "Register Now". The sheet slides with `x-transition`, only under `motion-safe:`. Dragging the top down more than 90px closes it, following the finger (the host "More" sheet's pattern).
  - `signupIntro` gains `tray: null`, `openTray(index, button)`, `closeTray()` (then, on `$nextTick`, focus the opening button with `preventScroll`), and `init()`/`destroy()` that clear `tray` when `(min-width: 1024px)` starts to match. `toForm()` clears `tray` first and scrolls on `$nextTick`, after the trap has let go. The stage handles `x-on:keydown.escape.window="closeTray()"` and `x-on:livewire:navigating.window="tray = null"`. The card's button calls `openTray(i, $el)`.

- [ ] **Step 1: Write the failing tests.** Pest: add `'trays'` beside `'panel'` in the lists, opening-link, Premium, drawing and credit tests; add:

```php
it('draws a tray for each step: a closed modal dialog named by the step, with Close and Register Now', function (string $role) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());
    $trays = $xpath->query("//*[@data-tour='trays']/*[@role='dialog']");

    expect($trays->length)->toBe(4);

    foreach (SignupTour::STEPS[$role] as $i => ['title' => $title]) {
        $tray = $trays->item($i);
        $name = $xpath->query("//*[@id='{$tray->getAttribute('aria-labelledby')}']")->item(0);

        expect($tray->getAttribute('aria-modal'))->toBe('true')
            ->and($tray->hasAttribute('x-cloak'))->toBeTrue()
            ->and(trim($name->textContent))->toBe($title)
            ->and($xpath->query('.//button[@aria-label="Close"]', $tray)->length)->toBe(1)
            ->and($xpath->query('.//a[@href="#signup-form"][contains(., "Register Now")]', $tray)->length)->toBe(1);
    }
})->with(['joiner', 'host']);
```

Dusk, in `SignupTourFlowTest`:

```php
/** Taps the middle of the card's picture, as a thumb would, and waits for the tray to arrive with the focus. */
private function openTray(Browser $browser, string $key): Browser
{
    $this->pickCard($browser, $key)->script("const box = document.querySelector('[dusk=intro-card-{$key}] figure').getBoundingClientRect(); document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 3).click()");

    return $browser->waitFor("@tray-{$key}")->waitUntil("document.querySelector('[dusk=tray-{$key}]').contains(document.activeElement)")->pause(400);
}

/** Waits for every tray to be gone and the page to scroll again. */
private function trayGone(Browser $browser): Browser
{
    return $browser->waitUntil("![...document.querySelectorAll('[data-tour=trays] [role=dialog]')].some((tray) => tray.getClientRects().length) && document.documentElement.style.overflow !== 'hidden'");
}

public function test_the_card_opens_a_tray_with_all_the_step_s_features(): void
{
    $this->browse(function (Browser $browser) {
        foreach ([[390, 844], [375, 667]] as [$width, $height]) {
            $this->onScreen($browser, $width, $height, true, function () use ($browser) {
                foreach (['joiner', 'host'] as $role) {
                    $browser->visit("/register?role={$role}")->waitFor('@register-now')->waitUntil('document.fonts.status === "loaded"');

                    foreach (SignupTour::STEPS[$role] as $step) {
                        $key = $step['key'];
                        $this->openTray($browser, $key)
                            ->assertScript("document.querySelectorAll('[dusk=tray-{$key}] [data-tour-features] li').length", count($step['features']))
                            ->assertScript('document.documentElement.style.overflow', 'hidden');
                        $this->assertTrue($this->inSight($browser, "tray-register-now-{$key}"), "{$role} {$key}: the tray's Register Now is out of sight");
                        $this->assertFalse($this->inSight($browser, 'register-now'), 'the page behind is still in reach');
                        $browser->click("@tray-close-{$key}");
                        $this->trayGone($browser);
                    }
                }
            });
        }
    });
}

public function test_the_tray_closes_every_way_and_gives_the_focus_back(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            $browser->visit('/register')->waitFor('@register-now');
            $backOnButton = "document.activeElement.getAttribute('dusk') === 'intro-more-book'";

            $this->openTray($browser, 'book');
            $this->assertGreaterThanOrEqual(44, $browser->script("return document.querySelector('[dusk=tray-close-book]').offsetHeight")[0]);

            // the focus stays in the tray however often Tab is pressed
            foreach (range(1, 5) as $press) {
                $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::TAB);
            }

            $browser->assertScript("document.querySelector('[dusk=tray-book]').contains(document.activeElement)", true)->click('@tray-close-book');
            $this->trayGone($browser)->waitUntil($backOnButton);

            // outside the tray
            $this->openTray($browser, 'book')->script('document.elementFromPoint(20, 20).click()');
            $this->trayGone($browser)->waitUntil($backOnButton);

            $this->openTray($browser, 'book')->keys('@tray-close-book', '{escape}');
            $this->trayGone($browser)->waitUntil($backOnButton);

            // a drag down on its top
            $this->openTray($browser, 'book')->script(self::DRAG_DOWN);
            $this->trayGone($browser);
        });
    });
}

private const DRAG_DOWN = <<<'JS'
const top = document.querySelector('[dusk=tray-drag-book]');
const at = (y) => new Touch({ identifier: 1, target: top, clientX: 180, clientY: y });
const send = (type, y) => top.dispatchEvent(new TouchEvent(type, { bubbles: true, touches: type === 'touchend' ? [] : [at(y)], changedTouches: [at(y)] }));
send('touchstart', 300); send('touchmove', 450); send('touchend', 450);
JS;

public function test_the_tray_s_register_now_closes_it_and_goes_to_the_form(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            $browser->visit('/register?role=host')->waitFor('@register-now');
            $this->openTray($browser, 'post')->click('@tray-register-now-post');
            $this->atTheForm($this->trayGone($browser));
        });
    });
}

public function test_a_window_widened_with_a_tray_open_closes_it(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 810, 1080, true, function () use ($browser) {
            $browser->visit('/register')->waitFor('@register-now');
            $this->openTray($browser, 'find');
            (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', ['width' => 1080, 'height' => 810, 'deviceScaleFactor' => 1, 'mobile' => true]);
            $this->trayGone($browser)->waitFor('@tour-tab-find');
        });
    });
}

public function test_leaving_with_a_tray_open_leaves_nothing_locked(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            $browser->visit('/register')->waitFor('@register-now');
            $this->openTray($browser, 'find')->script("window.Livewire.navigate('/login')");
            $browser->waitForLocation('/login')->pause(500)
                ->assertScript("getComputedStyle(document.documentElement).overflow !== 'hidden' && getComputedStyle(document.body).overflow !== 'hidden'", true);
        });
    });
}

public function test_a_phone_held_sideways_keeps_register_now_in_reach(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 667, 375, true, function () use ($browser) {
            $browser->visit('/register?role=host')->waitFor('@register-now')->waitUntil('document.fonts.status === "loaded"');
            $this->assertTrue($this->inSight($browser, 'register-now'));
            $this->pickCard($browser, 'run')->script("document.querySelector('[dusk=intro-more-run]').click()");
            $browser->waitFor('@tray-run')->pause(500);
            $this->assertTrue($this->inSight($browser, 'tray-register-now-run'));
            // the list scrolls above the button rather than pushing it off
            $browser->assertScript("(() => { const middle = document.querySelector('[dusk=tray-run] [data-tray-body]'); return middle.scrollHeight > middle.clientHeight })()", true);
        });
    });
}
```

In `ContrastAuditTest`, replace `test_the_open_sign_up_rows_read_clearly` with `test_the_sign_up_cards_and_trays_read_clearly`: at 390×844, for both sides and every step: click `@intro-tab-{key}`, pause 500, probe; click `@intro-more-{key}`, wait for `@tray-{key}`, pause 500, probe; click `@tray-close-{key}`, wait until the tray is missing. Failure lines name the side, step and place. Canary: with a tray open, set its first `li` to `rgba(31, 28, 21, .2)` and assert the probe reports something. End with `resize(1920, 1080)` and `assertClean`.

- [ ] **Step 2: Run to see them fail.** Pest file; `dusk.sh <ws>/dusk-2-red.txt --filter 'tray|widened|leaving_with|sideways_keeps'`. Expected: no `data-tour="trays"`; Dusk waits for `@tray-…` time out.
- [ ] **Step 3: Implement** as in the interfaces (the scrolling middle carries `data-tray-body`), then `npm run build`.
- [ ] **Step 4: Run to see them pass.** Pest file; `dusk.sh <ws>/dusk-2.txt --filter 'SignupTourFlowTest|test_the_sign_up_cards_and_trays_read_clearly'`. Expected: pass, `exit 0`.
- [ ] **Step 5: Commit** `feat: open each sign-up step's features in a bottom tray`.

### Task 3: Swipes, and the page after a redraw

**Files:**
- Modify: `resources/js/signup-tour.js`, `resources/views/components/signup-tour/intro.blade.php` (and `panel.blade.php` only if Step 2 shows the wide panel breaks after a redraw)
- Test: `tests/Browser/SignupTourFlowTest.php`

**Interfaces:**
- Consumes: Tasks 1 and 2.
- Produces: `signupIntro.swipeStart(event)` / `swipeEnd(event)` on `[data-tour="cards"]` (`touch-pan-y`; `x-on:touchstart.passive`, `x-on:touchend`). A swipe counts when it moves more than 50px sideways and more than 1.5 times its vertical move, and did not start within 24px of either screen edge. It steps one card, and stops at the first and last.

- [ ] **Step 1: Write the failing tests.** In `test_a_failed_sign_up_keeps_the_picked_step` (wide), after the last assertion add `->click('@tour-tab-run')->waitFor('@tour-panel-run')`. Add:

```php
/** A finger drawn across the cards from one point to another. */
private function swipe(Browser $browser, int $fromX, int $toX, int $fromY = 500, int $toY = 505): void
{
    $browser->script(<<<JS
        const cards = document.querySelector('[data-tour=cards]');
        const at = (x, y) => new Touch({ identifier: 1, target: cards, clientX: x, clientY: y });
        cards.dispatchEvent(new TouchEvent('touchstart', { bubbles: true, touches: [at({$fromX}, {$fromY})], changedTouches: [at({$fromX}, {$fromY})] }));
        cards.dispatchEvent(new TouchEvent('touchend', { bubbles: true, touches: [], changedTouches: [at({$toX}, {$toY})] }));
    JS);
    $browser->pause(300);
}

public function test_a_swipe_across_the_card_changes_the_step(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            $browser->visit('/register')->waitFor('@intro-tab-find');
            $shown = fn () => $browser->script('return '.self::SHOWN_CARDS)[0];

            $this->swipe($browser, 300, 120);
            $this->assertSame('book', $shown());
            $this->swipe($browser, 120, 300);
            $this->assertSame('find', $shown());
            // stops at the ends
            $this->swipe($browser, 120, 300);
            $this->assertSame('find', $shown());
            // from the edge it is the phone's Back gesture, and a mostly upright drag is a scroll
            $this->swipe($browser, 380, 180);
            $this->swipe($browser, 8, 220);
            $this->swipe($browser, 300, 220, 600, 300);
            $this->assertSame('find', $shown());
        });
    });
}

public function test_a_rejected_sign_up_stays_on_the_form_and_the_first_screen_still_works(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            $browser->visit('/register?role=host')->waitFor('@register-now');
            $this->pickCard($browser, 'seats')->click('@register-now');
            $this->atTheForm($browser)->type('#name', 'Ridgeline')->type('#email', 'ridge@example.com')
                ->type('#password', 'password123')->type('#password_confirmation', 'password124')
                ->click('@register-submit')->waitForText('does not match')->pause(500);

            $this->assertGreaterThan(400, $browser->script('return scrollY')[0], 'the page jumped back to the first screen');

            $browser->script('window.scrollTo(0, 0)');
            $browser->assertScript(self::SHOWN_CARDS, 'seats');
            $this->openTray($browser, 'run')->click('@tray-close-run');
            $this->trayGone($browser);
        });
    });

    $this->assertSame(0, User::count());
}
```

Bring back, in their new form: `test_a_narrow_phone_never_scrolls_sideways` (320×640, both sides: for every step, no sideways page scroll, nothing in the card passes its right edge, and with the tray open nothing in it passes the screen's right edge); `test_tabbing_from_the_choice_to_the_name_skips_the_pictures` (phone: from `input[name=intro-role][value=joiner]` to `#name`, with the map card shown, no stop is inside a drawing, a closed tray or the wide panel; the stops include the map tab, `intro-more-map`, the credit link, `register-now` and `input[name=role]`; wide: unchanged, from `input[name=role]`, Google only); `test_going_back_from_log_in_leaves_the_page_where_it_was` (scroll to the form's foot, follow its Log in link, Back: same scroll ±20, same document); `test_both_phone_switches_show_the_chosen_side_even_without_has` (after `NO_HAS`, both `intro-role` and `role` groups fill only the chosen half, before and after switching); `test_the_arrow_keys_move_between_the_two_sides` (the form's radios).

- [ ] **Step 2: Run to see the failures.** `dusk.sh <ws>/dusk-3-red.txt --filter 'SignupTourFlowTest'`. Expected: the swipe test fails at its first swipe. If the added wide-panel line fails too, the panel loses a step's picture after a redraw: give `panel.blade.php`'s root `wire:ignore` and report it as a fixed older bug.
- [ ] **Step 3: Implement**, then `npm run build`.
- [ ] **Step 4: Run everything touched.** Pest: `tests/Feature/{SignupTourTest,RoleSignupTest,SocialAuthTest,Auth/RegistrationTest,Auth/AuthenticationTest,TabBarTest,HomePageTest,FreeWordingTest,PremiumTest}.php`. Dusk: `--filter 'SignupTourFlowTest|SignUpFlowTest|MobileNavTest|test_the_public_pages_read_clearly|test_the_sign_up_cards_and_trays_read_clearly|test_audit_public_surface'`. `vendor/bin/pint --dirty --test`. Expected: all pass, audit clean, `exit 0`, `.env` back to local.
- [ ] **Step 5: Commit** `feat: change the phone sign-up step with a swipe`.

### After the tasks

- [ ] Screenshots of the built page at 375×902 and 375×667 (first screen, a tray, the longest tray, the form), from `https://terra.test`, signed out.
- [ ] One fresh reviewer on the whole range (from the commit before Task 1), then one fix pass.
- [ ] Push, update the spec's honest limits if anything changed, and report.

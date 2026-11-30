# Sign-up Feature Tour Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Picking Joiner or Host on the sign-up page shows that side's features as drawn app screens with feature lists: a tabbed tour in the side panel on wide screens, and a swipe row under the choice on phones.

**Architecture:** The guest layout is drawn once and cannot follow the role, so the register component draws both columns itself, using the photo column and form column split out of that layout. The tour's words live in one PHP catalog, the server renders only the picked side, and a `wire:key` with the role in it makes Livewire swap the whole tour on a change, so it starts at step 1. Alpine adds the tabs, the timer and the swipe dots.

**Tech Stack:** Laravel 12, Livewire 3.8.2 with Volt, Alpine (comes with Livewire), Tailwind 3.4, Vite, Pest 3, Laravel Dusk.

**Spec:** `docs/superpowers/specs/2026-11-30-signup-tour-design.md`

## Global Constraints

From the spec, word for word:

- "Laravel 12, Livewire 3.8, Alpine, Tailwind 3.4. No new dependency, and no new photos."
- "The tour changes with the choice without reloading the page."
- "Its text passes WCAG AA. The automatic check skips text over pictures, so that text is measured by hand."
- ""joinr.ph" is written this way. "Joiner" is used like "traveller" and never explained."
- Non-goals: "The log-in page keeps its photo panel and its three lines." "The sign-up fields, Google sign-up and role rules stay as they are." "Screenshots, video, or a separate features page."
- Anti-goals: "A feature the app does not have." "A Premium part that reads as free." "Movement that cannot be stopped, or that plays for someone whose device asks for less motion." "A sign-up form that is hard to reach on a phone." "A drawn screen that looks like a real trip someone could book."

Project rules:

- No em-dashes in anything the sign-up page shows (`RoleSignupTest` checks).
- Commit subjects start with `feat:`, `fix:`, `chore:`, `docs:` or `build:`, short and lowercase, with no AI signature, attribution or co-author line. Commit each task on `master`; push only after the final review. No branches or worktrees.
- Run only the tests for what a task touches.

Running things, from the repo root:

- PHP: `export PATH="$HOME/Library/Application Support/Herd/bin:$PATH"` before `php artisan …` and `vendor/bin/pint --dirty`.
- Assets: after any change to JavaScript or Tailwind classes, and before Dusk or a look in the browser, `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$PATH" && npm run build` (the Homebrew node is broken).
- Dusk: `.superpowers/sdd/dusk.sh <out-file> --filter '<regex>'`, in the foreground with a 10-minute timeout. First check that `pgrep -fl "chromedriver|artisan serve|artisan dusk"` shows nothing and `.env.backup` does not exist. Tell the user `https://terra.test` errors while it runs. Afterwards check that `grep -E '^APP_(ENV|URL)=' .env` shows the local values again.
- Headless Chrome will not make a window narrower than 500px, so a test that needs an exact size uses `Emulation.setDeviceMetricsOverride` (see `YourPhilippinesFlowTest`).

## Review Focus

1. **Keyboard from the choice to Name:** tabbing stops only on the swipe row, its links and Google, never inside a drawn screen or the side panel. (Task 2)
2. **Switching sides while the tour moves or is part-way swiped:** the new tour starts at its first step, with one timer. (Task 3)
3. **A sign-up the server rejects** (passwords that differ): the picked step stays shown, what was typed stays, and the tour does not start moving again. (Task 3)
4. **A short laptop** (1366×650 and 1024×650): the longest step, eight features and a Premium note, is not cut off. (Task 2)
5. **A 320px phone:** swiping never makes the page scroll sideways, and every card comes fully into view. (Task 2)

## Decisions this plan adds to the spec

- Tab labels. Joiner, from the spec's sketch: Find, Book, Trip day, Your map. Host: Your page, Post, Fill seats, Run it.
- The sign-up panel drops the "Hikes, islands and everywhere between…" line and the three check lines, which the tour replaces. The log-in page keeps them.
- The sign-up photo is darkened with a flat 75% ink veil. A browser test then checks the panel's text against pure white behind that veil, the lightest any photo pixel can be, so it holds at every screen shape. This takes the place of measuring by hand; screenshots are still looked at.
- On a 390px phone the swipe row is at most 600px tall, so the form is one flick away.
- The Your Philippines screen reuses the home page's example map, with a map credit (its licence asks for one).

---

### Task 1: The picked side's features, on every screen size

**Files:**
- Create: `app/Support/SignupTour.php`, `resources/views/components/auth/photo-panel.blade.php`, `resources/views/components/auth/form-column.blade.php`, `resources/views/components/signup-tour/panel.blade.php`, `resources/views/components/signup-tour/strip.blade.php`, `resources/views/components/signup-tour/features.blade.php`, `resources/js/signup-tour.js`
- Modify: `resources/views/layouts/guest.blade.php`, `resources/views/livewire/pages/auth/register.blade.php`, `resources/js/app.js`, `tests/Browser/ContrastAuditTest.php` (the public pages list)
- Test: `tests/Feature/SignupTourTest.php`, `tests/Browser/SignupTourFlowTest.php`

**Interfaces:**
- Consumes: nothing from other tasks.
- Produces:
  - `App\Support\SignupTour::STEPS`: `array<'joiner'|'host', list<array{key: string, tab: string, title: string, features: list<string>, premium?: string}>>`. Keys in order: joiner `find, book, day, map`; host `page, post, seats, run`.
  - Blade: `<x-auth.photo-panel veil="…">`, whose slot sits under the logo; `<x-auth.form-column>`; `<x-signup-tour.panel :role="$role" />`; `<x-signup-tour.strip :role="$role" />`; `<x-signup-tour.features :step="$step" />`; the layout parameter `ownColumns`.
  - Markup hooks, used by the tests and by Tasks 2 and 3:
    - Roots `data-tour="panel"` and `data-tour="strip"`, with `wire:key="signup-tour-panel-{role}"` and `wire:key="signup-tour-strip-{role}"`.
    - Each step `data-tour-step="{key}"`, holding `data-tour-title`, `ul[data-tour-features] > li`, and `data-tour-premium` where it has one.
    - `data-tour-steps` on the box around the panel's steps; `data-photo-panel` and `data-photo-veil` on the photo column.
    - Dusk names `tour-tab-{key}`, `tour-panel-{key}`, `tour-strip` (the scroller), `tour-card-{key}`.
  - JS: `export const signupTour = (count) => ({ step: 0, count, pick(index), go(index) })`, registered with `Alpine.data('signupTour', …)`. `pick` shows a step, wrapping round either end. `go` is `pick` for the keyboard and also focuses that tab.

- [ ] **Step 1: Write the failing feature tests** in `tests/Feature/SignupTourTest.php`

```php
<?php

use Illuminate\Support\Str;
use Livewire\Volt\Volt;

// Word for word from the spec, in its order: step title => features.
const JOINER_TOUR = [
    'Find your trip' => [
        'Search trips and filter by province, type and more',
        'Visit host pages and follow the hosts you like',
    ],
    'Book your seat' => [
        'Book for yourself or your group',
        'Join the waitlist when a date is full',
        'Add an ID when a trip asks for one',
        'Pay your host directly and send proof before the deadline',
        'Get email updates on your booking',
        'Change travellers or cancel from your booking page',
        'Bring in bookings you made before signing up',
    ],
    'Trip day' => [
        'Your QR pass for check-in',
        'Chat with your group',
        'My trips on a calendar, with holidays',
        "Add trips to your phone's calendar",
    ],
    'Your Philippines' => [
        'Your map fills in as you travel, deeper where you go more',
        'Share it as a story picture',
        'Rate your trips and hosts',
    ],
];

const HOST_TOUR = [
    'Your own page' => [
        'Your own page at joinr.ph/yourname',
        'Pick its colour, backdrop and vibe tags',
        'Post photos and gain followers',
        'Add payment accounts and QR codes that joiners see when they pay',
    ],
    'Post your trips' => [
        'Several stops, with a day-by-day plan',
        'Trail details and difficulty grades',
        "What's included, with photos, and a packing list",
        'Pickup and drop-off points with map pins',
        'Early-bird prices, down payments and payment deadlines',
        'Many dates at once, or copy a past trip',
        'Your draft saves as you go',
        "Add a place that isn't listed yet",
    ],
    'Fill your seats' => [
        'Share by link, Facebook or QR code',
        'Show a trip to everyone, to followers first, or only by link',
        'The waitlist gets an email when a seat opens',
    ],
    'Run the trip' => [
        'Get an email when someone sends payment proof',
        'Check payments and mark who has paid or been refunded',
        'Add walk-in bookings',
        'Scan QR passes to check joiners in',
        'See your dates on a calendar',
        'Chat with your group and pin a message',
        'Reply to reviews',
        'joinr.ph takes no cut: joiners pay you directly',
    ],
];

function tourXPath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();

    return new DOMXPath($dom);
}

/** @return array<string, list<string>> step title => the features under it, in one placement of the tour */
function tourLists(string $html, string $placement): array
{
    $xpath = tourXPath($html);
    $lists = [];

    foreach ($xpath->query("//*[@data-tour='{$placement}']//*[@data-tour-step]") as $step) {
        $title = trim($xpath->query('.//*[@data-tour-title]', $step)->item(0)->textContent);
        $lists[$title] = array_map(
            fn (DOMNode $item) => trim($item->textContent),
            iterator_to_array($xpath->query('.//ul[@data-tour-features]/li', $step)),
        );
    }

    return $lists;
}

it('lists the picked side\'s features and none of the other\'s, in the panel and under the choice', function () {
    $page = Volt::test('pages.auth.register');

    foreach ([['joiner', JOINER_TOUR], ['host', HOST_TOUR], ['joiner', JOINER_TOUR]] as [$role, $expected]) {
        $html = $page->set('role', $role)->html();
        expect(tourLists($html, 'panel'))->toBe($expected)
            ->and(tourLists($html, 'strip'))->toBe($expected);
    }
});

it('opens on the host tour from a host sign-up link', function () {
    $html = $this->get('/register?role=host')->assertOk()->getContent();

    expect(tourLists($html, 'panel'))->toBe(HOST_TOUR)->and(tourLists($html, 'strip'))->toBe(HOST_TOUR);
});

it('tags only the Premium parts, and says what is free', function (string $role, string $key, string $says) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    foreach (['panel', 'strip'] as $placement) {
        $tagged = $xpath->query("//*[@data-tour='{$placement}']//*[@data-tour-step][.//*[@data-tour-premium]]");
        expect($tagged->length)->toBe(1)->and($tagged->item(0)->getAttribute('data-tour-step'))->toBe($key);

        $note = $xpath->query('.//*[@data-tour-premium]', $tagged->item(0))->item(0);
        expect(Str::squish($note->textContent))->toBe("Premium {$says}");
    }
})->with([
    ['joiner', 'map', 'Free shows your latest 3 trips on the map; Premium shows them all, plus two more picture styles.'],
    ['host', 'post', 'Free is trips to 3 places at a time, with any number of dates; Premium is any number of places.'],
]);

it('leaves the log-in page as it was, and gives the sign-up panel to the tour', function () {
    $this->get('/login')->assertSee('Hikes, islands and everywhere between, led by people who know the way.')
        ->assertSee('Reserve a seat with a local host')
        ->assertDontSee('data-tour', false);

    $this->get('/register')->assertSee('Join ka na')
        ->assertDontSee('Reserve a seat with a local host')
        ->assertDontSee('Hikes, islands and everywhere between');
});
```

- [ ] **Step 2: Run them to see them fail**

Run: `php artisan test tests/Feature/SignupTourTest.php`
Expected: FAIL. The tour lists come back empty, and `/register` still shows the old lines.

- [ ] **Step 3: Write the failing browser tests** in `tests/Browser/SignupTourFlowTest.php` (class `SignupTourFlowTest extends DuskTestCase`, using `DatabaseTruncation`)

```php
public function test_the_tabs_answer_to_clicks_and_arrow_keys(): void
{
    $this->browse(function (Browser $browser) {
        $browser->resize(1440, 900)->visit('/register')->waitFor('@tour-tab-find')
            ->click('@tour-tab-day')
            ->assertAttribute('@tour-tab-day', 'aria-selected', 'true')->assertAttribute('@tour-tab-find', 'aria-selected', 'false')
            ->assertVisible('@tour-panel-day')->waitUntilMissing('@tour-panel-find')
            ->keys('@tour-tab-day', '{arrow_right}')->assertFocused('@tour-tab-map')->assertVisible('@tour-panel-map')
            // round from either end
            ->keys('@tour-tab-map', '{arrow_right}')->assertFocused('@tour-tab-find')
            ->keys('@tour-tab-find', '{arrow_left}')->assertFocused('@tour-tab-map')
            ->keys('@tour-tab-map', '{home}')->assertFocused('@tour-tab-find')
            ->keys('@tour-tab-find', '{end}')->assertFocused('@tour-tab-map')
            // one stop for the Tab key: only the shown step's tab
            ->assertAttribute('@tour-tab-map', 'tabindex', '0')->assertAttribute('@tour-tab-find', 'tabindex', '-1')
            ->resize(1920, 1080);
    });
}

public function test_the_side_panel_reads_clearly_whatever_the_photo_behind_it(): void
{
    $this->browse(function (Browser $browser) {
        $browser->resize(1440, 900);

        foreach (['joiner', 'host'] as $role) {
            $browser->visit("/register?role={$role}")->waitFor('[data-tour=panel]');

            foreach (SignupTour::STEPS[$role] as $step) {
                $seen = $browser->click("@tour-tab-{$step['key']}")->script(self::WORST_CASE)[0];
                // the canary: it read at least the four tabs, "Join ka na", the title and every feature
                $this->assertGreaterThanOrEqual(count($step['features']) + 6, $seen['checked']);
                $this->assertSame([], $seen['failures'], "{$role} {$step['key']}");
            }
        }

        $browser->resize(1920, 1080);
    });
}

/** Every line in the photo column, against the lightest the photo could be behind its veil. */
private const WORST_CASE = <<<'JS'
const rgba = (c) => { const p = c.match(/[\d.]+/g).map(Number); return { r: p[0], g: p[1], b: p[2], a: p[3] ?? 1 }; };
const over = (top, under) => ({ r: top.r * top.a + under.r * (1 - top.a), g: top.g * top.a + under.g * (1 - top.a), b: top.b * top.a + under.b * (1 - top.a), a: 1 });
const lum = ({ r, g, b }) => [r, g, b].map((v) => v / 255).map((v) => (v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4)).reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);

const panel = document.querySelector('[data-photo-panel]');
const worst = over(rgba(getComputedStyle(panel.querySelector('[data-photo-veil]')).backgroundColor), { r: 255, g: 255, b: 255 });
let checked = 0;
const failures = [];

for (const el of panel.querySelectorAll('*')) {
    if (![...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) continue;
    if (el.closest('[aria-hidden=true], .wordmark') || !el.getClientRects().length) continue;

    const layers = [];
    for (let n = el; n !== panel; n = n.parentElement) layers.unshift(rgba(getComputedStyle(n).backgroundColor));
    const behind = layers.reduce((under, layer) => over(layer, under), worst);
    const style = getComputedStyle(el);
    const [light, dark] = [lum(over(rgba(style.color), behind)), lum(behind)].sort((a, b) => b - a);
    const ratio = (light + .05) / (dark + .05);
    const size = parseFloat(style.fontSize);

    checked++;
    if (ratio < (size >= 24 || (size >= 18.66 && parseInt(style.fontWeight) >= 700) ? 3 : 4.5)) failures.push(`${el.textContent.trim().slice(0, 40)} ${ratio.toFixed(2)}:1`);
}

return { checked, failures };
JS;
```

- [ ] **Step 4: Run them to see them fail**

Run: `.superpowers/sdd/dusk.sh <out-file> --filter 'SignupTourFlowTest'`
Expected: FAIL, waiting for `@tour-tab-find` and `[data-tour=panel]`.

- [ ] **Step 5: Create the catalog** `App\Support\SignupTour` with `public const STEPS`, shaped as in Interfaces. Titles and features are exactly `JOINER_TOUR` and `HOST_TOUR`; tabs are as under Decisions; `premium` is on joiner `map` and host `post` only, with the two sentences in the Premium test.

- [ ] **Step 6: Split the guest layout.**
  - `x-auth.photo-panel`: today's photo column (box, picture, logo link). Its prop `veil` holds the overlay's classes, and defaults to today's `bg-gradient-to-t from-ink/90 via-ink/40 to-ink/45`. The slot goes under the logo, in a full-height flex column.
  - `x-auth.form-column`: today's form column, with the phone logo and the `max-w-sm` box.
  - `layouts/guest.blade.php`: with `ownColumns`, the body holds only `{{ $slot }}`. Without it, the page is built from the two components with today's words, "Join ka na" as the `h1`. Remove `ownHeading`; only register used it.

- [ ] **Step 7: Register draws both columns.** `#[Layout('layouts.guest', ['ownColumns' => true])]`, with the root `<div class="min-h-screen lg:grid lg:grid-cols-2">`. The photo panel gets `veil="bg-ink/75"` and holds "Join ka na" as a `<p>`, then the tour panel. The form column holds today's heading and form, with the tour strip between the role cards and the Google button.

- [ ] **Step 8: Build the three tour components and the Alpine part.**
  - **Panel.** Its root has `x-data="signupTour({{ count($steps) }})"` and fills the room under "Join ka na" as a flex column with `min-h-0`.
    - A `role="tablist"` named `What joiners can do` or `What hosts can do`, with one `button role="tab"` per step, at least 44px tall. Each has `id="tour-tab-{key}"` and `aria-controls="tour-step-{key}"`; `aria-selected` and a roving `tabindex` follow `step`; a click calls `pick`. On the list, the left and right arrows, Home and End call `go`.
    - Under it, the `data-tour-steps` box (`min-h-0 flex-1 overflow-y-auto`) with one `role="tabpanel"` per step: `id="tour-step-{key}"`, `aria-labelledby` its tab, `tabindex="0"`, `x-show` its step, all but the first starting hidden with `x-cloak`. Each holds the title and the features component.
  - **Strip** (`lg:hidden`). A scroller with `tabindex="0"`, `role="region"`, the same name as the tab list, and `flex snap-x snap-mandatory overflow-x-auto` reaching 24px past the form on each side (`-mx-6 px-6 scroll-px-6`). One card per step: about 85% wide so the next one shows, `snap-start snap-always`, `data-index`, the title as an `h2`, then the features component.
  - **Features.** `ul data-tour-features` with a check icon in each `li`. The note is `<p data-tour-premium><span>Premium</span> {{ $step['premium'] }}</p>`, the span styled as a tag. Text colour comes from the parent.
  - `resources/js/signup-tour.js` as in Interfaces, registered in `app.js` inside the existing `alpine:init` listener.

- [ ] **Step 9: Have the contrast audit read the host side too:** add `'register as host' => '/register?role=host',` to the pages in `test_the_public_pages_read_clearly`.

- [ ] **Step 10: Build the assets and run everything this task touches**

Run: `php artisan test tests/Feature/SignupTourTest.php tests/Feature/Auth/RegistrationTest.php tests/Feature/RoleSignupTest.php tests/Feature/TabBarTest.php tests/Feature/HomePageTest.php tests/Feature/FreeWordingTest.php tests/Feature/PremiumTest.php`
Expected: all pass.

Run: `.superpowers/sdd/dusk.sh <out-file> --filter 'SignupTourFlowTest|SignUpFlowTest|test_the_public_pages_read_clearly'`
Expected: all pass, `exit 0`.

- [ ] **Step 11: Commit** after `vendor/bin/pint --dirty`: `git add` this task's files, then `git commit -m "feat: show the picked side's features on the sign-up page"`

---

### Task 2: The drawn screens

**Files:**
- Create: `resources/views/components/signup-tour/frame.blade.php`, and in `resources/views/components/signup-tour/screens/`: `joiner-find`, `joiner-book`, `joiner-day`, `joiner-map`, `host-page`, `host-post`, `host-seats`, `host-run` (each `.blade.php`)
- Modify: `resources/views/components/signup-tour/panel.blade.php`, `resources/views/components/signup-tour/strip.blade.php`
- Test: `tests/Feature/SignupTourTest.php`, `tests/Browser/SignupTourFlowTest.php`

**Interfaces:**
- Consumes: `SignupTour::STEPS` and Task 1's markup hooks.
- Produces:
  - `<x-signup-tour.frame name="{role}-{key}">drawing</x-signup-tour.frame>`, with an optional `caption` slot. It renders `figure[data-tour-screen="{role}-{key}"]` holding, in this order: the "Example" label, `div[data-tour-drawing][aria-hidden="true"]` around the drawing, and a `figcaption` when there is a caption.
  - The panel and the strip draw `signup-tour.screens.{role}-{key}` with `x-dynamic-component` in each step.
  - In `SignupTourFlowTest`: `private function onScreen(Browser $browser, int $width, int $height, bool $phone, Closure $check): void`.

**What each screen shows.** Names and prices are made up. Draw with HTML, Tailwind and `x-icon.*`. Nothing in a drawing is a link, button or field.

| Screen | Drawn |
|---|---|
| joiner-find | A search box reading "Search trips"; two trip cards, "Ridge Day Hike · Benguet · ₱1,500" and "Island Hop Weekend · Palawan · ₱3,900"; the host "Trail Crew" with a "Follow" pill |
| joiner-book | "Island Hop Weekend", "2 seats · ₱7,800", an amber "Pay by Friday" chip, a dashed "Add your payment proof" box |
| joiner-day | "Your pass" with a square pattern that is not a real QR code; a message from "Trail Crew": "Meet at the terminal at 4 AM." |
| joiner-map | `images/ph-map-teaser.svg` on pine, beside a tall story picture with the same map and "joinr.ph" |
| host-page | A colour backdrop, a round "TC" mark, "Trail Crew", "joinr.ph/yourname", "128 followers", a photo post captioned "Sunrise at the top" |
| host-post | "Stop 1 · Summit trail", "Stop 2 · River camp", "Date · Saturday", "Price · ₱1,800" |
| host-seats | "Share this trip" with "Copy link", "Facebook" and "QR code"; a notice "A seat opened. The waitlist got an email." |
| host-run | "Ana S." marked "Paid" (moss badge), "Ben R." marked "To check" (amber badge), a "Scan QR" pill |

The caption of `joiner-map`, outside the hidden drawing: "Map: NAMRIA, PSA and OCHA via geoBoundaries, simplified. CC BY 3.0 IGO", with "CC BY 3.0 IGO" linking to `https://creativecommons.org/licenses/by/3.0/igo/`. Both map images have `alt=""`, `width="523"`, `height="900"` and `loading="lazy"`.

- [ ] **Step 1: Write the failing feature tests** (add `use App\Support\SignupTour;`)

```php
it('draws each step as an example picture with nothing to click', function (string $role) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    foreach (['panel', 'strip'] as $placement) {
        foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
            $figures = $xpath->query("//*[@data-tour='{$placement}']//*[@data-tour-step='{$key}']//figure[@data-tour-screen='{$role}-{$key}']");
            expect($figures->length)->toBe(1);

            $drawing = $xpath->query('./*[@data-tour-drawing and @aria-hidden="true"]', $figures->item(0));
            expect($drawing->length)->toBe(1)
                ->and($xpath->query('.//*[self::a or self::button or self::input or self::select or self::textarea or @tabindex]', $drawing->item(0))->length)->toBe(0)
                // the label sits outside the hidden drawing
                ->and($xpath->query('./*[not(@aria-hidden) and normalize-space()="Example"]', $figures->item(0))->length)->toBe(1);
        }
    }
})->with(['joiner', 'host']);

it('adds no new picture, and credits the example map where it shows it', function () {
    $joiner = tourXPath(Volt::test('pages.auth.register')->html());
    $host = tourXPath(Volt::test('pages.auth.register')->set('role', 'host')->html());

    expect($host->query('//*[@data-tour]//img')->length)->toBe(0);

    foreach ($joiner->query('//*[@data-tour]//img') as $img) {
        expect($img->getAttribute('src'))->toEndWith('images/ph-map-teaser.svg');
    }

    foreach (['panel', 'strip'] as $placement) {
        $map = "//*[@data-tour='{$placement}']//*[@data-tour-step='map']";
        expect($joiner->query("{$map}//img")->length)->toBeGreaterThan(0)
            ->and($joiner->query("{$map}//figcaption[contains(., 'NAMRIA, PSA and OCHA via geoBoundaries')]//a[@href='https://creativecommons.org/licenses/by/3.0/igo/']")->length)->toBe(1);
    }
});
```

- [ ] **Step 2: Add the layout and keyboard guards** to `SignupTourFlowTest`

```php
/** An exact screen size: headless Chrome will not make a window narrower than 500px. */
private function onScreen(Browser $browser, int $width, int $height, bool $phone, Closure $check): void
{
    $devTools = new ChromeDevToolsDriver($browser->driver);
    $devTools->execute('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => $phone]);

    try {
        $check();
    } finally {
        $devTools->execute('Emulation.clearDeviceMetricsOverride');
    }
}

public function test_every_step_fits_a_short_laptop(): void
{
    $this->browse(function (Browser $browser) {
        // width, height, may the step area scroll
        foreach ([[1366, 650, false], [1024, 650, true]] as [$width, $height, $mayScroll]) {
            $this->onScreen($browser, $width, $height, false, function () use ($browser, $width, $mayScroll) {
                foreach (['joiner', 'host'] as $role) {
                    $browser->visit("/register?role={$role}")->waitFor('[data-tour=panel]')->waitUntil('document.fonts.status === "loaded"');

                    foreach (SignupTour::STEPS[$role] as $step) {
                        $fit = $browser->click("@tour-tab-{$step['key']}")->script(<<<'JS'
                            const area = document.querySelector('[data-tour-steps]');
                            return {
                                tabs: [...document.querySelectorAll('[role=tab]')].every((t) => t.getBoundingClientRect().right <= innerWidth && t.getBoundingClientRect().bottom <= innerHeight),
                                below: area.getBoundingClientRect().bottom - innerHeight,
                                hidden: area.scrollHeight - area.clientHeight,
                                wide: area.scrollWidth - area.clientWidth,
                                scrolls: ['auto', 'scroll'].includes(getComputedStyle(area).overflowY),
                            };
                        JS)[0];
                        $where = "{$role} {$step['key']} at {$width}px";

                        $this->assertTrue($fit['tabs'], "{$where}: a tab is off the screen");
                        $this->assertLessThanOrEqual(1, $fit['below'], "{$where}: the steps run off the screen");
                        $this->assertLessThanOrEqual(1, $fit['wide'], "{$where}: too wide");
                        $this->assertTrue($fit['hidden'] <= 1 || ($mayScroll && $fit['scrolls']), "{$where}: {$fit['hidden']}px cut off");
                    }
                }
            });
        }
    });
}

public function test_a_narrow_phone_never_scrolls_sideways(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 320, 640, true, function () use ($browser) {
            foreach (['joiner', 'host'] as $role) {
                $browser->visit("/register?role={$role}")->waitFor('@tour-strip')->assertScript('window.innerWidth', 320)
                    ->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0);

                foreach (SignupTour::STEPS[$role] as $step) {
                    $card = "document.querySelector('[dusk=tour-card-{$step['key']}]')";
                    $browser->script("{$card}.scrollIntoView({ inline: 'start', block: 'nearest' })");
                    $browser->assertScript("(() => { const box = {$card}.getBoundingClientRect(); return box.left >= -1 && box.right <= 321 })()", true)
                        ->assertScript('window.scrollX', 0);
                }
            }
        });
    });
}

public function test_the_phone_tour_leaves_the_form_close(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            foreach (['joiner', 'host'] as $role) {
                $browser->visit("/register?role={$role}")->waitFor('@tour-strip')->waitUntil('document.fonts.status === "loaded"');
                $this->assertLessThanOrEqual(600, $browser->script("return document.querySelector('[dusk=tour-strip]').offsetHeight")[0], $role);
            }
        });
    });
}

public function test_tabbing_from_the_choice_to_the_name_skips_the_pictures(): void
{
    $this->browse(function (Browser $browser) {
        foreach ([[390, 844, true], [1440, 900, false]] as [$width, $height, $phone]) {
            $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $phone) {
                $browser->visit('/register')->waitFor('input[value=joiner]');
                $browser->script("document.querySelector('input[value=joiner]').focus()");
                $stops = [];

                do {
                    $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::TAB);
                    $stops[] = $browser->script(<<<'JS'
                        const el = document.activeElement;
                        return { id: el.id, panel: !!el.closest('[data-tour=panel]'), strip: !!el.closest('[data-tour=strip]'),
                                 drawing: !!el.closest('[data-tour-drawing]'), google: !!el.closest('[dusk^=social-]') };
                    JS)[0];
                } while (end($stops)['id'] !== 'name' && count($stops) < 10);

                $this->assertSame('name', end($stops)['id']);

                foreach (array_slice($stops, 0, -1) as $stop) {
                    $this->assertTrue(($stop['strip'] || $stop['google']) && ! $stop['panel'] && ! $stop['drawing'], json_encode($stops));
                }

                $this->assertSame($phone, in_array(true, array_column($stops, 'strip'), true));
            });
        }
    });
}
```

- [ ] **Step 3: Run both**

Run: `php artisan test tests/Feature/SignupTourTest.php`
Expected: the two new tests FAIL, with no figure and no map picture found.

Run: `.superpowers/sdd/dusk.sh <out-file> --filter 'SignupTourFlowTest'`
Expected: all pass. Nothing is drawn yet; these four new tests guard that the screens keep it so.

- [ ] **Step 4: Draw the frame and the eight screens, and place them.** In the panel the screen sits beside the feature list; the Premium note may move under the screen if that is what makes a step fit. In a strip card the screen sits above the list and is drawn smaller.

- [ ] **Step 5: Build, then run both again**

Expected: all pass. Then prove the guards bite: put `<a href="#">x</a>` inside one joiner drawing, run both again, see the "nothing to click" test and the tabbing test fail, then take the link out.

- [ ] **Step 6: Look at it.** Take signed-out screenshots of `https://terra.test/register` and `/register?role=host`: every step at 1440×900, the longest step at 1366×650, and both sides at 390×844. Check that each drawing reads as a small app screen and nothing is clipped. Keep them in the plan's workspace for the final report. The Playwright tool saves into `.playwright-mcp/` in the repo root, which git does not ignore, so move that folder into the workspace.

- [ ] **Step 7: Commit** after `vendor/bin/pint --dirty`: `git add` this task's files, then `git commit -m "feat: draw each step of the sign-up tour"`

---

### Task 3: The tour moves, and stays out of the way

**Files:**
- Modify: `resources/js/signup-tour.js`, `resources/js/app.js`, `resources/views/components/signup-tour/panel.blade.php`, `resources/views/components/signup-tour/strip.blade.php`
- Test: `tests/Browser/SignupTourFlowTest.php`

**Interfaces:**
- Consumes: `signupTour(count)` with `step`, `pick` and `go`; the markup hooks; `onScreen()`.
- Produces: `signupTour` gains `picked`, `hovered`, `focused`, `init()`, `destroy()`, `hold(what, on)` and `schedule()`. New: `export const signupStrip = () => ({ at: 0, init(), destroy() })`, registered as `signupStrip`; dots `dusk="tour-dot-{key}"`, with `data-current="true"` on the one in view.

- [ ] **Step 1: Write the browser tests** (add `use App\Models\User;`)

```php
/** The wide layout, with the pointer parked on the form so that it is not holding the tour still. */
private function wide(Browser $browser, string $url = '/register'): Browser
{
    return $browser->resize(1440, 900)->visit($url)->waitFor('[data-tour=panel]')->mouseover('h1');
}

public function test_it_moves_every_six_seconds_until_someone_picks_a_step(): void
{
    $this->browse(function (Browser $browser) {
        $this->wide($browser)
            ->pause(4000)->assertAttribute('@tour-tab-find', 'aria-selected', 'true')
            ->waitFor('[dusk=tour-tab-book][aria-selected=true]', 4)
            ->assertVisible('@tour-panel-book')->waitUntilMissing('@tour-panel-find')
            ->click('@tour-tab-day')->mouseover('h1');
        // a click leaves the focus on the tab, which holds it too: let go, so only the pick is stopping it
        $browser->script('document.activeElement.blur()');
        $browser->pause(7000)->assertAttribute('@tour-tab-day', 'aria-selected', 'true')->resize(1920, 1080);
    });
}

public function test_it_waits_while_the_pointer_or_the_keyboard_is_on_it(): void
{
    $this->browse(function (Browser $browser) {
        $this->wide($browser)
            ->mouseover('[data-tour=panel]')->pause(7000)->assertAttribute('@tour-tab-find', 'aria-selected', 'true')
            // in and out a few times: leaving starts one fresh six seconds, never a second timer
            ->mouseover('h1')->mouseover('[data-tour=panel]')->mouseover('h1')->mouseover('[data-tour=panel]')->mouseover('h1')
            ->pause(4000)->assertAttribute('@tour-tab-find', 'aria-selected', 'true')
            ->waitFor('[dusk=tour-tab-book][aria-selected=true]', 4)
            ->pause(1000)->assertAttribute('@tour-tab-book', 'aria-selected', 'true');

        $browser->script("document.getElementById('tour-tab-book').focus()");
        $browser->pause(7000)->assertAttribute('@tour-tab-book', 'aria-selected', 'true');
        $browser->script('document.activeElement.blur()');
        $browser->waitFor('[dusk=tour-tab-day][aria-selected=true]', 8)->resize(1920, 1080);
    });
}

public function test_it_never_moves_for_someone_who_asks_for_less_motion(): void
{
    $this->browse(function (Browser $browser) {
        $devTools = new ChromeDevToolsDriver($browser->driver);
        $devTools->execute('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-reduced-motion', 'value' => 'reduce']]]);

        try {
            $this->wide($browser)
                ->assertScript("matchMedia('(prefers-reduced-motion: reduce)').matches", true)
                ->pause(7000)->assertAttribute('@tour-tab-find', 'aria-selected', 'true')
                ->click('@tour-tab-book')->assertVisible('@tour-panel-book');
        } finally {
            $devTools->execute('Emulation.setEmulatedMedia', ['features' => []]);
            $browser->resize(1920, 1080);
        }
    });
}

public function test_switching_sides_starts_again_at_the_first_step(): void
{
    $this->browse(function (Browser $browser) {
        $this->wide($browser)->waitFor('[dusk=tour-tab-book][aria-selected=true]', 8);
        $browser->script('window.sameDocument = true');
        $browser->click('input[value=host]')->waitFor('@tour-tab-page')->mouseover('h1')
            ->assertScript('window.sameDocument === true', true)
            ->assertAttribute('@tour-tab-page', 'aria-selected', 'true')->assertMissing('@tour-tab-book')
            // one timer for the new tour: six seconds, then one step
            ->pause(4000)->assertAttribute('@tour-tab-page', 'aria-selected', 'true')
            ->waitFor('[dusk=tour-tab-post][aria-selected=true]', 4)
            ->pause(1000)->assertAttribute('@tour-tab-post', 'aria-selected', 'true')
            ->resize(1920, 1080);
    });
}

public function test_a_failed_sign_up_keeps_the_picked_step(): void
{
    $this->browse(function (Browser $browser) {
        $this->wide($browser, '/register?role=host')
            ->click('@tour-tab-seats')
            ->type('#name', 'Ridgeline')->type('#email', 'ridge@example.com')
            ->type('#password', 'password123')->type('#password_confirmation', 'password124')
            ->click('@register-submit')->waitForText('does not match')->mouseover('h1')
            ->assertAttribute('@tour-tab-seats', 'aria-selected', 'true')
            ->assertVisible('@tour-panel-seats')->assertMissing('@tour-panel-page')
            ->assertInputValue('#name', 'Ridgeline')
            ->pause(7000)->assertAttribute('@tour-tab-seats', 'aria-selected', 'true')
            ->resize(1920, 1080);
    });

    $this->assertSame(0, User::count());
}

public function test_on_a_phone_it_swipes_and_never_moves_by_itself(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            $swipeTo = fn (string $key) => $browser->script("document.querySelector('[dusk=tour-card-{$key}]').scrollIntoView({ inline: 'start', block: 'nearest' })");

            $browser->visit('/register')->waitFor('@tour-strip')->assertMissing('@tour-tab-find')
                ->assertScript("getComputedStyle(document.querySelector('[dusk=tour-strip]')).scrollSnapType.startsWith('x')", true)
                ->pause(7000)
                ->assertScript("document.querySelector('[dusk=tour-strip]').scrollLeft", 0)
                ->assertAttribute('@tour-dot-find', 'data-current', 'true');

            $swipeTo('day');
            $browser->waitFor('[dusk=tour-dot-day][data-current=true]');
            $swipeTo('map');
            $browser->waitFor('[dusk=tour-dot-map][data-current=true]')
                // the other side starts at its own first card
                ->click('input[value=host]')->waitFor('@tour-card-page')
                ->waitFor('[dusk=tour-dot-page][data-current=true]')
                ->assertScript("document.querySelector('[dusk=tour-strip]').scrollLeft", 0);
        });
    });
}
```

- [ ] **Step 2: Run them**

Run: `.superpowers/sdd/dusk.sh <out-file> --filter 'SignupTourFlowTest'`
Expected: the moving, waiting, switching and phone tests FAIL. The less-motion and failed sign-up tests already pass, because nothing moves yet; step 4 shows that they bite.

- [ ] **Step 3: Add the movement.**
  - **Timer rule.** There is at most one pending timeout. `schedule()` clears it, then sets a new 6000ms one only if the window is at least 1024px wide, the device does not ask for less motion, and `picked`, `hovered` and `focused` are all false. When it fires, the tour goes to the next step (after the last, the first), which is not a pick, and schedules again.
  - `pick` sets `picked`, for good. `init`, `pick`, `hold` and a change of either `matchMedia` query call `schedule()`.
  - `destroy()` clears the timeout and removes both listeners, so a swapped-out tour never keeps ticking.
  - The panel's root calls `hold('hovered', …)` on `mouseenter` and `mouseleave`, and `hold('focused', …)` on `focusin` and `focusout`. Any fade between steps is `motion-safe:` only.
  - **Strip.** Its root gets `x-data="signupStrip"`. An `IntersectionObserver`, rooted on the scroller with threshold 0.6, sets `at` from a card's `data-index` when `intersectionRatio >= 0.6` (on its first call, `isIntersecting` is also true below the threshold). `destroy()` disconnects it.
  - **Dots.** An `aria-hidden` row under the scroller, one per step, bound to `at`, with the first one current before Alpine runs. Any dot animation is `motion-safe:` only.

- [ ] **Step 4: Build and run again**

Expected: all pass. Then prove the two quiet tests bite: remove the less-motion condition and see that test fail; put it back, remove the `picked` condition and see the failed sign-up test fail; put it back and rebuild.

- [ ] **Step 5: Run everything this plan touched**

Run: the Pest command from Task 1, step 10.
Expected: all pass.

Run: `.superpowers/sdd/dusk.sh <out-file> --filter 'SignupTourFlowTest|SignUpFlowTest|MobileNavTest|test_the_public_pages_read_clearly'`
Expected: all pass, `exit 0`.

Run: `.superpowers/sdd/dusk.sh <out-file> --filter 'test_audit_public_surface'`
Expected: `exit 0`. It prints its findings instead of failing: none may be new for the `register` page.

- [ ] **Step 6: Commit** after `vendor/bin/pint --dirty`: `git add` this task's files, then `git commit -m "feat: move the sign-up tour along on wide screens"`

# Desktop sign-up: one card with website pages — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** At 1024px and wider, the sign-up page's left side is one card: the step tabs, the step drawn as a website page in a browser frame that fills the card, then every feature and the Premium note.

**Architecture:** A new `x-signup-tour.window` component draws the browser frame, and eight `x-signup-tour.web.{role}-{key}` components draw the pages. `signup-tour/panel.blade.php` is rewritten as the card and renders them; the phone keeps `signup-tour.screens.*`. The frame sizes itself with CSS container units, with a fixed size where they are missing. `signupTour` (Alpine) is not changed.

**Tech Stack:** Laravel 12, Livewire 3 + Volt, Alpine, Tailwind 3.4, plain CSS in `resources/css/app.css`, Pest 3, Dusk. No new libraries.

**Spec:** `docs/superpowers/specs/2026-12-01-desktop-signup-one-card-design.md`

## Global Constraints

- Below 1024px nothing changes: do not edit `signup-tour/{intro,tray,frame,role-switch,register-now}.blade.php` or `signup-tour/screens/*`.
- The log-in page is unchanged: do not edit `components/auth/photo-panel.blade.php` (`layouts/guest.blade.php` uses it).
- No mobile-app look: no phone frame, no app bottom menu.
- No photos. The only `<img>` is `images/ph-map-teaser.svg`, with its credit.
- Each drawing is `aria-hidden`, with the **Example** tag outside the hidden part. Every feature stays real text.
- All trips, people, numbers and places are made up. Labels are written as the app writes them; where the app has a constant, use it (`Provinces::keys()`, `HikeGrades::band()`, `Vibes::resolve()`, `Visibility::CATALOG`, `Visibility::WINDOWS`).
- No pass or QR code that a camera can read.
- "Spots left" shows only on a card with 4 or fewer (`components/trip-card`).
- Real text passes WCAG AA, including "Join ka na" over the photo.
- The window is at least 44 by 26 letters and at most 52 wide or 34 tall. Without container units it has a fixed size that fits.
- Nothing cut off at 1920×1080, 1440×900, 1366×650 and 1024×700. At 1024×650 the card may scroll inside.
- Write "joinr.ph" so. Never explain the word "joiner".
- Commits: `feat:`, `fix:` or `docs:`, lowercase subject, no AI attribution. Commit per task; push once, after the final review.
- Run only the touched tests. Dusk reads the built assets, so build first:
  - `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$PATH" && npm run build`
  - `export PATH="/Users/danielsalipot/Library/Application Support/Herd/bin:$PATH"` for `php` and `vendor/bin/pint`
  - Dusk: `.superpowers/sdd/dusk.sh <outfile> --filter '<regex>'`, in the foreground, 10-minute timeout. First `pgrep -fl "chromedriver|artisan serve|artisan dusk"` must print nothing and `.env.backup` must not exist. terra.test errors while it runs.

## Review Focus

Each has its test in Task 1.

1. **A short or zoomed-in wide window** (1280×560, as a small laptop with zoom): the card scrolls inside; nothing is cut off sideways or squashed; the form keeps its width.
2. **A larger default text size** (root 20px): the card's words grow and the card scrolls; nothing overlaps or is cut off.
3. **A browser without container units** (Safari before 16): the window still fits.
4. **"Join ka na" pulled up beside the logo:** it never covers the logo, which still links home.
5. **A window widened from phone to desktop width** (a tablet turned): the drawing sizes itself to the card.

## Files

Below the table, `signup-tour/…` means `resources/views/components/signup-tour/…`.

| File | Holds |
|---|---|
| Create `resources/views/components/signup-tour/window.blade.php` | the browser frame |
| Create `.../signup-tour/web/nav.blade.php`, `web/art.blade.php` | the site's top menu; the painted landscapes |
| Create `.../signup-tour/web/{joiner-find,joiner-book,joiner-day,joiner-map,host-page,host-post,host-seats,host-run}.blade.php` | one page each |
| Modify `.../signup-tour/panel.blade.php` | rewritten as the card |
| Modify `.../signup-tour/features.blade.php` | a `listClass` prop |
| Modify `resources/views/livewire/pages/auth/register.blade.php` | wider left column, heading, padding |
| Modify `resources/css/app.css` | one block, headed `sign-up's website drawings` |
| Modify `tests/Feature/SignupTourTest.php`, `tests/Browser/SignupTourFlowTest.php` | |

**Visual reference for Find, Your map and the Post page** (git-ignored, on this machine): `.superpowers/sdd/2026-12-01-desktop-tour/mockup-b3.js` holds the approved markup and styles; `b3-*.png` beside it show them. Port them, renaming `.mk` / `.w-*` classes to `.tour-card` / `.tour-web-*`.

---

### Task 1: The card, the browser window, Find and Your map

**Files:**
- Create: `signup-tour/window.blade.php`, `signup-tour/web/{nav,art}.blade.php`, all eight `signup-tour/web/{role}-{key}.blade.php`
- Modify: `signup-tour/panel.blade.php`, `signup-tour/features.blade.php`, `pages/auth/register.blade.php`, `resources/css/app.css`
- Test: `tests/Feature/SignupTourTest.php`, `tests/Browser/SignupTourFlowTest.php`

**Interfaces (Tasks 2 and 3 rely on these):**
- `<x-signup-tour.window name="{role}-{key}" url="joinr.ph/…">slot<x-slot:caption>…</x-slot:caption></x-signup-tour.window>` renders:
  `figure.tour-web[data-tour-screen]` > `div.tour-web-stage` > `div.tour-web-window` > (`span.tour-web-example` "Example") + (`div.tour-web-drawing[aria-hidden=true][data-tour-drawing]` > `div.tour-web-bar` (three `<i>`, one `<span>` with a lock icon and the url) + `div.tour-web-page` slot); then `figcaption.tour-web-credit` when there is a caption.
- `<x-signup-tour.web.nav on="Explore|Hosts|Your trips" initials="MR" />` (`on` optional). `<x-signup-tour.web.art kind="sunrise|sea|falls" />` → `div.tour-web-art.{kind}`.
- A picture with words on it is `.tour-web-photo` with children `.top` (badges) and `.over` (words); the Dusk check reads these.
- Inside `.tour-web-page`, sizes are in `em`. Shared classes (heading, card, button, pill, small text) go in the `app.css` block, all prefixed `tour-web-`.
- `<x-signup-tour.features :step="$step" list-class="…" />`, default `space-y-1.5`.

- [ ] **Step 1: Write the failing feature tests** in `tests/Feature/SignupTourTest.php`

In `draws each step as an example picture with nothing to click`, the drawing and the tag are now allowed deeper than the figure's own children. Replace its two queries with these; each still finds exactly one:

```php
$drawing = $xpath->query('.//*[@data-tour-drawing and @aria-hidden="true"]', $figures->item(0));
// …and for the tag, a leaf that nothing hides:
$xpath->query('.//*[not(*) and normalize-space()="Example" and not(ancestor-or-self::*[@aria-hidden="true"])]', $figures->item(0))
```

Add:

```php
const WEB_PAGES = [
    'joiner' => ['find' => 'joinr.ph/trips', 'book' => 'joinr.ph/r/your-booking', 'day' => 'joinr.ph/my-trips', 'map' => 'joinr.ph/my-map'],
    'host' => ['page' => 'joinr.ph/yourname', 'post' => 'joinr.ph/host/trips/create', 'seats' => 'joinr.ph/host/trips', 'run' => 'joinr.ph/host'],
];

/** The words drawn on one wide step's page. */
function drawnText(string $role, string $key): string
{
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    return Str::squish($xpath->query("//*[@data-tour='panel']//*[@data-tour-step='{$key}']//*[@data-tour-drawing]")->item(0)->textContent);
}

it('draws every wide step as a website page in a browser frame', function (string $role) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    foreach (WEB_PAGES[$role] as $key => $address) {
        $bar = $xpath->query("//*[@data-tour='panel']//*[@data-tour-step='{$key}']//*[@data-tour-drawing and @aria-hidden='true']/*[contains(@class, 'tour-web-bar')]/span");
        expect($bar->length)->toBe(1)->and(trim($bar->item(0)->textContent))->toBe($address);
    }

    // the phone keeps its own drawings
    expect($xpath->query("//*[@data-tour='cards' or @data-tour='trays']//*[contains(@class, 'tour-web')]")->length)->toBe(0);
})->with(['joiner', 'host']);

it('draws Find as Explore draws its trips', function () {
    $words = drawnText('joiner', 'find');

    expect($words)->toContain('Explore trips', 'Search destinations', 'All provinces', 'All trip types', 'Ridge Traverse',
        'Island Weekend', 'Twin Falls Hike', 'PHP 1,800 / person', 'No reviews yet', '@trailcrew', 'Follow')
        // the app shows this badge only at 4 seats or fewer
        ->and(substr_count($words, 'spots left'))->toBe(1)
        ->and(preg_match('/\b[1-4] spots left/', $words))->toBe(1);
});

it('counts the example map\'s provinces as the picture colours them', function () {
    // each coloured shape is one province; the framed dot belongs to Palawan
    $coloured = preg_match_all('/<path d="[^"]+" fill="#(7E2D13|C9603A|ECA98C)"/', file_get_contents(public_path('images/ph-map-teaser.svg')));

    expect($coloured)->toBe(7)
        ->and(drawnText('joiner', 'map'))->toContain($coloured.' of '.count(\App\Support\Provinces::keys()).' provinces',
            'Not visited', '5 or more trips', 'Palawan', '3 trips', 'Share your map');
});
```

- [ ] **Step 2: Write the failing browser tests** in `tests/Browser/SignupTourFlowTest.php`

Add this check, used by all the tests below:

```php
/** What is cut off or out of place in the shown wide step; [] when nothing is. */
private const CUT_OFF = <<<'JS'
const step = [...document.querySelectorAll('[data-tour=panel] [role=tabpanel]')].find((el) => el.getClientRects().length);
const stage = step.querySelector('.tour-web-stage').getBoundingClientRect();
const frame = step.querySelector('.tour-web-window').getBoundingClientRect();
const page = step.querySelector('.tour-web-page');
const bad = [];
if (frame.left < stage.left - 1 || frame.right > stage.right + 1 || frame.top < stage.top - 1 || frame.bottom > stage.bottom + 1) bad.push('window outside its stage');
for (const el of step.querySelectorAll('*')) {
    if (el instanceof SVGElement || el.closest('.tour-web-art') || !el.getClientRects().length) continue;
    const style = getComputedStyle(el);
    if (style.overflow !== 'visible' && (el.scrollHeight > el.clientHeight + 1 || el.scrollWidth > el.clientWidth + 1)) bad.push(`cut inside ${el.className}`);
    if (page === el || !page.contains(el) || style.position === 'absolute' || style.display === 'inline') continue;
    const [own, box] = [el.getBoundingClientRect(), el.parentElement.getBoundingClientRect()];
    if (own.bottom > box.bottom + 1 || own.right > box.right + 1) bad.push(`${el.className || el.tagName} past its box`);
}
for (const photo of page.querySelectorAll('.tour-web-photo')) {
    const [badges, words] = [photo.querySelector('.top'), photo.querySelector('.over')];
    if (badges && words && badges.getBoundingClientRect().bottom > words.getBoundingClientRect().top) bad.push('a badge on the words');
}
return bad;
JS;
```

Rename `test_every_step_fits_a_short_laptop` to `test_every_step_fits_with_nothing_cut_off`; run it at `[[1920, 1080, false], [1440, 900, false], [1366, 650, false], [1024, 700, false], [1024, 650, true]]` (third value: may the step area scroll), keep its four assertions, and add `$this->assertSame([], $browser->script(self::CUT_OFF)[0], $where);` and, at every size, that `#signup-form > div` is 384px wide.

Add these five tests. Each walks the steps with `pickStep` on both roles unless it says otherwise:

| Test | Setup | Asserts |
|---|---|---|
| `test_a_short_or_zoomed_window_scrolls_the_card` | `onScreen(1280, 560)` | `CUT_OFF` is `[]`; the step area is not wider than itself, and if taller it scrolls (`overflow-y` auto); `.tour-web-window` is at least 215px tall; `#signup-form > div` is 384px wide |
| `test_a_larger_text_size_grows_the_card_without_cutting_it` | `onScreen(1366, 650)`, then `document.documentElement.style.fontSize = '20px'` | `CUT_OFF` is `[]`; step area not wider than itself, and if taller it scrolls |
| `test_without_container_units_the_window_still_fits` | `onScreen(1440, 900)` and `(1366, 650)`; run `NO_CONTAINER_UNITS` (below) | it dropped more than 0 rules; the window is 440px wide (±2); `CUT_OFF` is `[]` |
| `test_join_ka_na_never_covers_the_logo` | `onScreen` 1024×650, 1280×560, 1920×1080; joiner only | the rects of `[data-tour-hello]` and `[data-photo-panel] a` do not intersect; `elementFromPoint` at the logo's middle is inside that link; the link's path is `/` |
| `test_a_window_widened_from_phone_width_sizes_the_drawing` | `onScreen(810, 1080, mobile)`, visit, then `setDeviceMetricsOverride` 1280×800 | `waitFor('@tour-tab-find')`; `CUT_OFF` is `[]`; the window is more than 500px wide |

```php
/** What Safari before 16 sees: it drops the rules that need container units. */
private const NO_CONTAINER_UNITS = <<<'JS'
let dropped = 0;
const drop = (owner) => {
    for (let i = owner.cssRules.length - 1; i >= 0; i--) {
        const rule = owner.cssRules[i];
        if (rule instanceof CSSSupportsRule && rule.conditionText.includes('cqw')) { owner.deleteRule(i); dropped++; }
        else if (rule.cssRules?.length) drop(rule);
    }
};
for (const sheet of document.styleSheets) drop(sheet);
return dropped;
JS;
```

- [ ] **Step 3: Run the tests and see them fail**

Run: `php artisan test --filter=SignupTourTest`, then build, then Dusk `--filter SignupTourFlowTest`.
Expected: the new feature tests FAIL (no `.tour-web-bar`); the Dusk fit and new tests FAIL (`.tour-web-stage` is null; no `[data-tour-hello]`). The older Dusk tests still pass.

- [ ] **Step 4: Build the frame** (`window.blade.php`, `app.css`)

The sizing is the part the tests cannot design for you:

```css
.tour-web { display: flex; flex: 1 1 auto; flex-direction: column; min-height: 0; }
/* the sand stage takes the card's spare height; below this height the card scrolls instead */
.tour-web-stage { flex: 1 1 auto; min-height: 16.25rem; display: grid; place-items: center; container-type: size; }
.tour-web-window { position: relative; width: 44em; height: 26em; font-size: 10px; }
/* letters come from whichever side of the stage runs out first; the window then takes up to 52 by 34 of them */
@supports (width: 1cqw) {
    .tour-web-window { font-size: min(calc(96cqw / 44), calc(93cqh / 26)); width: min(96cqw, 52em); height: min(93cqh, 34em); }
}
```

`.tour-web-example` sits over the right end of the bar. Frame, bar, stage gradient and shadows: as in the mock-up.

- [ ] **Step 5: Build the card** (`panel.blade.php`, `features.blade.php`, `register.blade.php`)

- Panel root keeps `data-tour="panel"`, its `wire:key`, `x-data="signupTour(…)"` and the four hold listeners; add class `tour-card`: solid `bg-canvas text-ink`, 28px corners, a flex column taking the rest of the photo column.
- Top row, centred: one sand pill holding the tablist (selected tab white) and Pause. Keep every id, `dusk`, aria attribute and key handler. Focus rings become `ring-moss`.
- `div[data-tour-steps]` (`min-h-0 flex-1 overflow-y-auto`) holds the tabpanels: each `flex min-h-full flex-col`, in this order: `<x-dynamic-component :component="'signup-tour.web.'.$role.'-'.$step['key']" />`, the title (`data-tour-title`), the features with `list-class` `tour-card-features`, plus `is-long` when there are more than four.
- CSS: `.tour-card-features` is two columns, `.is-long` three from `min-width: 1280px`; each check sits in a round moss tint; `.tour-card [data-tour-premium]` is a tinted terra box. Every size for the card's own words is in `rem` (clamps may mix in `vh`), so it follows the reader's text size.
- `register.blade.php`: the grid becomes `lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]`; the photo panel gets `padding="px-[clamp(20px,2.2vw,36px)] py-[clamp(18px,2.8vh,32px)]"`; the heading becomes `<p data-tour-hello class="mx-auto -mt-[clamp(20px,3.6vh,40px)] w-fit text-[clamp(26px,4.4vh,44px)] font-semibold leading-[1.08] tracking-tight text-cream">Join ka na</p>`.

- [ ] **Step 6: Draw Find and Your map; stub the other six**

Port both from the mock-up (`screens.find`, `screens.map`), which already carries their exact words and made-up data. The map's `<img>` has `alt=""`, `loading="lazy"`, `width="523"`, `height="900"`; its caption is the same credit as `screens/joiner-map.blade.php`; 82 comes from `count(\App\Support\Provinces::keys())`.

The other six are the frame with the right `name` and `url` (from `WEB_PAGES`) and one heading: "You're confirmed", "Your trips", "Trail Crew", "Review & publish", "My trips", "Host dashboard". Tasks 2 and 3 replace them.

- [ ] **Step 7: Run the tests**

Run: Pint (`vendor/bin/pint --dirty`), `php artisan test --filter=SignupTourTest`, build, Dusk `--filter SignupTourFlowTest`.
Expected: all PASS, including the older phone tests.

- [ ] **Step 8: Look at it**

With Playwright on `https://terra.test/register` (signed out): screenshot Find and Your map at 1440×900 and 1366×650 into the workspace and compare with `b3-*.png`. Check by eye that no label or number differs from the real page.

- [ ] **Step 9: Commit**

```bash
git add resources tests
git commit -m "feat: show the wide sign-up tour as one card with website pages"
```

---

### Task 2: The joiner's Book and Trip day

**Files:**
- Modify: `signup-tour/web/{joiner-book,joiner-day}.blade.php`, `resources/css/app.css`
- Test: `tests/Feature/SignupTourTest.php`

**Interfaces:** Consumes Task 1's window, nav, art and `tour-web-*` classes. Produces nothing new.

- [ ] **Step 1: Write the failing tests**

```php
it('draws Book as the booking page shows a confirmed seat', function () {
    expect(drawnText('joiner', 'book'))->toContain("You're confirmed", 'Pay by 13 Mar, 6:00pm', 'Send PHP 7,800', 'How are you paying?',
        'Bank transfer', 'Reference number', 'Screenshot', 'Submit payment', 'Paid so far', 'Still to pay', "Who's going", 'Edit', 'Remove');
});

it('draws Trip day with a pass no camera can read', function () {
    expect(drawnText('joiner', 'day'))->toContain('Your calendar', 'March 2027', 'Maundy Thursday', 'Good Friday', 'Add to your calendar',
        'check-in pass', 'Show this to Trail Crew at the meeting point', 'Pinned by host', 'Meet at the terminal at 4 AM.');

    $xpath = tourXPath(Volt::test('pages.auth.register')->html());
    // 7 by 7 squares: the smallest real QR code is 21 by 21
    expect($xpath->query("//*[@data-tour='panel']//*[@data-tour-step='day']//*[contains(@class, 'tour-web-code')]/*")->length)->toBe(49);
});
```

- [ ] **Step 2: See them fail** — `php artisan test --filter=SignupTourTest` → both FAIL on the stubs.

- [ ] **Step 3: Draw the two pages.** Real pages: `reservations/show.blade.php` with `components/check-in-pass.blade.php`; `joiner/dashboard.blade.php`; `chat/room.blade.php`. Both use the nav with "Your trips" on.

**Book** (`joinr.ph/r/your-booking`), two columns, 1.3 to 1:
- Left: "You're confirmed"; "Your seat on 20 Mar is held. Pay by 13 Mar, 6:00pm." Then the payment card: "Send PHP 7,800" / "20 Mar · 2 guests"; "How are you paying?"; one chosen method: "Bank transfer", "0000 0000 0000", "Trail Crew"; fields "Reference number" and "Screenshot"; button "Submit payment".
- Right: "Island Weekend", "Hidden Coves · Philippines", "Sat, 20 Mar", "Trail Crew · Your host", "PHP 3,900 × 2 seats" "PHP 7,800", "Paid so far" "PHP 0", "Still to pay" "PHP 7,800". Then "Who's going" "2 seats": "Ana S." (tag "you") and "Ben R.", each with "Edit" and "Remove".
- No "Cancel reservation": the app hides it once a seat is confirmed.

**Trip day** (`joinr.ph/my-trips`), two columns:
- Left: "Your calendar" "2 bookings", the switch "Calendar" (on) "Cards" "List"; "March 2027", weekdays starting **Sun**; five weeks from Sun 28 Feb; trips on 13–14 and 20–21; "Maundy Thursday" on 25 and "Good Friday" on 26 with the amber edge. Under it "Add to your calendar" / "Downloads a file Google, Apple or Outlook can open."
- Right: the pine pass: "joinr.ph check-in pass", "Ana Santos", "Trip" Island Weekend, "Departs" Sat, 20 Mar, "Meet at" City terminal; `.tour-web-code` with the 49 squares of `screens/joiner-day.blade.php`; "0000 0000"; "Show this to Trail Crew at the meeting point". Under it the pinned message: "Pinned by host" (a pin icon, no emoji) / "Meet at the terminal at 4 AM."

- [ ] **Step 4: Run the tests** — Pint, `php artisan test --filter=SignupTourTest`, build, Dusk `--filter 'cut_off|short_or_zoomed|larger_text|container_units|widened_from_phone|reads_clearly'`. Expected: all PASS. A `CUT_OFF` failure means the page does not fit 44 by 26 letters: trim the drawing, not the check.

- [ ] **Step 5: Look at both** at 1440×900 and 1366×650, as in Task 1 Step 8.

- [ ] **Step 6: Commit** — `git add resources tests && git commit -m "feat: draw the booking and trip day pages in the wide sign-up tour"`

---

### Task 3: The host's four pages

**Files:**
- Modify: `signup-tour/web/{host-page,host-post,host-seats,host-run}.blade.php`, `resources/css/app.css`
- Test: `tests/Feature/SignupTourTest.php`

**Interfaces:** as Task 2.

- [ ] **Step 1: Write the failing test**

```php
it('draws the host\'s pages in the app\'s own words', function (string $key, array $words) {
    expect(drawnText('host', $key))->toContain(...$words);
})->with([
    ['page', ['@yourname', 'Beginner friendly', 'Sunrise chasers', 'Small groups', 'Trips led', 'Guests', 'Followers', 'Reviews', 'Rating', 'Follow', 'Sunrise at the top']],
    ['post', ['Review & publish', "Where you're going", '2. Twin Falls', 'Major climb', "What's included", 'The trip', 'Logistics', 'Departures', 'Pickup points', 'pinned', 'Publish trip']],
    ['seats', ['My trips', '12 of 12', 'Full', 'Share', 'Copy', 'Facebook', 'Download QR code', 'Who can see it', 'Everyone', 'Followers first for 3 days', 'Link only', 'A seat opened on Ridge Traverse']],
    ['run', ['Host dashboard', 'Confirmed guests', 'Payments to confirm', 'Holds awaiting payment', 'March 2027', 'Money', 'Manifest', 'Check-in', 'Fully paid', 'Part paid', 'New proof', 'Add guest', 'Scan a pass']],
]);
```

- [ ] **Step 2: See it fail** — four FAILs on the stubs.

- [ ] **Step 3: Draw the four pages.** Real pages: `hosts/show.blade.php`; `host/trips/create.blade.php` (its review step); `host/trips/index.blade.php` with `components/share-panel.blade.php` and `Mail/SeatOpenedMail`; `host/dashboard.blade.php` with `host/roster.blade.php` and `host/partials/roster-row.blade.php`.

**Your page** (`joinr.ph/yourname`), nav with nothing on: an accent cover (CSS gradient); a rounded-square "TC"; "Follow"; "Trail Crew" (no verified tick: staff grant it); "@yourname · Benguet"; tagline "Small groups, early starts"; chips from `Vibes::resolve(['beginner', 'sunrise', 'small_groups'])`; "12 Trips led", "240 Guests", "128 Followers", "86 Reviews", "4.9 Rating"; one photo post (`web.art kind="sunrise"`) captioned "Sunrise at the top".

**Post** (`joinr.ph/host/trips/create`): port `screens.post` from the mock-up, which carries its words. "Major climb" comes from `HikeGrades::band(7)`.

**Fill seats** (`joinr.ph/host/trips`), no site nav:
- "My trips" / "Each date is its own schedule, so you can price and run them differently."
- One trip row: "Ridge Traverse"; "When" Sat 13 Mar → 14 Mar; "Price" PHP 1,800 per person; "Booked" 12 of 12, "Full", a full bar; "View", "Edit".
- The open share panel: "Share"; "Link" `joinr.ph/t/ridge-traverse` with "Copy"; "Share…", "Facebook", "Download QR code" (a link row; draw no code).
- "Who can see it" opened: `CATALOG[PUBLIC]`, `CATALOG[FOLLOWERS].' for '.WINDOWS['3d'][1]`, `CATALOG[LINK]`; "Apply".
- The waitlist's email: "A seat opened on Ridge Traverse", marked as sent to the waitlist.

**Run it** (`joinr.ph/host`), no site nav:
- "Host dashboard"; three counts: "Confirmed guests" 18 "across all schedules"; "Payments to confirm" 1 "joiners waiting on you"; "Holds awaiting payment" 2 "places reserved but unpaid".
- Left: "March 2027 · 3 trips", "Calendar" (on) "Event list", weekdays starting **Mon**, trips on 13, 20 and 28.
- Right: "Island Weekend"; "Money" (on) "Manifest" "Check-in"; "Ana S." "Fully paid"; "Ben R." "Unpaid" "New proof"; "Carlo D." "Part paid"; "Add guest", "Scan a pass".

- [ ] **Step 4: Run the tests** — Pint, `php artisan test --filter=SignupTourTest`, build, Dusk `--filter SignupTourFlowTest`. Expected: all PASS.

- [ ] **Step 5: Look at all four** at 1440×900 and 1366×650, as in Task 1 Step 8.

- [ ] **Step 6: Commit** — `git add resources tests && git commit -m "feat: draw the host's pages in the wide sign-up tour"`

---

After Task 3: the final whole-branch review, one fix pass, then a `docs:` commit that marks the spec built, and push.

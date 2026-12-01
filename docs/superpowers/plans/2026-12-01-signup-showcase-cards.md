# Wide sign-up: words on the photo, one card per step — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** At 1024px and wider, the sign-up page's tour sits straight on the photo: step tabs, one simple card per step, then the title and every feature. The website-page drawings go.

**Architecture:** `signup-tour/panel.blade.php` loses its cream card. A step's picture is a new `x-signup-tour.showcase` frame holding one of eight cards in `signup-tour/showcase/`. A side's four steps share two grid rows (CSS subgrid) and are hidden with `invisible` instead of `x-show`, so the card's floor and the title never move. Cards size their letters with container units. `signupTour` (Alpine) is not changed.

**Tech Stack:** Laravel 12, Livewire 3 + Volt, Alpine, Tailwind 3.4, plain CSS in `resources/css/app.css`, Pest 3, Dusk. No new libraries or photos.

**Spec:** `docs/superpowers/specs/2026-12-01-signup-showcase-cards-design.md`

## Global Constraints

- Below 1024px nothing changes: do not edit `signup-tour/{intro,tray,frame,role-switch,register-now}.blade.php` or `signup-tour/screens/*`.
- Do not edit `components/auth/photo-panel.blade.php`, `pages/auth/register.blade.php` or `app/Support/SignupTour.php`.
- Nothing in a card is shaped or worded like a control: no buttons, fields, menus, dropdowns, switches, pills-as-buttons or browser bar. Vibe tags are plain words joined with " · ".
- A card is `aria-hidden`; **Example** sits outside the hidden part; every feature stays real text.
- All names, trips and numbers are made up. Labels are the app's own; use its constants where it has them (`Provinces::keys()`, `HikeGrades::band()`, `Vibes::resolve()`, `Visibility::CATALOG` and `WINDOWS`, `Accents::PALETTE`).
- No pass code a camera can read. The only `<img>` is `images/ph-map-teaser.svg`, with its credit.
- Words on the photo pass WCAG AA against the lightest the photo could be behind the shade.
- The card's own words are sized in `rem` (clamps may mix in `vh`); card letters never exceed 17px.
- Write "joinr.ph" so. Never explain the word "joiner".
- Commits: `feat:`, `fix:` or `docs:`, lowercase subject, no AI attribution. Commit per task; push once, after the final review.
- Run only the touched tests. Dusk reads built assets, so build first:
  - `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$PATH" && npm run build`
  - `export PATH="/Users/danielsalipot/Library/Application Support/Herd/bin:$PATH"` for `php` and `vendor/bin/pint`
  - Dusk: `.superpowers/sdd/dusk.sh <outfile> --filter '<regex>'`, in the foreground, 10-minute timeout. First `pgrep -fl "chromedriver|artisan serve|artisan dusk"` must print nothing and `.env.backup` must not exist. Its exit status means nothing: the out-file must end `exit 0`. `.superpowers/sdd/2026-12-01-desktop-signup-one-card/verify.sh` wraps all three; copy it into this plan's workspace.
- The two auto-advance Dusk tests failed once in a full run on 2026-12-01 and passed on reruns, cause unknown. If they fail again, use superpowers:systematic-debugging before rerunning.

## Review Focus

Each has its test in Task 1.

1. **A browser without subgrid** (Safari before 16): the cards still show at a readable size, with nothing cut off. A stage with no height of its own would collapse to nothing here.
2. **A browser without container units:** the cards still fit, at a fixed size.
3. **A larger default text size** (root 20px): the words grow and the column scrolls; nothing overlaps or is cut off.
4. **A short or zoomed-in wide window** (1280×560): the column scrolls inside; the card is not squashed; the form keeps its width.
5. **A window widened from phone to desktop width** (a tablet turned): the card sizes itself to the column.

## Files

`signup-tour/…` means `resources/views/components/signup-tour/…`.

| File | Change |
|---|---|
| `signup-tour/panel.blade.php` | rewritten: on the photo, no cream card |
| `signup-tour/showcase.blade.php` | new: one step's picture, its Example line |
| `signup-tour/showcase/art.blade.php` | moved from `web/art.blade.php` |
| `signup-tour/showcase/{joiner-find,joiner-book,joiner-day,joiner-map,host-page,host-post,host-seats,host-run}.blade.php` | new: one card each |
| `signup-tour/web/*`, `signup-tour/window.blade.php` | removed (the design approves this) |
| `resources/css/app.css` | everything from the `sign-up's website drawings` heading to the end is replaced by a `sign-up's showcase` block |
| `tests/Feature/SignupTourTest.php`, `tests/Browser/SignupTourFlowTest.php` | updated |

**Visual reference** (git-ignored, on this machine): `.superpowers/sdd/2026-12-01-showcase-pivot/mock-c2.js` holds the approved card markup (its `cards` object) and styles; `cards-joiner.png` and `cards-host.png` show the result. Port them, renaming `.mc-*` to `.tour-show-*` and each `.c-{key}` to `.tour-show-card.is-{key}`. Where the mock and this plan differ, this plan wins.

---

### Task 1: The showcase on the photo, with the joiner's four cards

**Files:** every file in the table above; the four `host-*` cards are stubs here.

**Interfaces (Task 2 relies on these):**
- `<x-signup-tour.showcase name="{role}-{key}" :size="[w, h]">card<x-slot:caption>…</x-slot:caption></x-signup-tour.showcase>` renders `figure.tour-show[data-tour-screen]` > (`div.tour-show-stage` with `style="--w: w; --h: h"` > `div.tour-show-scene[aria-hidden=true][data-tour-drawing]` > the slot) + `figcaption.tour-show-note` > `span` "Example", then, with a caption, `span.tour-show-credit` " · …".
- A card is one `div.tour-show-card.is-{key}`; inside it sizes are in `em`. Shared card classes are prefixed `tour-show-`.
- `<x-signup-tour.showcase.art kind="sunrise|sea|falls" />` → `span.tour-show-art.{kind}`.
- Sizes `[w, h]` in em: find 28×19.6, book 24×17.2, day 25×19.6, map 30×21, page 26×18.6, post 28×16, seats 26×16.4, run 29×18.6.

- [ ] **Step 1: Write the failing feature tests** in `tests/Feature/SignupTourTest.php`

Remove `WEB_PAGES` and the tests about website pages (`draws every wide step as a website page…`, `draws Find as Explore…`, `draws Book…`, `draws Trip day…`, `draws the host's pages…`, `draws the site menu…`, `lists on each drawn trip card…`). Keep `drawnText()`. In `counts the example map's provinces…`, keep the count of 7 and expect `'7 of 82 provinces'` (built from `$coloured` and `Provinces::keys()` as now), `'1 trip'` and `'5 or more trips'`. Add:

```php
it('shows each wide step as one card with nothing worded like a control', function (string $role) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());

    foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
        expect($xpath->query("//*[@data-tour='panel']//*[@data-tour-step='{$key}']//*[@data-tour-drawing]/*[contains(concat(' ', @class, ' '), ' tour-show-card ')]")->length)->toBe(1);

        $words = drawnText($role, $key);

        // what buttons, menus and fields are called on the real pages
        foreach (['Follow', 'Search destinations', 'All provinces', 'All trip types', 'Log out', 'Submit payment', 'Edit', 'Remove', 'Publish trip', 'Apply', 'Copy', 'Share your map', 'Add guest', 'Scan a pass', 'Calendar', 'Money'] as $label) {
            expect(preg_match('/\b'.preg_quote($label, '/').'\b/', $words))->toBe(0, "{$role} {$key} shows '{$label}'");
        }
    }

    expect($xpath->query("//*[contains(@class, 'tour-web')]")->length)->toBe(0)
        // the phone keeps its own drawings
        ->and($xpath->query("//*[@data-tour='cards' or @data-tour='trays']//*[contains(@class, 'tour-show')]")->length)->toBe(0);
})->with(['joiner', 'host']);

it('writes each card in the app\'s own words', function (string $role, string $key, array $words) {
    expect(drawnText($role, $key))->toContain(...$words);
})->with([
    'find' => ['joiner', 'find', ['Explore trips', 'Ridge Traverse', 'Island Weekend', 'Twin Falls Hike', 'PHP 1,800', 'per person']],
    'book' => ['joiner', 'book', ['Island Weekend · 2 seats · Sat 20 Mar', 'PHP 7,800', 'Paid straight to your host', 'Request sent', "You're confirmed", "You're all set"]],
    'day' => ['joiner', 'day', ['joinr.ph check-in pass', 'Ana Santos', 'Trip', 'Departs', 'Host', 'Meet at', 'Show this to Trail Crew at the meeting point']],
]);

it('draws the pass with a code no camera can read', function () {
    // 7 by 7 squares: the smallest real QR code is 21 by 21
    expect(tourXPath(Volt::test('pages.auth.register')->html())
        ->query("//*[@data-tour='panel']//*[contains(@class, 'tour-show-code')]/*")->length)->toBe(49);
});
```

- [ ] **Step 2: Update the browser tests** in `tests/Browser/SignupTourFlowTest.php`

Hidden steps now still take up space, so "shown" means visible:
- `pickStep`: the filter becomes `panel.offsetParent && getComputedStyle(panel).visibility === 'visible'`.
- `WORST_CASE`: also skip elements whose computed `visibility` is `hidden`.
- Every other place that finds the shown wide step with `getClientRects().length` finds it by computed visibility `visible`. The phone's checks stay as they are.

Replace `CUT_OFF` with:

```php
/** What is cut off or out of place in the shown wide step; [] when nothing is. */
private const CUT_OFF = <<<'JS'
const step = [...document.querySelectorAll('[data-tour=panel] [role=tabpanel]')].find((el) => getComputedStyle(el).visibility === 'visible');
const [stage, card, note, title] = ['.tour-show-stage', '.tour-show-card', '.tour-show-note', '[data-tour-title]'].map((selector) => step.querySelector(selector));
const at = (el) => el.getBoundingClientRect();
const bad = [];
const [s, c] = [at(stage), at(card)];
if (c.left < s.left - 1 || c.right > s.right + 1 || c.top < s.top - 1 || c.bottom > s.bottom + 1) bad.push('the card outside its stage');
if (at(note).top < c.bottom - 1 || at(title).top < at(note).bottom - 1) bad.push('the card, Example and the title overlap');
for (const el of step.querySelectorAll('*')) {
    if (el instanceof SVGElement || el.closest('.tour-show-art') || !el.getClientRects().length) continue;
    const style = getComputedStyle(el);
    if (style.overflow !== 'visible' && (el.scrollHeight > el.clientHeight + 1 || el.scrollWidth > el.clientWidth + 1)) bad.push(`cut inside ${el.className}`);
    if (el === card || !card.contains(el) || style.position === 'absolute' || style.display === 'inline') continue;
    const [own, box] = [at(el), at(el.parentElement)];
    if (own.bottom > box.bottom + 1 || own.right > box.right + 1) bad.push(`${el.className || el.tagName} past its box`);
}
return bad;
JS;
```

Replace `SHOWN_WINDOW` with `SHOWN_CARD`, which returns for the shown step: `letters` (the card's computed font size), `words` (the first feature's), `gap` (the note's top minus the card's bottom), `note` (the note's font size), `summary` (whether the summary line is displayed) and `titleTop` (rounded).

| Test | Change |
|---|---|
| `test_every_step_fits_with_nothing_cut_off` | same sizes and assertions; add `letters <= 17.1`, `summary === ($height >= 760)`, and per size and side exactly one distinct `titleTop` ("the title moved") |
| `test_a_short_or_zoomed_window_scrolls_the_card` | `letters >= 9.5` replaces the 215px height check |
| `test_a_larger_text_size_grows_the_card_without_cutting_it` | canary: `words >= 15` |
| `test_without_container_units_the_window_still_fits` → `…_the_cards_still_fit` | `letters` is 11 (±0.5) |
| `test_the_example_tag_stays_readable…` → `test_example_sits_close_under_its_card` | `onScreen` 1280×560, and 1366×650 with `NO_CONTAINER_UNITS`: `note >= 11`, `0 <= gap <= 16` |
| `test_a_window_widened_from_phone_width_sizes_the_drawing` → `…_sizes_the_card` | `letters >= 12` replaces the width check |

Add `test_without_subgrid_the_cards_still_show`: at 1440×900 and 1366×650, on each page run `NO_SUBGRID` (like `NO_CONTAINER_UNITS`, dropping `@supports` rules whose condition includes `subgrid`; assert it dropped more than 0), then for each step: `CUT_OFF` is `[]`, `letters >= 11`, and the step area is not wider than itself.

- [ ] **Step 3: Run the tests and see them fail**

Run: `php artisan test --filter=SignupTourTest`, build, Dusk `--filter SignupTourFlowTest`.
Expected: the new feature tests FAIL (no `tour-show-card`), except the `day` row of the words test, which the old drawn pass already satisfies; the Dusk tests that use `CUT_OFF` or `SHOWN_CARD`, and the subgrid test, FAIL. The others still pass.

- [ ] **Step 4: Rebuild the panel** (`panel.blade.php`)

- Root: no background, `text-cream`, a flex column taking the rest of the photo column. Keep `data-tour="panel"`, its `wire:key`, `x-data="signupTour(…)"` and the four hold listeners.
- Tabs and Pause: separate outlined pills on the photo (cream border at 35%, selected tab cream with ink text, `focus-visible:ring-cream`), centred, at least 44px tall. Keep every id, `dusk`, aria attribute and key handler.
- `div.tour-show-steps[data-tour-steps]`, `min-h-0 flex-1 overflow-y-auto`, holds the tabpanels, class `tour-show-step`. Instead of `x-show` and `x-cloak`: `@class(['invisible' => $i > 0])` and `x-bind:class="{ invisible: step !== {{ $i }} }"`.
- Each tabpanel keeps its focus ring, in cream.
- In each tabpanel: `<x-dynamic-component :component="'signup-tour.showcase.'.$role.'-'.$step['key']" />`, then `div.tour-show-words` holding the title (`p.tour-show-title[data-tour-title]`), `p.tour-show-summary` with `$step['summary']`, and `<x-signup-tour.features :step="$step" list-class="tour-show-features" />`.

- [ ] **Step 5: Build the frame and replace the styles** (`showcase.blade.php`, `showcase/art.blade.php`, `app.css`)

The sizing is the part the tests cannot design for you:

```css
/* a side's four steps share two rows, so the card's floor and the title stay put from step to step */
.tour-show-steps { display: grid; grid-template-columns: minmax(0, 1fr); grid-template-rows: minmax(14.5rem, 1fr) auto; padding-top: clamp(0px, 1.6vh, 18px); }
.tour-show-step { display: grid; grid-column: 1; grid-row: 1 / span 2; grid-template-columns: minmax(0, 1fr); grid-template-rows: minmax(14.5rem, 1fr) auto; }
/* without subgrid (Safari before 16) each step keeps rows of its own, above, and its title may sit a little differently */
@supports (grid-template-rows: subgrid) { .tour-show-step { grid-template-rows: subgrid; } }
.tour-show { display: flex; flex-direction: column; min-height: 0; }
.tour-show-stage { display: grid; flex: 1 1 0%; place-items: end center; min-height: 0; container-type: size; }
.tour-show-scene { display: flex; align-items: flex-end; justify-content: center; width: calc(var(--w) * 1em); height: calc(var(--h) * 1em); font-size: 11px; }
@supports (width: 1cqw) { .tour-show-scene { font-size: min(calc(96cqw / var(--w)), calc(100cqh / var(--h)), 17px); } }
```

The rest of the block:
- `.tour-show-note`: 7px under the stage, centred, `.6875rem`, semibold, `.12em`, uppercase, cream at 80%. `.tour-show-credit`: `.625rem`, normal weight and case, same colour; its link underlined with a visible focus ring.
- `.tour-show-words`: centred column, `gap: clamp(5px, 1.2vh, 14px)`, `padding-top: calc(clamp(5px, 1.2vh, 14px) + clamp(0px, 1vh, 12px))`.
- `.tour-show-title`: `clamp(1.5rem, 4.4vh, 2.625rem)`, semibold, tight. `.tour-show-summary`: `clamp(.9375rem, 2vh, 1.125rem)`, cream at 84%.
- `.tour-show-features`: two columns, `max-width: 660px`, `column-gap: 28px`, `row-gap: clamp(6px, 1.3vh, 14px)`, `clamp(.84375rem, 1.8vh, 1rem)`; each check in a 20px round cream tint at 18%.
- Premium note inside `.tour-show-words`: cream text, cream border at 32%, ink fill at 34%, `max-width: 660px`, `clamp(.72rem, 1.45vh, .8125rem)`.
- `@media (max-height: 759px)`: summary hidden; feature `row-gap: 5px`; title `1.5rem`; tighter Premium note.
- Cards and art: ported from the mock (`.mc-card`, `.mc-art`, `.c-*`).

Move `web/art.blade.php` with `git mv`, then remove the other `web/*` files and `window.blade.php` with `git rm`, naming each file. If a safety check refuses, stop and ask; do not remove them another way.

- [ ] **Step 6: Draw the four joiner cards; stub the host's four**

From the mock's `cards.find`, `.book`, `.day` and `.map`, which carry the exact words and made-up data. Rules the mock leaves to the page:
- Put whitespace between elements that hold separate words, so the card's text reads with its spaces.
- `.day`: the 49 squares of `screens/joiner-day.blade.php` as `span.tour-show-code`'s children.
- `.map`: the `<img>` as in `screens/joiner-map.blade.php` (`alt=""`, `loading="lazy"`, 523×900); the same credit in the caption slot; 82 from `count(\App\Support\Provinces::keys())`; the legend's swatches use `var(--map-1)` to `var(--map-5)`.

Each host stub is the frame with the right `name` and `size`, holding a `tour-show-card is-{key}` with one heading: "Trail Crew", "Ridge Traverse", "Ridge Traverse", "Island Weekend".

- [ ] **Step 7: Run the tests**

Run: Pint (`vendor/bin/pint --dirty`), `php artisan test --filter=SignupTourTest`, build, Dusk `--filter SignupTourFlowTest`.
Expected: all PASS, including the older phone tests.

- [ ] **Step 8: Look at it**

With Playwright on `https://terra.test/register` (signed out): screenshot all four joiner steps at 1440×900, and Book at 1366×650, into the workspace; compare with `cards-joiner.png`. Check by eye that nothing looks clickable and no label or number differs from the app.

- [ ] **Step 9: Commit**

```bash
git add resources tests
git commit -m "feat: show the wide sign-up tour as words on the photo with one card per step"
```

---

### Task 2: The host's four cards

**Files:**
- Modify: `signup-tour/showcase/{host-page,host-post,host-seats,host-run}.blade.php`, `resources/css/app.css`
- Test: `tests/Feature/SignupTourTest.php`

**Interfaces:** Consumes Task 1's frame, art, sizes and `tour-show-` classes. Produces nothing new.

- [ ] **Step 1: Write the failing tests**

Add four rows to the `writes each card in the app's own words` dataset:

```php
'page' => ['host', 'page', ['TC', 'Trail Crew', '@yourname · Benguet', 'Small groups, early starts', 'Beginner friendly · Sunrise chasers · Small groups', 'Trips led', 'Followers', 'Rating']],
'post' => ['host', 'post', ['Ridge Traverse', 'PHP 1,800', 'per person', '1. Ridge Trail', '2. Twin Falls', 'Trail · 1,900 m · 11 km · Major climb', '13 Mar · 20 Mar · 3 Apr']],
'seats' => ['host', 'seats', ['Ridge Traverse', '12 of 12 booked · Full', 'Followers first for 3 days', 'A seat opened on Ridge Traverse']],
'run' => ['host', 'run', ['Island Weekend', 'Sat 20 Mar · 3 bookings', 'Ana S.', 'Fully paid', 'Ben R.', 'New proof', 'Carlo D.', 'Part paid']],
```

and:

```php
it('draws a full departure as twelve filled seats', function () {
    expect(tourXPath(Volt::test('pages.auth.register')->set('role', 'host')->html())
        ->query("//*[@data-tour='panel']//*[contains(@class, 'tour-show-seats')]/*")->length)->toBe(12);
});
```

- [ ] **Step 2: See them fail** — `php artisan test --filter=SignupTourTest` → the five new cases FAIL on the stubs.

- [ ] **Step 3: Draw the four cards** from the mock's `cards.page`, `.post`, `.seats` and `.run`. Blade needs the handle written `@@yourname`. From the app's constants: the cover and tagline colours from `Accents::PALETTE['terra']`; the vibes as `Vibes::resolve(['beginner', 'sunrise', 'small_groups'])` joined with " · "; "Major climb" from `HikeGrades::band(7)`; "Followers first for 3 days" from `Visibility::CATALOG[Visibility::FOLLOWERS]` and `Visibility::WINDOWS['3d'][1]`. The twelve seats are `.tour-show-seats`' children.

- [ ] **Step 4: Run the tests** — Pint, `php artisan test --filter=SignupTourTest`, build, Dusk `--filter SignupTourFlowTest`. Expected: all PASS. A `CUT_OFF` failure means the card does not fit its `[w, h]`: change the card, or its size, not the check.

- [ ] **Step 5: Look at all four** at 1440×900, and Post at 1366×650, against `cards-host.png`.

- [ ] **Step 6: Run the other tests that open the sign-up page**

Run: `php artisan test tests/Feature/{TabBarTest,SocialAuthTest,HomePageTest,FreeWordingTest,RoleSignupTest,PremiumTest}.php tests/Feature/Auth/RegistrationTest.php`, then Dusk `--filter 'SignUpFlowTest|MobileNavTest|SystemAuditTest|ContrastAuditTest'`.
Expected: all PASS; the system audit lists no finding about the sign-up tour.

- [ ] **Step 7: Commit** — `git add resources tests && git commit -m "feat: draw the host's cards in the wide sign-up tour"`

---

After Task 2: the final whole-branch review, one fix pass, then a `docs:` commit that marks the spec built, and push.

# Home Feature Sections and Phone Sign-up on the Photo: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The home hero links to what joiners and hosts get, the home page shows everything each account does, and the phone sign-up's features sit on the photo with the wide tour's cards.

**Architecture:** One Blade component, `x-home.steps`, draws a side's four steps twice from `SignupTour::STEPS`: four columns from 1024px, and tabs below it (a small `stepTabs` Alpine component that the phone sign-up's `signupIntro` builds on). The tabs and the phone sign-up reuse the wide tour's `signup-tour.showcase.*` cards, sized by new CSS with a fallback for browsers without container units.

**Tech Stack:** Laravel 12, Livewire 3 + Volt, Alpine (bundled with Livewire), Tailwind 3.4, Vite, Pest 3, Dusk.

**Spec:** `docs/superpowers/specs/2026-12-01-home-and-phone-features-design.md`

Mock-ups to match: `mock.js`, `hero.js` and their shots in the git-ignored `.superpowers/sdd/2026-12-01-home-and-phone-features/`.

## Global Constraints

- Work on `master`; no branches or worktrees. One commit per task with the given message: Conventional Commits, no AI attribution. Push only after the final review.
- No new features, feature wording, photos or libraries. The only new words: "What joiners get", "What hosts get", "For joiners · Your Philippines", "For hosts", "With a joiner account", "With a host account".
- Feature words, titles, summaries, icons and Premium notes come only from `App\Support\SignupTour::STEPS`.
- A Premium note shows wherever its step's whole list shows. A card has nothing worded or shaped like a control, and is tagged "Example".
- Links and tabs are at least 44px tall; the hero links are 46px below `md` and 48px from `md`.
- Four columns from 1024px (`lg`), tabs below. The two sections are `#joiners` and `#hosts`.
- Words on a photo pass WCAG AA. Only Chrome is tested.
- PHP: `export PATH="/Users/danielsalipot/Library/Application Support/Herd/bin:$PATH"`; `vendor/bin/pint --dirty` before each commit.
- Build before every browser run: `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$PATH" && npm run build`.
- Browser tests: `.superpowers/sdd/dusk.sh <out-file> --filter '<regex>'`, never two at once. First, `pgrep -fl "chromedriver|artisan serve|artisan dusk"` prints nothing and there is no `.env.backup`. A pass is an out-file ending `exit 0`; afterwards `grep -E '^APP_(ENV|URL)=' .env` shows `local` and `https://terra.test`.

## Review Focus

- A signed-in visitor presses Follow on a host card while a home tab is picked, which re-renders the page: the picked step stays and the tabs still work. (Task 2)
- A 320px-wide phone: each hero link stays under its own button, tab words are not clipped, and nothing scrolls sideways. (Tasks 1, 2, 3)
- iOS 15 Safari, which has no container units: every card stays inside its stage and nothing overlaps, on the home page and the phone sign-up. (Tasks 2, 3)
- A 20px default text size on the phone sign-up: nothing overlaps and Register Now stays in reach. (Task 3)
- A phone held sideways (667×375): the sign-up's first screen may scroll, but nothing overlaps and Register Now stays in reach. (Task 3)

---

### Task 1: Hero links to the two sections

**Files:**
- Modify: `resources/views/home/hero.blade.php` (the `hero-cta` block), `resources/views/home/places-and-map.blade.php` (the map `<section>`), `resources/views/livewire/home.blade.php` (the root `<div>` and the hosting `<section>`), `resources/css/app.css`
- Modify: `tests/DuskTestCase.php`, `tests/Browser/SignupTourFlowTest.php` (move `onScreen`)
- Test: `tests/Feature/HomePageTest.php`; create `tests/Browser/HomeFeaturesTest.php`

**Interfaces:**
- Produces: `section#joiners` (keeps `dusk="home-map"`) and `section#hosts`, both `scroll-mt-20`; hero links `dusk="hero-joiners"` and `dusk="hero-hosts"`; `protected function onScreen(Browser $browser, int $width, int $height, bool $phone, Closure $check): void` on `Tests\DuskTestCase`.

- [ ] **Step 1: Move `onScreen`**, unchanged with its doc comment, from `SignupTourFlowTest` to `DuskTestCase` as `protected`.

- [ ] **Step 2: Write the failing page tests** in `HomePageTest.php`:

```php
it('offers a guest what each account gets, beside its sign-up button', function () {
    expect(homeHero($this->get('/')->assertOk()->getContent()))
        ->toContain('href="#joiners"')->toContain('What joiners get')
        ->toContain('href="#hosts"')->toContain('What hosts get');
});

it('offers a signed-in host only what hosts get', function () {
    $this->actingAs(homeHost());

    expect(homeHero($this->get('/')->assertOk()->getContent()))
        ->toContain('href="#hosts"')->not->toContain('href="#joiners"');
});

it('has a section for each hero link to land on', function (?string $role, array $there, array $gone) {
    if ($role) {
        $this->actingAs($role === 'host' ? homeHost() : User::factory()->create(['role' => $role]));
    }

    $page = $this->get('/')->assertOk();

    foreach ($there as $id) {
        $page->assertSee("id=\"{$id}\"", false);
    }
    foreach ($gone as $id) {
        $page->assertDontSee("id=\"{$id}\"", false);
    }
})->with([
    'a guest' => [null, ['joiners', 'hosts'], []],
    'a host' => ['host', ['joiners', 'hosts'], []],
    'a joiner' => ['joiner', ['joiners'], ['hosts']],
]);
```

Also: in "keeps both off the hero for a joiner…" add `->not->toContain('href="#joiners"')->not->toContain('href="#hosts"')`, and delete the two `->assertDontSee('id="host"', false)` lines (the dataset replaces them).

- [ ] **Step 3: See them fail.** `php artisan test tests/Feature/HomePageTest.php` → the new tests FAIL for want of `href="#joiners"` and `id="joiners"`.

- [ ] **Step 4: Write the browser tests** in `HomeFeaturesTest` (`use DatabaseTruncation`):
  - `test_the_hero_s_buttons_and_links_sit_above_the_bottom_bar`: 375×667 and 360×780, phone. All four `[dusk=hero-cta] a` have `getBoundingClientRect().bottom <=` the top of `[data-tabbar]` and `offsetHeight >= 44`.
  - `test_each_hero_link_lands_on_its_section`: 1440×900 and 390×844. For `joiners` and `hosts`: visit `/`, click `@hero-{id}`, `waitUntil("Math.abs(document.getElementById('{id}').getBoundingClientRect().top - 80) <= 2")`.
  - `test_the_page_glides_only_for_visitors_who_have_not_asked_for_less_motion`: `getComputedStyle(document.documentElement).scrollBehavior` is `smooth`. With CDP `Emulation.setEmulatedMedia` `prefers-reduced-motion: reduce` and a fresh visit it is `auto`. Reset the media afterwards.
  - `test_on_the_narrowest_phone_each_link_stays_under_its_button`: 320×568. For each link, with `button = link.previousElementSibling`: the link's top is 0–16px under the button's bottom, `|left difference| + |width difference| <= 2`, and `scrollWidth <= clientWidth + 1`. The page doesn't scroll sideways.

- [ ] **Step 5: Implement.**
  - `hero.blade.php`: each button gets a column wrapper (`flex flex-1 basis-36 flex-col gap-2 md:min-w-[13rem] md:flex-none md:gap-2.5`) holding the button, now `w-full` without its own `flex-1 basis-36 md:min-w-[13rem] md:flex-none`, then its link. A guest gets two pairs: "Create an account" with `href="#joiners" dusk="hero-joiners"` "What joiners get", and "Host your Trips" with `href="#hosts" dusk="hero-hosts"` "What hosts get". A signed-in host gets one: "Create a trip" with the hosts link. Link classes: `inline-flex min-h-[46px] w-full items-center justify-center gap-1.5 whitespace-nowrap rounded-full border border-cream/60 bg-ink/55 px-2 text-[13.5px] font-semibold text-cream backdrop-blur transition hover:bg-ink/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-cream md:min-h-[48px] md:gap-2 md:text-[15px]`, each ending in a 16px down chevron (`aria-hidden`). The block's `mt-8 md:mt-14` becomes `mt-[18px] md:mt-14`. The comment above says the links lead further down the page.
  - The map section gets `id="joiners"`; the hosting section gets `id="hosts"` for guests and hosts alike, in place of `@unless($hostViewer) id="host" @endunless`. Both get `scroll-mt-20`.
  - The home root gets `data-home`, and `app.css` gets, with a comment: `@media (prefers-reduced-motion: no-preference) { html:has([data-home]) { scroll-behavior: smooth; } }`

- [ ] **Step 6: Run** `php artisan test tests/Feature/HomePageTest.php`, build, Dusk `--filter 'HomeFeaturesTest|test_the_tour_stays_clear_of_the_logo'`. Expected: all PASS.
- [ ] **Step 7: Measure the hero.** Run `.superpowers/sdd/tools/photo-contrast.js` with Playwright `browser_run_code_unsafe` (`filename`). Expected: every home line passes, the new links among them. The only failure on log-in is the logo's ".ph".
- [ ] **Step 8: Commit** `feat: link the home hero to what joiners and hosts get`

---

### Task 2: What each account does, on the home page

**Files:**
- Create: `resources/views/components/home/steps.blade.php`, `resources/views/home/hosting.blade.php`, `resources/js/step-tabs.js`, `tests/Browser/Concerns/ChecksPhotoPages.php`
- Modify: `resources/views/home/places-and-map.blade.php`, `resources/views/livewire/home.blade.php`, `resources/js/app.js`, `resources/js/signup-tour.js`, `resources/css/app.css`, `tests/Browser/SignupTourFlowTest.php`
- Test: `tests/Feature/HomePageTest.php`, `tests/Browser/HomeFeaturesTest.php`

**Interfaces:**
- Consumes: Task 1's `section#joiners`, `section#hosts`, `onScreen`.
- Produces:
  - `<x-home.steps role="joiner|host" />`: root `[data-home-steps="{role}"]`; wide items `[data-home-step="{key}"]`; tabs `id="home-tab-{role}-{key}"` `dusk="home-tab-{key}"` `aria-controls="home-step-{role}-{key}"`; panels `id="home-step-{role}-{key}"` `data-home-panel="{key}"` `dusk="home-panel-{key}"`; each step's title is an `h4`.
  - `stepTabs(count)`, exported by `step-tabs.js`: `{ step: 0, count, pick(index), go(index) }`. `pick` wraps round; `go` also focuses that `[role=tab]` in `this.$root`.
  - CSS `.tour-checks` (ticks in circles, as `.tour-show-features` draws them) and `.tour-checks + [data-tour-premium]` (the boxed Premium note).
  - Trait `Tests\Browser\Concerns\ChecksPhotoPages`: `protected const NO_CONTAINER_UNITS` (moved here) and `protected function worstCaseOverPhoto(Browser $browser, string $holder): array` returning `['checked' => int, 'failures' => list<string>]`. It is today's `WORST_CASE` script with `$holder` passed in: the element that holds the photo and its `[data-photo-veil]`. The holder's own background lies under the photo and is not counted.

- [ ] **Step 1: Write the failing page tests** in `HomePageTest.php` (add `use App\Support\SignupTour;`):

```php
function homeXPath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();

    return new DOMXPath($dom);
}

/** @return array<string, list<string>> step title => features, in one layout of one account's steps */
function homeSteps(string $html, string $role, string $layout): array
{
    $xpath = homeXPath($html);
    $steps = [];

    foreach ($xpath->query("//*[@data-home-steps='{$role}']//*[@{$layout}]") as $step) {
        $steps[trim($xpath->query('.//h4', $step)->item(0)->textContent)] = array_map(
            fn (DOMNode $item) => trim($item->textContent),
            iterator_to_array($xpath->query('.//ul[@data-tour-features]/li', $step)),
        );
    }

    return $steps;
}

it('shows everything each account does, in both layouts, from the sign-up tour\'s list', function () {
    $html = $this->get('/')->assertOk()->getContent();

    foreach (['joiner', 'host'] as $role) {
        $tour = array_column(SignupTour::STEPS[$role], 'features', 'title');

        expect(homeSteps($html, $role, 'data-home-step'))->toBe($tour)
            ->and(homeSteps($html, $role, 'data-home-panel'))->toBe($tour);
    }
});

it('keeps each Premium note with its own step', function () {
    $xpath = homeXPath($this->get('/')->assertOk()->getContent());

    foreach (['data-home-step', 'data-home-panel'] as $layout) {
        $keys = array_map(fn (DOMElement $step) => $step->getAttribute($layout),
            iterator_to_array($xpath->query("//*[@{$layout}][.//*[@data-tour-premium]]")));

        expect($keys)->toBe(['map', 'post']);
    }
});

it('heads each account\'s part in its own words', function () {
    $this->get('/')->assertOk()
        ->assertSeeText('For joiners · Your Philippines')->assertSeeText('With a joiner account')
        ->assertSeeText('For hosts')->assertSeeText('With a host account');
});
```

Also: add `->assertSee('data-home-steps="joiner"', false)->assertDontSee('data-home-steps="host"', false)` to "keeps the hosting pitch away from a joiner…", and `->assertSee('data-home-steps="host"', false)` to "offers a host their next trip instead…". Rename "tells organisers they can host for free, shows how, and sends them to host registration" to drop "shows how", and swap its three numbered-step lines for `->assertDontSeeText('Welcome your guests')->assertDontSeeText('Create your host account')`.

- [ ] **Step 2: See them fail.** `php artisan test tests/Feature/HomePageTest.php` → FAIL: no `data-home-steps`, and "Welcome your guests" is still there.
- [ ] **Step 3: Share the photo checks.** Move `WORST_CASE` and `NO_CONTAINER_UNITS` into the trait; `SignupTourFlowTest` uses it with `worstCaseOverPhoto($browser, '[data-photo-panel]')`. Run Dusk `--filter 'test_the_side_panel_reads_clearly|test_without_container_units_the_cards_still_fit'`. Expected: PASS.

- [ ] **Step 4: Write the browser tests** in `HomeFeaturesTest` (`use ChecksPhotoPages`). "Shown panels" of a side means its `[data-home-panel]`s with client rects.
  - `test_wide_screens_show_all_four_steps_at_once`: 1440×900 and 1024×650. Each side has four visible `[data-home-step]` with equal tops (±1), no visible tablist, and none with `scrollWidth > clientWidth + 1`; the visible `#hosts .tour-show-card` lies inside `#hosts`; no sideways scroll.
  - `test_narrow_screens_show_the_steps_as_tabs`: 390×844 and 820×1180. No `[data-home-step]` is visible and every tab is at least 44px. Each tab of each side shows only its panel; that panel's `.tour-show-card` lies inside its `.tour-show-stage` (±1) with no sideways scroll. On the joiner side, `{arrow_right}` from Book focuses and shows Trip day, and `{end}` and `{home}` reach the ends.
  - `test_on_the_narrowest_phone_the_tabs_fit`: 320×568. Every home tab has `scrollWidth <= clientWidth + 1`; no sideways scroll after each.
  - `test_following_a_host_keeps_the_picked_step`: a host with a handle, a `HostProfile` and one `Trip::factory()->published()`, and a joiner logged in. At 390×844 pick Book, click `card-follow-{host id}` by script, wait for its `aria-pressed` to be `true`, pause 300ms. Book is still selected and the only shown panel; Trip day still opens. `logout()` at the end.
  - `test_without_container_units_the_home_cards_still_fit`: 360×780 phone on every tab, and 1440×900 for the host card. After `NO_CONTAINER_UNITS` (it dropped more than 0 rules), each shown card is inside its stage, its stage inside its section, and nothing scrolls sideways.
  - `test_the_host_section_reads_clearly_whatever_the_photo_behind_it`: 1440×900, and 390×844 on each host tab. `worstCaseOverPhoto($browser, '#hosts [data-over-photo]')` has `checked >= 10` and no failures.

  Build and run Dusk `--filter HomeFeaturesTest`. Expected: the six new tests FAIL (there are no steps yet).

- [ ] **Step 5: The tab script.** Write `step-tabs.js`, register it in `app.js` as `stepTabs`, and have `signupIntro` start with `...stepTabs(count)` in place of its own `step`, `count`, `pick` and `go`.

- [ ] **Step 6: `x-home.steps`.** Text takes the section's cream.
  - Root: `mt-9 border-t border-cream/20 pt-8 md:mt-11`. An `h3` "With a {role} account", centred below `lg`, left from `lg`.
  - Wide: a `ul` `hidden grid-cols-4 divide-x divide-cream/20 lg:grid`. Each column (`px-5`, first `pl-0`, last `pr-0`) has a 42px rounded tile (`bg-cream/[.14]`) with the step's 21px icon (`aria-hidden`), the `h4` title (19px semibold), the summary (13.5px, `cream/80`), and `x-signup-tour.features` at `text-sm` with `list-class="tour-checks space-y-2.5"`.
  - Below `lg`: a `lg:hidden` block with `x-data="stepTabs(4)"` and `wire:ignore` (comment: nothing in it follows Livewire, and a Follow elsewhere on the page re-renders Home). A `role="tablist"` named "With a {role} account": four columns, a `cream/20` line under, arrows, Home and End calling `go`. Tabs follow the phone sign-up's attributes (`aria-selected`, roving `tabindex`, `x-bind`): at least 44px, one line, 13.5px semibold `cream/80` (13px below 360px), a 2.5px underline that turns cream when picked. Panels (`x-show`, `x-cloak` after the first, `tabindex="0"`, cream focus ring) hold the card `signup-tour.showcase.{role}-{key}`, the `h4` title (23px), the summary (14px `cream/80`), and the features, left-aligned `text-sm` with `tour-checks`.

- [ ] **Step 7: The two sections.**
  - `places-and-map.blade.php`: the section's `px-6` becomes `px-3 md:px-6`. Today's pine grid splits into a pine box (`overflow-hidden rounded-[26px] bg-pine px-5 py-8 text-cream md:rounded-[32px] md:px-14 md:py-12`) holding the same two-column grid, then `<x-home.steps role="joiner" />`. The eyebrow becomes "For joiners · Your Philippines".
  - Move the hosting block of `home.blade.php`, with its `@php` and `@if`, into `home/hosting.blade.php` and `@include` it. The section: `id="hosts"`, `dusk="home-hosting"`, `aria-labelledby="hosting-title"`, `mx-auto mt-16 max-w-7xl scroll-mt-20 px-3 md:mt-24 md:px-6`. Inside, the holder: `data-over-photo`, `relative isolate overflow-hidden rounded-[26px] bg-pine px-5 py-8 text-cream md:rounded-[32px] md:px-14 md:py-12`; first `images/stock/pulag-climb.jpg` (`alt=""`, lazy, `absolute inset-0 -z-20 h-full w-full object-cover object-[48%_65%]`) and a `data-photo-veil` (`aria-hidden`, `absolute inset-0 -z-10 bg-ink/[.76]`). Then a head grid (`lg:grid-cols-[1.1fr_.9fr]`, centred below `lg`): the eyebrow "For hosts" (13px bold, spaced capitals, `cream/80`), `h2#hosting-title` with today's guest or host heading, today's line (`cream/90`), today's button and counts (`cream/80`, cream bold numbers, keeping `data-count`); beside them `<div class="home-showcase hidden lg:block"><x-signup-tour.showcase.host-page /></div>`. Last, `<x-home.steps role="host" />`. The numbered points are not carried over.

- [ ] **Step 8: CSS.** Add `.tour-checks li > svg` to the existing `.tour-show-features li > svg` rule. Give `.tour-checks + [data-tour-premium]` `margin-top: 12px; padding: 9px 12px; border: 1px solid rgba(247,244,236,.32); border-radius: 12px; background: rgba(31,28,21,.34); font-size: .78125rem; line-height: 1.45; text-align: left`. Then, exactly (the specificity matters, since the wide tour's own container rule is weaker than these):

```css
/* ── home's feature steps (components/home/steps) and the hosts' card (home/hosting) ──
   The wide tour's cards at a set height. Without container units (Safari before 16) their letters follow the screen's
   width, and the stage takes the card's height. */
[data-home-steps] .tour-show-stage, .home-showcase .tour-show-stage { flex: none; min-height: 0; }
[data-home-steps] .tour-show-scene, .home-showcase .tour-show-scene { font-size: min(10.5px, calc((100vw - 88px) / 31)); }
@supports (width: 1cqw) {
    [data-home-steps] .tour-show-stage { height: 15rem; }
    @media (min-width: 640px) { [data-home-steps] .tour-show-stage { height: 18rem; } }
    .home-showcase .tour-show-stage { height: 20rem; }
    [data-home-steps] .tour-show-scene, .home-showcase .tour-show-scene { font-size: min(calc(96cqw / var(--w)), calc(100cqh / var(--h)), 17px); }
}
```

- [ ] **Step 9: Run** Pint; `php artisan test tests/Feature/{HomePageTest,YourPhilippinesTest,BrandTest,FreeWordingTest,PremiumTest,TabBarTest,SignupTourTest}.php`; build; Dusk `--filter 'HomeFeaturesTest|SignupTourFlowTest|ContrastAuditTest|SystemAuditTest|MobileNavTest|BrandTest'`. Expected: all PASS; the system audit lists only its 8 older findings.
- [ ] **Step 10: Look** at both sections at 1440×900 and 390×844 beside the mock-ups `home-grid-*-desktop.png` and `home-tabs-*-phone.png`.
- [ ] **Step 11: Commit** `feat: show what each account does on the home page`

---

### Task 3: Phone sign-up on the photo

**Files:**
- Modify: `resources/views/components/signup-tour/{intro,tray,role-switch}.blade.php`, `resources/css/app.css`
- Remove (approved in the spec): `frame.blade.php` and the eight files in `screens/`, under `resources/views/components/signup-tour/`
- Test: `tests/Feature/SignupTourTest.php`, `tests/Browser/SignupTourFlowTest.php`, `tests/Browser/ContrastAuditTest.php`

**Interfaces:**
- Consumes: `ChecksPhotoPages` (`worstCaseOverPhoto`, `NO_CONTAINER_UNITS`), `signupIntro` on `stepTabs`, `.tour-checks`.
- Produces: `x-signup-tour.role-switch` prop `onPhoto` (bool, default `false`).

- [ ] **Step 1: Change the page tests** in `SignupTourTest.php`:
  - "draws each step as an example picture…" loops over `['panel', 'cards']`, then expects `//*[@data-tour='trays']//figure` to have length 0.
  - "adds no new picture, and credits the example map…" loops the map over `['panel', 'cards']`.
  - "shows each step on the first screen with its one line and a button…" takes `JOINER_TOUR` or `HOST_TOUR` in its dataset, and swaps the "no `ul[@data-tour-features]`" expectation for `expect(tourLists($html, 'cards'))->toBe($tour)`.
  - Add:

```php
it('puts the phone\'s first screen on the photo, under a flat shade', function () {
    $xpath = tourXPath($this->get('/register')->assertOk()->getContent());

    expect($xpath->query("//*[@data-signup-intro]/img[contains(@src, 'images/stock/pulag-climb.jpg')]")->length)->toBe(1)
        ->and($xpath->query('//*[@data-signup-intro]/*[@data-photo-veil]')->length)->toBe(1);
});
```

- [ ] **Step 2: See them fail.** `php artisan test tests/Feature/SignupTourTest.php` → FAIL: the trays still hold figures, the cards list nothing, and there is no photo.

- [ ] **Step 3: Change the browser tests** in `SignupTourFlowTest.php`. Add:

```php
/** The shown step on the phone's first screen: what is cut off or overlapping, and what of it shows. */
private const INTRO_LAYOUT = <<<'JS'
const panel = [...document.querySelectorAll('[data-tour=cards] [role=tabpanel]')].find((el) => el.getClientRects().length);
const box = (el) => el.getBoundingClientRect();
const bad = [];
const [stage, card] = ['.tour-show-stage', '.tour-show-card'].map((s) => box(panel.querySelector(s)));
if (card.left < stage.left - 1 || card.right > stage.right + 1 || card.top < stage.top - 1 || card.bottom > stage.bottom + 1) bad.push('the card outside its stage');
let floor = box(document.querySelector('[data-signup-intro] [role=tablist]')).bottom;
for (const selector of ['.tour-show-stage', '.tour-show-note', '[data-tour-title]', '[data-tour-summary]', '[data-tour-features]', '[data-tour-premium]', 'button']) {
    const el = panel.querySelector(selector);
    if (!el || !el.getClientRects().length) continue;
    if (box(el).top < floor - 1) bad.push(`${selector} overlaps what is above it`);
    floor = box(el).bottom;
}
if (document.documentElement.scrollWidth > document.documentElement.clientWidth) bad.push('scrolls sideways');
const shows = (s) => !!panel.querySelector(s)?.getClientRects().length;
return {
    bad,
    underFoot: floor > box(document.querySelector('[data-intro-foot]')).top + 1,
    listed: [...panel.querySelectorAll('[data-tour-features] li')].filter((li) => li.getClientRects().length).length,
    summary: shows('[data-tour-summary]'),
    button: shows('button'),
};
JS;
```

  - `test_every_step_s_first_screen_fits_with_register_now_in_sight`: sizes 390×844, 376×900, 375×760, 375×700, 375×667, 375×548, 360×560. Every step: the first screen is at most the height + 1, Register Now is in sight, `bad` is `[]`, `underFoot` is false. `listed` is `height >= 760 ? (count <= 4 ? count : 3) : 0`; `summary` is `700 <= height < 760`; `button` is `!(height >= 760 && count <= 4)`. When there is a button, `intro-more-{key}` is in sight. Tabs, that button and Register Now are at least 44px.
  - Find shows its whole list on tall screens, so it has no button there. `test_the_card_opens_a_tray_with_all_the_step_s_features` runs at 375×700 and 375×667, where every step has one. `test_the_focus_moves_into_the_tray_on_a_slow_phone_too`, `test_a_window_widened_with_a_tray_open_closes_it` and `test_leaving_with_a_tray_open_leaves_nothing_locked` use `book` in place of `find`.
  - `test_a_phone_held_sideways_keeps_register_now_in_reach`: before opening the tray, `bad` is `[]` on every host step. The "list scrolls" assertion becomes: the tray body's bottom is at most the top of `tray-register-now-run` + 1.
  - `test_tabbing_from_the_choice_to_the_name_skips_the_pictures`: its phone case runs at 375×667.
  - `test_a_narrow_phone_never_scrolls_sideways`: every intro tab also has `scrollWidth <= clientWidth + 1`.
  - `test_both_phone_switches_show_the_chosen_side_even_without_has`: the first screen's switch fills cream `rgb(247, 244, 236)`; the form's stays pine `rgb(44, 56, 38)`.
  - New `test_the_first_screen_reads_clearly_whatever_the_photo_behind_it`: 390×844 and 375×667, every step of both sides: `worstCaseOverPhoto($browser, '[data-signup-intro]')` has `checked >= 8` and no failures.
  - New `test_without_container_units_the_first_screen_still_fits`: 375×667 and 360×560, every step: after `NO_CONTAINER_UNITS` (more than 0 dropped), `bad` is `[]`.
  - New `test_a_larger_text_size_never_cuts_the_first_screen`: 375×667 with the root font size 20px, every step: `bad` is `[]` and Register Now is in sight.

  And in `ContrastAuditTest::PROBE`, keep each picture's element with its box, and inside a `[role=dialog]` count only the pictures that dialog holds, with the comment "the tray lies over the first screen's photo, which is not behind its words". Without this the tray's words would all be skipped and the audit's canary would fail.

- [ ] **Step 4: See them fail.** Build, Dusk `--filter SignupTourFlowTest`. Expected: every test that reads the new layout FAILS, since today's first screen has no `.tour-show-card`; the wide tests pass.

- [ ] **Step 5: `intro.blade.php`.**
  - The section: `data-over-photo` added; classes `signup-intro relative isolate flex w-full flex-col text-cream lg:hidden`. Its first children: the photo (`alt=""`, `absolute inset-0 -z-20 h-full w-full object-cover object-[48%_65%]`) and a `data-photo-veil` (`aria-hidden`, `absolute inset-0 -z-10 bg-ink/75`). The rest moves into `mx-auto flex w-full max-w-md flex-1 flex-col px-4 pt-2.5`.
  - Wordmark `tone="dark" size="sm"`; the line `text-cream/85`; the switch gets `on-photo`.
  - Tabs: the tinted icon squares go (`$tints` stays for the trays). Tablist: four columns with a `cream/20` line under. Tab: `-mb-px min-h-[44px] whitespace-nowrap border-b-[2.5px] border-transparent px-0.5 text-[13.5px] font-semibold text-cream/80 aria-selected:border-cream aria-selected:text-cream focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-cream [@media(max-width:359px)]:text-[13px]`.
  - Panels lose the card box (`rounded-3xl border border-ink/10 bg-surface px-3.5 py-3`) and keep their layout and the raised caption link. In order: the card `signup-tour.showcase.{role}-{key}`; the title (`mt-3 text-[27px] font-semibold leading-[1.15] tracking-tight [@media(max-height:699px)]:mt-2 [@media(max-height:699px)]:text-[21px]`); the summary, shown only by `[@media(min-height:700px)_and_(max-height:759px)]:block` (`mt-1 text-sm text-cream/85`); `x-signup-tour.features` with `list-class="tour-checks space-y-2.5"` and wrapper `mt-3 hidden w-full max-w-[20.5rem] text-left text-[14.5px] leading-snug [@media(min-height:760px)]:block`, which for more than four features also has `[&_li:nth-child(n+4)]:hidden [&_[data-tour-premium]]:hidden`; and today's button with its overlay, outlined in cream, which for four or fewer features adds `[@media(min-height:760px)]:hidden`.
  - The dots go. The foot's fade becomes `from-ink/90 from-60% to-ink/0`; its log-in line is `text-cream/85` with a cream link. The top comment describes the new screen.
- [ ] **Step 6: The switch, the tray, the old drawings.**
  - `role-switch`: add `'onPhoto' => false`. On the photo: the pill is `max-lg:border-cream/30 max-lg:bg-ink/30`; each half is `max-lg:text-cream max-lg:peer-checked:bg-cream max-lg:peer-checked:text-ink max-lg:peer-focus-visible:ring-cream max-lg:peer-focus-visible:ring-offset-0`; its icon takes the text colour. Otherwise it is as today.
  - `tray`: delete the picture block; the features' `mt-3` becomes `mt-1`.
  - Run this one command, then check `git grep -n "signup-tour.screens\|signup-tour.frame"` prints nothing:

```bash
git rm resources/views/components/signup-tour/frame.blade.php resources/views/components/signup-tour/screens/host-page.blade.php resources/views/components/signup-tour/screens/host-post.blade.php resources/views/components/signup-tour/screens/host-run.blade.php resources/views/components/signup-tour/screens/host-seats.blade.php resources/views/components/signup-tour/screens/joiner-book.blade.php resources/views/components/signup-tour/screens/joiner-day.blade.php resources/views/components/signup-tour/screens/joiner-find.blade.php resources/views/components/signup-tour/screens/joiner-map.blade.php
```

- [ ] **Step 7: CSS.** In `app.css`, the whole "sign-up's first screen" block (both `.signup-intro-drawing` rules go) becomes:

```css
/* ── sign-up's first screen (components/signup-tour/intro.blade.php) ─────────
   On the photo, at least the visible screen tall. svh leaves the browser's own bars out; a browser that doesn't know it
   keeps the line before. The step's card takes what its words leave, never under 9rem. Without container units (Safari
   before 16) its letters follow the screen's width, and the stage takes the card's height. */
.signup-intro { min-height: 100vh; min-height: 100svh; }
[data-signup-intro] .tour-show { width: 100%; }
[data-signup-intro] .tour-show-stage { flex: none; min-height: 0; }
[data-signup-intro] .tour-show-scene { font-size: min(10.5px, calc((100vw - 32px) / 31)); }
@supports (width: 1cqw) {
    [data-signup-intro] .tour-show { flex: 1 1 0%; max-height: 18rem; }
    [data-signup-intro] .tour-show-stage { flex: 1 1 0%; min-height: 9rem; }
    [data-signup-intro] .tour-show-scene { font-size: min(calc(96cqw / var(--w)), calc(100cqh / var(--h)), 17px); }
}

/* The shortest screens (an iPhone SE shows about 375x548 between Safari's bars, a small Android phone about 360x560):
   the foot closes up so the step's button stays above Register Now. */
@media (max-height: 659px) {
    [data-signup-intro] [data-intro-foot] { padding-top: 6px; padding-bottom: 6px; }
    [data-signup-intro] [data-intro-foot] p { margin-top: 2px; }
}
```

- [ ] **Step 8: Run** Pint; `php artisan test tests/Feature/{SignupTourTest,HomePageTest,RoleSignupTest,SocialAuthTest,TabBarTest,PremiumTest,FreeWordingTest}.php tests/Feature/Auth`; build; Dusk `--filter 'SignupTourFlowTest|SignUpFlowTest|ContrastAuditTest|SystemAuditTest|MobileNavTest'`. Expected: all PASS; the system audit lists only its 8 older findings. A failing fit is fixed in the layout, not in the check.
- [ ] **Step 9: Look** at 376×900, 375×667 and 375×548 beside the mock-ups `signup-A-*.png`.
- [ ] **Step 10: Commit** `feat: put the phone sign-up's features on the photo`

---

## After the tasks

1. One final review of the whole branch by a fresh reviewer, then one fix pass.
2. Mark the spec built ("2026-12-01. Approved and built the same day.").
3. Commit `docs: mark the home and phone features built` and push `master`.

# Sign-up Tour Phone Rows Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** On phones, replace the sign-up tour's swipe cards with four rows that open one at a time, so the Name box is on the first screen again.

**Architecture:** Each row is the browser's own `<details>` element, sharing a `name` per side so the browser closes the others, with `wire:ignore.self` so a Livewire redraw leaves the open one open. A small Alpine method keeps the tapped row's name on screen and covers browsers that ignore `name`. The rows reuse the catalog, drawn screens and features component; the swipe row, its dots and their script are removed.

**Tech Stack:** Laravel 12, Livewire 3.8.2 with Volt, Alpine (comes with Livewire), Tailwind 3.4, Vite, Pest 3, Laravel Dusk (Chrome 157).

**Spec:** `docs/superpowers/specs/2026-11-30-signup-tour-phone-rows-design.md`, which replaces the "Phones" part of `docs/superpowers/specs/2026-11-30-signup-tour-design.md`.

## Global Constraints

From the phone design, word for word:

- "On a 390×844 phone the Name box is on the first screen again, for both sides." "All four steps show at once, with no swiping." "Every feature, Premium note and drawn screen is still there, one tap away."
- "The wide-screen tour, the features and drawings, and the sign-up form stay as they are."
- "Tapping a row opens it: its drawn screen with the "Example" label, its features, and its Premium note if it has one. The map screen keeps its map credit. Tapping the row again closes it."
- "One row is open at a time. The tapped row's name stays on the screen, even when a row above it closes."
- "Switching sides shows that side's rows, all closed." "A sign-up the server rejects leaves the open row open, so the page does not jump." "Nothing moves by itself."
- Anti-goals: "A tap that opens a row and leaves its name off the screen." "A closed row whose one line promises more than the free plan gives."

From the sign-up tour design, which still applies:

- "Laravel 12, Livewire 3.8, Alpine, Tailwind 3.4. No new dependency, and no new photos."
- ""joinr.ph" is written this way. "Joiner" is used like "traveller" and never explained."
- Anti-goals: "A feature the app does not have." "A Premium part that reads as free." "A sign-up form that is hard to reach on a phone." "A drawn screen that looks like a real trip someone could book."

Project rules:

- No em-dashes in anything the sign-up page shows (`RoleSignupTest` checks).
- Commit subjects start with `feat:`, `fix:`, `chore:`, `docs:` or `build:`, short and lowercase, with no AI signature, attribution or co-author line. Commit on `master`; push only after the final review. No branches or worktrees.
- Run only the tests for what the task touches.

Running things, from the repo root:

- PHP: `export PATH="$HOME/Library/Application Support/Herd/bin:$PATH"` before `php artisan …` and `vendor/bin/pint --dirty`.
- Assets: after any change to JavaScript or Tailwind classes, and before Dusk or a look in the browser, `export PATH="$HOME/Library/Application Support/Herd/config/nvm/versions/node/v22.18.0/bin:$PATH" && npm run build` (the Homebrew node is broken).
- Dusk: `.superpowers/sdd/dusk.sh <out-file> --filter '<regex>'`, in the foreground with a 10-minute timeout. First check that `pgrep -fl "chromedriver|artisan serve|artisan dusk"` shows nothing and `.env.backup` does not exist. Tell the user `https://terra.test` errors while it runs. Afterwards check that `grep -E '^APP_(ENV|URL)=' .env` shows the local values again. The script's own exit code does not report failures: read for `exit 0` in the out-file.

## Review Focus

1. **Tapping a lower row while a tall row above is open, in a browser without scroll anchoring:** the tapped row's name stays on the screen. (Task 1)
2. **A sign-up the server rejects while a row is open:** the row stays open. (Task 1)
3. **A browser that ignores the rows' shared `name`** (Safari before 17.2): still only one row open. (Task 1)
4. **A 320px phone with any row open:** nothing scrolls sideways and nothing in the row is cut off. (Task 1)
5. **A keyboard user:** Enter opens a row, and the walk from the role choice to Name never lands inside a drawing, even with the map row open, where only its credit link can be reached. (Task 1)

---

### Task 1: Four rows on phones

**Files:**
- Modify: `app/Support/SignupTour.php`, `resources/views/livewire/pages/auth/register.blade.php`, `resources/js/signup-tour.js`, `resources/js/app.js`
- Rename and rewrite with `git mv`: `resources/views/components/signup-tour/strip.blade.php` to `resources/views/components/signup-tour/rows.blade.php`
- Create: `resources/views/components/icon/ticket.blade.php`, `resources/views/components/icon/share.blade.php`
- Test: `tests/Feature/SignupTourTest.php`, `tests/Browser/SignupTourFlowTest.php`, `tests/Browser/ContrastAuditTest.php`

**Interfaces:**
- Consumes: `SignupTour::STEPS`; `<x-signup-tour.features :step="$step" />`; the screens `signup-tour.screens.{role}-{key}`; in `SignupTourFlowTest`, `onScreen($browser, $width, $height, $phone, $check)`.
- Produces:
  - Each `SignupTour::STEPS` entry gains `summary: string` and `icon: string` (an `x-icon.*` name).
  - `<x-signup-tour.rows :role="$side" />`, in place of the strip.
  - Root: `data-tour="rows"`, `dusk="tour-rows"`, `wire:key="signup-tour-rows-{role}"`, `x-data="signupRows"`, `role="group"` named `What joiners can do` or `What hosts can do`, and `lg:hidden`.
  - Its direct children, one per step: `details` with `name="signup-tour-{role}"`, `data-tour-step="{key}"`, `dusk="tour-row-{key}"`, `wire:ignore.self` and `x-on:toggle="opened($el)"`. The `summary` holds `data-tour-title` and `data-tour-summary`.
  - JS: `export const signupRows = () => ({ opened(row) })`, registered as `signupRows` in place of `signupStrip`.

- [ ] **Step 1: Update the feature tests** in `tests/Feature/SignupTourTest.php`: every `'strip'` placement becomes `'rows'`. Add:

```php
// The one line on each closed row, from the phone design, in the steps' order.
const JOINER_LINES = ['Search trips and follow hosts', 'Reserve, pay your host, send proof', 'QR pass, group chat, calendar', 'Your latest trips on a map, to share'];

const HOST_LINES = ['Your link, photos and followers', 'Stops, prices and dates', 'Share links and a waitlist', 'Payments, check-in and chat'];

it('draws each side\'s rows closed, each with its one line, as a group of their own', function (string $role, array $lines) {
    $xpath = tourXPath(Volt::test('pages.auth.register')->set('role', $role)->html());
    $rows = $xpath->query("//*[@data-tour='rows']/details[@data-tour-step]");

    expect($rows->length)->toBe(4);

    foreach ($rows as $i => $row) {
        expect($row->hasAttribute('open'))->toBeFalse()
            ->and($row->getAttribute('name'))->toBe("signup-tour-{$role}")
            ->and(trim($xpath->query('./summary//*[@data-tour-summary]', $row)->item(0)->textContent))->toBe($lines[$i]);
    }
})->with([['joiner', JOINER_LINES], ['host', HOST_LINES]]);
```

- [ ] **Step 2: Run them to see them fail**

Run: `php artisan test tests/Feature/SignupTourTest.php`
Expected: FAIL. No `rows` placement is found.

- [ ] **Step 3: Rewrite the phone browser tests** in `tests/Browser/SignupTourFlowTest.php`. Delete `test_a_narrow_phone_never_scrolls_sideways`, `test_the_phone_tour_leaves_the_form_close`, `test_tabbing_from_the_choice_to_the_name_skips_the_pictures` and `test_on_a_phone_it_swipes_and_never_moves_by_itself`, and add:

```php
/** Taps a phone row by its name, and waits for it to open. */
private function tapRow(Browser $browser, string $key): Browser
{
    return $browser->click("[dusk=tour-row-{$key}] > summary")->waitFor("[dusk=tour-row-{$key}][open]");
}

/** @return list<string> the steps whose rows are open */
private function openRows(Browser $browser): array
{
    return $browser->script("return [...document.querySelectorAll('[data-tour=rows] > details[open]')].map((row) => row.dataset.tourStep)")[0];
}

public function test_the_closed_rows_keep_the_name_box_on_the_first_screen(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            foreach (['joiner', 'host'] as $role) {
                $browser->visit("/register?role={$role}")->waitFor('@tour-rows')->waitUntil('document.fonts.status === "loaded"');
                [$rows, $name] = $browser->script("return [document.querySelector('[dusk=tour-rows]').offsetHeight, document.querySelector('#name').getBoundingClientRect().bottom]")[0];

                $this->assertSame([], $this->openRows($browser), "{$role}: the rows start closed");
                $this->assertLessThanOrEqual(260, $rows, "{$role}: the closed rows are too tall");
                $this->assertLessThanOrEqual(844, $name, "{$role}: the Name box is below the first screen");
            }
        });
    });
}

public function test_a_tap_keeps_one_row_open_and_its_name_on_screen(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            $browser->visit('/register')->waitFor('@tour-rows')->assertMissing('@tour-tab-find')->pause(7000);
            $this->assertSame([], $this->openRows($browser), 'nothing opens by itself');

            $this->tapRow($browser, 'book');
            // As in a browser without scroll anchoring, stop this one holding the page still. Then tap the next row with its
            // name at the top of the screen, so the row closing above would carry the name off it. The room added below
            // stops the page pulling its scroll back, which would hide the fault.
            $browser->script("document.documentElement.style.overflowAnchor = 'none'; document.body.style.paddingBottom = '100vh'; document.querySelector('[dusk=tour-row-day]').scrollIntoView({ block: 'start' }); document.querySelector('[dusk=tour-row-day] > summary').click()");
            $browser->waitUntil("(() => { const name = document.querySelector('[dusk=tour-row-day] > summary').getBoundingClientRect(); return name.top >= -1 && name.bottom <= innerHeight + 1 })()");
            $this->assertSame(['day'], $this->openRows($browser));

            $browser->click('[dusk=tour-row-day] > summary')->waitUntilMissing('[dusk=tour-row-day][open]');
            // the keyboard opens a row too
            $browser->keys('[dusk=tour-row-find] > summary', '{enter}')->waitFor('[dusk=tour-row-find][open]');

            // a browser that ignores the rows' shared name still keeps one open
            $browser->script("document.querySelectorAll('[data-tour=rows] > details').forEach((row) => row.removeAttribute('name'))");
            $this->tapRow($browser, 'book')->waitUntil("document.querySelectorAll('[data-tour=rows] > details[open]').length === 1");
            $this->assertSame(['book'], $this->openRows($browser));

            // the other side's rows start closed
            $browser->click('input[value=host]')->waitFor('@tour-row-page');
            $this->assertSame([], $this->openRows($browser));
        });
    });
}

public function test_a_rejected_sign_up_keeps_the_open_row(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 390, 844, true, function () use ($browser) {
            $browser->visit('/register?role=host')->waitFor('@tour-rows');
            $this->tapRow($browser, 'seats')
                ->type('#name', 'Ridgeline')->type('#email', 'ridge@example.com')
                ->type('#password', 'password123')->type('#password_confirmation', 'password124')
                ->click('@register-submit')->waitForText('does not match')->assertInputValue('#email', 'ridge@example.com');
            $this->assertSame(['seats'], $this->openRows($browser));
        });
    });

    $this->assertSame(0, User::count());
}

public function test_a_narrow_phone_never_scrolls_sideways(): void
{
    $this->browse(function (Browser $browser) {
        $this->onScreen($browser, 320, 640, true, function () use ($browser) {
            foreach (['joiner', 'host'] as $role) {
                $browser->visit("/register?role={$role}")->waitFor('@tour-rows')->assertScript('window.innerWidth', 320);

                foreach (SignupTour::STEPS[$role] as $step) {
                    // the page stays put sideways, and the card cuts off nothing in the open row
                    $this->tapRow($browser, $step['key'])
                        ->assertScript('document.documentElement.scrollWidth - document.documentElement.clientWidth', 0)
                        ->assertScript("(() => { const card = document.querySelector('[dusk=tour-rows]').getBoundingClientRect(); return [...document.querySelectorAll('[dusk=tour-row-{$step['key']}] *')].every((part) => part.getBoundingClientRect().right <= card.right + 1) })()", true);
                }
            }
        });
    });
}

public function test_tabbing_from_the_choice_to_the_name_skips_the_pictures(): void
{
    $this->browse(function (Browser $browser) {
        foreach ([[390, 844, true], [1440, 900, false]] as [$width, $height, $phone]) {
            $this->onScreen($browser, $width, $height, $phone, function () use ($browser, $phone) {
                $browser->visit('/register')->waitFor('input[value=host]');

                if ($phone) {
                    // with the map row open, whose credit is the one thing in a screen that Tab may reach
                    $this->tapRow($browser, 'map');
                }

                // From the end of the choice: the two role radios share no name, so Tab stops on each of them.
                $browser->script("document.querySelector('input[value=host]').focus()");
                $stops = [];

                do {
                    $browser->driver->switchTo()->activeElement()->sendKeys(WebDriverKeys::TAB);
                    $stops[] = $browser->script(<<<'JS'
                        const el = document.activeElement;
                        return { id: el.id, tag: el.tagName, panel: !!el.closest('[data-tour=panel]'), rows: !!el.closest('[data-tour=rows]'),
                                 drawing: !!el.closest('[data-tour-drawing]'), google: !!el.closest('[dusk^=social-]') };
                    JS)[0];
                } while (end($stops)['id'] !== 'name' && count($stops) < 12);

                $this->assertSame('name', end($stops)['id']);

                foreach (array_slice($stops, 0, -1) as $stop) {
                    $this->assertTrue(($stop['rows'] || $stop['google']) && ! $stop['panel'] && ! $stop['drawing'], json_encode($stops));
                }

                $this->assertSame($phone, in_array(true, array_column($stops, 'rows'), true));
                $this->assertSame($phone, collect($stops)->contains(fn (array $stop) => $stop['rows'] && $stop['tag'] === 'A'), 'the map credit');
            });
        }
    });
}
```

- [ ] **Step 4: Add a contrast test for open rows** to `tests/Browser/ContrastAuditTest.php` (add `use App\Support\SignupTour;`). The public-pages test only reads closed rows.

```php
/** On a phone a row's words show only while it is open, one at a time, so each side's rows are opened and read. */
public function test_the_open_sign_up_rows_read_clearly(): void
{
    $this->browse(function (Browser $browser) {
        $failures = [];
        $browser->resize(390, 844);

        foreach (['joiner', 'host'] as $role) {
            $browser->visit("/register?role={$role}")->waitFor('@tour-rows');

            foreach (SignupTour::STEPS[$role] as $step) {
                $browser->click("[dusk=tour-row-{$step['key']}] > summary")->waitFor("[dusk=tour-row-{$step['key']}][open]")->pause(500);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('register as %s, %s open  %.2f:1 (needs %s)  "%s"  [%s]', $role, $step['key'], $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }
            }
        }

        // The canary: a faint line inside an open row has to be seen.
        $browser->script("document.querySelector('[data-tour=rows] > details[open] li').style.color = 'rgba(31, 28, 21, .2)'");
        $this->assertNotEmpty($browser->script(self::PROBE)[0], 'The audit did not read the open row.');

        $browser->resize(1920, 1080);
        $this->assertClean($failures);
    });
}
```

- [ ] **Step 5: Run them to see them fail**

Run: `.superpowers/sdd/dusk.sh <out-file> --filter 'SignupTourFlowTest|test_the_open_sign_up_rows_read_clearly'`
Expected: the five rewritten phone tests (closed rows, tap, rejected sign-up, narrow phone, keyboard walk) and the contrast test FAIL, finding no `tour-rows`; the wide-screen tests pass.

- [ ] **Step 6: Add each step's line and icon** to `SignupTour::STEPS`, and its docblock shape. Lines are exactly `JOINER_LINES` and `HOST_LINES`, in order. Icons: joiner `search, ticket, calendar, pin`; host `user, mountain, share, check`. Add `x-icon.ticket` and `x-icon.share` in the style of the other icons (24 view box, `currentColor` stroke 1.7, `aria-hidden`).

- [ ] **Step 7: Build the rows.** `git mv` the strip component to `rows.blade.php`, rewrite it to the hooks under Interfaces, and use `<x-signup-tour.rows :role="$side" />` in register.
  - One card (`mt-4`, rounded, bordered, white, rows divided by lines, `overflow-hidden`).
  - Each `summary`, at least 44px tall (about 58px), with the native marker hidden and an inset focus ring: a tile tinted pine, terra, moss, amber in turn holding the icon (`aria-hidden`); the title and, under it, the line in `text-ink/65`; and an arrow that turns when the row is open (`group-open:`, any movement `motion-safe:` only).
  - Under the summary: the screen at `text-[11px]`, then the features at `text-[13px] text-ink/75`.
  - `wire:ignore.self` is what keeps a row open: a Livewire redraw would otherwise strip `open`, which the server's HTML never has.

- [ ] **Step 8: Replace `signupStrip` with `signupRows`** in `signup-tour.js` and `app.js`. `opened(row)` does nothing unless `row.open`. Otherwise it closes any other open row beside it (for browsers that ignore `name`) and calls `scrollIntoView({ block: 'nearest' })` on its `summary`, because a row closing above moves this one up and not every browser holds the page still.

- [ ] **Step 9: Build, then run everything this task touches**

Run: `php artisan test tests/Feature/SignupTourTest.php tests/Feature/Auth/RegistrationTest.php tests/Feature/RoleSignupTest.php tests/Feature/TabBarTest.php tests/Feature/HomePageTest.php tests/Feature/FreeWordingTest.php tests/Feature/PremiumTest.php`
Expected: all pass.

Run: `.superpowers/sdd/dusk.sh <out-file> --filter 'SignupTourFlowTest|SignUpFlowTest|MobileNavTest|test_the_public_pages_read_clearly|test_the_open_sign_up_rows_read_clearly|test_audit_public_surface'`
Expected: all pass, `exit 0`, and no new audit findings for the `register` page.

- [ ] **Step 10: Prove two guards bite.** Remove `wire:ignore.self`: the rejected sign-up test must fail. Put it back and remove the `scrollIntoView` line: the tap test must fail. Put it back, rebuild, and run both again until they pass.

- [ ] **Step 11: Look at it.** Take signed-out screenshots of `https://terra.test/register` and `/register?role=host` at 390×844, with the rows closed and with one row open, and one at 320px. Check that nothing is clipped and that the rows read well. Keep them in the plan's workspace for the final report. If the Playwright tool leaves `.playwright-mcp/` in the repo root, move it into the workspace.

- [ ] **Step 12: Commit** after `vendor/bin/pint --dirty`: `git add` this task's files, then `git commit -m "feat: show the phone sign-up tour as four rows that open"`

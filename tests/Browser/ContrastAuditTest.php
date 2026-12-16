<?php

namespace Tests\Browser;

use App\Livewire\Host\Trips\Create;
use App\Models\HostMeetupPreset;
use App\Models\HostProfile;
use App\Models\Municipality;
use App\Models\PaymentSubmission;
use App\Models\Place;
use App\Models\Reservation;
use App\Models\ReservationParticipant;
use App\Models\Review;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripDraft;
use App\Models\User;
use App\Services\ReservationService;
use App\Support\SignupTour;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Every visible piece of text, measured against the colour actually behind it.
 *
 * Muted text is written as `text-ink/50` and friends, so the real colour depends on the opacity AND
 * on whatever translucent layers sit behind it — a class name says nothing about whether it passes.
 * This composites every layer down to the page background and compares, the way a contrast checker
 * would, on the pages people actually use, at desktop and phone width.
 *
 * What it cannot see: text over photographs. Where an image sits behind the text there is no flat
 * colour to measure, so those are skipped rather than guessed at (the .glass-dark veil is checked
 * by its own arithmetic).
 */
class ContrastAuditTest extends DuskTestCase
{
    use DatabaseTruncation;

    private const WIDTHS = [[1440, 900], [390, 844]];

    /** @return array{host:User, joiner:User, trip:Trip, open:TripDeparture, soon:TripDeparture, unpaid:Reservation, paid:Reservation, overdue:Reservation, pending:Reservation} */
    private function world(): array
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline', 'name' => 'Ridgeline']);
        HostProfile::factory()->for($host)->create(['currency' => 'PHP', 'tagline' => 'Cordillera traverses']);
        $joiner = User::factory()->create(['role' => 'joiner', 'name' => 'Mika Ramos']);

        $trip = Trip::factory()->published()->create([
            'host_id' => $host->id, 'title' => 'Mount Pulag Traverse', 'price' => 2000,
            'place_id' => Place::factory()->create(['category' => 'hike'])->id,
            'packing_items' => ['headlamp', 'water'], 'inclusions' => ['Transport', 'Guide'],
            'deposit_amount' => 600, 'meetup_point' => 'Baguio terminal',
        ]);
        $open = TripDeparture::factory()->for($trip)->create(['capacity' => 12, 'starts_at' => now()->addDays(10)]);
        $later = TripDeparture::factory()->for($trip)->create(['capacity' => 12, 'starts_at' => now()->addDays(25)]);

        // Another offering of the host's that anyone can find, so every pass over their trip page draws its
        // "More from Ridgeline" row and the audit reads the tile's text, not only the host's own chips.
        $more = Trip::factory()->published()->create([
            'host_id' => $host->id, 'place_id' => $trip->place_id, 'title' => 'Sagada Cave Connection', 'price' => 1800,
        ]);
        TripDeparture::factory()->for($more)->create(['capacity' => 12, 'starts_at' => now()->addDays(12)]);

        $make = function (TripDeparture $dep, array $extra = [], ?User $who = null) use ($joiner) {
            $r = Reservation::factory()->for($dep, 'departure')->create(array_merge([
                'joiner_id' => ($who ?? $joiner)->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'party_size' => 1,
                'contact_first_name' => 'Mika', 'contact_last_name' => 'Ramos', 'contact_email' => 'mika@example.com',
            ], $extra));
            ReservationParticipant::factory()->for($r)->create([
                'position' => 0, 'first_name' => 'Mika', 'last_name' => 'Ramos', 'birthday' => '1995-02-11',
            ]);

            return $r;
        };

        $unpaid = $make($open, ['full_payment_due_at' => now()->addDays(4)]);
        PaymentSubmission::factory()->for($unpaid)->create(['reference_no' => 'GC-1', 'method' => 'GCash', 'submitted_at' => now()]);

        $paid = $make($later);
        app(ReservationService::class)->markFullyPaid($paid->fresh(), $host);

        // The states that wear a tinted badge — late (terra) and awaiting a decision (amber) — are the
        // ones a page of settled bookings never draws, and tinted text is where contrast goes wrong.
        $soon = TripDeparture::factory()->for($trip)->create(['capacity' => 12, 'starts_at' => now()->addDays(40)]);
        $overdue = $make($soon, ['full_payment_due_at' => now()->subDays(2)]);

        $pending = $make($open, ['status' => 'pending', 'confirmed_at' => null],
            User::factory()->create(['role' => 'joiner', 'name' => 'Paolo Reyes']));

        return compact('host', 'joiner', 'trip', 'open', 'soon', 'unpaid', 'paid', 'overdue', 'pending');
    }

    /**
     * A link-only trip and a followers-first one for `$host`: the states that wear a chip, in both of its tints.
     * A host whose trips are all public never draws one, so without these the chip is on no page this audits.
     */
    private function unlistedTrips(User $host): void
    {
        $place = Place::factory()->create();
        $hidden = Trip::factory()->published()->linkOnly()->create(['host_id' => $host->id, 'place_id' => $place->id, 'title' => 'Hidden Ridge Walk']);
        $early = Trip::factory()->published()->followersFirst()->create(['host_id' => $host->id, 'place_id' => $place->id, 'title' => 'Early Access Climb']);

        foreach ([$hidden, $early] as $trip) {
            TripDeparture::factory()->for($trip)->create(['capacity' => 10, 'starts_at' => now()->addDays(20)]);
        }
    }

    /** The measurement. Runs in the page, returns whatever fails. */
    private const PROBE = <<<'JS'
const parse = c => { const p = (c.match(/[\d.]+/g) || []).map(Number); return {r:p[0]||0, g:p[1]||0, b:p[2]||0, a:p.length>3 ? p[3] : 1}; };
const over = (f, b) => ({r:f.r*f.a+b.r*(1-f.a), g:f.g*f.a+b.g*(1-f.a), b:f.b*f.a+b.b*(1-f.a), a:1});
const lin = v => { v /= 255; return v <= .03928 ? v/12.92 : Math.pow((v+.055)/1.055, 2.4); };
const lum = c => .2126*lin(c.r) + .7152*lin(c.g) + .0722*lin(c.b);

// Every translucent layer between the text and the page, composited bottom-up.
const backdrop = el => {
  const layers = []; let n = el;
  while (n && n !== document.documentElement) { const c = parse(getComputedStyle(n).backgroundColor); if (c.a > 0) layers.push(c); n = n.parentElement; }
  const body = parse(getComputedStyle(document.body).backgroundColor);
  layers.push(body.a > 0 ? body : {r:255, g:255, b:255, a:1});
  return layers.reverse().reduce((acc, c) => over(c, acc));
};

// Everything painted as a picture, measured once up front.
const pictures = [];
document.querySelectorAll('body *').forEach(e => {
  if (['IMG','VIDEO','CANVAS','PICTURE'].includes(e.tagName) || getComputedStyle(e).backgroundImage !== 'none') pictures.push({el: e, box: e.getBoundingClientRect()});
});

const out = [];
document.querySelectorAll('body *').forEach(el => {
  if (!Array.from(el.childNodes).some(n => n.nodeType === 3 && n.textContent.trim())) return;
  if (el.closest('[disabled],[aria-disabled=true],[aria-hidden=true],script,style,noscript,[x-cloak]')) return;
  // WCAG 1.4.3 sets no contrast floor for a logotype, and the logo's ".ph" is terracotta even on pine (about
  // 2.4:1). The wordmark's own text and nothing else: test_only_the_logo_is_let_off holds it to that.
  if (el.closest('.wordmark')) return;

  const rect = el.getBoundingClientRect();
  if (rect.width < 2 || rect.height < 2 || el.getClientRects().length === 0) return;
  const cs = getComputedStyle(el);
  if (cs.visibility === 'hidden' || cs.display === 'none') return;
  if (cs.clip === 'rect(0px, 0px, 0px, 0px)') return;                 // sr-only

  // Opacity animating in or out (scroll reveals) is not a contrast fact about the design.
  let o = 1, n = el; while (n && n !== document.documentElement) { o *= parseFloat(getComputedStyle(n).opacity); n = n.parentElement; }
  if (o < 0.99) return;

  // Text over a photograph (or a gradient laid on one) has no flat colour behind it to measure.
  // Compared by rectangle rather than by what is under the point, so text below the fold is
  // judged the same way as text in view. A dialog lies over the page, so inside one only the
  // pictures it holds count: the sign-up tray lies over the first screen's photo, which is
  // not behind its words.
  const cx = rect.left + rect.width/2, cy = rect.top + rect.height/2;
  const dialog = el.closest('[role=dialog]');
  if (pictures.some(({el: picture, box: r}) => (!dialog || dialog.contains(picture)) && cx >= r.left && cx <= r.right && cy >= r.top && cy <= r.bottom)) return;

  const size = parseFloat(cs.fontSize), bold = parseInt(cs.fontWeight) >= 700;
  // A star, a dot or a dash is a graphic rather than something to read, and graphics need 3:1.
  const words = Array.from(el.childNodes).filter(n => n.nodeType === 3).map(n => n.textContent).join('');
  const need = (size >= 24 || (size >= 18.66 && bold) || !/[\p{L}\p{N}]/u.test(words)) ? 3 : 4.5;
  const bg = backdrop(el), fg = over(parse(cs.color), bg);
  const l1 = lum(fg), l2 = lum(bg);
  const ratio = (Math.max(l1, l2) + .05) / (Math.min(l1, l2) + .05);

  if (ratio < need - 0.01) out.push({text: el.textContent.trim().replace(/\s+/g, ' ').slice(0, 40), ratio: Math.round(ratio*100)/100, need, size, cls: (el.getAttribute('class') || '').split(' ').filter(c => /text-/.test(c)).join(' ').slice(0, 60)});
});
const seen = new Set();
return out.filter(f => { const k = f.text + f.cls; if (seen.has(k)) return false; seen.add(k); return true; }).sort((a, b) => a.ratio - b.ratio).slice(0, 12);
JS;

    /** @param array<string, string> $pages label => url */
    private function audit(Browser $browser, array $pages): array
    {
        $failures = [];

        foreach (self::WIDTHS as [$w, $h]) {
            $browser->resize($w, $h);

            foreach ($pages as $label => $url) {
                $browser->visit($url)->pause(700);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('%s @%d  %.2f:1 (needs %s)  "%s"  [%s]', $label, $w, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }
            }
        }

        $browser->resize(1920, 1080);

        return $failures;
    }

    /**
     * Taps every "?" on the page, so each one's line is on screen, and waits out the fade. A hint is hidden until it is tapped, so no pass over a
     * page reads its words unless this has run first. Returns how many opened, so a test can say it really found them.
     */
    private function openHints(Browser $browser): int
    {
        $opened = $browser->script("const marks = [...document.querySelectorAll('[dusk^=\"hint-\"]:not([dusk\$=\"-text\"])')]; marks.forEach(mark => mark.click()); return marks.length")[0];
        $browser->pause(500);

        return $opened;
    }

    /**
     * The site tour's card on its first stop, at each width, as a signed-in host or joiner starts it from Help. It is hidden until then, so no
     * pass over a page reads its words unless this has run: they are the first a new account is shown.
     *
     * @return list<string>
     */
    private function readTour(Browser $browser, string $who): array
    {
        $failures = [];

        foreach (self::WIDTHS as [$width, $height]) {
            $browser->resize($width, $height)->visit('/help')->waitFor('@help-tour')->click('@help-tour')->waitFor('@coach')
                ->waitUntil("document.getAnimations().every(a => a.playState !== 'running')")->pause(300);

            foreach ($browser->script(self::PROBE)[0] as $f) {
                $failures[] = sprintf('site tour card, %s @%d  %.2f:1 (needs %s)  "%s"  [%s]', $who, $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
            }
        }

        return $failures;
    }

    private function assertClean(array $failures): void
    {
        $this->assertSame([], $failures, "Text below WCAG AA contrast:\n".implode("\n", $failures));
    }

    /** The audit lets one thing through, the logo (see the probe). This keeps that exemption the size of the logo. */
    public function test_only_the_logo_is_let_off(): void
    {
        $host = User::factory()->create(['role' => 'host', 'handle' => 'ridgeline']);
        HostProfile::factory()->for($host)->create();

        $this->browse(function (Browser $browser) use ($host) {
            // The host console's sidebar at desktop width draws the logo on flat pine, which is its worst case.
            // (The sign-in panel is a photo, which the audit cannot measure.)
            $browser->loginAs($host)->resize(1440, 900)->visit('/host')->pause(700);
            $flagged = fn () => array_column($browser->script(self::PROBE)[0], 'text');

            $this->assertNotContains('.ph', $flagged(), 'The logo is exempt as a logotype.');

            // The same terracotta on the same pine, right beside the logo but outside it, is still caught.
            $browser->script("document.querySelector('.bg-pine .wordmark').parentElement
                .insertAdjacentHTML('afterend', '<span class=\"text-terra\">Beside the logo</span>')");
            $this->assertContains('Beside the logo', $flagged(), 'The audit missed low-contrast text beside the logo.');

            // And it is the wordmark class alone that lets the logo through: without it the audit flags the ".ph".
            $browser->script("document.querySelectorAll('.wordmark').forEach((logo) => logo.classList.remove('wordmark'))");
            $this->assertContains('.ph', $flagged(), 'The audit did not see the logo at all, so the exemption proves nothing.');

            // The browser is shared with the tests that follow, which read the public pages as a guest.
            $browser->logout()->resize(1920, 1080);
        });
    }

    /** On a phone a step's words show on its card and in its tray, one step at a time, so every step is picked and opened. */
    public function test_the_sign_up_cards_and_trays_read_clearly(): void
    {
        $this->browse(function (Browser $browser) {
            $failures = [];
            $browser->resize(390, 844);
            $probe = function (string $where) use ($browser, &$failures) {
                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('%s  %.2f:1 (needs %s)  "%s"  [%s]', $where, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }
            };

            foreach (['joiner', 'host'] as $role) {
                $browser->visit("/register?role={$role}")->waitFor('@register-now');

                foreach (SignupTour::STEPS[$role] as ['key' => $key]) {
                    $browser->script("document.querySelector('[dusk=intro-tab-{$key}]').click()");
                    $browser->waitFor("@intro-card-{$key}")->pause(500);
                    $probe("register as {$role}, {$key} card");

                    $browser->script("document.querySelector('[dusk=intro-more-{$key}]').click()");
                    $browser->waitFor("@tray-{$key}")->pause(500);
                    $probe("register as {$role}, {$key} tray");

                    $browser->click("@tray-close-{$key}")->waitUntilMissing("@tray-{$key}");
                }
            }

            // The canary: a faint line inside an open tray has to be seen.
            $browser->script("document.querySelector('[dusk=intro-more-page]').click()");
            $browser->waitFor('@tray-page')->pause(500)->script("document.querySelector('[dusk=tray-page] li').style.color = 'rgba(31, 28, 21, .2)'");
            $this->assertNotEmpty($browser->script(self::PROBE)[0], 'The audit did not read the open tray.');

            $browser->resize(1920, 1080);
            $this->assertClean($failures);
        });
    }

    public function test_the_public_pages_read_clearly(): void
    {
        $w = $this->world();

        $this->browse(function (Browser $browser) use ($w) {
            // The audit judges only what is drawn, so first make sure the guest's trip page draws the row.
            $browser->visit('/t/'.$w['trip']->slug)->assertSee('More from Ridgeline');

            $this->assertClean($this->audit($browser, [
                'home' => '/',
                'trips' => '/trips',
                'hosts' => '/hosts',
                'host page' => '/@'.$w['host']->handle,
                'trip' => '/t/'.$w['trip']->slug,
                'help' => '/help',
                'join' => '/t/'.$w['trip']->slug.'/join',
                'login' => '/login',
                'register' => '/register',
                'register as host' => '/register?role=host',
            ]));
        });
    }

    /** The registration form, which only a signed-in joiner is shown (a guest gets the sign-in wall, read with the public pages). */
    public function test_the_registration_form_reads_clearly(): void
    {
        $w = $this->world();

        $this->browse(function (Browser $browser) use ($w) {
            // One with no booking on this trip: someone who holds a seat is sent to it instead of the form.
            $browser->loginAs(User::factory()->create(['role' => 'joiner', 'name' => 'Nena Cruz']));

            $this->assertClean($this->audit($browser, [
                'join form' => '/t/'.$w['trip']->slug.'/join',
            ]));

            $browser->logout();
        });
    }

    public function test_a_joiners_pages_read_clearly(): void
    {
        $w = $this->world();

        // A seat held until the proof arrives: the booking page then asks for it, in a sentence that ends in a "?".
        $held = Reservation::factory()->for(TripDeparture::factory()->for($w['trip'])->create(['capacity' => 12, 'starts_at' => now()->addDays(50)]), 'departure')->create([
            'joiner_id' => $w['joiner']->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'proof_due_at' => now()->addDays(2), 'party_size' => 1,
            'contact_first_name' => 'Mika', 'contact_last_name' => 'Ramos', 'contact_email' => 'mika@example.com',
        ]);
        ReservationParticipant::factory()->for($held)->create(['position' => 0, 'first_name' => 'Mika', 'last_name' => 'Ramos', 'birthday' => '1995-02-11']);

        $this->browse(function (Browser $browser) use ($w, $held) {
            $browser->loginAs($w['joiner']);

            $failures = $this->audit($browser, [
                'my trips' => '/my-trips',
                'my trips: pay' => '/my-trips?panel=pay',
                'booking (owes)' => '/r/'.$w['unpaid']->public_token,
                'booking (paid)' => '/r/'.$w['paid']->public_token,
                'booking (overdue)' => '/r/'.$w['overdue']->public_token,
                'pass page' => '/r/'.$w['paid']->public_token.'/pass',
                'chat' => '/chat/'.$w['open']->id,
                'help' => '/help',
            ]);

            // the same booking with its "?" open: the words in it are on no page above until it is tapped
            foreach (self::WIDTHS as [$width, $height]) {
                $browser->resize($width, $height)->visit('/r/'.$held->public_token)->waitFor('@hint-proof-of-payment');
                $this->assertSame(1, $this->openHints($browser), 'The booking that asks for proof has one "?" to open.');

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('booking asking for proof, "?" open @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }
            }

            // and the tour a new joiner is offered, open on its first stop
            $failures = [...$failures, ...$this->readTour($browser, 'a joiner')];

            // and the card that offers it, on the dashboard of an account made today
            $browser->loginAs(User::factory()->newAccount()->create());
            $failures = [...$failures, ...$this->audit($browser, ['new joiner dashboard' => '/my-trips'])];

            $browser->resize(1920, 1080);
            $this->assertClean($failures);
        });
    }

    /**
     * Your Philippines with a province picked.
     *
     * The panel says nothing until a province is picked, so no audit above reads it. Both of its states are read, a
     * visited province's trips and the button for one not visited, each with the list under them. As with the share
     * panel, each pass has a canary: spoil a label in the panel and one in the list, and the audit has to see both.
     */
    public function test_your_philippines_reads_clearly(): void
    {
        $w = $this->world();
        // A finished trip to Palawan, so that there is a visited province, with a trip to list.
        $trip = Trip::factory()->published()->create([
            'host_id' => $w['host']->id, 'title' => 'El Nido Island Escape', 'place_id' => Place::factory()->inProvince('palawan'),
        ]);
        $left = now()->subWeek();
        Reservation::factory()->confirmed()->create([
            'trip_departure_id' => TripDeparture::factory()->for($trip)->create(['starts_at' => $left])->id,
            'joiner_id' => $w['joiner']->id,
        ]);
        // A free map holds the latest 3 trips, so Benguet's older one is veiled and Palawan has an earlier one too.
        foreach (['cebu' => 2, 'aklan' => 3, 'palawan' => 40, 'benguet' => 30] as $province => $daysAgo) {
            $older = Trip::factory()->published()->create(['host_id' => $w['host']->id, 'place_id' => Place::factory()->inProvince($province)]);
            $day = now()->subDays($daysAgo);
            Reservation::factory()->confirmed()->create([
                'trip_departure_id' => TripDeparture::factory()->for($older)->create(['starts_at' => $day, 'ends_at' => $day])->id,
                'joiner_id' => $w['joiner']->id,
            ]);
        }

        $this->browse(function (Browser $browser) use ($w, $left) {
            $browser->loginAs($w['joiner']);
            $failures = [];

            foreach (self::WIDTHS as [$width, $height]) {
                $browser->resize($width, $height)->visit('/my-map')->waitFor('@province-palawan')
                    ->assertSeeIn('@map-panel', 'Striped provinces are from earlier trips.')->pause(700);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('my map, veiled notice @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }

                // The share panel opens from its button, with the free plan's veiled styles and Go Premium under it.
                // Both taps are made from mid-screen. Once the page was scrolled so far that the button sat at the very top, in
                // view to the driver but under the sticky nav, and the second tap hit the nav's logo; why it was scrolled
                // there was not found (a second visit to the same page starts at the top, and nothing here scrolls).
                $midScreen = 'document.querySelector(\'[dusk="share-open"]\').scrollIntoView({ block: "center" })';
                $browser->script($midScreen);
                $browser->click('@share-open')->waitFor('[data-share-ready="poster"]')
                    ->assertSee('Premium adds the over-a-photo and see-through sticker pictures')->pause(500);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('my map, share panel @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }

                $browser->script($midScreen);
                $browser->click('@share-open')->waitUntilMissing('@share-canvas');

                // Picked from the list, which is easy to tap at every width. The visited one comes last, for the canary.
                foreach (['batanes' => 'See trips in Batanes', 'benguet' => 'From an earlier trip.', 'palawan' => '1 earlier trip with Premium'] as $key => $shown) {
                    // Mid-screen, clear of the nav and of the phone's tab bar.
                    $browser->script('document.querySelector(\'[data-list-province="'.$key.'"]\').scrollIntoView({ block: "center" })');
                    $browser->click('[data-list-province="'.$key.'"] button')->waitForTextIn('@map-panel', $shown)->pause(700);

                    foreach ($browser->script(self::PROBE)[0] as $f) {
                        $failures[] = sprintf('my map, %s @%d  %.2f:1 (needs %s)  "%s"  [%s]', $key, $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                    }
                }

                $browser->script("document.querySelectorAll('[dusk=map-panel] a span span:last-child, [data-list-province=palawan] .map-row-count')
                    .forEach((label) => label.style.color = 'rgba(31, 28, 21, .2)')");
                $seen = array_column($browser->script(self::PROBE)[0], 'text');
                $this->assertContains($left->format('D j M Y'), $seen, "The audit did not see the trip's date in the panel at {$width}px.");
                $this->assertContains('1 trip', $seen, "The audit did not see the list of provinces at {$width}px.");
            }

            $browser->resize(1920, 1080);
            $this->assertClean($failures);
        });
    }

    public function test_a_hosts_pages_read_clearly(): void
    {
        $w = $this->world();
        $this->unlistedTrips($w['host']);
        // Past the free limit, with a saved draft adding one more, so the wizard and My trips show the limit notices.
        foreach (['Mount Ulap', 'Mount Ugo', 'Mount Purgatory'] as $name) {
            $trip = Trip::factory()->published()->create([
                'host_id' => $w['host']->id, 'place_id' => Place::factory()->inProvince('benguet')->create(['name' => $name])->id,
            ]);
            TripDeparture::factory()->for($trip)->create(['starts_at' => now()->addDays(20), 'ends_at' => now()->addDays(20)]);
        }
        TripDraft::create(['host_id' => $w['host']->id, 'step' => 1, 'payload' => [
            'destinations' => [['place_id' => Place::factory()->inProvince('ifugao')->create(['name' => 'Mount Amuyao'])->id, 'days' => ['']]],
        ]]);
        // Two spots on the meetup page: one with a town, a note and a pin, one with only a name, which has no photo either.
        $spot = HostMeetupPreset::create([
            'host_id' => $w['host']->id, 'label' => 'Cubao terminal', 'address' => 'EDSA cor. Aurora Blvd', 'note' => 'Look for the blue van',
            'municipality_id' => Municipality::factory()->inProvince('benguet')->create()->id, 'lat' => 14.622, 'lng' => 121.053,
        ]);
        HostMeetupPreset::create(['host_id' => $w['host']->id, 'label' => 'Ambangeg jump-off', 'always_include' => true]);
        // a drop-off with the toggle on and one with it off, for the second page
        HostMeetupPreset::create(['host_id' => $w['host']->id, 'kind' => 'dropoff', 'label' => 'Baguio bus terminal', 'always_include' => true]);
        HostMeetupPreset::create(['host_id' => $w['host']->id, 'kind' => 'dropoff', 'label' => 'Session Road']);
        $roster = '/host/departures/'.$w['open']->id.'/roster';

        $this->browse(function (Browser $browser) use ($w, $roster, $spot) {
            $browser->loginAs($w['host']);

            $failures = $this->audit($browser, [
                'host dashboard' => '/host',
                'host trips' => '/host/trips',
                'own page' => '/@'.$w['host']->handle,
                // as its own host the trip page carries the share bar, which the guest and joiner passes never draw
                'own trip' => '/t/'.$w['trip']->slug,
                'new trip' => '/host/trips/create',
                'host profile' => '/host/profile',
                'payments' => '/host/payments',
                'account settings' => '/profile',
                'help' => '/help',
                'pickup points' => '/host/meetup-points',
                'drop-off points' => '/host/dropoff-points',
                'roster: money' => $roster,
                'roster: overdue' => '/host/departures/'.$w['soon']->id.'/roster',
                'roster: manifest' => $roster.'?mode=manifest',
                'roster: check-in' => $roster.'?mode=checkin',
                'scanner' => '/host/departures/'.$w['open']->id.'/check-in',
            ]);

            // The add-place form opens only from the wizard's search, with look-alikes listed under the name.
            foreach (self::WIDTHS as [$width, $height]) {
                // the saved draft already has stops, so the search is behind the "Add another stop" button
                $browser->resize($width, $height)->visit('/host/trips/create')
                    ->waitFor('@add-stop')->tap(fn (Browser $b) => $this->centre($b, 'add-stop'))->click('@add-stop')
                    ->waitFor('@destination-search')->type('@destination-search', 'mountain')
                    ->waitFor('@add-place-open')->click('@add-place-open')
                    ->waitFor('@add-place-form')->waitForText('Already on joinr.ph?')
                    // the saved draft goes past the free limit, so its warning is on the page being read
                    ->assertSeeIn('@place-limit', 'This would take you to')->pause(500);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('add a place @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }
            }

            // The meetup page's two dialogs, over the cards: the form to add a spot, and the question before one is deleted.
            // Each is measured once it has finished rising in, as text mid-way is partly see-through.
            foreach (self::WIDTHS as [$width, $height]) {
                $browser->resize($width, $height)->visit('/host/meetup-points')
                    ->waitFor('@add-spot')->click('@add-spot')
                    ->waitFor('@spot-dialog')->waitUntil("document.getAnimations().every(a => a.playState !== 'running')")->pause(300);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('add a spot @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }

                $browser->visit('/host/meetup-points')
                    ->waitFor('@delete-preset-'.$spot->id)->tap(fn (Browser $b) => $this->centre($b, 'delete-preset-'.$spot->id))->click('@delete-preset-'.$spot->id)
                    ->waitFor('@delete-preset-'.$spot->id.'-yes')->waitUntil("document.getAnimations().every(a => a.playState !== 'running')")->pause(300);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('delete a spot @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }
            }

            // and the drop-off page's own form, with its words
            foreach (self::WIDTHS as [$width, $height]) {
                $browser->resize($width, $height)->visit('/host/dropoff-points')
                    ->waitFor('@add-spot')->click('@add-spot')
                    ->waitFor('@spot-dialog')->waitUntil("document.getAnimations().every(a => a.playState !== 'running')")->pause(300);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('add a drop-off @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }
            }

            // A host with nothing yet: the go-live card draws its first steps, the one primary button and the booking row that has to wait.
            // Then the same host with a trip live and no booking, where the booking row is the next step.
            // A new account too, so the dashboard also draws the card that offers the tour.
            $newcomer = User::factory()->newAccount()->host()->create(['name' => 'Nena Newcomer']);
            $browser->loginAs($newcomer);
            $failures = [...$failures, ...$this->audit($browser, ['new host dashboard' => '/host'])];

            $first = Trip::factory()->published()->create(['host_id' => $newcomer->id]);
            TripDeparture::factory()->for($first)->create(['capacity' => 10, 'starts_at' => now()->addDays(14)]);
            $failures = [...$failures, ...$this->audit($browser, ['host dashboard, a trip and no booking' => '/host'])];

            // and the tour a new host is offered, open on its first stop
            $failures = [...$failures, ...$this->readTour($browser, 'a host')];

            $browser->resize(1920, 1080);
            $this->assertClean($failures);
        });
    }

    /**
     * Every step of the trip form, and the form as it opens on a trip that is already published.
     *
     * The host pages above read the form's first step only, so the steps behind it, the review step above all, were
     * on no page this measures. The form's pills, hairlines and highlights name steps of opacity (`bg-moss/12`,
     * `border-ink/8`) that Tailwind made nothing for until tailwind.config.js added them, so text over those
     * tints is new and had never been read.
     */
    public function test_the_trip_wizard_reads_clearly(): void
    {
        $w = $this->world();
        // A stop in a town and a named pickup, so the trail card and the logistics step draw their province and town selects
        $kabayan = Municipality::factory()->inProvince('benguet')->create(['name' => 'Kabayan']);
        $pulag = Place::factory()->inMunicipality($kabayan)->create(['name' => 'Mount Pulag']);
        $draft = TripDraft::create(['host_id' => $w['host']->id, 'step' => 1, 'payload' => [
            'destinations' => [['place_id' => $pulag->id, 'days' => ['']]],
            'hikes' => [$pulag->id => [...Create::BLANK_HIKE, 'jump_off' => 'Brgy. Ambangeg', 'province' => 'benguet', 'municipality_id' => (string) $kabayan->id]],
            // one pickup with its town, one saved before towns were asked for (which asks for it), and a drop-off with a pin and a note
            'meetups' => [
                [...Create::BLANK_SPOT, 'label' => 'Baguio terminal', 'address' => 'Gate 3', 'province' => 'benguet', 'municipality_id' => (string) $kabayan->id, 'time' => '22:00'],
                [...Create::BLANK_SPOT, 'label' => 'Old spot', 'address' => 'Somewhere'],
            ],
            'dropoffs' => [[...Create::BLANK_SPOT, 'label' => 'Victory Liner', 'province' => 'benguet', 'municipality_id' => (string) $kabayan->id, 'lat' => '14.6220', 'lng' => '121.0530', 'note' => 'The van waits at the main gate']],
            'title' => 'Review Step Trip', 'price' => '600',
            // a down payment, a deadline of each kind and a window, so the pricing page draws its steppers, picks and schedule
            'deposit' => '200', 'downpaymentDueMode' => 'before', 'downpaymentDueDays' => '7', 'fullDueMode' => 'relative', 'fullDueHours' => '48',
            'priceTiers' => [['label' => 'Early bird', 'amount' => '500', 'from_days' => '', 'until_days' => '30']],
            'departures' => [['starts_at' => now()->addWeeks(2)->toDateString(), 'ends_at' => '', 'capacity' => 9]],
            'visibility' => 'followers', 'followersWindow' => '3d',
        ]]);
        // saved points for the search under the chosen ones: one the form has not chosen yet, with an address and a pin
        HostMeetupPreset::create(['host_id' => $w['host']->id, 'label' => 'Cubao terminal', 'address' => 'EDSA', 'municipality_id' => $kabayan->id, 'lat' => 14.622, 'lng' => 121.053, 'always_include' => true]);
        $early = Trip::factory()->published()->followersFirst(now()->addDays(2))->create([
            'host_id' => $w['host']->id, 'place_id' => $w['trip']->place_id, 'title' => 'Early Access Climb',
        ]);
        TripDeparture::factory()->for($early)->create(['capacity' => 10, 'starts_at' => now()->addDays(20)]);

        $this->browse(function (Browser $browser) use ($w, $draft, $early, $kabayan) {
            $browser->loginAs($w['host']);
            $failures = [];
            $buttons = [];

            foreach (range(1, Create::LAST_STEP) as $step) {
                $draft->update(['step' => $step]);
                $failures = [...$failures, ...$this->audit($browser, ["trip form, step {$step}" => '/host/trips/create'])];
                // each step ends in its own buttons, so six different pairs mean the form really was read at six steps
                $buttons[] = $browser->script("return (document.querySelector('[dusk=wizard-back]') ? 'Back, ' : '') + (document.querySelector('[dusk=wizard-next], [dusk=wizard-publish]')?.textContent ?? '').trim().split('\\n')[0]")[0];
            }

            $this->assertCount(Create::LAST_STEP, array_unique($buttons), 'The audit did not reach every step of the form: '.implode(' | ', $buttons));

            // The two steps that carry a "?": pricing (three, as the draft confirms bookings by itself) and the last, which asks who can see the trip.
            foreach ([5 => 3, Create::LAST_STEP => 1] as $step => $marks) {
                $draft->update(['step' => $step]);

                foreach (self::WIDTHS as [$width, $height]) {
                    $browser->resize($width, $height)->visit('/host/trips/create')->waitFor('@hint-'.($step === 5 ? 'auto-confirm' : 'visibility'));
                    $this->assertSame($marks, $this->openHints($browser), "Step {$step} of the form should have {$marks} \"?\" to open.");

                    foreach ($browser->script(self::PROBE)[0] as $f) {
                        $failures[] = sprintf('trip form, step %d, "?" open @%d  %.2f:1 (needs %s)  "%s"  [%s]', $step, $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                    }
                }
            }

            $failures = [...$failures, ...$this->audit($browser, ['edit a followers-first trip' => '/host/trips/'.$early->slug.'/edit'])];

            // The add-a-place form, with a province picked so its town select is drawn open as well.
            $draft->update(['step' => 1]);
            foreach (self::WIDTHS as [$width, $height]) {
                $browser->resize($width, $height)->visit('/host/trips/create')
                    ->waitFor('@add-stop')->tap(fn (Browser $b) => $this->centre($b, 'add-stop'))->click('@add-stop')
                    ->waitFor('@destination-search')->type('@destination-search', 'Mt. Nowhere')
                    ->waitFor('@add-place-open')->click('@add-place-open')->waitFor('@add-place-form')
                    ->select('@new-place-province', 'benguet')
                    ->waitFor('@new-place-municipality option[value="'.$kabayan->id.'"]')->pause(500);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('add a place, province picked @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }
            }

            // The search under the chosen pickups, open on the saved points, and the form it opens to add another.
            $draft->update(['step' => 4]);
            foreach (self::WIDTHS as [$width, $height]) {
                $browser->resize($width, $height)->visit('/host/trips/create')
                    ->waitFor('@pickup-search')->tap(fn (Browser $b) => $this->centre($b, 'pickup-search'))->click('@pickup-search')
                    ->waitFor('@pickup-new')->type('@pickup-search', 'cub')->pause(500);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('point search @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }

                $browser->click('@pickup-new')->waitFor('@spot-dialog')->waitUntil("document.getAnimations().every(a => a.playState !== 'running')")->pause(300);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('add a point in the trip form @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }
            }

            $browser->resize(1920, 1080);
            $this->assertClean($failures);
        });
    }

    /**
     * The share panel, open on the host's own page.
     *
     * It only exists once its button is pressed, so no audit above ever draws it. The last step of each pass is a
     * canary: spoil one of the panel's own labels and the audit has to say so, which it can only do if it is able to
     * see the panel at all (text over a picture, or under a hidden or faded ancestor, is skipped rather than judged).
     */
    public function test_the_share_panel_reads_clearly(): void
    {
        $w = $this->world();

        $this->browse(function (Browser $browser) use ($w) {
            $browser->loginAs($w['host']);
            $failures = [];

            foreach (self::WIDTHS as [$width, $height]) {
                $browser->resize($width, $height)
                    ->visit('/@'.$w['host']->handle)
                    ->waitFor('@share-toggle');
                // from mid-screen the panel opens downward; from lower it flips up over the poster, which the probe skips as a picture
                $browser->script("document.querySelector('[dusk=share-toggle]').scrollIntoView({block: 'center'})");
                $browser->click('@share-toggle')
                    ->waitFor('@share-url')
                    ->pause(500);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('share panel @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }

                $browser->script("document.querySelector('label[for\$=\"-url\"]').style.color = 'rgba(31, 28, 21, .2)'");
                $this->assertContains('Link', array_column($browser->script(self::PROBE)[0], 'text'), "The audit did not see the share panel's \"Link\" label at {$width}px, so it has not been checking it.");
            }

            $browser->resize(1920, 1080);
            $this->assertClean($failures);
        });
    }

    /**
     * The calendar a host picks a departure's dates in. It only exists once a row's dates are pressed, so no audit above draws it.
     *
     * Each width is read twice: with a range already picked (its band and its two ends) and with a first day waiting for its last (the
     * drawn-in end, and the band the pointer is sweeping up to it). The last step of each pass is a canary, as for the share panel: spoil
     * the month's title and the audit has to say so, which it can only do if it can see the calendar at all.
     */
    public function test_the_dates_calendar_reads_clearly(): void
    {
        $w = $this->world();
        $first = now()->addWeeks(2);
        $last = $first->copy()->addDays(3);
        TripDraft::create(['host_id' => $w['host']->id, 'step' => 4, 'payload' => [
            'destinations' => [['place_id' => Place::factory()->create(['name' => 'Mount Pulag'])->id, 'days' => ['']]],
            'title' => 'Calendar Trip', 'price' => '600',
            'departures' => [['starts_at' => $first->toDateString(), 'ends_at' => $last->toDateString(), 'capacity' => 9]],
        ]]);

        $this->browse(function (Browser $browser) use ($w, $first, $last) {
            $browser->loginAs($w['host']);
            $failures = [];

            foreach (self::WIDTHS as [$width, $height]) {
                $browser->resize($width, $height)->visit('/host/trips/create')->waitFor('@dep-0-dates')
                    ->tap(fn (Browser $b) => $this->centre($b, 'dep-0-dates'))
                    ->click('@dep-0-dates')->waitFor('@date-sheet')->pause(600);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('dates calendar, range picked @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }

                $browser->click('@day-'.$first->toDateString())->mouseover('@day-'.$last->toDateString())->pause(300);

                foreach ($browser->script(self::PROBE)[0] as $f) {
                    $failures[] = sprintf('dates calendar, last day to pick @%d  %.2f:1 (needs %s)  "%s"  [%s]', $width, $f['ratio'], $f['need'], $f['text'], $f['cls']);
                }

                $browser->script("document.querySelector('[data-date-sheet] p.text-base').style.color = 'rgba(31, 28, 21, .2)'");
                $this->assertContains($first->format('F Y'), array_column($browser->script(self::PROBE)[0], 'text'), "The audit did not see the calendar's month title at {$width}px, so it has not been checking the calendar.");
            }

            $browser->resize(1920, 1080);
            $this->assertClean($failures);
        });
    }

    public function test_the_roster_drawer_reads_clearly(): void
    {
        $w = $this->world();

        $this->browse(function (Browser $browser) use ($w) {
            $browser->loginAs($w['host'])->resize(1440, 900)
                ->visit('/host/departures/'.$w['open']->id.'/roster')
                ->waitFor('@open-'.$w['unpaid']->id)
                ->click('@open-'.$w['unpaid']->id)
                ->waitFor('@roster-drawer')
                ->pause(500);

            $failures = [];
            foreach ($browser->script(self::PROBE)[0] as $f) {
                $failures[] = sprintf('drawer  %.2f:1 (needs %s)  "%s"  [%s]', $f['ratio'], $f['need'], $f['text'], $f['cls']);
            }

            $this->assertClean($failures);
        });
    }

    public function test_the_admin_console_reads_clearly(): void
    {
        $w = $this->world();
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Moderator']);
        Place::factory()->inProvince('benguet')->create(['name' => 'Mt. Kupapey', 'added_by' => $w['host']->id, 'added_at' => now()]);
        // One account for each badge on the Premium tab: waiting, on, on until a date, ended and off.
        $w['joiner']->noteAskedForPremium();
        $w['host']->turnPremiumOn();
        User::factory()->create(['role' => 'joiner'])->turnPremiumOn(now()->addMonth()->toDateString());
        User::factory()->create(['role' => 'joiner'])->turnPremiumOn(now()->subWeek()->toDateString());

        // Every state a row can be in, so the overview's desk and each list draw all their colours: a trip taken
        // down, a suspended host, and reviews that are low, high and hidden.
        Trip::factory()->create(['host_id' => $w['host']->id, 'status' => 'archived', 'title' => 'Old Traverse']);
        User::factory()->create(['role' => 'host', 'name' => 'Quiet Host'])->forceFill(['suspended_at' => now()])->save();
        foreach ([[2, 'Late and disorganised', now()], [5, 'Sunrise was worth it', null], [4, null, null]] as [$rating, $body, $hidden]) {
            Review::create(['joiner_id' => User::factory()->create()->id, 'reviewable_type' => Trip::class, 'reviewable_id' => $w['trip']->id,
                'rating' => $rating, 'body' => $body, 'hidden_at' => $hidden]);
        }

        // A cancelled booking with a refund still to send, so Finance draws its refund figure and column in terra. The world already
        // holds a booking past its deadline and one that is paid up, which is what the overdue list and the received months need.
        $w['pending']->forceFill(['status' => 'cancelled', 'refund_due' => 500])->save();

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin);

            $this->assertClean($this->audit($browser, [
                'admin' => '/admin', 'admin finance' => '/admin?tab=finance', 'admin trips' => '/admin?tab=trips', 'admin hosts' => '/admin?tab=hosts',
                'admin bookings' => '/admin?tab=bookings', 'admin reviews' => '/admin?tab=reviews', 'admin places' => '/admin?tab=places', 'admin premium' => '/admin?tab=premium',
            ]));
        });
    }
}

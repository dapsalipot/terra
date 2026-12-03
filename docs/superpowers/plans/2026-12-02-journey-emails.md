# Journey Emails Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Email a joiner at each step from booking to the morning after the trip, email the host when a request arrives and again before it lapses, and keep delivery on the log with a local-only page to look at every email.

**Architecture:** Approach A of the spec. `BookingMail` gains six kinds, one new `HostRequestMail` carries the host's two, and `BookingNotifier` sends them from the service methods that already change a booking. A small `TripReminderService`, run by two new daily commands, sends the day-before and morning-after emails once each, by a stamp column apiece. `/dev/mail` renders any kind from a local booking.

**Tech Stack:** Laravel 12, Pest 3 (SQLite in memory, `MAIL_MAILER=array`), Blade mail views. No new dependency.

**Spec:** `docs/superpowers/specs/2026-12-02-journey-emails-design.md` (approved 2026-12-03). Every email's words are in its "The emails" section; copy them from there, this plan does not repeat them.

## Global Constraints

- No new dependency, no queue use. Mail stays on the `log` driver; nothing about delivery changes in `.env` or `.env.example`.
- Every send goes through `BookingNotifier`, which reports and swallows a failed send. A new booking's two emails go after its transaction has committed, not inside it.
- The shell is `x-mail.layout`: plain inline styles, at most 560px, nothing drawn beyond the wordmark. Pine `#2C3826` pill button as in `emails/booking-confirmed.blade.php`; amber `#A8761F` line for money still to pay; small muted note 13px `#8A857A`; quote box `#FBEDE7` with a 3px `#BC4B26` left edge.
- Words are the app's own where it has them: "Open your booking", "Open the roster", "Open your pass", "Rate this trip", "Share this trip", "Mark refunded", "Screenshot or print it — the trailhead may have no signal.", "Marked sent on {date}. It should be with you already." The brand is written joinr.ph; "joiner" is used without explanation.
- A joiner's emails go to `Reservation::recipientEmail()`; a booking with none gets nothing and no error. Host emails go to the trip's host.
- Dates and times are shown as the booking page shows them: `D, j M Y`, `j M`, `TripMeetup::time_label`. They are wall-clock values under a UTC setting, so nothing is converted to Manila for display; `now('Asia/Manila')` only decides which day it is for the two daily jobs.
- No pass code, QR code or calendar invite in any new email. Money in the host's currency, `PHP 1,500`.
- Dev mode: run only the Pest files a step names. No full suite, no Dusk (nothing here is drawn in the browser).
- Tooling: PHP is Herd's and already on `PATH`; tests are `./vendor/bin/pest <file>`. Run `./vendor/bin/pint <the PHP files the task created or changed>` before committing, never on `routes/web.php` or `tests/Pest.php` (its imports must stay above its first statement).
- A faked mailable is only built when an assertion renders it, so in a test call an `assertSeeInHtml` before `hasSubject`. Freeze the clock with `$this->travelTo()` wherever a test reads "2 hours" or a date.
- Commits: Conventional Commit prefix, lowercase subject, no AI attribution or Co-Authored-By line, on `master`, no branches or worktrees. Other sessions have uncommitted files in this tree: stage only the paths a step names (`git add -- <paths>`), commit with `git commit -m "…" -- <paths>`, never `git add -A`, `git add .` or `commit -a`. Push after each task (`git push origin master`, never forced; if it is rejected, stop and report).
- The dev database is written once, at the end of Task 7, by `php artisan migrate`. Nothing else touches it.

## Review Focus

1. A party of one reads "1 seat", never "1 seats". (Tasks 1, 2)
2. A trip with no pickup point, no packing list or no end date, and a receipt with no method or reference: the line is left out, never blank, and the email still goes. (Tasks 3, 5, 6)
3. The day is Manila's. A run when UTC and Manila disagree on the date picks Manila's day. (Tasks 5, 6)
4. A host with no profile, or a currency that is not PHP: no error, amounts in the host's currency. (Tasks 1, 3)
5. The preview page with an empty database, or for a booking with nothing to show, renders a note, not a 500, and writes nothing. (Task 7)

---

### Task 1: Booking received, and the host's new-request email

**Files:**
- Create: `app/Mail/HostRequestMail.php`, `resources/views/emails/booking-received.blade.php`, `resources/views/emails/host-new-request.blade.php`
- Modify: `app/Mail/BookingMail.php`, `app/Services/BookingNotifier.php`, `app/Services/RegistrationService.php`, `app/Models/Reservation.php`, `resources/views/components/mail/layout.blade.php`, `resources/views/emails/payment-submitted.blade.php`, `tests/Pest.php` (the helpers below, and `use App\Models\Reservation;` in its import block)
- Test: `tests/Feature/JourneyEmailsTest.php`; existing `BookingNotificationsTest`, `RegistrationServiceTest`, `RegisterComponentTest`, `GuestBookingAccessTest`, `MagicLinkFlowTest`, `CalendarInviteTest`, `ReservationStateMachineTest` must still pass

**Interfaces:**
- Produces, in `tests/Pest.php`: `journeyDeparture(array $departure = [], array $trip = []): TripDeparture` (host "Ridgeline Treks" with a PHP `HostProfile`; published trip "Pulag Sunrise Trek" at price 1500; capacity 10; `starts_at` a week out); `journeyBooking(array $booking = [], ?TripDeparture $departure = null): Reservation` (pending, one seat, a guest, contact "Maria Santos", `maria@example.com`, on `journeyDeparture()` unless given one); `journeyRegistration(array $overrides = []): array` (what `RegistrationService::register()` takes: Maria Santos, one seat, she is travelling, `create_account` false, no actor).
- Produces: `BookingMail` subject templates take positional arguments `[1 => host name, 2 => trip title, 3 => refund amount in the host's currency, 4 => time left]`; the five existing subjects keep their words exactly. New kind `received` (`'Your request for %2$s is with %1$s'`, view `emails.booking-received`). New view data on every kind: `seats` (`"1 seat"`, `"2 seats"`) and `holdHours`, from `Reservation::holdHours(): int` (whole hours from `created_at` to `expires_at`, 24 when there is no `expires_at`; the host email calls the same method).
- Produces: `x-mail.layout` takes a `footer` prop, defaulting to today's line.
- Produces: `HostRequestMail::__construct(public Reservation $reservation, public string $kind = 'new_request')` with subject "{joiner} asked to join {trip}" and view `emails.host-new-request`; `BookingNotifier::notifyHostOfRequest(Reservation $reservation): void`.
- Produces: `RegistrationService::__construct(ReservationService $reservations, MagicLinkService $magicLinks, BookingNotifier $notifier = new BookingNotifier)`.

- [ ] **Step 1: Write the helpers and the failing tests** (`JourneyEmailsTest`):

```php
it('tells a guest their request is with the host, and gives them the booking link', function () {
    Mail::fake();
    $result = app(RegistrationService::class)->register(journeyDeparture(), journeyRegistration());

    Mail::assertSent(BookingMail::class, function ($m) use ($result) {
        $m->assertSeeInHtml(route('reservations.show', $result->reservation->public_token));
        $m->assertSeeInHtml('Nothing to pay yet.');
        $m->assertSeeInHtml('within 24 hours');
        $m->assertSeeInHtml('Save that link — it is how you get back to this booking.');
        $m->assertSeeInHtml('never holds your money');
        $m->assertDontSeeInHtml('Pay now');

        return $m->kind === 'received' && $m->hasTo('maria@example.com')
            && $m->hasSubject('Your request for Pulag Sunrise Trek is with Ridgeline Treks');
    });
});

it('tells the host a joiner asked to join, under a footer about hosting', function () {
    Mail::fake();
    $departure = journeyDeparture();
    app(RegistrationService::class)->register($departure, journeyRegistration());

    Mail::assertSent(HostRequestMail::class, function ($m) use ($departure) {
        $m->assertSeeInHtml('Maria Santos asked to join Pulag Sunrise Trek.');
        $m->assertSeeInHtml(route('host.roster', $departure));
        $m->assertSeeInHtml('You are getting this because you host Pulag Sunrise Trek on joinr.ph.');
        $m->assertDontSeeInHtml('never holds your money');

        return $m->kind === 'new_request' && $m->hasTo($departure->trip->host->email)
            && $m->hasSubject('Maria Santos asked to join Pulag Sunrise Trek');
    });
});

it('says seat for one and seats for more', function () {
    // party_size 1 then 2 (journeyRegistration(['party_size' => 2])): both mails contain '1 seat' / '2 seats',
    // and the one-seat mails never contain '1 seats'
});
it('sends an account booker the booking email as well as the sign-in link', function () {
    // journeyRegistration(['create_account' => true]): MagicLinkMail once, BookingMail kind 'received' once
});
it('sends nothing for a walk-in the host adds, or for a booking that fails', function () {
    // addManualParticipant(journeyDeparture(), ['guest_name' => 'Walk In', 'party_size' => 1]) -> nothing;
    // register(journeyDeparture(['capacity' => 1]), journeyRegistration(['party_size' => 2])) throws TripFullException -> still nothing
});
it('does not let a mail failure undo a booking', function () {
    // Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down')); register() returns, Reservation::count() is 1
});
it('still writes when the host has no profile', function () {
    // delete the host's HostProfile before register(): both mails are sent
});
it('gives the payment-submitted email the host footer too', function () {
    // $r = journeyBooking(['status' => 'confirmed']) with a PaymentSubmission; (new PaymentSubmittedMail($r)) shows
    // 'You are getting this because you host Pulag Sunrise Trek on joinr.ph.' and not 'never holds your money'
});
```

- [ ] **Step 2: Run to confirm failure.** `./vendor/bin/pest tests/Feature/JourneyEmailsTest.php`. Expected: FAIL (`HostRequestMail` not found, then the missing kind).
- [ ] **Step 3: Implement.** Rewrite `BookingMail::KINDS` to the positional templates above and drop the `$subjectSubject` branch; add `received` and the two data keys. Add the `footer` prop to the layout; `payment-submitted` and the new host view pass `'You are getting this because you host '.$tripTitle.' on joinr.ph.'`. Write `HostRequestMail` (modelled on `PaymentSubmittedMail`; data `hostName`, `joiner` = `displayName()`, `tripTitle`, `when`, `seats`, `holdHours`, `remaining`, `url` = `route('host.roster', $departure)`) and both views from the spec's emails 1 and 2. In `BookingNotifier` give `notifyHost()` and `notifyHostOfRequest()` one private `toHost(Reservation, Mailable): void` holding the existing guard and swallow. In `RegistrationService::register()` leave the transaction as it is; once it returns, `send($result->reservation, 'received')` and `notifyHostOfRequest($result->reservation)`, then return the result.
- [ ] **Step 4: Run the new file and the seven existing files above.** Expected: all pass. A failing subject assertion in an existing file means a positional template changed a word.
- [ ] **Step 5: Commit and push.** Pint on the changed PHP files, then `git commit -m "feat: email the booker and the host when a request is sent" -- <the paths above>` and `git push origin master`.

---

### Task 2: The lapse warning reworded, and the host nudged

**Files:**
- Create: `resources/views/emails/host-request-lapsing.blade.php`
- Modify: `resources/views/emails/hold-expiring.blade.php`, `app/Mail/BookingMail.php`, `app/Mail/HostRequestMail.php`, `app/Services/BookingNotifier.php`, `app/Services/ReservationService.php` (`remindExpiringHolds`, line ~428), `app/Models/Reservation.php`
- Test: `tests/Feature/JourneyEmailsTest.php`; `BookingNotificationsTest` and `ReservationExpiryTest` must still pass

**Interfaces:**
- Consumes: Task 1's positional subjects, `HostRequestMail`, `toHost()`.
- Produces: `Reservation::holdLeft(): string` (time to `expires_at` in words: `diffForHumans` absolute, one part, "a short while" with no expiry; `BookingMail`'s inline copy of this moves onto it and `HostRequestMail` calls it); `expiring` subject `'Your request for %2$s lapses in about %4$s'`; `HostRequestMail` kind `lapsing` (subject "{joiner}'s request for {trip} lapses in about {remaining}", view `emails.host-request-lapsing`); `BookingNotifier::notifyHostLapsing(Reservation $reservation): void`.

- [ ] **Step 1: Write the failing tests** (freeze the clock first: `$this->travelTo('2026-12-03 10:00:00')`; the booking is `journeyBooking(['expires_at' => now()->addHours(2)])`):

```php
it('tells a waiting joiner the request lapses, and that there is nothing to pay', function () {
    // remindExpiringHolds(): BookingMail kind 'expiring', subject 'Your request for Pulag Sunrise Trek lapses in about 2 hours',
    // html has 'lapses in about 2 hours.' and 'Nothing to pay in the meantime', and neither 'Pay now' nor 'receipt'
});
it('nudges the host in the same pass, once', function () {
    // HostRequestMail kind 'lapsing' to the host, subject "Maria Santos's request for Pulag Sunrise Trek lapses in about 2 hours",
    // roster link, the hosting footer; a second remindExpiringHolds() adds nothing: assertSent(HostRequestMail::class, 1)
});
it('nudges nobody for a request that is far off or already gone', function () {
    // expires_at +2 days and -1 hour: no HostRequestMail
});
it('says seat in the nudge for a party of one', function () { /* '1 seat', not '1 seats' */ });
```

- [ ] **Step 2: Run to confirm failure.** `./vendor/bin/pest tests/Feature/JourneyEmailsTest.php --filter "lapses|nudges"`. Expected: FAIL.
- [ ] **Step 3: Implement.** Reword `hold-expiring` to the spec's email 3 (no "Pay now", no receipt; button "Open your booking"). Add `lapsing` and its view from the spec's 3b. In `remindExpiringHolds()` call `notifyHostLapsing($reservation)` after the joiner's `send(…, 'expiring')` and before the `expiry_reminded_at` stamp. The window, statuses and stamp do not change.
- [ ] **Step 4: Run `JourneyEmailsTest`, `BookingNotificationsTest` and `ReservationExpiryTest`.** Expected: all pass.
- [ ] **Step 5: Commit and push.** `git commit -m "feat: nudge the host before a request lapses and stop telling the joiner to pay"`.

---

### Task 3: Receipt received, and refund sent

**Files:**
- Create: `resources/views/emails/receipt-received.blade.php`, `resources/views/emails/refund-sent.blade.php`
- Modify: `app/Mail/BookingMail.php`, `app/Services/ReservationService.php` (`submitPayment` ~97, `markRefunded` ~371)
- Test: `tests/Feature/JourneyEmailsTest.php`; `RefundTest`, `ReservationStateMachineTest`, `ReservationShowPageTest` must still pass

**Interfaces:**
- Consumes: Task 1's positional subjects (`%3$s` is the refund amount).
- Produces: kinds `receipt` (`'%1$s has your receipt for %2$s'`, view `emails.receipt-received`) and `refunded` (`'%1$s has refunded %3$s'`, view `emails.refund-sent`). The receipt's figures come from `$reservation->latestPayment()->first()` (a fresh query, not a loaded relation); the refund's from `refund_due`, `refunded_at` and `refund_note`.

- [ ] **Step 1: Write the failing tests:**

```php
it('tells a joiner their receipt is with the host', function () {
    // confirmed journeyBooking(); submitPayment($r, ['method' => 'GCash', 'reference_no' => '4821 7730'])
    // BookingMail 'receipt', subject 'Ridgeline Treks has your receipt for Pulag Sunrise Trek',
    // html has 'GCash · reference 4821 7730 · sent '.now()->format('j M Y'); PaymentSubmittedMail still goes to the host once
});
it('leaves out what a receipt does not say', function () {
    // method and reference null: html has 'sent ' and the date, and does not contain 'reference'
});
it('tells a joiner when the host has sent the refund, once', function () {
    // cancelled booking, refund_due 1500: markRefunded($r, $host, 'Sent by GCash to 0917 ••• 0001')
    // BookingMail 'refunded', subject 'Ridgeline Treks has refunded PHP 1,500', html has
    // 'Marked sent on '.now()->format('j M Y').'. It should be with you already.', the note, 'ask Ridgeline Treks';
    // a second markRefunded() sends nothing more
});
it('says nothing about a refund that was not owed', function () {
    // refund_due null: markRefunded() sends no mail
});
it('leaves out the quote box when the host wrote no note', function () { /* assertDontSeeInHtml('border-left') */ });
it('names the refund in the host\'s own currency', function () {
    // HostProfile currency 'USD': subject 'Ridgeline Treks has refunded USD 1,500'
});
```

- [ ] **Step 2: Run to confirm failure.** `./vendor/bin/pest tests/Feature/JourneyEmailsTest.php --filter "receipt|refund"`. Expected: FAIL.
- [ ] **Step 3: Implement** the two kinds and views from the spec's emails 4 and 6; the receipt line is built from only what was entered, joined by " · ". In `submitPayment()` send `receipt` after `notifyHost()`. In `markRefunded()` read `$owed = $reservation->owesRefund()` before the update and send `refunded` after it only when `$owed`.
- [ ] **Step 4: Run `JourneyEmailsTest`, `RefundTest`, `ReservationStateMachineTest` and `ReservationShowPageTest`.** Expected: all pass.
- [ ] **Step 5: Commit and push.** `git commit -m "feat: email the joiner when a receipt arrives and when a refund is sent"`.

---

### Task 4: Pass ready

**Files:**
- Create: `resources/views/emails/pass-ready.blade.php`
- Modify: `app/Mail/BookingMail.php`, `app/Services/BookingNotifier.php`, `app/Services/ReservationService.php` (`verifyPayment` ~192, `markFullyPaid` ~252), `tests/Feature/FakeDataSeederTest.php` (line ~181)
- Test: `tests/Feature/JourneyEmailsTest.php`; `CheckInPassTest`, `RefundTest`, `PaymentDeadlineTest`, `ReservationStateMachineTest`, `FakeDataSeederTest`, `BookingNotificationsTest` must pass

**Interfaces:**
- Consumes: `CheckInService::issueFor(Reservation): int`, the count of passes newly issued.
- Produces: `BookingMail::__construct(Reservation $reservation, string $kind, ?string $reason = null, public int $passes = 0)`; `BookingNotifier::send(Reservation $reservation, string $kind, ?string $reason = null, int $passes = 0): void`; kind `pass_ready` (`'Your pass for %2$s is ready'`, and `'Your passes for %2$s are ready'` when `$passes > 1`; view `emails.pass-ready`, button to `route('reservations.pass', ['token' => …])`).

- [ ] **Step 1: Write the failing tests** (a confirmed booking with named `ReservationParticipant::factory()` rows; `PaymentSubmission::factory()->for($r)` where `verifyPayment` needs a proof):

```php
it('tells a joiner their pass is ready, once', function () {
    // one participant; markFullyPaid($r, $host): BookingMail 'pass_ready', subject 'Your pass for Pulag Sunrise Trek is ready',
    // html has 'Ridgeline Treks recorded your payment — your check-in pass is ready.', route('reservations.pass', token),
    // 'Screenshot or print it — the trailhead may have no signal.', and no 'TRA-' (the pass code is not in the email);
    // a second markFullyPaid() sends nothing more
});
it('counts only the passes it has just issued', function () {
    // four participants, price 1500: verifyPayment($r->fresh(), $host, 1500.0, [$p1->id, $p2->id]) -> subject
    // 'Your passes for Pulag Sunrise Trek are ready', html '2 check-in passes are ready.'; a second PaymentSubmission and
    // verifyPayment(..., [$p3->id, $p4->id]) -> a second mail that also says 2
});
it('puts the balance in the email, with its date', function () {
    // price 1500, full_payment_due_at '2026-12-15 17:00:00': verifyPayment($r->fresh(), $host, 500.0)
    // html has 'PHP 1,000 is still to pay.' and 'by 15 Dec'; markFullyPaid() instead has no 'still to pay';
    // with full_payment_due_at null the line still says it and ends 'your booking page.' with no 'by'
});
it('sends nothing when no pass is newly issued', function () {
    // a booking with no participants (as RefundTest's paidBooking()): markFullyPaid() sends no mail
});
```

- [ ] **Step 2: Run to confirm failure.** `./vendor/bin/pest tests/Feature/JourneyEmailsTest.php --filter "pass"`. Expected: FAIL.
- [ ] **Step 3: Implement** per the spec's email 5. In `verifyPayment()` and `markFullyPaid()` keep `$fresh = $reservation->fresh()`, set `$issued = $this->passes->issueFor($fresh)`, and when `$issued > 0` call `$this->notifier->send($fresh, 'pass_ready', null, $issued)`; return values do not change. The balance line uses `money()['due']` and `nextPaymentDue()?->format('j M')`.
- [ ] **Step 4: Update `FakeDataSeederTest` line ~181** to expect 4 `BookingMail` sends, two `confirmed` and two `pass_ready` (`demoTraveler()` confirms then marks fully paid, for one named traveller each), with a comment saying so. Run the six existing files above plus `JourneyEmailsTest`. Expected: all pass.
- [ ] **Step 5: Commit and push.** `git commit -m "feat: email the joiner when their check-in pass is ready"`.

---

### Task 5: Pre-trip email, and its daily job

**Files:**
- Create: `database/migrations/2026_12_03_120000_add_journey_stamps_to_reservations.php`, `app/Services/TripReminderService.php`, `app/Console/Commands/SendPreTripEmails.php`, `resources/views/emails/pre-trip.blade.php`
- Modify: `app/Mail/BookingMail.php`, `routes/console.php`
- Test: `tests/Feature/JourneyReminderJobsTest.php`

**Interfaces:**
- Produces: two nullable `dateTime` columns on `reservations`, `pre_trip_sent_at` and `after_trip_sent_at`, after `expiry_reminded_at`, in the style of that migration.
- Produces: `TripReminderService::__construct(private BookingNotifier $notifier = new BookingNotifier)`; `sendPreTrip(): int`, the number of bookings told. It takes confirmed reservations with `pre_trip_sent_at` null whose departure is not cancelled and whose `starts_at` date is `now('Asia/Manila')->addDay()->toDateString()` (`whereDate`), sends `pre_trip` to each, stamps it, and returns the count.
- Produces: kind `pre_trip` (`'Tomorrow: %2$s'`, view `emails.pre-trip`); command `reservations:pre-trip`, scheduled `dailyAt('17:00')->timezone('Asia/Manila')`.

- [ ] **Step 1: Write the failing tests** (`JourneyReminderJobsTest`; departures `journeyDeparture(['starts_at' => '2026-12-20', 'ends_at' => '2026-12-21'])`):

```php
it('emails each confirmed booker the evening before, once', function () {
    // $this->travelTo('2026-12-19 09:00:00') = 17:00 Manila. sendPreTrip() returns 1: BookingMail 'pre_trip' to
    // maria@example.com, subject 'Tomorrow: Pulag Sunrise Trek', html 'Pulag Sunrise Trek is tomorrow.', pre_trip_sent_at set;
    // a second run returns 0 and sends nothing more
});
it('counts tomorrow in Manila, not in UTC', function () {
    // travelTo('2026-12-19 18:00:00') = 02:00 on the 20th in Manila: a departure starting 2026-12-20 is today there, not sent;
    // one starting 2026-12-21 is sent
});
it('skips what is not a confirmed seat on a running departure', function () {
    // pending, cancelled, already stamped, a cancelled departure, another day: none sent
});
it('names the pickups, the packing list and the balance', function () {
    // TripMeetup::create(['trip_id' => …, 'kind' => 'pickup', 'time' => '04:30', 'label' => 'Burnham Park, Baguio City',
    //   'address' => 'Session Road', 'note' => 'By the Rizal monument', 'position' => 0]); trip packing_items
    //   ['trail_shoes', 'warm_layer', 'jacket', 'water']: html has 'Meet at 04:30', the label, address and note,
    //   'Bring: Trail shoes, Rain jacket, Warm layer, Water', and (price 1500, nothing paid)
    //   'PHP 1,500 is still to pay. Settle it with Ridgeline Treks before you go.'
});
it('still goes for a trip with no pickup and no packing list', function () {
    // html has neither 'Meet at' nor 'Bring:', and the lead line
});
it('links to the pass when there is one, and to the booking when there is not', function () {
    // a participant with pass_code: 'Open your pass' and route('reservations.pass'); none: 'Open your booking'
});
it('tells a walk-in with no email nothing, and survives a failed send', function () {
    // Reservation::factory()->manual(): no mail, no error; Mail::shouldReceive('to')->andThrow(...) on a normal one: sendPreTrip() returns 1
});
it('runs at 17:00 Manila time', function () {
    // the event in app(\Illuminate\Console\Scheduling\Schedule::class)->events() whose command has 'reservations:pre-trip':
    // expression '0 17 * * *', timezone 'Asia/Manila'; $this->artisan('reservations:pre-trip')->assertSuccessful()
});
```

- [ ] **Step 2: Run to confirm failure.** `./vendor/bin/pest tests/Feature/JourneyReminderJobsTest.php`. Expected: FAIL (no service, no column).
- [ ] **Step 3: Implement** the migration, `TripReminderService::sendPreTrip()` (eager-load `departure.trip.host.hostProfile` and `participants`), the command (modelled on `RemindExpiringHolds`: prints `{n} booking(s) told.`), the `pre_trip` kind and view from the spec's email 7 (pickups from `Trip::meetups()`, packing labels from `PackingItems::resolve($trip->packing_items)`, each part left out when empty), and the schedule line in `routes/console.php`. If `routes/console.php`'s events are not visible in tests, read them from `Artisan::call('schedule:list')`.
- [ ] **Step 4: Run `JourneyReminderJobsTest`, `JourneyEmailsTest` and `BookingNotificationsTest`.** Expected: all pass.
- [ ] **Step 5: Commit and push.** `git commit -m "feat: email a pre-trip note the evening before a departure"`.

---

### Task 6: After-trip email, and its daily job

**Files:**
- Create: `app/Console/Commands/SendAfterTripEmails.php`, `resources/views/emails/after-trip.blade.php`
- Modify: `app/Services/TripReminderService.php`, `app/Mail/BookingMail.php`, `routes/console.php`, `docs/DEPLOY.md` (the line under "Queue & schedule" that names the scheduled commands)
- Test: `tests/Feature/JourneyReminderJobsTest.php`

**Interfaces:**
- Consumes: Task 5's stamp columns and `TripReminderService`.
- Produces: `TripReminderService::sendAfterTrip(): int`: confirmed reservations with `after_trip_sent_at` null whose departure is not cancelled and whose last day, `ends_at` or else `starts_at`, is `now('Asia/Manila')->subDay()->toDateString()`; sends `after_trip`, stamps, returns the count. Kind `after_trip` (`'How was %2$s?'`, view `emails.after-trip`); command `reservations:after-trip`, scheduled `dailyAt('10:00')->timezone('Asia/Manila')`.

- [ ] **Step 1: Write the failing tests:**

```php
it('emails each confirmed booker the morning after the last day, once', function () {
    // departure 2026-12-20 to 2026-12-21; travelTo('2026-12-22 02:00:00') = 10:00 Manila: sendAfterTrip() returns 1,
    // BookingMail 'after_trip', subject 'How was Pulag Sunrise Trek?', after_trip_sent_at set; a second run sends nothing
});
it('uses the start date when there is no end date', function () { /* ends_at null, starts_at 2026-12-21 */ });
it('counts yesterday in Manila, not in UTC', function () {
    // travelTo('2026-12-21 17:00:00') = 01:00 on the 22nd in Manila: a trip whose last day is the 21st is sent, one ending the 20th is not
});
it('is not sent on the last day itself, or for a cancelled departure or booking', function () { /* none sent */ });
it('gives an account holder the review button and a guest the booking button', function () {
    // joiner_id set: 'Rate this trip' and route('trips.show', $trip); guest: no 'Rate this trip', 'Open your booking';
    // both have 'Share this trip'
});
it('runs at 10:00 Manila time', function () { /* expression '0 10 * * *', timezone 'Asia/Manila'; the command succeeds */ });
```

- [ ] **Step 2: Run to confirm failure.** `./vendor/bin/pest tests/Feature/JourneyReminderJobsTest.php --filter "morning|end date|yesterday|last day|review button|10:00"`. Expected: FAIL.
- [ ] **Step 3: Implement** `sendAfterTrip()` (`whereDate('ends_at', $d)` or `ends_at` null and `whereDate('starts_at', $d)`), the command, the `after_trip` kind and view from the spec's email 8 (the review sentence and "Rate this trip" only when `joiner_id` is set; otherwise one button, "Open your booking"), the schedule line, and `docs/DEPLOY.md`'s schedule line adding `reservations:pre-trip` (17:00 Manila) and `reservations:after-trip` (10:00 Manila).
- [ ] **Step 4: Run `JourneyReminderJobsTest` and `JourneyEmailsTest`.** Expected: all pass.
- [ ] **Step 5: Commit and push.** `git commit -m "feat: email the booker the morning after a trip ends"`.

---

### Task 7: The local preview page, the switch-on notes, and a look

**Files:**
- Create: `app/Http/Controllers/DevMailPreviewController.php`, `resources/views/dev/mail-preview.blade.php`
- Modify: `routes/web.php` (one route; do not run Pint on it), `app/Mail/BookingMail.php`, `app/Mail/HostRequestMail.php`, `docs/DEPLOY.md`
- Test: `tests/Feature/DevMailPreviewTest.php`

**Interfaces:**
- Consumes: every kind from Tasks 1–6.
- Produces: `BookingMail::kinds(): array` and `HostRequestMail::kinds(): array` (the kind names); route `GET /dev/mail`, name `dev.mail`, query `reservation` (an id), handled by `DevMailPreviewController::__invoke(Request $request)`: `abort_unless(app()->isLocal(), 404)`; lists the 20 newest reservations; for the chosen one (default the newest) shows each kind's subject, the address it would go to and its rendered HTML in a sandboxed `srcdoc` iframe. `pass_ready` is shown with 1 pass. Where a booking has nothing to show, that email is rendered on an unsaved copy (`replicate()`, relations set) with a visible "sample figures" note beside it: `refunded` on a booking owed no refund (sample `refund_due` of 1500), `pass_ready` and `pre_trip` on one that owes nothing (the copy has no payments, so the whole price is due). It sends nothing and writes nothing.

- [ ] **Step 1: Write the failing tests:**

```php
it('shows every email for a booking, in the local environment', function () {
    // $this->app['env'] = 'local'; $r = journeyBooking(); get(route('dev.mail'))->assertOk(): sees each subject, e.g.
    // 'Your request for Pulag Sunrise Trek is with Ridgeline Treks' and 'Maria Santos asked to join Pulag Sunrise Trek'
});
it('is a 404 anywhere else', function () { /* testing environment: assertNotFound() */ });
it('writes nothing', function () {
    // Mail::fake(); a confirmed booking on a departure starting tomorrow: after the request, Mail::assertNothingSent(),
    // pre_trip_sent_at, after_trip_sent_at and expiry_reminded_at still null, Reservation::count() unchanged
});
it('renders a note, not an error, with no bookings', function () { /* local, empty database: assertOk(), sees 'No bookings yet' */ });
it('fills in sample figures where a booking has none, and says so', function () {
    // a confirmed booking with no refund_due and nothing owing (fully_paid_at set): the page says 'sample figures',
    // shows 'PHP 1,500 is still to pay' for pass_ready and pre_trip and 'has refunded PHP 1,500'; the booking row is unchanged
});
it('renders every kind for a guest booking and an account holder\'s', function () {
    // foreach BookingMail::kinds() × [journeyBooking(), journeyBooking(['joiner_id' => a joiner's id])]:
    // (new BookingMail($r, $kind, null, 1))->render() is a non-empty string without 'TRA-' (no pass code in any email);
    // likewise HostRequestMail::kinds()
});
```

- [ ] **Step 2: Run to confirm failure.** `./vendor/bin/pest tests/Feature/DevMailPreviewTest.php`. Expected: FAIL (no route).
- [ ] **Step 3: Implement** the two `kinds()` methods, the controller, a plain Blade view (no layout or Vite; a list of bookings as links, then a block per kind), and the route. Add an "Email" section to `docs/DEPLOY.md` with the spec's "Switching delivery on later" list, including the `mailLink()` note.
- [ ] **Step 4: Run `DevMailPreviewTest`, `JourneyEmailsTest`, `JourneyReminderJobsTest`.** Expected: all pass.
- [ ] **Step 5: Migrate the dev database and look.** `php artisan migrate` (adds the two columns), then open `https://terra.test/dev/mail` in the browser pane and read each email at 375px and at 560px against the spec's wording; fix any wording or layout slip it shows. Do not create bookings in the dev database; if it has none, say so, and look at the emails rendered from a throwaway script on an in-memory database instead (kept in the scratchpad, not the repo).
- [ ] **Step 6: Read the whole change once** (`git diff <first task's parent>..HEAD --stat`, then the diff): every spec section has its task, no name differs between tasks, nothing outside the named files changed.
- [ ] **Step 7: Run the union of the files named above one last time, commit and push.** `git commit -m "feat: add a local-only preview page for the booking emails"`; in the final message list every file run and say nothing else was.

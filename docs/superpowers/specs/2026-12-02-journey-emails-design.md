# Journey emails: a message at each step, from booking to the morning after

**Date:** 2026-12-03
**Status:** Approved 2026-12-03.

## Why

"email notifications for each user travel step from registration to trip completion". In this app a joiner's registration is the booking itself: the join form that asks the host for a seat. Today the booking emails go out at only five points, mostly when something goes wrong or the host acts: the seat is granted, a payment is refused, a request is about to lapse, a booking is cancelled, a departure is called off. Between "request sent" and the day of the trip a joiner hears nothing about most of their own journey. A guest, who has no account, hears nothing at all, although the join form says "We need an email — your booking link goes there." The host is mailed when a receipt is uploaded, and not when somebody asks to join.

Shown these gaps (nothing goes out for booking received, receipt received, pass ready, a refund, the day before or the day after, and guests get nothing), the user said "add these", then "lets email the host when a joiner book as well" and "keep the delivery on hold for now".

## What it is

Six new emails to the joiner, one new email to the host, and one existing email rewritten.

- **New to the joiner:** booking received, receipt received, pass ready, refund sent, pre-trip, after the trip.
- **New to the host:** a request to join has arrived, and, from the job that already watches requests about to lapse, a nudge that one is about to.
- **Rewritten:** the joiner's warning that a request is about to lapse. Today it tells them to pay for a seat they have not been given.
- **Delivery stays on hold.** Mail still goes to the log, the sender is unchanged, and no mail account or provider is set up. This design says how to see the emails meanwhile and how to switch delivery on later.

### The journey, today and after

| Step | The joiner gets today | After this |
|---|---|---|
| Request sent | Nothing. A sign-in link, only if they made an account or the address already had one. | **1** Booking received. The host gets **2** New request. |
| Host has not answered, last 3 hours before it lapses | "Your seat … is about to be released", which tells them to pay. | **3** Reworded: the request lapses, nothing to pay yet. The host gets a nudge (**3b**). |
| Host grants the seat | Confirmed, with a calendar invite. | Unchanged. |
| Receipt uploaded | Nothing. The host is mailed. | **4** Receipt received. |
| Host refuses the receipt | "could not verify your payment". | Unchanged. |
| Host records the payment and a pass is issued | Nothing. | **5** Pass ready. |
| Booking cancelled, request lapsed, departure called off | Cancelled / departure cancelled. | Unchanged. |
| Host marks a refund sent | Nothing. | **6** Refund sent. |
| The evening before the trip | Nothing. | **7** Pre-trip. |
| The morning after the last day | Nothing. | **8** After the trip. |

The numbers are the ones on the mock-ups shown while this was designed: a journey map and the emails drawn in today's email shell (3b was not drawn). The mock-ups are not kept in the repo, as earlier specs' were not, so the words and the shell described below are the guide. Where the words differ from the mock-ups it is on purpose: the lapse time is the real time left, and the after-trip button is "Rate this trip".

## The emails

Greeting, dates and money follow the emails that exist: "Hi {name}," where the name is the booking's contact name; dates as "Sat, 20 Dec 2026"; money in the host's currency as "PHP 1,500". An email to a joiner goes to the booking's own address (`Reservation::recipientEmail()`: the account's email, else the one typed on the form), so a guest is included, and a host's walk-in with no email gets nothing, as today. Unless it says otherwise, a button opens the booker's permanent booking link, `/r/{token}`.

**1. Booking received.** To the booker, the moment the booking is saved.
- Subject: "Your request for {trip} is with {host}".
- Says: **Your request to join {trip} is with {host}.** Date and seats. "Nothing to pay yet. {host} looks at every request; if nobody answers within 24 hours it lapses and the seats are released. You pay them directly once your seat is granted." The 24 is the booking's own hold, not a number typed into the email.
- Button "Open your booking". Small note: "Save that link — it is how you get back to this booking." (the words the confirmed email already uses).

**2. New request.** To the host, the same moment.
- Subject: "{joiner} asked to join {trip}".
- Says: **{joiner} asked to join {trip}.** Date and seats. "Confirm the seat or cancel the booking on the roster. If you do not answer within 24 hours the request lapses and the seats go back on sale."
- Button "Open the roster" (`host.roster`). Host footer (see below).

**3. Request about to lapse, to the joiner (rewritten).**
- Today's email says "Your seat on {trip} is held for {remaining} more … If you have already paid, upload your receipt … Pay now". A request cannot be paid: `ReservationService::submitPayment()` takes only a confirmed seat, and the booking page says "{host} is reviewing your request. You'll pay once your seat is granted." The wording is left over from the old pay-first order.
- New subject: "Your request for {trip} lapses in about {remaining}".
- Says: **Your request for {trip} lapses in about {remaining}.** "{host} has not answered yet. If they do not, the seats are released and you can book again. Nothing to pay in the meantime — you pay them directly once your seat is granted." Button "Open your booking".
- Same hourly job, same once-only stamp, same last-3-hours window as today. The two older statuses (`awaiting_payment`, `payment_submitted`) exist only on bookings from the pay-first order and get the same words, because nothing in the current flow lets anyone pay before a seat is granted.

**3b. Request about to lapse, to the host (new).** The same job, the same moment, the same stamp.
- Subject: "{joiner}'s request for {trip} lapses in about {remaining}".
- Says: "{joiner} asked to join {trip} ({date} · {n} seats) and has had no answer. The request lapses in about {remaining}. Confirm the seat or cancel the booking on the roster before then; if you do neither, the seats go back on sale and {joiner} is told the request lapsed." Button "Open the roster". Host footer.
- This is a call of mine and can be dropped without touching anything else. Only the host can save the request, so without it a host who missed email 2 loses the booking and the joiner gets "cancelled".

**4. Receipt received.** To the booker, right after a receipt is uploaded (the host is mailed too, as today).
- Subject: "{host} has your receipt for {trip}".
- Says: **Your receipt is with {host}.** A line from what was entered, leaving out what was not: "{method} · reference {reference} · sent {date}". "They check it against their own records, then record your payment. You will get your check-in pass as soon as they do — nothing more to do now." Button "Open your booking".

**5. Pass ready.** To the booker, when the host records a payment and at least one pass is newly issued (`CheckInService::issueFor()` returns how many it issued).
- Subject: "Your pass for {trip} is ready"; for more than one, "Your passes for {trip} are ready".
- Says: **{host} recorded your payment — your check-in pass is ready.** (For more than one: "{n} check-in passes are ready.") "{date} · meeting at {meetup point}". If a balance is owed, an amber line: "{amount} is still to pay. You can send it from your booking page by {date}." (no "by …" when the trip sets no deadline).
- Button "Open your pass" (`reservations.pass`). Small note: "Screenshot or print it — the trailhead may have no signal." (the words on the booking page).
- No pass code and no QR code goes in the email; the button opens the page that has them.

**6. Refund sent.** To the booker, when the host taps "Mark refunded" on a booking that was owed a refund and not yet marked.
- Subject: "{host} has refunded {amount}".
- Says: **{host} has refunded {amount}.** "Marked sent on {date}. It should be with you already." (the words on the booking page). The host's own note, if they wrote one, in the tinted quote box. "If it has not arrived, ask {host} — the transfer is between the two of you." Button "Open your booking".
- The amount is the booking's `refund_due`.

**7. Pre-trip.** To the booker of each confirmed seat, at 17:00 Manila time the day before the departure.
- Subject: "Tomorrow: {trip}".
- Says: **{trip} is tomorrow.** "{date} · with {host}". For each pickup point (`Trip::meetups()`, in the host's order): **Meet at {time}**, the time as the trip page shows it (`TripMeetup::time_label`, 24-hour, "04:30"), then the label, address and the host's note ("look for the blue van"); without a time the line starts with the label. "Bring: {packing items}" when the trip lists any, in the app's own labels from `PackingItems::resolve()` ("Trail shoes", "Rain jacket", "Warm layer", "Water"). If a balance is owed, an amber line: "{amount} is still to pay. Settle it with {host} before you go."
- Button "Open your pass" when the booking has a pass, otherwise "Open your booking".

**8. After the trip.** To the booker of each confirmed seat, at 10:00 Manila time on the morning after the departure's last day.
- Subject: "How was {trip}?".
- Says: **Thanks for joining {host} on {trip}.** "How was it? A short review helps the next joiner know what to expect." Button "Rate this trip" (the trip page, where the button of that name opens the review box). Small note: "Want a picture of the trip to post? Open your booking and tap Share this trip."
- A booking with no `joiner_id` (a guest, or an address that has an account whose sign-in link was never clicked) cannot review, because `ReviewGate` wants a signed-in joiner with a confirmed booking. Their email keeps the thanks and the share note, drops the review sentence, and its one button is "Open your booking".

### What an email is made of

Every email is the existing shell, `x-mail.layout`: the joinr.ph wordmark, paragraphs, a bold lead line, a pine pill button (`#2C3826`, cream text), small muted notes (13px, `#8A857A`), an amber line (`#A8761F`) for money still to pay, a tinted quote box (`#FBEDE7` with a 3px terracotta left edge) for a host's own words, a rule, and a footer. Plain inline styles, at most 560px wide. Nothing is drawn beyond the wordmark.

The footer today reads "joinr.ph never holds your money — you pay your host directly.", which is wrong in a host's inbox. The layout takes a footer line, and host emails (2, 3b and the existing "payment submitted" mail) use: "You are getting this because you host {trip} on joinr.ph."

## When each one goes, and only once

- **1, 2, 4, 5, 6** go at the moment the thing happens, from the service method that makes the change, through `BookingNotifier` like the five that exist. It already reports a failed send and carries on, so a dead mail server never undoes a booking.
- **1 and 2** go after the booking's database transaction has committed, not inside it. A booking that rolls back must not have announced itself, and a slow mail server must not hold the departure's row lock while other people try to book.
- **1 and 2** are sent by `RegistrationService::register()`, not by `ReservationService::reserve()`, so a host adding a walk-in sends nothing.
- **3 and 3b** go from the hourly `reservations:remind` job, once, by the `expiry_reminded_at` stamp that exists.
- **5** goes only when `issueFor()` newly issues at least one pass, from `verifyPayment()` and `markFullyPaid()`. Passes already issued are not counted again, so tapping "Accept payment" twice sends one email. A group where two of four have paid gets "2 check-in passes are ready" and later "2 check-in passes are ready" for the other two. A booking that is un-marked and re-marked gets new pass codes, and so a new email.
- **6** goes only when a refund was owed and not yet marked, so a second tap sends nothing.
- **7 and 8** are two new daily jobs, each with its own once-only stamp: `pre_trip_sent_at` and `after_trip_sent_at`, two nullable datetime columns on `reservations`, added the way `expiry_reminded_at` was. The stamp is set whether or not the send worked; a failure is reported and not retried, as it is today.
  - They run in **Asia/Manila** time, as `Premium::today()` and `PlaceService` already count the day. The app clock is UTC.
  - **7** picks confirmed bookings whose departure (not cancelled) starts tomorrow in Manila, at 17:00. Philippine trips often leave before dawn, so the evening before is when it is still useful.
  - **8** picks confirmed bookings whose departure (not cancelled) had its last day yesterday in Manila (the end date, or the start date when there is none), at 10:00. It is not hung on the completion job: `departures:complete` ran at 08:00 Manila and completed a trip that has an end date on its last morning, so an email tied to it would reach people mid-trip (since fixed: it now completes the morning after the last day). At 10:00 on the morning after, the departure is completed and the review box and the share picture are open.
  - Amended at the final review: the email goes only for a departure that is completed, and its last day may be up to three days back. A trip with no end date was left open by `departures:complete` when that job ran in the first second of the day (it compared the start date with now minus a day, to the second; since fixed, it now compares days), and a scheduler that was down leaves a departure open too, so at 10:00 on the morning after the departure is not always completed yet. The email then waits for a later day's run, instead of sending "Rate this trip" before there is a review box; the stamp still keeps it to one email.

## Guests, accounts and the booking link

The join form says a booking link will be emailed to the address it asks for. Email 1 is that email, and its button is the booking's permanent link, the credential a guest keeps.

A booker who ticks "create an account", and a booker whose address already has an account, are also sent the sign-in link the app already sends. That link works once and for 30 minutes and shows no booking, so it cannot stand in for the booking link, and the two emails are not merged. A booker in either case gets both at once.

## Seeing the emails while delivery is on hold

The log driver writes the raw message text into the log. It does not show how an email looks.

A **local-only preview page**, `/dev/mail`, solves that. It answers only where `app()->isLocal()` is true (the home page's preview uses the same test) and is a 404 on any other environment. It lists the newest bookings in the local database; for the one chosen, it shows each email kind as the recipient would see it, with the subject and the address above it. It sends nothing and writes nothing: previewing 7 or 8 must not set a stamp. Where a booking has nothing to show (no refund owed, no balance), the page fills in sample figures and says so.

## Switching delivery on later

Nothing here is set up now. When delivery is wanted, in this order:

1. Choose a mail provider (an SMTP service or an API one). Some need a Composer package.
2. Verify the joinr.ph domain with it: SPF, DKIM and a DMARC record, so the mail is not treated as spam.
3. Pick a real sender on the domain and set `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`. Today it is `hello@example.com`.
4. Set `APP_URL` to exactly `https://joinr.ph`. Every button in these emails is built from it (see "Public address, https and proxies" in `docs/DEPLOY.md`).
5. Set `MAIL_MAILER` and the provider's values on the server, then `php artisan config:cache`.
6. Send one real booking's emails to an address of your own and read them in Gmail and on a phone: the links, the calendar invite on "confirmed", the amber and quote boxes.
7. Two things to decide then, not now. Sends are immediate today, so a slow provider slows the tap that triggers it; queueing is one `ShouldQueue` per mail class plus the queue worker `docs/DEPLOY.md` describes. And `RegistrationService::mailLink()` sends the sign-in link inside the booking's transaction, holding the departure's row lock while the provider answers; move it after the commit before delivery goes live.

The build copies this list into `docs/DEPLOY.md`.

## Goals

1. A joiner, signed in or not, is told at each step of their booking, and the booking link the join form promises arrives.
2. A host hears when someone asks to join, and again before that request lapses.
3. No email is wrong: none tells a joiner to pay before they can, none arrives on the wrong day, none goes twice.
4. The emails can be looked at on a laptop before any delivery is set up.

## Non-goals

- Setting up delivery: provider, domain records, sender, queue.
- Email settings: opt-out, unsubscribe, digests or muting for a busy host, an in-app list of notifications, SMS or push. Every email here is about a booking the person made.
- A welcome email when an account is made. The journey here starts at the booking.
- Emails to the other travellers on a group booking. The booker is written to, as today, and passes everyone's link on.
- Telling a host about other changes (a joiner cancelling, a traveller completing their details). Not asked for.
- Changing the five existing emails, apart from the rewrite in 3 and the host footer.
- Changing when trips are completed, the sign-in link email, chat or waitlist emails.

## It fails if

- An email announces something that did not happen: a booking that rolled back, a second "pass ready" for a pass already announced, a refund email for a refund not owed, a pre-trip for a request nobody granted.
- The same email goes twice, from a double tap or a job run twice.
- A failed send changes a booking in any way.
- A joiner is told to pay for a seat they have not been given.
- The day-before email arrives after the trip has begun, or the after-trip email arrives while the trip is still running.
- An email to a joiner goes to anyone but that booking's address, or a button needs a sign-in a guest does not have.
- A pass code or a QR code is in an email.
- A host's email says joinr.ph holds their money in the footer, or any email shows a label the app does not have.
- The preview page answers outside the local environment.

## Constraints

- Laravel 12, Livewire 3, Pest. No new dependency.
- Mail stays on the `log` driver; nothing in `.env` for delivery changes.
- Every send goes through `BookingNotifier`.
- Words are the app's own where it has them: "Open your booking", "Open the roster", "Confirm seat", "Cancel booking", "Accept payment", "Mark refunded", "Share this trip", "Rate this trip", "Screenshot or print it — the trailhead may have no signal.", "Marked sent on {date}. It should be with you already.", and the packing labels. The brand is written joinr.ph, and "joiner" is used without explanation.
- Dates and times in an email are shown as the booking page shows them. They are the host's wall-clock values stored under a UTC setting, so nothing is converted to Manila time for display; Manila time only decides which day it is for the two daily jobs.
- Run only the tests for the files touched. No full sweep.
- The dev database and the hand-test accounts (`testhost@terra.test`, `testjoiner@terra.test`) are used for looking, never changed by the emails' preview.

## Approaches considered

| Question | Options | Chosen, and why |
|---|---|---|
| How the emails are wired in | **A.** Grow what is there: new kinds on `BookingMail`, one new host mail, each sent by `BookingNotifier` from the service method that changes the booking. **B.** The services announce events and one listener turns each into an email. **C.** Laravel Notifications, one class per step. | **A.** It follows how the app already works: every state change calls `BookingNotifier` directly, and `app/` has no events, listeners or notifications. B and C each add a layer, and then either move the five emails that work into it (churn) or leave two ways of sending. What C is good at, per-person opt-out and an in-app list, was not asked for and can be added when it is. |
| What email 1 links to | The sign-in link the app already emails; the permanent booking link | The permanent booking link. The sign-in link works once, for 30 minutes, and shows no booking. The form promises guests a link they can keep. |
| The "about to be released" email | Leave it; reword it; drop it | Reword it, and nudge the host from the same job. As it stands it tells a joiner to pay for a seat they have not been given, and only the host can save the request. |
| When 7 and 8 go | Off the daily "departure completed" job; their own jobs in Manila time | Their own jobs, for the reasons under "When each one goes". |
| Sending | Right away, as today; queued | Right away, as today. `docs/DEPLOY.md` says the app's emails are sent straight away; queueing is a later, small step per mail class. |
| Seeing emails while delivery is on hold | Read the log; a local-only preview page; a local mail catcher | The preview page. The log shows raw text, not the look. A catcher means changing the mailer and installing something, and delivery is to be left alone. |

## Where it goes in the code (approach A)

- `app/Mail/BookingMail.php`: six new kinds, `received`, `receipt`, `pass_ready`, `refunded`, `pre_trip`, `after_trip`, each with a subject and a view in `resources/views/emails/`. The `expiring` view is rewritten. No calendar invite on any new kind.
- `app/Mail/` : one new host mailable, modelled on `PaymentSubmittedMail`, with two kinds: a new request, and a request about to lapse.
- `resources/views/components/mail/layout.blade.php`: a footer line the caller can set.
- `app/Services/BookingNotifier.php`: the two host sends beside `notifyHost()`.
- `app/Services/RegistrationService.php`, `register()`: send 1 and 2 once the transaction has returned.
- `app/Services/ReservationService.php`: `submitPayment()` (4), `verifyPayment()` and `markFullyPaid()` (5, on `issueFor()`'s count), `markRefunded()` (6, only when `owesRefund()` was true before it ran), `remindExpiringHolds()` (3 and 3b).
- One migration for the two stamp columns. Two artisan commands for 7 and 8, scheduled in `routes/console.php` with `->timezone('Asia/Manila')`, at 17:00 and 10:00.
- A local-only route, controller and view for `/dev/mail`.
- `docs/DEPLOY.md`: a short "Email" section carrying the switch-on list, and the two new jobs added to the line under "Queue & schedule" that names the scheduled commands.

## Testing

Pest, only the files touched. No browser test: nothing new is drawn in the browser, and the preview page is covered by a feature test.

- **Who gets what, and when:** each of 1, 2, 4, 5, 6 sends one email of the right kind to the right address, for a guest, an account holder and a host; a walk-in the host added sends none; a booking that fails inside the transaction sends none; a send that throws changes nothing.
- **Once only:** accepting a payment twice sends one "pass ready"; a group paying in two parts sends two, each counting only its own passes; a second "Mark refunded" sends nothing, and neither does one on a booking owed nothing; the lapse job and both daily jobs, run twice, send once.
- **The two daily jobs:** 7 picks confirmed bookings on a departure that starts tomorrow in Manila and skips pending, cancelled, and cancelled-departure ones; 8 picks confirmed bookings whose last day was yesterday, by end date or by start date; the clock is Manila's (checked on either side of 17:00 and 10:00); the schedule entries carry the Manila timezone.
- **Content:** every kind renders for a guest and for an account holder; the lapse email no longer says "Pay now" or asks for a receipt; the host footer is on every host email; no pass code appears in any email; the after-trip email has the review button for an account holder and the booking button for a guest.
- **The preview page:** reachable in the local environment, absent elsewhere, and it writes nothing.
- **Tests that will change:** the ones that count `BookingMail` sends (`BookingNotificationsTest`, `FakeDataSeederTest`) and any that expect a booking, a payment or a refund to send nothing.
- **By eye:** every email rendered through the preview page, at 375px and at 560px, read against the descriptions above.

## Calls made here, to check

1. **Email 1 carries the permanent booking link,** and a booker with an account is sent both it and the sign-in link, at once.
2. **The host gets 2 for every online booking, and a nudge (3b) before the request lapses.** The nudge can be dropped alone.
3. **The "about to be released" email is rewritten, not removed,** and the older statuses get the same words.
4. **Pass ready goes once per batch of newly issued passes,** so a group can get it more than once.
5. **Pre-trip at 17:00 Manila the day before; after-trip at 10:00 Manila the morning after the last day.** The two times are mine.
6. **After the trip:** the button reads "Rate this trip", the words of the button it leads to; an account-less booking gets the booking link in its place.
7. **Pre-trip goes to confirmed bookings only,** lists every pickup point, the packing list and any balance, and links to the pass when there is one.
8. **Host emails get their own footer,** and so does the existing "payment submitted" email.
9. **Sending stays immediate; no opt-out; one host email per request.**
10. **The preview page** is local-only and shows sample figures where a booking has none.
11. **The switch-on list is also copied into `docs/DEPLOY.md`** by the build.
12. **Subjects and copy** are drafts in the app's plain voice, with no emoji, and are meant to be edited.

## Left to the builder

Class, method and migration names; how `BookingMail` carries what the new kinds need (the number of passes, the refund note) and builds subjects that name two things; how the lapse job sends two emails; the preview page's layout; how the pre-trip lists several pickup points and copes with none; wording changes to fit real data (a trip with no meetup point, a receipt with no reference number); how the layout takes its footer.

## Honest limits

- Nothing is delivered until delivery is switched on; the pictures and the preview page are how the emails are checked meanwhile.
- A failed send is reported and not retried, and the stamp is set anyway. If the scheduler misses a day, that day's 7 and 8 do not go.
- A seat granted after 17:00 the evening before gets no pre-trip email; it has just had its confirmation. A host who moves a departure after its pre-trip went out does not trigger a second.
- A joiner who is signed out when they tap "Rate this trip" lands on the trip page and has to sign in first. An account made at booking has no password, so they ask for a sign-in link. A one-tap route into the review box is a later step.
- Guests cannot review. That is the rule today and this design does not change it.
- Co-travellers on a group booking get nothing; the booker passes the booking link on.
- No unsubscribe link: each email is about a booking the person made.
- Noticed, not changed here, and fixed afterwards (2026-12-03): the daily completion job completed a multi-day trip on its last morning, 08:00 Manila, which opened reviews and the share picture while the trip was still running. It now completes a trip the morning after its last day.

# Sign-up feature tour — Design

**Date:** 2026-11-30
**Status:** Approved
**Scope:** The registration page. When someone picks Joiner or Host, it shows that side's features as small drawn screens of the app.

## Intent

The user asked: "on the registration page. let show our features to the user when they select Joiner/Host. i want this to be visual and complete to show them our features". Of three layouts, they picked A.

Today each choice shows one line, the photo panel mixes joiner and host points, and phones show no features at all.

## Goals

1. Picking Joiner or Host shows that side's features: in the left panel on wide screens, under the choice on phones.
2. It is visual: each step is a small drawn screen of the app, with its features beside it.
3. It is complete: every feature that side has today is in one of its four steps.
4. Signing up stays as quick as today.

## Non-goals

- The log-in page keeps its photo panel and its three lines.
- The sign-up fields, Google sign-up and role rules stay as they are.
- Screenshots, video, or a separate features page.

## Anti-goals (a failure even if it technically works)

- A feature the app does not have.
- A Premium part that reads as free.
- Movement that cannot be stopped, or that plays for someone whose device asks for less motion.
- A sign-up form that is hard to reach on a phone.
- A drawn screen that looks like a real trip someone could book.

## Constraints

- Laravel 12, Livewire 3.8, Alpine, Tailwind 3.4. No new dependency, and no new photos.
- The tour changes with the choice without reloading the page.
- Its text passes WCAG AA. The automatic check skips text over pictures, so that text is measured by hand.
- "joinr.ph" is written this way. "Joiner" is used like "traveller" and never explained.

## Approaches considered

| Option | Trade-off |
|---|---|
| **A. The photo panel becomes a tour of the picked side** *(chosen)* | Always beside the choice, with no extra step. Phones get a swipeable version. |
| B. A feature grid under the form | Everything at once, but most people would have to scroll to see it. |
| C. A full-screen tour before the form | The most visual, but an extra step before signing up. |

The screens are drawn in the app's own style, not screenshots, which go out of date and load slowly.

## Design

### Wide screens

The left panel keeps the mountain photo, darkened, and "Join ka na". Under it are four step buttons, all visible, so people can see how much there is. Below them is the current step: its drawn screen and its feature list.

```
┌──────────────────────────────────────┐
│ joinr.ph                             │
│ Join ka na                           │
│ [Find] [Book] [Trip day] [Your map]  │
│ ┌────────────┐  ✓ feature            │
│ │  drawn     │  ✓ feature            │
│ │  screen    │  ✓ feature            │
│ └────────────┘                       │
└──────────────────────────────────────┘
```

### Phones

*Replaced by [four rows](2026-11-30-signup-tour-phone-rows-design.md).*

Under the Joiner and Host cards, the same four steps swipe sideways one card at a time, each with a smaller drawn screen and its feature list. Dots show the position. The form follows.

### Behaviour

- The tour changes with the choice and starts at step 1. A "sign up as host" link opens on the host tour.
- On wide screens it moves to the next step every 6 seconds. It stops for good once someone picks a step, and pauses while the pointer or keyboard focus is on it. It never moves by itself on phones, where it would fight the swipe, or for someone who asks for less motion.
- Added after review: a Pause button after the step buttons, so that anyone, screen reader users included, can find a way to stop it. It turns into Play, which starts the tour again; picking a step also stops it. Someone who asks for less motion sees no button, as nothing moves.
- Each drawn screen carries a small "Example" label, as the home page's example map does. Its names and prices are made up and generic.
- Premium parts carry a "Premium" tag that says what is free.

### Joiner steps

| Step | Drawn screen | Features listed |
|---|---|---|
| Find your trip | Two trip cards and a host with a Follow button | Search trips and filter by province, type and more · Visit host pages and follow the hosts you like |
| Book your seat | A booking for two, with a pay-by date and a proof upload | Book for yourself or your group · Join the waitlist when a date is full · Add an ID when a trip asks for one · Pay your host directly and send proof before the deadline · Get email updates on your booking · Change travellers or cancel from your booking page · Bring in bookings you made before signing up |
| Trip day | A QR pass and a chat message | Your QR pass for check-in · Chat with your group · My trips on a calendar, with holidays · Add trips to your phone's calendar |
| Your Philippines | A shaded map and a share picture | Your map fills in as you travel, deeper where you go more · Share it as a story picture · Rate your trips and hosts. **Premium:** free shows your latest 3 trips on the map; Premium shows them all, plus two more picture styles. |

### Host steps

| Step | Drawn screen | Features listed |
|---|---|---|
| Your own page | A host page with a photo post and followers | Your own page at joinr.ph/yourname · Pick its colour, backdrop and vibe tags · Post photos and gain followers · Add payment accounts and QR codes that joiners see when they pay |
| Post your trips | The trip form: stops, dates and a price | Several stops, with a day-by-day plan · Trail details and difficulty grades · What's included, with photos, and a packing list · Pickup and drop-off points with map pins · Early-bird prices, down payments and payment deadlines · Many dates at once, or copy a past trip · Your draft saves as you go · Add a place that isn't listed yet. **Premium:** free is trips to 3 places at a time, with any number of dates; Premium is any number of places. |
| Fill your seats | The share panel and a waitlist notice | Share by link, Facebook or QR code · Show a trip to everyone, to followers first, or only by link · The waitlist gets an email when a seat opens |
| Run the trip | Bookings marked "Paid" and "To check", with a scan button | Get an email when someone sends payment proof · Check payments and mark who has paid or been refunded · Add walk-in bookings · Scan QR passes to check joiners in · See your dates on a calendar · Chat with your group and pin a message · Reply to reviews · joinr.ph takes no cut: joiners pay you directly |

### Accessibility

The step buttons work as tabs, with the arrow keys, and say which step is showing. The drawn screens are decoration, hidden from screen readers; the features are written beside them.

## Testing

- Picking Host shows the host steps and none of the joiner's, and the other way round. A `?role=host` link opens on the host tour.
- Every feature listed above is on the page.
- Browser: a click changes the step; the auto-move stops after a click and never starts with less motion; phones swipe; the contrast check passes.

## Left to the builder

The drawing of each screen, the animation, sizes, and where the code lives.

## Honest limits

The drawn screens do not update themselves when the app's real screens change.

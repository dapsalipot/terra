# Wide sign-up: words on the photo, one simple card per step

2026-12-01. Approved and built the same day. For wide screens it replaces `2026-12-01-desktop-signup-one-card-design.md`.

## Why

The website pages drawn in the card looked cluttered and clickable: "actually mocking the UI for the feature showcase is a bit over clutter and feels like a UI i need/can click or something". From three mock-ups, the words on the photo were picked: "i like this clean text only look then lets accompany it with like some clean UI simple representation component", with the payment slip as the example.

## Goals

- The left side reads as a showcase. Only the step tabs and Pause look clickable.
- Each step shows one simple card with one idea in it.
- Every feature and Premium note stays in view.

## Not goals

- No change below 1024px in this round (see the calls at the end).
- No change to the form or the log-in page.

## It fails if

- a card looks like something to click: a button, field, menu, dropdown, switch or browser bar;
- a card shows a feature, label or number the app doesn't have;
- a Premium part reads as free, or an example could pass for a real trip;
- anything is cut off, or the title moves when the tour changes step.

## Approaches

- **A. One picture per step on a cream card.** Calm and visual, but it keeps the big card around everything.
- **B. Painted scenes with an icon.** Nothing to click, but the art says little.
- **C. Only words on the photo.** The calmest, with no visual showcase.
- **Chosen: C's words, with A's kind of card** above them.

## Design

### The photo column

It keeps its width (1.35 to the form's 1), photo and dark shade. The big cream card goes. Top to bottom:

1. the logo, with "Join ka na" centred beside it;
2. the step tabs and Pause as outlined pills on the photo, the selected one cream;
3. the step's card;
4. **Example**, close under the card. On Your map the map's credit follows on the same line;
5. the step's title, and its one-line summary on screens at least 760px tall;
6. the full feature list in two columns, then the Premium note where there is one.

The four steps of a side share their rows (CSS subgrid), so the card stands on the same line and the title stays put from step to step. Steps not shown are made invisible rather than removed. Without subgrid (Safari before 16, Chrome before 117) the title moves between steps, by up to about 80px on a very short window.

### The cards

Cream, rounded, with a soft shadow. Letters grow with the room, up to 17px (container units, with a fixed size where they're missing). All names, trips and numbers are made up.

| Step | The card |
|---|---|
| Find | "Explore trips": three trips, each with a painted picture, place, rating if it has one, and price per person |
| Book | A payment slip: trip, seats, date, "PHP 7,800", "Paid straight to your host", then "Request sent", "You're confirmed" and "You're all set", ticked |
| Trip day | The check-in pass: name, Trip, Departs, Host, Meet at, a code no camera can read, and "Show this to Trail Crew at the meeting point" |
| Your map | The example map, "7 of 82 provinces" and the colour key, "1 trip" to "5 or more trips" |
| Your page | Cover colour, "TC", name, "@yourname · Benguet", tagline, vibe tags, and Trips led, Followers and Rating |
| Post | Trip name, price per person, two stops with their days and trail line, three dates |
| Fill seats | 12 seats filled, "12 of 12 booked · Full", "Followers first for 3 days", and the waitlist email's subject |
| Run it | Three bookings: "Fully paid", "New proof" and "Part paid" |

### What stays the same

Tabs and arrow keys; moving on every 6 seconds, with Pause and Play; holding still while pointed at or focused; reduced motion; switching between Joiner and Host; a failed sign-up keeping the step. Cards stay hidden from screen readers and every feature stays real text. No new libraries or photos.

### What goes

The eight website pages, the browser frame, their styles and the tests about them.

## Checks

- All 8 steps at 1920×1080, 1440×900, 1366×650 and 1024×700: nothing cut off, no scrolling, and each side's title doesn't move.
- On a shorter window, such as 1280×560, the column may scroll inside.
- Larger text (a 20px default) grows and scrolls without cutting anything off. Without container units the cards still fit.
- The words on the photo pass WCAG AA against the lightest the photo could be behind the shade.
- "Join ka na" never covers the logo.

The build's browser tests check these. Real Safari and Firefox were not tried; older browsers are imitated in Chrome.

## Calls made here, to check

1. **The phone sign-up stays as built for now.** Its drawings have buttons too. I'll mock these cards on a phone and show you before changing it.
2. **A card shows one idea, not a whole step.** For example, Trip day shows the pass; the chat and calendar are in the list.
3. **Vibe tags are plain words, not pills,** so they don't look like buttons.

## Left to the build

Exact spacing, colours and each card's details within the rules above.

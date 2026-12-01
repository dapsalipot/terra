# Desktop sign-up: one card with website screens

2026-12-01. Approved and built the same day. One build change: Your page also draws the next departure, as the real page does.

## Why

On wide screens the sign-up page's left side looks crammed: a small phone-style drawing and a feature list sit side by side at the top of the photo. The request was to centre the visuals, draw the features better, then, after mock-ups: "B. lets not go to the mobile app route as its not ready yet. make sure we maximize the left side size section".

## Goals

- The left side uses all its space, with the visual in the middle of it.
- Each step's drawing looks like the website page it shows.
- Each step's whole feature list, and its Premium note, stay in view.

## Not goals

- No mobile-app look: no phone frame and no app bottom menu.
- No change below 1024px. The two-screen phone sign-up, its cards, trays and drawings stay as built.
- No change to the form, beyond its column getting narrower. The form itself keeps its width.
- No change to the log-in page, which shares the photo panel.

## It fails if

- a drawing shows something the app doesn't have, or words it doesn't use;
- a Premium part reads as free;
- a drawing could pass for a real trip someone can book;
- anything is cut off or squeezed at the sizes under Checks.

## Approaches

- **A. A phone frame beside the feature list.** Fits well, but it presents the site as a mobile app, which isn't ready. Not chosen.
- **B. One card.** Tabs, a large website screen in a browser frame, the features under it. Chosen.
- **C. Feature cards floating around a screen.** Dropped at the mock-up stage: the cards covered the drawing and ran off a short laptop.

## Design (1024px and wider)

### Layout

- The two columns become 1.35 to 1, left wider. The sign-up form keeps its 384px at 1024.
- Left column, over the same photo and shade: the logo at the top left, "Join ka na" centred and level with it, then one cream card that takes all the remaining height and width, with small margins.
- In the card, top to bottom:
  1. the step tabs with Pause, centred;
  2. the stage: a sand panel that takes all the spare height, with the browser window centred in it;
  3. the map credit (Your map only);
  4. the step's title;
  5. its full feature list in two columns, or three when it has more than four features and the page is at least 1280px wide;
  6. the Premium note, where the step has one.

### The browser window

- Three dots, an address pill with the page's address, and the **Example** tag.
- It grows with the stage. Its letter size comes from the stage's width or height, whichever runs out first (CSS container units), for a window of at least 44 by 26 letters. It then stretches up to 52 wide or 34 tall to use the room left. Each drawing lays out cleanly anywhere in that range.
- Safari before 16 has no container units. It gets a fixed letter size that still fits the card.
- The stage has a minimum height, so the drawing never shrinks to nothing. Below it, the card scrolls.

### The eight screens

All trips, people, numbers and places are made up. Wording is checked against the code while building. The first three are mocked.

| Step | Copies | Shows |
|---|---|---|
| Find | Explore | Search and filters. Trip cards as the site draws them: type, date, name and place on the picture; rating or "No reviews yet", what's included, host, "PHP 1,800 / person". "Spots left" only on a card with 4 or fewer. A host's row with Follow. |
| Your map | Your map | The colour key, the example map (7 of 82 provinces), one picked province with its trips, "Share your map". |
| Post | the trip form's last page, "Review & publish" | Two stops with their days and trail line, the trip and price, what's included, dates and a pinned pickup point, "Publish trip". |
| Book | a booking page | Travellers with Edit and Remove, the pay-by date, where to pay the host, adding payment proof. The page hides cancelling once a seat is confirmed, so only the list names it. |
| Trip day | My trips, the check-in pass and the trip chat | The calendar with a trip and a holiday, adding it to the phone's calendar, the pass, one chat message. |
| Your page | a host's public page | Colour cover, avatar, vibe tags, the page's numbers, the next departure, a photo post. |
| Fill seats | a trip's sharing and visibility controls | Link, Facebook and QR sharing, who can see the trip, the waitlist email. |
| Run it | the host calendar and booking list | A departure, bookings marked paid or waiting to be checked, a walk-in, scanning passes. |

The pass and any QR code are drawn so that a phone camera finds nothing to scan, as today.

### What stays the same

Tabs and arrow keys; moving to the next step every 6 seconds, with Pause and Play; holding still while pointed at or focused; reduced motion; switching between Joiner and Host; a failed sign-up keeping the step. Drawings stay hidden from screen readers, and every feature stays real text. No new libraries and no photos.

## Checks

- All 8 steps at 1920×1080, 1440×900, 1366×650 and 1024×700: the card stays inside its column, nothing in the card or drawing is cut off or runs past its box, and the left side doesn't scroll.
- At 1024×650 the card may scroll inside itself, as the tour may today. This size isn't mocked yet.
- Text passes WCAG AA, including "Join ka na" over the photo.
- Tests for the behaviour above, the Example tag, the hidden drawings and the map credit keep passing. Phone sign-up tests are untouched.

## Calls made here, to check

1. **The phone stays as it is.** When the first mock-ups were shown, the plan was for new drawings to replace the phone ones too. These are whole web pages, and on a phone card their text would be too small to read.
2. **Find and Trip day put parts of more than one page in one window**, as today's drawings do. Find adds a host's row, which Explore doesn't have, to show following hosts. Trip day brings together My trips, the pass and the chat.
3. **Your map puts its heading beside the map**, not above it as on the real page, so the map is bigger.
4. **The example map colours 7 provinces**, more than a free account's latest 3 trips would. It is the example map the home page and today's sign-up already use, and the Premium note sits in the same card.
5. **Post shows the form's last page**, because it shows the most at once. Some listed features, such as early-bird prices, down payments and saved drafts, aren't on that page, so they're in the list only.

## Left to the build

Exact spacing and colours, the details of the five unmocked screens within the rules above, and how the eight drawings share their styles.

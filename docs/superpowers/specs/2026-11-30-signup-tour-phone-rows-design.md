# Sign-up tour on phones: four rows — Design

**Date:** 2026-11-30
**Status:** Approved, then replaced on 2026-12-01 by [the two-screen design](2026-12-01-signup-two-screens-design.md)
**Scope:** Replaces the "Phones" part of [the sign-up tour design](2026-11-30-signup-tour-design.md). Wide screens do not change.

## Intent

The user said: "on mobile the feature run down is too tall and a bit cluncky". Three shorter layouts were mocked on the real page, and they picked B.

Today the phone cards are 488px tall for joiners and 581px for hosts. Every card stretches to the longest one, so short steps show a large blank space, and the Name box is below the first screen.

## Goals

1. On a 390×844 phone the Name box is on the first screen again, for both sides.
2. All four steps show at once, with no swiping.
3. Every feature, Premium note and drawn screen is still there, one tap away.

## Non-goals

- The wide-screen tour, the features and drawings, and the sign-up form stay as they are.

## Anti-goals

Those of the sign-up tour design still apply. Also:

- A tap that opens a row and leaves its name off the screen.
- A closed row whose one line promises more than the free plan gives.

## Constraints

Those of the sign-up tour design still apply.

## Approaches considered

| Option | Trade-off |
|---|---|
| A. Short swipe cards and a "See all features" button | Drawn screens stay in sight. Still swipes, with two ways into the same content. About 310px. |
| **B. Four rows that open** *(chosen)* | All steps at once, no swiping, 242px. A drawn screen shows only after a tap. |
| C. One card that opens a full-screen tour | Shortest, 88px. Everything sits behind an extra screen. |

## Design

Where the swipe row is now, below the Joiner and Host cards and only where the wide tour is not shown, one card holds four rows. Each row has a small coloured icon, the step's name, one line about it and an arrow. All start closed. The swipe row and its dots go.

```
┌──────────────────────────────────────┐
│ [icon]  Find your trip             ▾ │
│         Search trips and follow hosts│
├──────────────────────────────────────┤
│ [icon]  Book your seat             ▴ │
│         Reserve, pay your host, ...  │
│   Example                            │
│   [ drawn screen ]                   │
│   ✓ feature                          │
│   ✓ feature                          │
├──────────────────────────────────────┤
│ [icon]  Trip day                   ▾ │
└──────────────────────────────────────┘
```

- Tapping a row opens it: its drawn screen with the "Example" label, its features, and its Premium note if it has one. The map screen keeps its map credit. Tapping the row again closes it.
- One row is open at a time. The tapped row's name stays on the screen, even when a row above it closes.
- Switching sides shows that side's rows, all closed.
- A sign-up the server rejects leaves the open row open, so the page does not jump.
- Nothing moves by itself.

### The one-line summaries (new wording)

| Joiner row | Line |
|---|---|
| Find your trip | Search trips and follow hosts |
| Book your seat | Reserve, pay your host, send proof |
| Trip day | QR pass, group chat, calendar |
| Your Philippines | Your latest trips on a map, to share |

| Host row | Line |
|---|---|
| Your own page | Your link, photos and followers |
| Post your trips | Stops, prices and dates |
| Fill your seats | Share links and a waitlist |
| Run the trip | Payments, check-in and chat |

The mock-up said "Your trips on a map, to share". It now says "latest", because a closed row hides the Premium note and the free map shows only the latest 3 trips.

## Accessibility

Each row is a control that says whether it is open, and it works from the keyboard. The drawn screens stay hidden from screen readers. Text passes WCAG AA.

## Testing

- Each side's rows hold its summaries and all its features, with one Premium note per side.
- Browser, on a 390×844 phone: the closed rows are at most 260px tall, and the Name box is on the first screen, for both sides.
- Browser: a tap opens one row and closes the other, keeping the tapped row's name in view; a rejected sign-up keeps the open row; switching sides starts closed; nothing scrolls sideways at 320px; the keyboard walk from the role choice to Name still never lands inside a drawing; the contrast audit passes.

## Left to the builder

Icons, colours, any open and close animation, and where the code lives. The browser's own open-and-close element is preferred, so that no new script is needed.

## Honest limits

A visitor who opens nothing sees no drawn screens on a phone.

## Changed on 2026-12-01: a shorter top

The user sent screenshots of the phone page and asked to "reduce the top section footprint its taking too much space", then "reduce this footprint too" for the header. Of three mock-ups on the real page they picked the third: "3 but center the text and brand".

On phones only (wide screens and the log-in pages stay as they were):

- A smaller, centred logo, title, line and question, with less space around them. No words are removed.
- The two role cards become one slim Joiner or Host switch. Their short descriptions are not shown; the line under the title still says what is free. The radios stay for keyboard and screen reader use.
- The four rows sit behind one closed line, "What joiners get" or "What hosts get", with the four step icons. Tapping it shows the rows, which work as above; tapping it again hides them. A rejected sign-up keeps it open, and switching sides starts it closed.

Browser tests: at 390×844 the closed line is at most 52px tall and the whole form, Create button included, is on the first screen for both sides; the header is centred and the role choice starts no lower than 125px.

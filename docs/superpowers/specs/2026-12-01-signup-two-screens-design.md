# Sign-up on phones: two screens and a tray — Design

**Date:** 2026-12-01
**Status:** Approved
**Scope:** The sign-up page below the wide-screen width. Replaces the phone part of [the four-rows design](2026-11-30-signup-tour-phone-rows-design.md). Wide screens and the log-in pages do not change.

## Intent

The user said: "on mobile lets just make it two section. the feature intro and then a button to Register Now then it will just scroll to the registration section. with this we can utilize the whole screen for our features intro on the registration page". Three layouts were mocked on the real page, and they chose: "B + A the bottom tray open on card click and then make sure the register now button is also on the bottom of the tray".

## Goals

1. The first screen introduces the features and uses the whole screen.
2. Register Now is always in reach: on the first screen and at the bottom of the tray.
3. Every feature and Premium note is at most one tap away.
4. On a 375×667 phone the first screen fits without scrolling, for every step of both sides. The mock-up's tallest was 658px.

## Non-goals

- The wide-screen tour, each step's features, drawing and wording, the form's fields and the sign-up rules stay as they are.

## Anti-goals

Those of [the sign-up tour design](2026-11-30-signup-tour-design.md) still apply. Also:

- A tray that hides its Register Now button, or that cannot be closed.

## Constraints

Those of the sign-up tour design still apply.

## Approaches considered

| Option | Trade-off |
|---|---|
| A. Four cards at once, tap for details | All steps in sight, but the pictures are small. |
| B. One step at a time, picked with tabs | A big picture and the full list on screen. Short steps leave gaps and long ones only just fit. |
| C. Scroll through all four, button pinned | No taps, but more than two screens long. |
| **B with A's tray** *(chosen)* | One big picture per step, and the list moves into the tray. A list shows only after a tap. |

Keeping the full list on the first screen as well was ruled out (the builder's call, shown to the user): the tray would only repeat the screen.

## Design

### First screen

At least one screen tall, from the top:

- A small logo, "Join ka na", the line about what is free (today's wording) and the Joiner or Host switch.
- Four step tabs, each with its icon and the wide tour's short name.
- One large card for the chosen step: its drawn screen with the "Example" label (and the map's credit), its title, its one line and a "See all features" button. Tapping anywhere on the card does the same as the button.
- Four dots. Tapping a tab, or swiping the card sideways, changes the step. Nothing moves by itself.
- Pinned at the bottom: "Register Now", and "Already have an account? Log in".

Choosing the other side shows its first step.

### Tray

- It slides up over the page, which is dimmed.
- It holds the step's icon and title with a close button, the drawn screen, all the step's features and its Premium note if it has one.
- "Register Now" is pinned at its bottom. If the rest is ever too tall, it scrolls above the button.
- It closes with the close button, a tap outside it, the Escape key or a downward swipe on its top.

### Register Now

From either place it closes the tray, if open, and scrolls to the form. The scroll is smooth unless the visitor asked for less motion. It adds no step to the browser's Back history (the builder's call).

### Second screen: the form

- "Create your joiner account" or "Create your host account", the Joiner or Host switch with "(you can't switch later)", Continue with Google, the email fields, the Create button and Log in.
- This switch and the first screen's are one choice.
- At least one screen tall, so that Register Now lands with the heading at the top.
- The "What joiners get" line and its four rows go away.
- A sign-up the server rejects leaves the visitor on the form.

A link such as `/register?role=host` opens with Host chosen.

## Accessibility

- The tabs work as tabs, arrow keys included. The card's button is the control that opens the tray.
- The tray is a modal dialog named by the step's title. Focus moves into it and stays there, and the page behind cannot be used or scrolled. Closing it returns focus to the button that opened it.
- Buttons are at least 44px. Drawings stay hidden from screen readers. Text passes WCAG AA. Less motion is respected.
- The page still has one main heading.

## Testing

- Markup: for each side, the cards and trays hold all its steps and features, with one Premium note.
- Browser, at 390×844 and 375×667, for both sides: every step's first screen fits and shows Register Now; the card opens a tray with all that step's features; the tray's Register Now is in sight and goes to the form; the close button, a tap outside and Escape close the tray; a swipe changes the step.
- Browser: nothing scrolls sideways at 320px, and the contrast audit passes, with the tray open too. The wide-screen tests stay unchanged.

## Left to the builder

Where the code lives, the animations, spacing on short screens, and how a browser without its own dialog is served. The features must stay reachable there.

## Honest limits

- A visitor who never taps sees each step's picture and one line, not its list.
- Only Chrome will have tested it. A check on a real iPhone is still worth doing.

## Changed after the review (2026-12-01)

- An iPhone SE or 8 shows only about 375×548 between Safari's bars, where every first screen had run past the screen and hid the "See all features" button. Below 660px of height the picture is now smaller, and the dots and the card's title give way (its tab names the step, and the title is still read aloud). The first screen is now checked down to 360×560.
- A finger on the card, or on the top of a tray, can still pinch to zoom.
- The tray takes the keyboard focus only once it is on screen, so a slow phone gets it too.


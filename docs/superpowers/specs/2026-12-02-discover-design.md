# Discover: a feed of trip photos

**Date:** 2026-12-02
**Status:** Approved 2026-12-02. Look and layout refined 2026-12-07 on the user's ask for a cleaner, more modern page ("A screen" and "The reviews panel" below describe the refined one); what the page does is unchanged.
**Replaces:** `2026-11-26-discover-feed-design.md` and its plan, which predate the joinr.ph name and today's rules and were never approved.

## Why

Joiners rarely go to the same place twice, so they need a steady stream of new places that make them want to go. A feed of photos they can flick through, with Book on every screen, turns scrolling into bookings.

## What the user decided

- 26 November: one photo per screen, scrolled like TikTok. Pictures only. Photos come from host wall posts tagged with a trip, with a "Show in Discover" switch on the post box and no separate upload. A joiner can go straight to booking.
- 2 December: "lets do post from host i follow and then post with places i have not seen yet. this will be the priorities of the discovery page. then there should be a redirect to open the trip page and the host page then the feedback should be visible here on the discovery tiktok page".
- 2 December: when posts run out, photos hosts uploaded to bookable trips fill in after them, in the same order ("yes").
- 2 December: a trip that fills in gets one screen, with its photos swiped sideways ("A").

## Goals

1. A Discover page, one screen per swipe, that keeps loading until nothing is left.
2. Hosts you follow come first, then places new to you, then everything else.
3. Every screen opens the trip page, the host page and booking.
4. The host's rating and written reviews can be read without leaving the feed.
5. A host chooses which wall posts appear.
6. It has something to show from the first day.

## Non-goals

- Video, likes, comments, saves, share counts, hashtags and search.
- Writing a review from Discover.
- New moderation tools or analytics.
- A per-trip switch to keep a trip's own photos out.
- Editing old wall posts.

## It fails if

- Book leads to something the viewer cannot book.
- A link-only trip appears, or a followers-first trip reaches someone who does not follow the host before its window ends.
- The reviews panel names a trip the viewer could not find.
- A review hidden by moderation shows.
- A trip's photo screen appears when a post already shows that trip, or two dates of one trip get their own photo screens.
- One host fills two screens in a row while another host in the same group has one waiting.
- The feed stops early, repeats a screen, or traps keyboard focus.

## Constraints

- Livewire 3.8 and Alpine only (the intersect plugin ships with Livewire). No new dependency. The only database change is `posts.in_discover` (boolean, off by default).
- Reuse the listing rules (`Trip::listedFor()`, open departures); suspended hosts are already left out of `published()`.
- Text over photos meets WCAG AA. The contrast audit skips text over pictures, so it is measured by hand on this page.
- Run only the tests for what changes. No full sweep.

## What appears

**Post screens.** A wall post with at least one photo, "Show in Discover" on, tagged with a trip that is listed to the viewer and has an open future date. Recap posts never.

**Trip screens.** A trip that is listed to the viewer, has an open future date and has at least one photo its host uploaded (cover or gallery, never a stock picture). Dates published together count as one trip: one screen, for the soonest date this viewer can book, with that date's photos. It is left out when any qualifying post shows that trip or another of its dates.

**Left out for a signed-in viewer, from both kinds of screen:** trips they already hold a booking on, in any of its dates. A booking counts while it is pending, awaiting payment, payment sent or confirmed.

## Order

All post screens come first, then all trip screens. Each of the two is sorted into three groups:

1. hosts you follow;
2. trips new to you;
3. the rest.

A trip is **new to you** when at least one of its places (its stops and main place) is on none of the trips you hold a booking on, past ones included. This is checked place by place, not by province as the map does.

Inside a group the newest comes first (a post by when it was posted, a trip by when it was created). The same host does not appear twice in a row while another host in that group has a screen waiting. Guests have no follows or bookings, so they see posts and then trips, newest first, with the same mixing of hosts.

Screens load 8 at a time and never repeat during a visit. Only the newest 200 qualifying posts and 200 trips are considered.

## A screen

- The photo fills the screen. Several photos swipe sideways, with a pager of dots in a small dark pill at the top (on a wide screen also a button each way). The first screen's photo loads straight away, later ones as they come near.
- At the bottom, over a shade that is as tall as the words under it and fades into the photo (so it follows any phone and any caption): the host's picture and name in one row, which opens the host page (a host without a public page is the same row as plain text, as elsewhere), and at the row's far end a rating pill, a star with the host's rating and number of written reviews, which slides their reviews up. A host with no rating shows "No reviews yet"; a rating with no written review shows the rating alone.
- Then, on a post screen, the first two lines of the caption, and on a trip screen, the trip's name; then one capsule holding, on the left, the trip line, which opens the trip page (the trip's name on a post screen or the place on a trip screen, then the date and price as trip cards show them), and on the right **Book**, which opens the join page.
- A signed-in host sees **View trip** instead of Book, because hosts cannot join.
- Icons are drawn as SVG, not typed characters, and every button gives a short press response.

## The reviews panel

Trips run on one date and can be reviewed only after it, so a trip that can still be booked normally has no reviews of its own. The panel shows the host's.

- Tapping the rating pill slides a panel up over the screen, about three quarters of its height. It loads when opened.
- The top shows the host's name, rating and number of written reviews.
- It lists the same written reviews as the host page, newest first: reviews of the host and of their trips that have text and are not hidden. Each has the reviewer's name, stars, the text and any host reply, styled as replies are on the trip page. A trip's name shows only if this viewer could find that trip, the host page's rule.
- It shows the latest 20, then, if the host has a public page, a link to all reviews there. With none written, it says so.
- It closes with its close button, a tap outside or Escape. Focus moves into it and back to the rating pill, and the feed stays on the same screen. It follows the project's dialog pattern (`x-trap.inert`, switched on from `$afterShow`).

## The host's post box

- **Tag a trip** (optional) offers only the host's own published trips with an open future date, soonest first, as "{title} · {date}".
- **Show in Discover** appears once a trip is tagged and a photo is attached, and starts on. For a link-only trip the switch gives way to the words "Link-only trips stay out of Discover."
- Another host's trip is rejected. Without a photo or a tag, posting works as before.
- Posts made before this stay out of Discover.
- The host's wall already links a tagged trip only for viewers who can find it. That does not change.

## The page and getting there

- `/discover`, open to guests.
- Phone: each screen fills the space above the bottom bar, with the top bar clear over the photo.
- Wide screens: a phone-width column in the middle of a dark page, stepped through with the up and down arrow keys. No footer on either.
- After the last screen: "You've seen them all", with a link to Explore. With nothing to show: a short line and the same link.
- On the phone's bottom bar, **Discover** replaces **Hosts**, so the bar keeps at most five tabs. Hosts stays in the wide top bar, on Home and in Explore. Discover joins the wide top bar and the footer.

## Accessibility

Every photo has alt text (the caption, else "{trip title} photo"). Tab moves through each screen's links and never gets stuck in the scrolling column. Visitors who ask for less motion get no smooth scrolling. Tap targets are at least 44px. The page works at 320px wide.

## Approaches considered

| Question | Options | Chosen, and why |
|---|---|---|
| Where photos come from | Tagged wall posts only, which starts empty; an extra upload on each trip, which hosts would do twice; a new table of photos | Tagged wall posts, then trips' own photos to fill in. No new upload, and something to see from day one. |
| Filling in with trip photos | One screen per photo; one per trip | One per trip, so one trip cannot take eight screens. |
| Building the list | A saved feed table kept up to date; built on each visit | Built on each visit, so a sell-out, a suspension or an ending window needs no syncing. A saved table pays off only at much bigger scale. |
| Reviews | A link to the host page, which leaves Discover; loaded with every screen; a panel loaded on tap | The panel, because the user wants feedback on Discover itself and the feed stays light. |
| Scrolling | Numbered pages; a grid; a snapping column that loads more | The snapping column. |

## Testing

- Feed rules: what qualifies (no photo, switch off, no tag, link-only, followers-first before and after its window, sold out, past, suspended host, recap, already booked, stock picture only); the order (posts before trips, followed, new place by place, rest, newest first, hosts mixed, guests); dates published together; no double screens; batches with no repeats.
- Post box: saves the tag and switch, rejects another host's trip, hides the switch without a photo or for a link-only trip.
- Page: the links; the rating button and panel; a hidden review and an unlisted trip's name stay out; a host sees View trip.
- One browser flow: scrolling loads more; opening and closing reviews keeps the place and focus; Book reaches the join page; 320px.
- Contrast measured on this page only.

## Calls made here, to check

1. **All posts come before any trip photos.** So a followed host's trip photos come after other hosts' posts.
2. **"New to you" is by place, not province,** and bookings still to come count as seen.
3. **Trips you already booked are left out.**
4. **The rating and reviews are the host's**, the same as on their page, latest 20.
5. **Discover takes Hosts' spot** on the phone's bottom bar.
6. **A link-only trip can be tagged**, but the post box says it stays out.

## Left to the builder

Scroll-snap details, the tab's icon, dot and caption styling, when the next batch loads, and how the screens already shown are remembered. Local demo data should include tagged photo posts and a few reviews.

## Honest limits

No likes or saves yet. The order is worked out again on each visit, so new posts can shift what comes next. Photos are the hosts' own, with no moderation beyond today's admin tools. Only Chrome will be tested.

# Trip story cards: a picture of a trip to post

**Date:** 2026-12-02
**Status:** Approved 2026-12-02.

## Why

"i want like a trip exportable thing instagrammable strava like downloadable per trip too not just the ph map". Then, of the three looks mocked: "these looks good. the transparent exportable, lets keep that for premium users. for the transparent exportable lets not make it too big. more of like a stats sticker everything centered. no whole post take over". The July plan (`2026-07-18-terra-mvp-design.md`, "Instagram overlays") had asked for downloadable trip cards for stories.

## What it is

A picture of one trip, made on the viewer's own device, to post on a story. It shows the place, the trip's name, its date, the host and the trail figures the host filled in. It sits beside the Philippines map picture, which stays as it is. Three looks, as the map picture has:

- **Poster** (free): pine background, the province's outline in terracotta, the place in large type, the figures, and a strip inviting people to joinr.ph (a Premium viewer's poster ends in the logo alone, as the map's does). 1080 × 1920.
- **Over a photo** (free): a photo under the figures on a dark foot, the logo at the top left and the province's outline small at the top right. 1080 × 1920. The photo is one the viewer picks on their device, or the trip's own uploaded cover when the host added one.
- **Stats sticker** (Premium): see-through, small and centred, and nothing more than a stats block: trip name, place and province, three figures, the date and how many joined, the logo. 760 × 600, no background, white text with a soft shadow, or dark text on a switch for a bright photo. It must never take over a story.

## Who gets it, and where

- **A host**, on their trip page, in the share bar they already have: a **Share a picture** button, any time the trip is published.
- **A joiner**, on their booking page: once the trip has run (its departure is completed) and the booking is confirmed. A guest who reached their booking by its link gets it too.
- Nobody else, and nothing before the trip has run for a joiner.

## What is on it

- **Place:** the place's name, then its province for a Philippine place, or its country for any other.
- **Name and date:** a joiner's card starts with their first name and the date ("DANIEL · 14 DEC 2026"); a host's says "HOSTED BY {host} · {date}". The date is the trip's start, as "14 DEC 2026" or "14–16 DEC 2026".
- **Figures** are the trip's, not the viewer's, in this order, each only if the host filled it in: Summit (`masl`, "2,922 m"), Distance ("14.2 km"), Climbed (`elevation_gain_m`, "1,100 m"), Time ("9 h"), Difficulty ("4 / 9"). The first three present are the main row. On the poster, the next ones, then Days (a trip over more than one day) and "N joiners" (confirmed seats, when at least one), fill a second row of up to three. A trip with no trail figures at all (a beach, an island, a city trip) shows Days and joiners where it has them, and a larger place name. A figure that is missing is left out, never replaced by a zero or a dash.
- **Who:** the foot of the photo look reads "Daniel, with {host} and 11 other joiners" for a joiner and "Hosted by {host}, 12 joiners" for a host.
- **The outline** is the province's, from `Provinces::paths()`, drawn to fit. A place outside the Philippines, or with no province, has none: the poster drops it and sets the trip's name larger, and the photo look leaves its corner empty.
- Names too long for a line shrink to fit, as the map picture's do.
- **No link and no QR code.**

## Goals

1. A host and a joiner can each save or share a good-looking picture of a trip, in a few taps.
2. The sticker is small, centred and see-through, and stays Premium.
3. Nothing is invented: every figure on a card comes from the trip.

## Non-goals

- A route line or an elevation profile. Strava's art is a GPS track; this needs hosts to upload a GPX file, which the app does not have. That is a later project of its own.
- A QR code or link, editing the words on a card, saving cards on joinr.ph, counts of who shared, video.
- Changing the Philippines map picture's looks or rules.

## It fails if

- A card shows a number the trip does not have, or a blank where a number should be.
- A joiner can make an "I did this" card before the trip ran, or from a booking that is not confirmed, and a stranger can make one at all.
- The stock picture is offered or drawn as if it were the trip's own.
- Words are unreadable on a bright photo: the photo look has a dark foot, and the sticker has its shadow and the dark option.
- The viewer's photo or name goes anywhere except into the file they save or share.
- The sticker has a background, or is bigger than its block.

## Constraints

- Drawn in the browser (canvas), in the same way as `resources/js/share-map.js`; no new dependency and nothing new on the server beyond the data the page hands over.
- The data goes into the page with `@js` and no other way, because it holds the viewer's first name.
- Brand type (Geist, Fredoka) is loaded before drawing. Letter-spacing is used where the browser supports `ctx.letterSpacing` and left out where it does not.
- The picture is shared through the phone's share sheet where there is one, and saved otherwise, as the map picture is.
- Text over a photo meets WCAG AA; pictures are not page text, so this is checked by pixel on the photo look's foot against a white photo.
- Run only the tests for what changes. No full sweep.

## Approaches considered

| Question | Options | Chosen, and why |
|---|---|---|
| Where it is drawn | In the browser; a headless browser on the server; an image library on the server | In the browser. The map picture already does it, the viewer's photo never has to leave their device, and a server route would need new software and fonts. |
| The drawing code | Pull what the map picture and this share into one module; copy it | Pull it out into `story-art.js` (type loading, text, the signpost and the logo, sharing and saving). Copying would leave two sets to keep alike. The map's browser test guards the move. |
| The sticker's size | A full story-sized canvas; a compact block | A compact 760 × 600 block, as the user asked. |
| Which figures | The viewer chooses; a fixed order | A fixed order, so a card never has to ask. |
| What the poster shows when there is no province outline | Nothing; the cover photo | Left to the builder. |

## Testing

- **Data (Pest):** the figures' order and omissions, the second row, a trip with none, the date forms, the joiner count, the province or country line, the outline present or absent, a joiner's and a host's wording, and the Premium flag.
- **Who sees the button (Pest):** the host of a published trip, not another host or a joiner; a joiner with a confirmed booking on a completed departure, not one whose booking is pending, cancelled or whose trip has not run; a guest with the booking link; a taken-down trip has none; a free viewer sees the sticker locked with the Premium note.
- **Browser (Dusk):** the panel opens and each look draws; the poster and the photo look are 1080 × 1920; the sticker is 760 × 600 with see-through corners; the share button is ready; the sticker is locked for a free viewer and open for a Premium one; the file names are `joinr-{trip}-{look}.png`.
- **By eye and by pixel:** the three looks on the real page with a real trip, and the photo look's foot read against a white photo.

## Calls made here, to check

1. **Poster and over a photo are free; only the sticker is Premium.** This is how "keep that for premium users" read, because the sticker was the one named.
2. **The buttons:** a host any time, on the share bar; a joiner only after the trip has run, on their booking page.
3. **A light or dark switch on the sticker**, because white text cannot read over a bright sky.
4. **"Use the trip's photo"** for the photo look when the host uploaded a cover.
5. **No QR or link on any card.**
6. **The map picture's drawing code is moved into a shared module**, which touches code that works today.

## Left to the builder

The exact sizes and positions (the mock-ups are the guide), how the panel sits on each page, the poster without an outline, the panel's words, and the order of the second row when only some figures exist.

## Honest limits

- The province outlines are simplified: a bold shape, not a detailed map.
- Only Chrome will be tested. How Instagram treats a shared file, and whether it keeps a sticker's see-through parts, is Instagram's, and is not tested here.
- Figures exist only where a host filled them in, so many trips will show few.

# Free and Premium plans — Design

**Date:** 2026-11-30
**Status:** Awaiting approval
**Scope:** A free and a Premium plan for hosts and for joiners. Premium costs nothing until joinr.ph is registered with BIR. Hosts can also add places, so that the host limit means something. No payments are built.

## Intent

The user asked for "a subscription style for both host and user".

- **Hosts:** free hosts are limited to a few places. A host who wants all their trips subscribes.
- **Joiners:** the Philippines map goes behind the subscription, but free joiners still see it: "its cool so i want them to see it but i want it behind the subscription". Premium shows every trip and adds Strava-like share pictures.

Nothing is charged yet. The user has no BIR registration, and PayMongo is not taking new sign-ups. Free Premium on request builds both plans now and shows who wants Premium before any payment work.

## Decisions made with the user

| Question | Decision |
|---|---|
| Plans | Free and Premium, for hosts and for joiners. Booking payments are not part of this: joiners keep paying hosts directly. |
| Host limit | "they can only post three mountains or what ever there choice. they can still post how many departures they want". Free: trips to 3 places of the host's choice, with any number of dates. Premium: any number of places. |
| When a place stops counting | When it has no upcoming dates. |
| Free joiner map | Only the latest 3 trips are filled. Provinces from older trips are striped (locked), and the real total shows. |
| Share pictures | "all three should be option. option A is only available for free so that they can still post with our promotion in it". Three styles: map poster, stats over a photo, see-through sticker. Free joiners get the map poster only, with joinr.ph promotion on it. |
| Free poster | Matches the free map: real total, older provinces striped. |
| Paying | PayMongo is on hold. Until joinr.ph is registered, Premium is free: **Go Premium** turns it on and records who asked. |
| New places | Hosts add a missing place and use it right away. Similar names show while they type. |

## My calls (please check)

Proposed in the conversation, with no objection:

1. Every stop on a multi-stop trip counts toward the host's 3 places.
2. When Premium ends, posted trips and their bookings stay. Adding a place beyond 3 needs Premium. The same holds for a host who already has more than 3 when this ships.
3. The free poster ends in a strip reading "Find your next trip on joinr.ph". Premium pictures carry only a small logo.
4. The free map rule also applies to the map on the home page.
5. The admin sees who asked for Premium and can turn it off.
6. Share pictures are drawn on the joiner's device. A photo they add is never uploaded.
7. Every "free" claim on the site is reworded to say what is free.

New, made while writing this:

8. Places that hosts add are in the Philippines only. Places abroad stay as built in.
9. A trip abroad counts toward the host's 3 places. It does not use one of a joiner's latest 3 trips, because it fills no province.
10. Link-only and followers-first trips count toward the 3. Drafts, past, cancelled and taken-down trips do not.
11. When the admin turns Premium off, **Go Premium** does nothing for that account until the admin turns it back on.
12. The same name cannot be added twice in one province. The existing place is offered instead.
13. A host can add at most 10 places a day.
14. The free poster shows trips and days. Premium pictures can also show metres climbed and highest summit.

## Goals

1. A host can find or add any Philippine destination while posting a trip.
2. A free host can post to 3 places at a time, with unlimited dates. Premium removes the limit.
3. A free joiner sees their map with the latest 3 trips filled and the rest locked. Premium shows everything.
4. Joiners can save or share a story-sized picture of their map: one style when free, three with Premium.
5. Anyone signed in can turn Premium on for free, and the admin can see who did.

## Non-goals

- Payments, prices, billing periods, renewals, expiry dates and receipts.
- Booking payments.
- The Discover feed.
- Automatic moderation of places.
- Hosts adding places outside the Philippines.

## Anti-goals (a failure even if it technically works)

- A free host who cannot edit or run a trip they already posted, or a joiner who loses sight of a booking.
- A free joiner who can still see the trips behind a striped province, through the map panel, the page source or a share picture.
- A joiner's photo leaving their device.
- A "free" claim anywhere on the site that is no longer true.
- A host-added place with no province, which would never fill anyone's map.

## Constraints

- Laravel 12, Livewire 3.8, Alpine and Tailwind 3.4. No new dependency; share pictures use the browser canvas.
- One trip has one departure. "Has not left" means `Trip::notDeparted()`.
- Host-added places must work wherever places work today: search, Explore's province filter, trip covers (by type) and the maps.
- While the project is in dev mode, run only the tests for what changes.
- The automatic contrast check skips text over pictures, so such text is measured by hand.

## Approaches considered

**How someone gets Premium**

| Option | Trade-off |
|---|---|
| Provider checkout (PayMongo, HitPay or Xendit) | Automatic, but taking money needs BIR registration, and PayMongo paused sign-ups. |
| GCash or bank transfer, switched on by the admin | No provider, but still business income that needs BIR registration. |
| **Free Premium on request** *(chosen)* | Nothing is charged, interest is recorded, and payments can be added later. Limits do not push anyone to pay yet. |

**How places get added**

| Option | Trade-off |
|---|---|
| **Hosts add and use a place at once, with similar names shown** *(chosen)* | Hosts never wait. Duplicates or vague places can slip in; the admin fixes them. |
| Hosts request, the admin approves | A cleaner list, but hosts wait. |
| A bigger built-in list | No new screens, but a missing place stays missing, and every province needs checking. |

**What a free joiner sees of older trips**

| Option | Trade-off |
|---|---|
| Hidden | Clean, but nothing shows that anything is missing. |
| **Striped, with the real total** *(chosen)* | Shows what Premium unlocks, including which provinces. |
| Faded | Still tells them everything, so there is less reason to upgrade. |

## Design

### Terms

- **A host's places in use:** every place (each stop and the trip's own place, in any country) on their published trips that have not left or been cancelled.
- **A joiner's latest three:** the three trips with the latest start among those their map counts today (`VisitedProvinces`: own confirmed booking, started, not cancelled, with a Philippine province).

### 1. Hosts adding places

- The destination search in the trip wizard offers **Add a new place**.
- The form asks for a name (2 to 80 characters), a province (the 82 on the map) and a type (the existing place types).
- While the host types the name, similar places are listed with their province. Case, accents and "Mt." against "Mount" are ignored. Picking one adds it as a stop instead.
- Saving creates a Philippine place, records which host added it, and adds it to the trip. Other hosts can use it at once.
- A name already used in that province is refused, and the existing place is offered. A host can add at most 10 places a day.
- A place stays even if its trip is never published.
- **Admin, Places tab:** host-added places with who added them and how many trips use them. The admin can rename one or change its province or type, delete one that no trip uses, or **merge** it into another place. A merge moves every trip and stop across and then removes the duplicate. If one trip had both, its two stops become one, with their days kept in order.

### 2. Premium

- Every account is either free or Premium.
- **Go Premium** turns Premium on at once, records when the account first asked, and says "Premium is free for early members."
- A guest who taps it signs up first and then returns.
- There is no price and no end date.
- **Admin, Premium tab:** every account that asked, with name, side (host or joiner), when they asked and whether Premium is on, plus a switch and totals. An account the admin switched off sees "Premium is paused for this account."
- **Go Premium** appears where a limit is felt: the trip wizard's place limit, the host console's place count, the joiner map's locked notice and the locked share styles. Each says what Premium adds there.

### 3. Host limit

A free host's publish or save is checked when the trip being saved has not left. Let *others* be the places in use on their other trips, *before* the places this trip already had, and *form* the places in the wizard.

- Allowed if the form brings nothing new, meaning every form place is in *others* or *before*.
- Otherwise allowed only if *others* and *form* together come to 3 places or fewer.

So:

- Editing a trip without adding a place always works, even for a host over the limit.
- Editing a trip that has left is never checked.
- Copying a past trip to a new date is a new listing and is checked.
- Any number of dates for places already in use is fine.
- A date that passes or is cancelled frees its places.

The server enforces this on the one publish path, which covers new trips, copies, several dates at once and edits. The wizard also shows "2 of 3 places used" and warns as soon as an added place would go over the limit. The draft is kept, and after **Go Premium** the same publish works. Premium hosts are never checked. The admin restoring a taken-down trip is not checked.

### 4. Free joiner map

- Provinces from the latest three are filled, shaded by how many of those three went there.
- Provinces reached only by older trips are striped.
- The heading shows the real total, such as "6 of 82 provinces, 3 locked".
- Tapping a striped province says it is from an earlier trip and offers **Go Premium**. It names no trip.
- Tapping a filled province lists only latest-three trips there, plus "2 earlier trips with Premium" when there are older ones.
- The province list under the map marks striped provinces as locked.
- The map on the home page follows the same rule.
- Older trips' details are never sent to a free joiner's map page.
- My trips and its province total do not change.
- A joiner with three counted trips or fewer sees everything.
- Premium joiners see the map as it is today.

### 5. Share pictures

**Share your map** appears on the map page once at least one trip counts. Pictures are 1080 × 1920 PNG files drawn on the device. They go to the phone's share sheet where the browser supports it, and download otherwise.

| Style | Who | What it shows |
|---|---|---|
| Map poster | Free and Premium | The map on green, the province total and stats. Free: matches the free map, shows trips and days, and ends in the promotion strip. Premium: full map, small logo. |
| Over a photo | Premium | A photo the joiner picks from their device, with a small map and the stats over it. |
| See-through sticker | Premium | Map, total and stats on a transparent background, to place on their own story photo. |

```
┌──────────────────────┐
│ Mika's Philippines   │
│ 6 of 82 provinces    │
│        (map)         │
│ Trips 7     Days 12  │
├──────────────────────┤
│ Find your next trip  │  ← free only
│ on joinr.ph          │
└──────────────────────┘
```

- Stats count the trips the map counts. Premium adds metres climbed and the highest summit through `TrailStats`. A figure no host filled in is left out.
- The heading uses the joiner's first name.
- Free joiners see the two Premium styles marked as locked, with **Go Premium**.

### 6. "Free" wording

These lines change so that each says what is free. "joinr.ph takes no cut" stays, since it is about bookings.

| Where | Today |
|---|---|
| Home hero, under the buttons | "Free to sign up and to list your trips." |
| Home, hosting section | "List your trips for free…" and "No fee, no card." |
| Sign-up page | "List your trips for free." and "Post trips free, get paid directly" |
| Sign-in and sign-up side panel | "Hosting is free, and joinr.ph takes no cut" |
| Explore, when nothing is listed | "Listing is free." |

The new wording is short and states the limit where it matters, for example "List trips to 3 places free."

## Build order

1. Hosts adding places, with the admin Places tab.
2. Premium: its state, **Go Premium** and the admin Premium tab.
3. The host limit.
4. The free joiner map.
5. Share pictures.
6. The wording.

## Testing

- **Places:** validation, province required, same name in one province refused, the daily cap, similar-name matching, use by another host, a new place filling a map and showing in Explore's province filter; admin rename, delete and merge, including a trip that had both.
- **Premium:** a request is recorded once; guests are sent to sign up; the admin's off switch holds.
- **Host limit:** the third place passes and the fourth is refused; many dates pass; every stop counts; passed and cancelled dates free a place; editing over the limit works; editing a past trip works; copying a past trip is checked; drafts and taken-down trips do not count; link-only trips do; Premium is unlimited.
- **Free map:** which three trips count; striped provinces; no older trip's title anywhere in a free joiner's map page; the home map matches; Premium sees all.
- **Browser:** add a place and publish; hit the limit, go Premium and publish; locked map, then full map; each share style produces a picture, free joiners get the poster only, and no photo is uploaded.
- New screens join the contrast check; text over pictures is measured by hand.

## Left to the builder

How Premium and "added by" are stored; the exact similar-name matching; how a merge combines the two places' ratings and review counts; whether **Go Premium** explains itself inline or on its own page; the canvas drawing and fonts; the share fallback; admin tab layout; final wording within the rules above.

## Honest limits

- A free host could add one vague place, such as "Luzon peaks", and post many mountains under it. Nothing blocks that automatically. The admin sees new places and can rename or merge them.
- While Premium is free, the limits do not make anyone pay. The admin list only shows interest.
- A joiner meets the map limit only on their fourth finished Philippine trip booked on joinr.ph.
- Taking money later needs BIR registration and a provider. On 2026-11-30, HitPay's and Xendit's sign-up forms were open and PayMongo's sign-ups were paused.

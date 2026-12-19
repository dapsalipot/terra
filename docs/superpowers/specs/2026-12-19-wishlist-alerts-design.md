# Wishlist alerts — design (2026-12-19)

The second of the five joiner features. A joiner saves somewhere they want to go, and joinr.ph tells them when a trip date
they could book turns up there.

## Why

It gives a person a reason to register before they are ready to book: there may be no trip to the place they want yet.

## Goals

- Save a place or a whole province in one tap; tap again to remove it.
- Hear about matching dates in the app and by email.
- New dates from hosts the joiner follows count too.
- Free, with no limit.

## Not in this version

- Push or text messages.
- Alerts about price, or seats running out.
- A search box inside the wishlist for adding places. Saving from the map of trips, or from the empty rings in the passport.

## Never

- Never show or mention a date the joiner cannot see or book. A followers-first date reaches followers only, until it opens.
- Never tell about the same date twice.
- Never flood: at most one email a day, and nothing already listed when a joiner saves, follows, or when this ships is
  ever emailed.

## Approaches

1. **Live list, daily email (picked by the owner).** The list is worked out when the page opens; a daily job emails what is new
   and records it. The list works with no server setup.
2. A daily job writes alerts that both the list and the email read. One source, but the list stays empty until the job runs.
3. Alert at the moment of publishing. Instant, but a date can become bookable with no action to react to (a followers-first
   window ends by the clock, a host switches on a way to be paid), so it would miss some without a daily job as well.

## Saving

For signed-in joiners. Hosts and admins see no save buttons. A guest who taps is taken to sign up; the save is held in the
session and made when they sign in on that browser. Someone who opens an emailed sign-in link on another device taps again.

Where to tap:

| Place | Button | Saves |
|---|---|---|
| Trip page, by the place name | "Tell me about new dates" | the trip's main place |
| Your Philippines, every province panel | "Tell me about trips here" | that province |
| Explore, when nothing matches a province filter | "Tell me about trips here" | that province |
| Explore, when nothing matches a typed search | "Tell me about Mount Pulag" | the first place the words match |

A saved button reads "On your wishlist" and removes the save when tapped.

## What matches

A date matches a joiner when all of these hold:

- they can see it now (`Trip::listedFor`), and it has not left or been called off (`notDeparted`);
- it has a seat (`spotsLeft() > 0`), and they do not already hold a booking on it;
- one of: a saved place is its main place or a stop; any of its places is in a saved province (the rule that lights up
  Your Philippines, `VisitedProvinces::tripProvinces`); or they follow its host.

## Told once

One record for each joiner and trip date: when it was emailed, and when it was seen in the list.

- Saving, or following a host, records the dates that match at that moment as already told. They show in the list and are never
  emailed. When this ships, the same is done for every follow that already exists.
- A date seen in the list before the daily job runs is not emailed.
- A date that was full and gets a seat counts as new, once, if the joiner was never told about it.

## The list, on Your trips

```
New for you
┌──────────────────────────────────────────┐
│ NEW  Pulag Sunrise Climb                 │
│      Mount Pulag · 17 Jan · Ridgeline    │
│      Apo Traverse                        │
│      Mount Apo · 2 dates · Summit PH     │
└──────────────────────────────────────────┘
Your wishlist
  Mount Pulag                        Remove
  Benguet                            Remove
  Email me new dates                 [ on ]
```

- Soonest first. Dates published together are one row, as on Explore.
- "New" marks what the joiner had not seen before this visit, and stays for the whole visit.
- Nothing saved and no one followed: one line inviting them to save a place, with links to Explore and Your Philippines.
- Saved, but no match: "Nothing yet. We will tell you."

## The email

- Once a day, 09:00 Manila, only to a joiner with something not yet told or seen.
- Each offering with its place, date and a link to the trip page, and a line saying why they got it.
- "Turn off these emails" opens a page with one button, without signing in. A mail scanner that opens the link changes nothing.
  Turning emails off keeps the saves and the list.
- A date is recorded as told only after its email was sent.

Emails are on by default, so people who follow a host today start getting them for that host's new dates.

## Constraints

- Email needs a mail provider and the scheduled-task runner on the server. Until then only the list works.
- No new packages. One migration: the saves, the told-once records, and the email switch on the user.
- Phone first, 44px targets, rows rather than pill chips, sentence case.
- The privacy page gains a line each for saved places and alert emails.

## Left to the builder

- Table and column names, exact wording, where on the trip page and on Your trips the parts sit.
- The email's look, following the existing ones.

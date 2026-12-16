# Map discovery page

Status: approved 2026-12-16. Plan: docs/superpowers/plans/2026-12-16-map-discovery.md

## Intent

Joiners find trips by place. They open a map of the Philippines, see where trips are and how many, and tap a place to see them.

## Approaches

| Approach | Trade-off |
|---|---|
| **A. Our own province map (chosen)** | Reuses `x-province-map`, no new dependency, no map bill. Provinces are the smallest shape that can be tapped. |
| B. Street map with price pins (as in the reference screenshot) | Towns and spots could be pinned, but places have no coordinates, so each would need one first, and it adds a map library or Google Maps cost. |

## The page

- Public, at `/map`, named "Trip map". `/discover` stays the video feed.
- Heading with the number of open trips.
- Category chips (All, then only categories that have an open trip). A chip filters the map, the counts, the list and the popout.
- **Map:** provinces with an open trip are lit and show their trip count. The rest stay locked and dim. Hover or keyboard focus names the province and its count.
- **Popout pin:** tapping a lit province drops a pin on it and opens a card listing every open trip there, grouped by town. Each row has the photo, title, next date, price and a link to the trip. On a phone the card is a sheet from the bottom. Escape, the close button or a tap outside closes it.
- **List under the map:** every province with open trips and its count, with its towns and their counts indented below. Tapping a province or a town opens the same popout (a town shows only its own trips). This is also how a small island or a keyboard user gets there.
- No trips at all, or none in a chosen category: say so and offer the full trip list.

## Rules

- "Open trip" means what `/trips` lists today: published, not taken down, with a date still ahead.
- A trip is in a province or town when any of its places is, stops included (`VisitedProvinces::tripProvinces()` already does this for provinces). It counts once per province and once per town, so town counts can add up to more than the province count.
- Places with no town, and places outside the Philippines, are left off the map.
- Ways in: a "Map" button on `/trips`, and the phone Actions tray.

## Left out

Past trips, price pins, a map of towns, saving (heart) a trip, and foreign countries. The reference screenshot has some of these; say if any should be in.

## Done means

Tests cover the counts (stops included, past and unpublished trips excluded, category filter), the popout contents for a province and for a town, and the empty state. The page is checked at phone width, by keyboard, and for contrast.

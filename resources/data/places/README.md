# Philippine place data

Three files, read by `php artisan places:import` and by nothing else:

| File | What it holds |
|---|---|
| `municipalities.json` | every city and municipality of the Philippine Standard Geographic Code (1,634): `code`, `name`, `city` (whether it is a city) and `province`, a key of `App\Support\Provinces::CATALOG`. A PSGC name `City of Baguio` is written `Baguio City`. Metro Manila's 17 are filed under `metro-manila`; the City of Isabela under `basilan`; Cotabato City under `maguindanao`, where the province map files them. |
| `places.json` | named peaks, volcanoes, beaches, islands, waterfalls, caves, lakes and notable attractions, each filed under the city or municipality it lies in: `ref` (the OpenStreetMap id, `osm:node/123`), `name`, `category` (`hike`, `beach`, `island`, `waterfall`, `cave`, `lake` or `landmark`), `municipality` (a `code` above) and `elevation_m` (a peak's `ele` tag when it is a whole number of metres from 1 to 3,000, else `null`). |
| `featured.json` | the hand-checked list of destinations people ask for (about 570): `name`, `category` (a key of `App\Support\PlaceCategories::CATALOG`), `province` (a key of `App\Support\Provinces::CATALOG`), `town` (a `name` above, in that province), `importance` (1 to 3, 3 the best known in the country) and, optionally, `aliases`, the other names people know it by. Written by hand: nothing builds it. |

The first two are written by `scripts/build-place-data.php` from the downloads below. The files are rebuilt by hand when a source changes; nothing here is fetched while the site runs.

Regions, provinces and barangays are not in these files: `php artisan psgc:sync` fetches them from the PSGC API and saves them (it also adds any city or municipality the files above lack).

## The featured list

OpenStreetMap has thousands of peaks and no sense of which ones people mean. `featured.json` supplies it. For each entry the import looks for the place in the same town, by the entry's name and then by each alias, and sets its `importance` and keeps the other names for the search; a town's own place only counts when the entry is named like the town. A place that map data lacks is added (as `source` `seed`, filed under the entry's town), and one a seeder or a host typed with no town is filed there. A place found keeps its own name and type, so a link to it never changes, and a later run of the map data folds a same-named row into it instead of making a twin. Search lists the higher `importance` first, then the closer name, so "boracay", "la union" or "underground river" find the destination before an unnamed hill.

The rules a new entry has to meet are checked by `tests/Feature/PlaceFeaturedDataTest.php`: the town must exist in its province, a name must say one spot (a town may be named like itself), no two places in a town may share a name or alias, and few entries may be rated 3. The script checks spelling and towns, not judgement: the list was drafted, not audited, so read it before trusting it, and add what is missing.

When the map data files a mountain under a town other than the one a guidebook names (a summit on a border), write the town the map data uses, or the entry will not find it and will add a second place. The same goes for an island or a lake that lies in several towns: the map files it under the one its middle falls in (Guimaras Island under Sibunag, Taal Lake under Balete). Where the map is plainly wrong about a famous place (Pagsanjan Falls are in Cavinti, the map says Lumban) the entry keeps the true town and the map's row stays beside it, ranked below. An entry moved to another town is added there and leaves the row it had: delete that one by hand once no trip uses it.

## Sources

The shapes and the PSGC were downloaded on 3 December 2026. The OpenStreetMap files are dated one by one below.

**Cities and municipalities.** Philippine Statistics Authority, Philippine Standard Geographic Code (PSGC), https://psa.gov.ph/classification/psgc, read through the PSGC API at https://psgc.gitlab.io/api/ (`cities-municipalities.json` and `provinces.json`). Only codes, names and the province of each are used.

**Where a point lies.** geoBoundaries gbOpen, Philippines, ADM3 (municipalities, boundary ID `PHL-ADM3-30758251`) and ADM2 (provinces, `PHL-ADM2-2640588`), boundary year 2020, simplified geometry, https://www.geoboundaries.org. Licence: Creative Commons Attribution 3.0 IGO (CC BY 3.0 IGO). Source of the shapes: NAMRIA, the Philippine Statistics Authority and OCHA Philippines (https://data.humdata.org/dataset/philippines-administrative-levels-0-to-3). Cite: Runfola, D. et al. (2020), geoBoundaries: A global database of political administrative boundaries, PLoS ONE 15(4): e0231866. The shapes are used once, at build time, to find the municipality of each point; none is kept.

**Peaks, volcanoes, beaches, islands, waterfalls, caves, lakes and attractions.** © OpenStreetMap contributors, made available under the Open Database License (ODbL) 1.0, https://www.openstreetmap.org/copyright. Read through the Overpass API, one query per kind in `scripts/place-data/` (each asks for the Philippines, Overpass area `3600443174`, and only for what has a name):

| Query | Asks for | OpenStreetMap data of | Kept |
|---|---|---|---|
| `peaks-beaches.overpass` | `natural=peak`, `natural=volcano` (Mount Apo, Mayon, Pinatubo and Taal are volcanoes to OpenStreetMap, not peaks) and `natural=beach` | 3 December 2026, 12:37 UTC | `hike`, `beach` |
| `islands.overpass` | `place=island`, and `place=islet` | 7 December 2026, 07:48 UTC | `island` |
| `waterfalls.overpass` | `waterway=waterfall` | 7 December 2026, 07:49 UTC | `waterfall` |
| `caves.overpass` | `natural=cave_entrance` | 7 December 2026, 08:18 UTC (the main server was down: read from the maps.mail.ru mirror) | `cave` |
| `lakes.overpass` | `natural=water` with `water=lake` | 7 December 2026, 07:52 UTC | `lake` |
| `attractions.overpass` | `tourism=attraction` that has a `wikipedia` or `wikidata` tag | 7 December 2026, 07:53 UTC | `landmark` |

The script keeps less than the queries return, and says how much it dropped:
- Most of the islets came into OpenStreetMap from a US government gazetteer and are a name and a rock, so an islet is kept only with a Wikipedia article or a tourism tag.
- Of the attractions only those with a Wikipedia or Wikidata entry are kept: the rest are shops, plazas and signboards.
- A waterfall, cave or lake named like a weir, a dam, a spillway, a resort, a hotel or a subdivision is left out: it is tagged as the water beside it, and is no place to go for the water.
- A kind other than a peak or beach needs a word of three letters in its name: "a1" and "p107-9" label a map.

Looked at and left out: viewpoints (750, nearly all a signpost), protected areas (the same mountains and islands again), hot springs (25) and surf spots (3).

## Licence

`places.json` is a database derived from OpenStreetMap. It is offered under the ODbL 1.0 (https://opendatacommons.org/licenses/odbl/1-0/), and a copy or a work derived from it must carry the credit "© OpenStreetMap contributors" and stay under the ODbL. `municipalities.json` holds PSGC names and codes and the province key the site already uses. `featured.json` is written by hand for this site and holds no OpenStreetMap data. The rest of this repository is not covered by the ODbL: only `places.json` is.

From OpenStreetMap the build took the name, the height (`ele`) and the town the point falls in. Nothing else, and no coordinates, is stored.

## Rebuild

Download into a new, empty folder outside the repository. The downloads are untrusted: only the script reads them, as JSON.

```bash
D=~/place-data-downloads && mkdir -p $D/osm
curl -fsSL https://psgc.gitlab.io/api/cities-municipalities.json -o $D/psgc-cities-municipalities.json
curl -fsSL https://psgc.gitlab.io/api/provinces.json -o $D/psgc-provinces.json
for L in 3 2; do
  curl -fsSL https://www.geoboundaries.org/api/current/gbOpen/PHL/ADM$L/ -o $D/adm$L-meta.json
  curl -fsSL "$(php -r 'echo json_decode(file_get_contents($argv[1]))->simplifiedGeometryGeoJSON;' $D/adm$L-meta.json)" -o $D/adm$L-simplified.geojson
done
# One download per query, into the folder the script reads whole. Overpass answered 406 to a request with no User-Agent on
# 3 December: name the client. It answers 502 or 504 when busy: wait and repeat that one, or use a mirror
# (https://overpass.kumi.systems/api/interpreter, https://overpass.private.coffee/api/interpreter).
for Q in scripts/place-data/*.overpass; do
  curl -fsS -m 200 -A 'place-data-build/1.0' --data-urlencode "data@$Q" https://overpass-api.de/api/interpreter -o $D/osm/$(basename $Q .overpass).json
  sleep 20
done

php -d memory_limit=1G scripts/build-place-data.php $D/psgc-cities-municipalities.json $D/psgc-provinces.json \
  $D/adm3-simplified.geojson $D/adm2-simplified.geojson $D/osm resources/data/places
```

The script reads every `.json` file in the folder `$D/osm` (or the one file, if given one) and holds a point that two of them list once. It prints the number of municipalities, how many shapes it matched to one (all 1,647 on 3 December), any it could not, every shape whose province differs from the province map, and how many places of each kind it kept. Fix the first two in `SHAPE_TO_CODE` in the script, then run `php artisan places:import`: it is safe to repeat and applies corrections to rows that came from an earlier import.

A new kind of place is a new query file here, a line in `categoryOf()` in the script, and a key in `App\Support\PlaceCategories::CATALOG` (with an icon): the rest follows.

## Limits

OpenStreetMap is volunteer data: some peaks have odd spellings or heights, some towns have no listed mountain, and a spot on a municipal border can land in the next town. The kinds added on 7 December are thinner than peaks and beaches: a waterfall, cave or lake is listed only where someone mapped it, and few of them carry a Wikipedia article, so the featured list, not the map, is what ranks the well known ones. The shapes are from 2020, so a city or municipality created after that has none: a place inside it is filed under the town it was split from. Beaches and islands lie on the shore, which the simplified shapes cut, so a point outside every shape is given the nearest one within 3 km, and the 103 points farther than that are left out: 82 islands in open sea (the Kalayaan group among them, which no municipal shape covers), 10 beaches, 9 peaks, a cave and a lake that are offshore or outside the country. Names are as OpenStreetMap writes them, in English or Filipino. A name that only says roughly where ("Benguet mountains") or is one general word ("Hill") is left out.

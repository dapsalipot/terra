# Philippine place data

Three files, read by `php artisan places:import` and by nothing else:

| File | What it holds |
|---|---|
| `municipalities.json` | every city and municipality of the Philippine Standard Geographic Code (1,634): `code`, `name`, `city` (whether it is a city) and `province`, a key of `App\Support\Provinces::CATALOG`. A PSGC name `City of Baguio` is written `Baguio City`. Metro Manila's 17 are filed under `metro-manila`; the City of Isabela under `basilan`; Cotabato City under `maguindanao`, where the province map files them. |
| `places.json` | named peaks, volcanoes and beaches, each filed under the city or municipality it lies in: `ref` (the OpenStreetMap id, `osm:node/123`), `name`, `category` (`hike` or `beach`), `municipality` (a `code` above) and `elevation_m` (a peak's `ele` tag when it is a whole number of metres from 1 to 3,000, else `null`). |
| `featured.json` | the hand-checked list of destinations people ask for (about 570): `name`, `category` (a key of `App\Support\PlaceCategories::CATALOG`), `province` (a key of `App\Support\Provinces::CATALOG`), `town` (a `name` above, in that province), `importance` (1 to 3, 3 the best known in the country) and, optionally, `aliases`, the other names people know it by. Written by hand: nothing builds it. |

The first two are written by `scripts/build-place-data.php` from the downloads below. The files are rebuilt by hand when a source changes; nothing here is fetched while the site runs.

Regions, provinces and barangays are not in these files: `php artisan psgc:sync` fetches them from the PSGC API and saves them (it also adds any city or municipality the files above lack).

## The featured list

OpenStreetMap has thousands of peaks and no sense of which ones people mean. `featured.json` supplies it. For each entry the import looks for the place in the same town, by the entry's name and then by each alias, and sets its `importance` and keeps the other names for the search; a town's own place only counts when the entry is named like the town. A place that map data lacks is added (as `source` `seed`, filed under the entry's town), and one a seeder or a host typed with no town is filed there. A place found keeps its own name and type, so a link to it never changes, and a later run of the map data folds a same-named row into it instead of making a twin. Search lists the higher `importance` first, then the closer name, so "boracay", "la union" or "underground river" find the destination before an unnamed hill.

The rules a new entry has to meet are checked by `tests/Feature/PlaceFeaturedDataTest.php`: the town must exist in its province, a name must say one spot (a town may be named like itself), no two places in a town may share a name or alias, and few entries may be rated 3. The script checks spelling and towns, not judgement: the list was drafted, not audited, so read it before trusting it, and add what is missing.

When the map data files a mountain under a town other than the one a guidebook names (a summit on a border), write the town the map data uses, or the entry will not find it and will add a second place.

## Sources

Downloaded on 3 December 2026.

**Cities and municipalities.** Philippine Statistics Authority, Philippine Standard Geographic Code (PSGC), https://psa.gov.ph/classification/psgc, read through the PSGC API at https://psgc.gitlab.io/api/ (`cities-municipalities.json` and `provinces.json`). Only codes, names and the province of each are used.

**Where a point lies.** geoBoundaries gbOpen, Philippines, ADM3 (municipalities, boundary ID `PHL-ADM3-30758251`) and ADM2 (provinces, `PHL-ADM2-2640588`), boundary year 2020, simplified geometry, https://www.geoboundaries.org. Licence: Creative Commons Attribution 3.0 IGO (CC BY 3.0 IGO). Source of the shapes: NAMRIA, the Philippine Statistics Authority and OCHA Philippines (https://data.humdata.org/dataset/philippines-administrative-levels-0-to-3). Cite: Runfola, D. et al. (2020), geoBoundaries: A global database of political administrative boundaries, PLoS ONE 15(4): e0231866. The shapes are used once, at build time, to find the municipality of each point; none is kept.

**Peaks, volcanoes and beaches.** © OpenStreetMap contributors, made available under the Open Database License (ODbL) 1.0, https://www.openstreetmap.org/copyright. Read through the Overpass API with the query in `scripts/place-data.overpass`: every named `natural=peak`, `natural=volcano` and `natural=beach` in the Philippines (OpenStreetMap data of 3 December 2026, 12:37 UTC). Mount Apo, Mayon, Pinatubo and Taal are volcanoes to OpenStreetMap, not peaks, so volcanoes are asked for too.

## Licence

`places.json` is a database derived from OpenStreetMap. It is offered under the ODbL 1.0 (https://opendatacommons.org/licenses/odbl/1-0/), and a copy or a work derived from it must carry the credit "© OpenStreetMap contributors" and stay under the ODbL. `municipalities.json` holds PSGC names and codes and the province key the site already uses. `featured.json` is written by hand for this site and holds no OpenStreetMap data. The rest of this repository is not covered by the ODbL: only `places.json` is.

From OpenStreetMap the build took the name, the height (`ele`) and the town the point falls in. Nothing else, and no coordinates, is stored.

## Rebuild

Download into a new, empty folder outside the repository. The downloads are untrusted: only the script reads them, as JSON.

```bash
D=~/place-data-downloads && mkdir -p $D
curl -fsSL https://psgc.gitlab.io/api/cities-municipalities.json -o $D/psgc-cities-municipalities.json
curl -fsSL https://psgc.gitlab.io/api/provinces.json -o $D/psgc-provinces.json
for L in 3 2; do
  curl -fsSL https://www.geoboundaries.org/api/current/gbOpen/PHL/ADM$L/ -o $D/adm$L-meta.json
  curl -fsSL "$(php -r 'echo json_decode(file_get_contents($argv[1]))->simplifiedGeometryGeoJSON;' $D/adm$L-meta.json)" -o $D/adm$L-simplified.geojson
done
# Overpass answered 406 to a request with no User-Agent on 3 December: name the client. It also answers 502 or 504 when busy; wait and repeat.
curl -fsS -A 'place-data-build/1.0' --data-urlencode 'data@scripts/place-data.overpass' https://overpass-api.de/api/interpreter -o $D/osm-peaks-beaches.json

php -d memory_limit=1G scripts/build-place-data.php $D/psgc-cities-municipalities.json $D/psgc-provinces.json \
  $D/adm3-simplified.geojson $D/adm2-simplified.geojson $D/osm-peaks-beaches.json resources/data/places
```

The script prints the number of municipalities, how many shapes it matched to one (all 1,647 on 3 December), any it could not, and every shape whose province differs from the province map. Fix the first two in `SHAPE_TO_CODE` in the script, then run `php artisan places:import`: it is safe to repeat and applies corrections to rows that came from an earlier import.

## Limits

OpenStreetMap is volunteer data: some peaks have odd spellings or heights, some towns have no listed mountain, and a spot on a municipal border can land in the next town. The shapes are from 2020, so a city or municipality created after that has none: a place inside it is filed under the town it was split from. Beaches lie on the shore, which the simplified shapes cut, so a beach outside every shape is given the nearest one within 3 km, and the 19 points farther than that (offshore or outside the country) are left out. Names are as OpenStreetMap writes them, in English or Filipino. A name that only says roughly where ("Benguet mountains") or is one general word ("Hill") is left out.

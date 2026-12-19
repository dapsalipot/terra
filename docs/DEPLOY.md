# Deploying joinr.ph

Laravel 12 + Livewire 3, MySQL, server-rendered. No websocket server required for v1 (chat polls).

## Production checklist
- PHP 8.2+, `composer install --no-dev --optimize-autoloader`
- `.env`: `APP_NAME=joinr.ph`, `APP_ENV=production`, `APP_DEBUG=false`, real `APP_KEY`, `APP_URL` (the public https address, see below), MySQL creds. On a server that ran as `Tarana`, read the last point under Queue & schedule before you change `APP_NAME`
- `php artisan migrate --force`. The 2026-12-06 migration adds `host_profiles.payments_ready` and works it out for every host already on the site: a host is ready once one payment method has a method name, an account number and the account name. A host who saved a method before the account name was asked for is held (their trips leave every listing, new bookings are refused, existing bookings are untouched) until they add it on Your page. The two 2026-12-07 migrations, `add_trip_day_payment_deadlines` and `trip_payment_deadlines_in_days_before`, run in turn. Between them every trip that had a payment deadline on a fixed calendar date falls due on its trip day instead (the wizard publishes one trip per date, so one calendar date could not suit them all), and a deadline is stored as a number of days before the trip, 0 being the trip day. The old date columns and the trip-day flag are then dropped from `trips`: the typed dates are not kept, so rolling back restores the flag and not the dates. Bookings already confirmed keep the dates they were given. Early-bird price windows are not migrated: each trip already holds its own dates, and the wizard now reads them back as days before the trip
- The 2026-12-08 `add_auto_confirm_and_proof_deadline` migration adds `trips.auto_confirm` (default on), `trips.proof_window_hours` (default 48) and `reservations.proof_due_at`. Every trip, old ones included, now confirms a new booking on the spot and gives the joiner two days to send proof of payment before `reservations:expire` releases the seat; a host can turn that off per trip in the wizard's Pricing step (I confirm first). Requests that were already waiting stay requests. The scheduler has to be running or an unpaid seat is never released
- The 2026-12-20 `create_wishlist_tables` migration adds the joiners' wishlist. Run it in the same step as the deploy: until it has run, trip pages and Your trips fail for a signed-in joiner. While it runs it records every date already listed for each existing follow as told, so none of those is ever emailed (longer the more follows there are). If it stops partway, drop `wishlist_places`, `wishlist_alerts` and `users.wishlist_emails` and run it again; do not just mark it as run. Emails are on by default, so people who already follow a host start getting them for that host's new dates
- `php artisan places:import`: loads the 1,634 Philippine cities and municipalities, the named peaks, beaches, islands, waterfalls, caves, lakes and landmarks of OpenStreetMap, and the hand-checked list of destinations people ask for (Boracay, La Union, the falls, caves and lakes) from `resources/data/places`. The 2026-12-07 `rank_places_for_search` migration adds the columns the list is ranked in, so migrate first. Run it once after the migrations, and again after any rebuild of that folder or edit of `featured.json` (`resources/data/places/README.md` says how). It is safe to repeat, it keeps every existing place, trip and review (the one thing it removes is an imported place whose name is only a number, like "Mount 387", when no trip uses it), and it is deliberately not part of `db:seed`
- `php artisan psgc:sync`: saves the Philippine Standard Geographic Code, regions, provinces, cities and municipalities and all 42,046 barangays (about 8 seconds), in the tables the 2026-12-07 migration adds. It reads the PSGC API at https://psgc.gitlab.io/api (the PSA's own address, https://psa.gov.ph/classifications-api/psgc, sits behind a Cloudflare bot check that a server cannot pass; to use it, save the five files from a browser into a folder and run `php artisan psgc:sync --source=/that/folder`). It only adds and updates, never deletes, and a city or municipality it has not seen before gets a place of its own. Run it after the migration and again when the PSA publishes a new code list; it is not part of `db:seed`
- `JOINR_FREE_PLACES` (default 5): how many places a free host can list trips to at a time. Premium has no limit. Run `php artisan config:cache` after changing it
- `GOOGLE_MAPS_KEY` (optional): one Google Maps browser key for the host's map pin picker and the maps on trip and booking pages. Without it everything still works with the plain keyless maps and the host pastes coordinates by hand. In Google Cloud: create a project with billing, enable the Maps JavaScript API, Places API (New) and Maps Embed API, create one API key restricted to the HTTP referrers `joinr.ph/*` and `terra.test/*` (and to those three APIs), and set a monthly budget alert. The key is visible in page source by design; the restrictions are what protect it. Run `php artisan config:cache` after setting it
- `php artisan storage:link` (serves public trip covers)
- Assets: `npm ci && npm run build`
- Caches: `php artisan config:cache && php artisan route:cache && php artisan view:cache` (rebuild after any `.env` change, a new `APP_NAME` included)

## Public address, https and proxies
Links that leave the site are absolute addresses this app builds: the `og:url` and `og:image` tags and the canonical link that previews and search engines read, the Copy and Facebook buttons in a share panel, the QR codes a host downloads for a trip or their page, and the sign-in and password reset links it emails. Outside the `local` and `testing` environments the app builds all of these from `APP_URL`, whatever address a request came in on (see `AppServiceProvider`). The one exception: a page with no address of its own, which is any page but a trip's or a host's, repeats the requested address in its canonical and `og:url` tags. Set this up before the first link goes out: Facebook and Messenger cache a preview, and a printed QR keeps its address for good.

- `APP_URL` is the public https address, for example `https://joinr.ph`, with no trailing slash, and it must be exactly the address people use: if it is wrong, so is every emailed link. The `http://localhost` in `.env.example` is for development only.
- Redirect every other name for the site (`www.`, an old domain) to the `APP_URL` address at the web server. The app answers on any `Host`, but a visitor on another name is given links, upload addresses and redirects that point at `APP_URL`, where their sign-in does not follow them. Leave the health route, `/up`, answering directly: a load balancer's health check can arrive with the server's own address as `Host`.
- Behind a load balancer or reverse proxy that ends TLS, the app sees plain `http` unless it trusts the proxy's `X-Forwarded-*` headers, and file uploads then fail, because their signed `https` address no longer matches the request. It also takes the proxy's address for every visitor's, so each per-address limit counts the whole site as one visitor: once the site as a whole reached one address's daily booking limit, nobody else could book. `bootstrap/app.php` trusts every proxy (`at: '*'`) with this call:

  ```php
  $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_AWS_ELB);
  ```

  Keep the `headers:` argument. Despite its name, that value suits any such proxy: it trusts the forwarded client address, scheme and port, but not `X-Forwarded-Host`. Without the argument Laravel takes the host from that header too, so whoever can get it through your proxy decides what the app takes its own address to be. Emailed links no longer follow it, but signature checks and the tags above still would. If your setup does need the forwarded host, trust it only when the proxy overwrites that header on every request.

  `'*'` treats whatever connects as the proxy, so use it only when nothing but your proxy can reach the app; where the proxy's addresses are fixed, change `'*'` in `bootstrap/app.php` to that list. Otherwise a direct caller can fake their IP address and get past the rate limits on password sign-in, sign-in links, the join page and booking. `'*'` suits a cloud balancer whose addresses are not fixed; where they are, list them instead.
- `PUBLIC_DISK_URL` is where uploaded cover photos are served from. Left at its default `/storage`, pages use it as it is and previews put `APP_URL` in front of it. If a CDN serves the photos, set it to the CDN's https address. Covers always come from the `public` disk, so if you move that disk to a bucket (see Storage), its own entry in `config/filesystems.php` needs a `url` with the bucket's or CDN's https address. `AWS_URL` alone changes no cover address: it only configures the separate `s3` disk.
- Check before anything is printed: open a trip page's source (or `curl -s https://joinr.ph/t/<slug> | grep -E 'canonical|og:(url|image)'`) and confirm every address starts with `https://` and your own domain, then download that trip's QR code and scan it with a phone. Use "Forgot your password?" with your own account too, and check that the link in that email also starts with `https://` and your own domain. A QR cannot be corrected once it is on paper; a preview Facebook has already fetched stays as it was until it is refreshed in Facebook's Sharing Debugger.

## Storage
- `public` disk → S3 (or public bucket) for trip/cover photos.
- `local` (private) disk → payment proofs; served only through `ProofController` (host-authorized). Never expose the proofs directory over the web.

## Queue & schedule
- Queue: `QUEUE_CONNECTION=redis`; run `php artisan queue:work` (supervisor).
- Scheduler cron (one line): `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`
  - runs `reservations:remind` and `reservations:expire` hourly, `departures:complete` daily (auto-recaps) and `holidays:import` monthly.
  - also `reservations:pre-trip` at 17:00 and `reservations:after-trip` at 10:00, both on Manila time: the evening-before and morning-after emails. The scheduler has to be running for them to go out.
  - also `wishlist:alerts` at 09:00 Manila time: one email at most to each joiner with new dates for what they saved or follow. With the `log` mailer it still runs and counts those dates as emailed.
- A server that ran with `APP_NAME=Tarana`: three default names are built from `APP_NAME`, so the new value renames them.
  - Session cookie (`config/session.php`), `tarana-session` to `joinrph-session`: everyone without a remember-me cookie is signed out once. Remember-me cookies keep their name. Emailed sign-in links and social sign-in set one; password sign-in does only with "Remember me" ticked.
  - Cache prefix (`config/cache.php`), `tarana-cache-` to `joinrph-cache-`: the cache starts empty, so rate-limit counts start again, and someone emailed about a chat in the last hour can be emailed again.
  - Redis prefix (`config/database.php`), `tarana-database-` to `joinrph-database-`: jobs still queued under the old prefix would never run. The app's own emails are not among them: they are sent straight away, not queued.

  Before you change `APP_NAME`, do one of these:
  - Drain the queue under the old name: `php artisan queue:work --stop-when-empty`. It stops when no job is ready, so a job delayed to a later time stays behind. The cookie and the cache are still renamed. After changing `APP_NAME`, restart the queue worker through supervisor: `php artisan queue:restart` signals under the new cache prefix, which a worker started under the old name never reads.
  - Or keep all three old names: set `REDIS_PREFIX=tarana-database-`, `CACHE_PREFIX=tarana-cache-` and `SESSION_COOKIE=tarana-session` in `.env`. Pinning the cookie also keeps people signed in.

## Email
No mail provider is set up. `MAIL_MAILER=log` (the default, and `.env.example`'s) writes each email to `storage/logs` and delivers none, so the whole journey of a booking can run without anything reaching anyone. What goes out: the request and its receipt, the confirmation, the pass, a refund, the evening before and the morning after a trip, the wishlist's new dates, and the host's two (a new request, and one about to lapse).

To read them as their reader would, open `/dev/mail` on a local environment: it draws each email for a chosen booking, with its subject and address, sends nothing and writes nothing. It is a 404 anywhere else.

Switching delivery on, in this order:
1. Choose a mail provider (an SMTP service or an API one). Some need a Composer package.
2. Verify the joinr.ph domain with it: SPF, DKIM and a DMARC record, so the mail is not treated as spam.
3. Pick a real sender on the domain and set `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`. Today it is `hello@example.com`.
4. Set `APP_URL` to exactly `https://joinr.ph`. Every button in these emails is built from it (see "Public address, https and proxies" above).
5. Set `MAIL_MAILER` and the provider's values on the server, then `php artisan config:cache`.
6. Send one real booking's emails to an address of your own and read them in Gmail and on a phone: the links, the calendar invite on "confirmed", the amber and quote boxes.
7. One thing to decide then, not before. Sends are immediate, so a slow provider slows the tap that triggers it; queueing is one `ShouldQueue` per mail class plus the queue worker described above. (`RegistrationService::mailLink()` already sends the sign-in link after the booking commits, so it does not hold the departure's row lock.)

## Later
- Realtime chat: add Laravel Reverb + Echo; the `messages` model and `ChatGate` are unchanged, only the transport swaps from `wire:poll`.
- In-app payments: a gateway plugs into the reservation state machine at `payment_submitted → confirmed`.

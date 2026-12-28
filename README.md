# Prvenac

Laravel 13 API (backend) + React/Vite PWA (frontend), running in Docker.
The site is available in Serbian (default) and English; the code is written in English.

## Project structure

```
Prvenac/
├── backend/               # Laravel 13 API (PHP 8.5)
├── frontend/              # React 18 + Vite + Tailwind (PWA)
├── nginx/nginx.conf       # Web server for the backend
├── php/local.ini          # PHP settings
├── docker-compose.yml     # All services
├── Dockerfile             # PHP-FPM image for the backend
└── entrypoint.sh          # Composer install, APP_KEY, migrations on startup
```

### Backend layers

A request goes **form request → controller → service → repository**, and the answer goes back
through a **resource** into an **ApiResponse**:

| Layer | Folder | Does |
|---|---|---|
| Form request | `app/Http/Requests` | Validation, and who may make the request (e.g. `OwnedAdRequest`: only the ad's owner — checked before validation, so someone else's ad always gets 403). |
| Controller | `app/Http/Controllers` | One line per method: call a service, return an `ApiResponse`. No rules, no queries, no field mapping. |
| Service | `app/Services` | Business rules: moderation, payment, pricing rules, limits, filters and paging. Returns models/collections/paginators, or a `ServiceResult` (data + message + meta) when the outcome decides the message. |
| Repository | `app/Repositories` | All database queries and writes (Eloquent). No business rules. |
| Resource | `app/Http/Resources` | Which fields of a model the API returns (`AdResource`, `PublicAdCardResource`, `Admin\AdminAdResource` …). |

- When a business rule stops an operation (ad not approved, payments unavailable …), the service throws
  `App\Exceptions\ServiceException` with a translated message and an HTTP status.
- Models keep only what describes the data itself: relations, casts, constants, query scopes
  and checks such as `isActive()`; they do not save themselves.
- Services and repositories are plain classes resolved by Laravel's container (constructor injection).

### API response format

Every JSON response has the same shape (`App\Http\Responses\ApiResponse`):

```jsonc
// success
{ "success": true, "message": "The listing has been activated.", "data": { … }, "meta": {} }

// paginated list: pagination in meta
{ "success": true, "message": null, "data": [ … ],
  "meta": { "current_page": 1, "last_page": 3, "per_page": 12, "total": 30 } }

// error (validation, business rule, 401, 403, 404, 429, 500 …)
{ "success": false, "message": "The given data was invalid.", "errors": { "email": ["…"] } }
```

- `message` is translated (Accept-Language), `null` when there is nothing to say.
- `meta` is always an object; besides pagination it carries extra facts about an action,
  e.g. `requires_moderation` after editing an ad or `counts` in the moderation queue.
- `errors` lists validation errors per field and is `null` for other errors.
- Headers such as `Retry-After` (429) are kept. The email verification link is the only
  route that answers with a redirect instead of JSON, because a browser opens it.

## Requirements

- Docker Desktop (installed and running)

## First run

```bash
# 1. Create the env files from the examples
cp backend/.env.example backend/.env
cp frontend/.env.example frontend/.env

# 2. Start all services
docker compose up -d

# 3. Follow the backend startup
docker compose logs -f app
```

On startup the `app` container automatically:
1. Installs Composer dependencies (if there is no `vendor/`)
2. Generates `APP_KEY` (if it is missing)
3. Waits for MySQL and runs the migrations

Wait for the `Starting PHP-FPM...` message — it means the backend is ready.
The frontend container runs `npm install` and starts the Vite dev server on its own.

## Access

| Service             | Address                  |
|---------------------|--------------------------|
| Frontend            | http://localhost:3000    |
| Backend (API)       | http://localhost:8000    |
| MailHog (emails)    | http://localhost:8025    |
| MySQL               | localhost:3306           |

### Database (local)

| Field    | Value       |
|----------|-------------|
| Host     | `127.0.0.1` |
| Port     | `3306`      |
| Database | `laravel`   |
| User     | `laravel`   |
| Password | `secret`    |

Emails are delivered locally to **MailHog** and never leave the machine.

## Languages (Serbian / English)

The code is written in English; English text is also the translation key, and Serbian is the translation.

- **Frontend**: `t('Save changes')` in components, Serbian in `frontend/src/i18n/sr.js`.
  - `tn(n, '{n} listing|{n} listings')` — plurals (Serbian has three forms in `sr.js`).
  - `tc('accusative', 'Terms of Service')` — the same English text with a different Serbian form.
  - Text without a Serbian translation is shown in English, with a console warning in dev mode.
  - The chosen language is kept in `localStorage` and sent to the API as `Accept-Language`.
- **Backend**: `__('The listing has been approved.')` in PHP, Serbian in `backend/lang/sr.json`
  (Laravel's own messages in `backend/lang/sr/*.php`).
  - The response language follows the `Accept-Language` header (`SetLocale` middleware); anything else falls back to Serbian.
  - Emails the user does not trigger themselves (e.g. listing approval) are sent in the language stored on their account.
- Automatic price section labels ("Saturday", "Weekdays (Mon–Thu)") are stored in English and shown in the
  site language; labels written by the owner are shown as written.

## Tests

```bash
docker compose exec app php artisan test                          # all tests
docker compose exec app php artisan test --filter=AdPaymentTest   # one class (or one method name)
```

Tests use a separate database (`laravel_testing`, created by `mysql/init`) and run in English;
`LocalizationTest` covers Serbian.

### Automatic runs

| When | Where | What runs |
|---|---|---|
| Before every `git push` | your machine, `.githooks/pre-push` | backend tests in the `app` container; a failing test cancels the push |
| Every pull request to `main` and every push to `main` | GitHub Actions, `.github/workflows/tests.yml` | backend tests (PHP 8.5 + MySQL 8.4) and the frontend build |

- The hook has to be turned on once per clone:
  ```bash
  git config core.hooksPath .githooks
  ```
- The hook needs the containers running (`docker compose up -d`). To push without it once,
  e.g. a README-only change: `git push --no-verify`.
- Results of the GitHub runs are on the pull request and in the repository's **Actions** tab.
- `main` has a GitHub ruleset (Settings → Rules → Rulesets, "main: tests must pass"): a pull request
  can be merged only when both GitHub jobs are green, and nobody can push to `main` directly.

## Payments

No payment provider is connected yet. `POST /api/ads/{id}/pay` works only in simulation mode
(`config/payments.php` → `simulate`):

| Variable | Local `.env` | `.env.example` / production |
|---|---|---|
| `PAYMENT_SIMULATION` | `true`: the ad is activated immediately, nothing is charged | `false`: the endpoint returns **503** and nothing is written |

Simulation is always off when `APP_ENV=production`, even if the variable is `true`, so an ad
can never be activated for free on the live site.

The simulated activation and its `payments` row are saved in one DB transaction. The ad row is
locked with `SELECT … FOR UPDATE` (`lockForUpdate()`), so two parallel payments for the same ad
run one after the other and both extensions are counted.

### How real payments would work

1. **Provider.** A card processor that supports the Serbian market and RSD (for example a
   local bank's e-commerce gateway, or a provider such as Stripe or Paddle where available).
   Card data never reaches our server: the user pays on the provider's hosted page.
2. **Starting a payment.** `POST /api/ads/{id}/pay` no longer activates anything. It creates a
   `payments` row with status `pending`, the plan, the amount calculated on the server and a
   unique `provider_reference`, then returns the provider's checkout URL. The frontend sends the
   user there.
3. **Webhook.** After the payment, the provider calls `POST /api/payments/webhook` on our server.
   - The handler first checks the request signature with the provider's secret and rejects
     anything it cannot verify.
   - It also checks that the amount and currency match the `pending` row.
   - Only then does it activate the ad: `paid_until`, and `sponsored_until` if the payment was
     sponsored.
   The redirect back to the site ("payment successful") only shows a status. It never activates
   the ad, because the user can fake it.
4. **Protection against double processing.** Providers retry webhooks, and the same event can
   arrive twice or two events can arrive at the same time.
   - A unique index on `provider_reference` (and on the provider's event id) means one payment
     can exist only once.
   - In one transaction, the handler locks the `payments` row with `lockForUpdate()`. If it is
     already `paid`, it returns 200 and does nothing. Otherwise it locks the ad, extends it,
     marks the payment `paid` and commits.
   - The provider always gets a 2xx response once the event is recorded, so it stops retrying.
   - Failed and expired payments move to `failed`. A scheduled job can mark `pending` rows that
     are older than a few hours as expired.

## Views and contact clicks

The listing page sends `POST /api/ads/{id}/track` with `view`, `phone_click` or `email_click`
(no login needed; only for publicly visible ads). `AdStatsService` adds 1 to the ad's counter for today:

| ad_id | date | views | phone_clicks | email_clicks |
|---|---|---|---|---|
| 271 | 2026-12-26 | 14 | 2 | 1 |

- Table `ad_daily_stats`: one row per ad per day, created by the first visit of the day
  (`INSERT … ON DUPLICATE KEY UPDATE views = views + 1`, so parallel requests are all counted).
  Days are counted in Serbian time (`Europe/Belgrade`).
- Nothing about the visitor is stored in the database. A repeated view of the same ad from the same IP
  within 30 minutes is not counted: that is remembered in the cache (key = ad + IP hash) for 30 minutes.
  Clicks are counted every time.
- Laravel's database cache never deletes keys that are not read again, so the scheduler runs
  `php artisan cache:prune-expired` every hour.

Who sees what:

| Where | What |
|---|---|
| My listings (owner) | views / calls / emails in the last 30 days per listing; **Statistics** opens the daily chart (`GET /api/ads/{id}/stats`) |
| Admin → Overview | site-wide totals and the daily chart of all listings (`GET /api/admin/daily-views`) |
| Admin → Listings, Admin → user | views in the last 30 days and in total per listing, sorting by views; the 📈 button opens the listing's daily chart (`GET /api/admin/ads/{id}/stats`) |

The charts show 7, 30 or 90 days (`?days=`, default 30); days without visits are returned as zeros.

### Visitor IP behind a load balancer / CDN (production)

View counting (one view per visitor per 30 minutes) and the attempt limits (`throttle:*`) use the visitor's IP.
Behind a load balancer or CDN every request arrives from the proxy's address, so without configuration
all visitors would count as one.

- Put the proxy's addresses or networks in `backend/.env`, comma separated:
  ```env
  TRUSTED_PROXIES=10.0.0.0/8
  ```
  Use the addresses the requests actually arrive from (the provider documents them, e.g. the load balancer's
  private network or the CDN's IP ranges).
- Laravel then takes the visitor's IP from `X-Forwarded-For`, **but only when the request came from one of
  those addresses** (`App\Http\Middleware\TrustProxies`). From anyone else the header is ignored, so it
  cannot be faked to get around view counting or the limits.
- Leave it empty when nothing is in front of nginx (local Docker): the connection's address is the visitor's IP.
- `*` (trust everyone) is ignored with `APP_ENV=production`.
- nginx needs no change: with `fastcgi_pass` PHP gets the connecting address as `REMOTE_ADDR` and all request
  headers, `X-Forwarded-For` included (see the comment in `nginx/nginx.conf`).
- After changing `.env`: `docker compose restart app queue scheduler` (and `php artisan config:cache` if config is cached).

### Moving the old per-event table (`ad_events`)

Migration `2026_12_26_100000_replace_ad_events_with_ad_daily_stats` adds up the old events into daily rows
**in Serbian time**, the same days as the live counters. It groups events by UTC hour in SQL and converts
the hours to Belgrade days in PHP, instead of `CONVERT_TZ()`: that needs the MySQL time zone tables, which
many servers (e.g. managed databases) do not have loaded, and then returns `NULL`. Serbia's offset is
always whole hours, so every UTC hour falls into exactly one Serbian day.

The migration had not run anywhere except local development when this was decided, so it was changed in
place. It is not reversible in a useful way: `migrate:rollback` brings back an empty `ad_events` table,
because daily totals cannot be split back into single events.

## Useful commands

```bash
# Stop
docker compose down

# Stop + delete the database (reset everything)
docker compose down -v

# Artisan commands
docker compose exec app php artisan <command>

# List all routes
docker compose exec app php artisan route:list

# After changing PHP code, restart the queue worker (it sends the emails)
docker compose restart queue

# MySQL console
docker compose exec db mysql -ularavel -psecret laravel
```

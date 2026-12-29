# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

Prvenac is a listings site (venues and bands for events): a Laravel 13 API (PHP 8.5, `backend/`) and a React 18 + Vite + Tailwind PWA (`frontend/`), all running in Docker. `README.md` is the detailed reference (payments, view counting, trusted proxies); read the relevant section before changing those areas.

## Commands

Everything runs in containers; the host has no PHP toolchain set up.

```bash
docker compose up -d                                              # start everything (app runs composer install, key:generate, migrate on boot)
docker compose exec app php artisan test                          # all backend tests
docker compose exec app php artisan test --filter=AdPaymentTest   # one class, or a method name
docker compose exec app php artisan route:list
docker compose exec app vendor/bin/pint                           # code style (Laravel Pint)
docker compose restart queue                                      # needed after PHP changes: the queue worker (emails) caches code
docker compose exec frontend npm run build                        # frontend build (what CI checks)
docker compose exec db mysql -ularavel -psecret laravel
```

- Frontend: http://localhost:3000, API: http://localhost:8000, MailHog: http://localhost:8025.
- Tests use the separate `laravel_testing` database (created by `mysql/init`, configured in `phpunit.xml`) and run in English; `LocalizationTest` covers Serbian.
- `.githooks/pre-push` runs the backend tests in the `app` container (enable with `git config core.hooksPath .githooks`; needs containers running).
- CI (`.github/workflows/tests.yml`) runs PHPUnit against MySQL 8.4 and `npm run build` on PRs to `main`. `main` is protected: changes go through a PR with green checks, and PRs are squash-merged.

## Backend architecture

Request flow: **form request → controller → service → repository**, response goes back through a **resource** into `App\Http\Responses\ApiResponse`.

- **Form requests** (`app/Http/Requests`) validate and authorize. Ownership checks live here (e.g. `OwnedAdRequest` returns 403 for someone else's ad before validation runs).
- **Controllers** are one line per method: call a service, wrap in `ApiResponse::success(...)` or `ApiResponse::fromResult(...)`. No queries, rules or field mapping.
- **Services** (`app/Services`) hold business rules. They return models/collections/paginators, or a `App\Support\ServiceResult` (data + message + meta) when the outcome decides the message. When a rule blocks an operation they throw `App\Exceptions\ServiceException` with a translated message and HTTP status.
- **Repositories** (`app/Repositories`) contain all Eloquent queries and writes, no business rules.
- **Resources** (`app/Http/Resources`) decide which fields the API exposes; public resources explicitly hide moderation/ownership fields.
- **Models** hold relations, casts, constants, scopes and state checks (`Ad::isActive()`, `Ad::isPubliclyVisible()` = approved + paid + owner not blocked). They don't save themselves.
- Services and repositories are plain classes injected through the container.

Every JSON response (including errors, 401/403/404/422/429) has the shape `{ success, message, data, meta }` (errors add `errors`); pagination goes in `meta`. `ApiResponseShapeTest` enforces this. The only non-JSON route is the email verification link (redirect).

Other cross-cutting pieces:
- Auth is Sanctum bearer tokens; admin routes are under `/api/admin` behind the `admin` middleware (`EnsureUserIsAdmin`). Rate limits are named `throttle:*` limiters.
- Ad lifecycle: owner creates → admin moderates (`AdModerationService`, emails `AdApproved`/`AdRejected`) → payment sets `paid_until` / `sponsored_until` (`AdPaymentService`; simulation only, never in production; see README "Payments"). Concurrent writes to an ad use `AdRepository::withLock()` (`SELECT … FOR UPDATE`).
- View/click stats: `ad_daily_stats` has one row per ad per day in `Europe/Belgrade` time, incremented with upsert; repeat views are deduped by a 30-minute cache key, nothing about the visitor is stored (`AdStatsService`).
- Visitor IP comes from `TrustProxies` + `TRUSTED_PROXIES` env; this matters for throttling and view dedup.
- `AdObserver` deletes an ad's files (`storage/app/public/ads/{id}`) on delete. Scheduled jobs are in `routes/console.php`.

## Frontend

- `src/api/axios.js` is the single API client: adds the bearer token from `localStorage` and `Accept-Language`, logs out on 401, translates 429 messages. Responses arrive in the `{ success, message, data, meta }` shape above.
- Pages in `src/pages`, shared UI in `src/components`, auth state in `src/context/AuthContext.jsx`.

## Language and translations

Code, comments and commit messages are in English. The site is Serbian by default, with English available.

- English text is the translation key. Backend: `__('English text')` with Serbian in `backend/lang/sr.json` (framework messages in `backend/lang/sr/*.php`). Frontend: `t('English text')` with Serbian in `frontend/src/i18n/sr.js`; `tn(n, '{n} listing|{n} listings')` for plurals (Serbian has three forms), `tc(context, text)` for a different Serbian grammatical form of the same English text.
- Any new user-facing string needs a Serbian entry in the matching file.
- API language follows `Accept-Language` (`SetLocale` middleware, falls back to Serbian). Emails the user didn't trigger use the language stored on their account.

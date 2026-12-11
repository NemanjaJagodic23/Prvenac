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
docker compose exec app php artisan test
```

Tests use a separate database (`laravel_testing`) and run in English; `LocalizationTest` covers Serbian.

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

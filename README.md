# Prvenac

Laravel 13 API (backend) + React/Vite PWA (frontend), pokrenuto kroz Docker.
Sve poruke i emailovi su na srpskom jeziku.

## Struktura projekta

```
Prvenac/
├── backend/               # Laravel 13 API (PHP 8.5)
├── frontend/              # React 18 + Vite + Tailwind (PWA)
├── nginx/nginx.conf       # Web server za backend
├── php/local.ini          # PHP podešavanja
├── docker-compose.yml     # Svi servisi
├── Dockerfile             # PHP-FPM image za backend
└── entrypoint.sh          # Composer install, APP_KEY, migracije pri startu
```

## Zahtevi

- Docker Desktop (instaliran i pokrenut)

## Prvo pokretanje

```bash
# 1. Napravi env fajlove iz primera
cp backend/.env.example backend/.env
cp frontend/.env.example frontend/.env

# 2. Pokreni sve servise
docker compose up -d

# 3. Prati pokretanje backenda
docker compose logs -f app
```

Pri pokretanju `app` kontejner automatski:
1. Instalira Composer zavisnosti (ako nema `vendor/`)
2. Generiše `APP_KEY` (ako nedostaje)
3. Čeka MySQL i pokreće migracije

Sačekajte poruku `Pokretanje PHP-FPM...` — to znači da je backend spreman.
Frontend kontejner sam radi `npm install` i pokreće Vite dev server.

## Pristup

| Servis           | Adresa                   |
|------------------|--------------------------|
| Frontend         | http://localhost:3000    |
| Backend (API)    | http://localhost:8000    |
| MailHog (emailovi) | http://localhost:8025  |
| MySQL            | localhost:3306           |

### Baza podataka (lokalno)

| Polje    | Vrednost    |
|----------|-------------|
| Host     | `127.0.0.1` |
| Port     | `3306`      |
| Baza     | `laravel`   |
| Korisnik | `laravel`   |
| Lozinka  | `secret`    |

Emailovi se šalju lokalno na **MailHog** i ne izlaze na internet.

## Korisne komande

```bash
# Zaustavljanje
docker compose down

# Zaustavljanje + brisanje baze (reset svega)
docker compose down -v

# Artisan komande
docker compose exec app php artisan <komanda>

# Spisak svih ruta
docker compose exec app php artisan route:list

# MySQL konzola
docker compose exec db mysql -ularavel -psecret laravel
```

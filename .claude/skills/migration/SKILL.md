---
name: migration
description: Create or change a database migration in Prvenac (MySQL 8.4, Laravel) safely, including the model, tests and the decision between editing an existing migration and adding a new one. Use when the user asks to add a table or column, change the schema, or touch files in backend/database/migrations.
---

# Database migrations

## New migration or edit an existing one?

- **Default: add a new migration.** Any migration that has run on a database other than local development (production, staging, a colleague's DB) must not be edited or deleted: `migrate` would skip it, or fail on tables that already exist.
- Editing or replacing an existing migration is OK only when the user confirms it has never run anywhere with real data. Then say in the PR which databases need `php artisan migrate:fresh` (it wipes data), or which rows to delete from the `migrations` table.
- If unsure, ask the user before editing a migration that is already on `main`.

## Writing it

```bash
docker compose exec app php artisan make:migration add_<column>_to_<table>_table
```

- Foreign keys: `$table->foreignId('ad_id')->constrained('ads')->cascadeOnDelete();` (match what the related rows should do on delete).
- Add the indexes the queries need, with a short comment on which query uses them (see `create_ad_daily_stats_table`).
- Write a real `down()`. If a data change can't be undone, say so in a comment and in the PR.
- Data conversions: do the heavy grouping in SQL, process with `cursor()` and insert in chunks; don't rely on app code that can change later (copy constants into the migration). Avoid `CONVERT_TZ()`: managed MySQL servers often lack the time zone tables.
- Dates that mean "a day for the user" are in `Europe/Belgrade` (`AdStatsService::TIMEZONE`); timestamps are stored in UTC.

## Around it

- Model (`backend/app/Models`): `$fillable`, `casts()`, relations and constants for allowed values.
- Repository/resource: expose the new field only where it should appear; public resources must not leak internal fields.
- Tests run on a fresh `laravel_testing` database, so they exercise the migration from scratch. A test for conversion logic can `require` the migration file and call a public method on it.

## Run and check

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan migrate:rollback --step=1 && docker compose exec app php artisan migrate   # check down()
docker compose exec app php artisan test
```

Mention in the PR that the migration runs automatically when the `app` container starts.

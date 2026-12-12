-- Separate database for automated tests (php artisan test).
-- Tests empty and refill it on every run, so they NEVER use the main `laravel` database.
-- MySQL runs this file only when the database is first created (empty dbdata volume).
CREATE DATABASE IF NOT EXISTS laravel_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON laravel_testing.* TO 'laravel'@'%';
FLUSH PRIVILEGES;

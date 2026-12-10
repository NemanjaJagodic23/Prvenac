-- Posebna baza za automatske testove (php artisan test).
-- Testovi je prazne i pune pri svakom pokretanju, pa NIKAD ne koriste glavnu bazu `laravel`.
-- Ovaj fajl MySQL izvršava samo pri prvom kreiranju baze (prazan dbdata volume).
CREATE DATABASE IF NOT EXISTS laravel_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON laravel_testing.* TO 'laravel'@'%';
FLUSH PRIVILEGES;

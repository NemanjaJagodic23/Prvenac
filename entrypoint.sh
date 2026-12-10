#!/bin/bash
set -e

if [ ! -d /var/www/vendor ]; then
    echo "==> Instalacija Composer zavisnosti..."
    composer install --no-interaction --working-dir=/var/www
fi

if ! grep -q '^APP_KEY=base64:' /var/www/.env 2>/dev/null; then
    echo "==> Generisanje ključa aplikacije..."
    php /var/www/artisan key:generate --ansi
fi

echo "==> Postavljanje dozvola..."
chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache
chmod -R 775 /var/www/storage /var/www/bootstrap/cache

echo "==> Čekanje na MySQL bazu podataka..."
until php -r "new PDO('mysql:host=db;port=3306;dbname=laravel', 'laravel', 'secret');" 2>/dev/null; do
    echo "    Baza podataka nije dostupna, čekam 2 sekunde..."
    sleep 2
done
echo "==> MySQL je spreman."

echo "==> Pokretanje migracija..."
php /var/www/artisan migrate --force

echo "==> Kreiranje storage symlink-a..."
php /var/www/artisan storage:link --force 2>/dev/null || true

echo "==> Pokretanje PHP-FPM..."
exec "$@"

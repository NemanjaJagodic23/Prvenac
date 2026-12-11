#!/bin/bash
set -e

if [ ! -d /var/www/vendor ]; then
    echo "==> Installing Composer dependencies..."
    composer install --no-interaction --working-dir=/var/www
fi

if ! grep -q '^APP_KEY=base64:' /var/www/.env 2>/dev/null; then
    echo "==> Generating the application key..."
    php /var/www/artisan key:generate --ansi
fi

echo "==> Setting permissions..."
chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache
chmod -R 775 /var/www/storage /var/www/bootstrap/cache

echo "==> Waiting for the MySQL database..."
until php -r "new PDO('mysql:host=db;port=3306;dbname=laravel', 'laravel', 'secret');" 2>/dev/null; do
    echo "    Database not available, waiting 2 seconds..."
    sleep 2
done
echo "==> MySQL is ready."

echo "==> Running migrations..."
php /var/www/artisan migrate --force

echo "==> Creating the storage symlink..."
php /var/www/artisan storage:link --force 2>/dev/null || true

echo "==> Starting PHP-FPM..."
exec "$@"

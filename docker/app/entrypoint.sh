#!/bin/sh
# Prepara el proyecto la primera vez: dependencias, clave, migraciones y datos de ejemplo.
set -e
cd /var/www/html

rm -f storage/framework/.listo
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

[ -f .env ] || cp .env.example .env

if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --prefer-dist --no-progress
fi

grep -q '^APP_KEY=base64' .env || php artisan key:generate --force

php artisan migrate --force --seed
touch storage/framework/.listo

exec "$@"

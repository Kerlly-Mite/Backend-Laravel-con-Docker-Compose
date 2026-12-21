#!/bin/sh
# =============================================================================
#  Entrypoint endurecido de LibroFlow (se ejecuta como appuser, NUNCA como root)
#
#  - Las variables llegan desde el .env del host via `env_file` (no hay .env
#    dentro de la imagen ni secretos en el codigo).
#  - Si APP_KEY viene vacia, se genera UNA sola vez y se guarda en el volumen
#    nombrado de storage, compartido por api, worker y scheduler.
#  - Solo el servicio con RUN_MIGRATIONS=true ejecuta migraciones + seeder.
# =============================================================================
set -e
cd /var/www/html

mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/logs bootstrap/cache

# --- APP_KEY -----------------------------------------------------------------
KEY_FILE=storage/app/.app_key
if [ -z "${APP_KEY}" ]; then
    if [ ! -s "$KEY_FILE" ]; then
        if [ "${RUN_MIGRATIONS}" = "true" ]; then
            echo "[entrypoint] APP_KEY vacia: generando una clave nueva en el volumen de storage"
            umask 077
            php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEY_FILE"
        else
            echo "[entrypoint] Esperando la APP_KEY generada por el servicio api..."
            i=0
            while [ ! -s "$KEY_FILE" ] && [ $i -lt 60 ]; do sleep 2; i=$((i+1)); done
        fi
    fi
    APP_KEY="$(cat "$KEY_FILE")"
    export APP_KEY
fi

# --- Perfil dev (bind mount): instala dependencias si faltan -----------------
if [ ! -f vendor/autoload.php ] && command -v composer > /dev/null 2>&1; then
    composer install --no-interaction --prefer-dist --no-progress
fi

# --- Caches de produccion (config, rutas, vistas, eventos) --------------------
if [ "${APP_ENV}" = "production" ]; then
    php artisan optimize
else
    php artisan optimize:clear > /dev/null 2>&1 || true
fi

# --- Migraciones (solo el contenedor api) ------------------------------------
if [ "${RUN_MIGRATIONS}" = "true" ]; then
    echo "[entrypoint] Ejecutando migraciones y datos de ejemplo..."
    php artisan migrate --force --seed
fi

exec "$@"

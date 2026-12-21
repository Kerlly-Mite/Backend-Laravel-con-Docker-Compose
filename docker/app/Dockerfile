# =============================================================================
#  LibroFlow - Dockerfile MULTI-ETAPA endurecido (sin usuario root)
#
#  Etapa 1 "builder" : compila extensiones PHP (pdo_pgsql, intl, zip, pcntl,
#                      opcache, redis) e instala dependencias con Composer
#                      --no-dev --optimize-autoloader.
#  Etapa 2 "base"    : imagen minima PHP Alpine + solo librerias de ejecucion,
#                      extensiones ya compiladas y usuario sin privilegios.
#  Etapa 3 "dev"     : (opcional) solo para desarrollo local con hot-reload.
#  Etapa 4 "runtime" : IMAGEN FINAL de produccion. Copia unicamente el codigo
#                      ejecutable y vendor/ desde "builder". Corre como appuser.
# =============================================================================

ARG PHP_IMAGE=php:8.4-cli-alpine

# -----------------------------------------------------------------------------
# Etapa 1: builder (herramientas de compilacion; NO llegan a la imagen final)
# -----------------------------------------------------------------------------
FROM ${PHP_IMAGE} AS builder

RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
        libpq-dev icu-dev libzip-dev git unzip \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip pcntl opcache \
    && pecl install redis \
    && docker-php-ext-enable redis

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# 1) Solo los manifiestos: la capa de dependencias se reutiliza si el codigo cambia.
COPY src/composer.json src/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader

# 2) Codigo fuente (lo innecesario se excluye con .dockerignore).
COPY src/ ./
RUN composer dump-autoload --no-dev --optimize \
    && php artisan package:discover --ansi \
    && rm -rf tests storage/logs/* \
    && mkdir -p storage/app/public storage/framework/cache/data \
               storage/framework/sessions storage/framework/views \
               storage/logs bootstrap/cache

# -----------------------------------------------------------------------------
# Etapa 2: base de ejecucion (sin compiladores, sin git, sin composer)
# -----------------------------------------------------------------------------
FROM ${PHP_IMAGE} AS base

# Solo las librerias compartidas que necesitan las extensiones en tiempo de ejecucion.
RUN apk add --no-cache libpq icu-libs libzip \
    && rm -rf /var/cache/apk/*

# Extensiones ya compiladas en "builder" (mismo PHP base => ABI compatible).
COPY --from=builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

# PHP de produccion: sin exponer la version y con opcache.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { \
        echo 'expose_php=Off'; \
        echo 'opcache.enable=1'; \
        echo 'opcache.enable_cli=1'; \
        echo 'opcache.memory_consumption=128'; \
        echo 'opcache.validate_timestamps=0'; \
       } > /usr/local/etc/php/conf.d/zz-hardening.ini

# Usuario y grupo de sistema dedicados (sin shell de login, sin contrasena).
ARG APP_UID=1000
ARG APP_GID=1000
RUN addgroup -S -g ${APP_GID} appgroup \
    && adduser -S -D -H -u ${APP_UID} -G appgroup -s /sbin/nologin appuser

WORKDIR /var/www/html

COPY docker/app/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh && chmod 0755 /usr/local/bin/entrypoint.sh

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PHP_CLI_SERVER_WORKERS=4

EXPOSE 8000
ENTRYPOINT ["entrypoint.sh"]

# -----------------------------------------------------------------------------
# Etapa 3: dev (SOLO desarrollo local con bind mount + hot-reload; ver compose.dev.yaml)
# -----------------------------------------------------------------------------
FROM base AS dev
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN rm -f /usr/local/etc/php/conf.d/zz-hardening.ini
ENV APP_ENV=local APP_DEBUG=true
USER appuser
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

# -----------------------------------------------------------------------------
# Etapa 4: runtime (IMAGEN FINAL)
# -----------------------------------------------------------------------------
FROM base AS runtime

# El codigo pertenece a root y es de SOLO LECTURA para appuser...
COPY --from=builder --chown=root:root /app /var/www/html

# ...y appuser solo puede escribir donde Laravel lo necesita.
RUN chown -R appuser:appgroup storage bootstrap/cache \
    && chmod -R u=rwX,g=rX,o= storage bootstrap/cache

USER appuser

HEALTHCHECK --interval=15s --timeout=5s --start-period=40s --retries=5 \
    CMD wget -q -O /dev/null http://127.0.0.1:8000/up || exit 1

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

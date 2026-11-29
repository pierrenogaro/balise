# ─────────── Image de production de Balise (FrankenPHP = PHP + serveur web Caddy) ───────────
FROM dunglas/frankenphp:1-php8.4 AS base
WORKDIR /app
RUN install-php-extensions pdo_pgsql intl zip opcache \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'expose_php=0\ndisplay_errors=0\n' > "$PHP_INI_DIR/conf.d/zz-balise.ini"
ENV APP_ENV=prod

# Étape 1 : dépendances PHP (sans les outils de test)
FROM base AS build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist
COPY . .
# APP_SECRET factice le temps du build uniquement (le vrai est fourni au démarrage)
RUN APP_SECRET=build php bin/console importmap:install \
 && APP_SECRET=build php bin/console tailwind:build --minify \
 && APP_SECRET=build php bin/console asset-map:compile \
 && composer dump-autoload --optimize --classmap-authoritative --no-dev

# Étape 2 : image finale, légère
FROM base AS final
COPY --from=build /app /app
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint && mkdir -p var && chown -R www-data:www-data var
EXPOSE 80
ENTRYPOINT ["entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

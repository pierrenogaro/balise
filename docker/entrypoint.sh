#!/bin/sh
set -e
# Au démarrage du conteneur web : on applique les migrations de base de données (idempotent).
if [ "$1" = "frankenphp" ]; then
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
fi
exec "$@"

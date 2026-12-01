#!/bin/sh
# Prépare l'application au démarrage du conteneur PHP :
# dépendances, attente de MySQL, migrations, données de démo (si base vide), assets.
set -e

if [ "$1" = 'php-fpm' ]; then
    cd /var/www/html

    if [ ! -f vendor/autoload_runtime.php ]; then
        echo "[entrypoint] Installation des dépendances Composer…"
        composer install --no-interaction --prefer-dist --no-progress
    fi

    echo "[entrypoint] Attente de MySQL…"
    i=0
    until php bin/console dbal:run-sql -q "SELECT 1" >/dev/null 2>&1; do
        i=$((i + 1))
        if [ "$i" -gt 60 ]; then
            echo "[entrypoint] MySQL injoignable après 2 minutes." >&2
            exit 1
        fi
        sleep 2
    done

    echo "[entrypoint] Migrations…"
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

    if [ "${LOAD_DEMO_DATA:-1}" = "1" ]; then
        php bin/console app:demo:load-if-empty
    fi

    php bin/console assets:install public --no-interaction >/dev/null
    php bin/console cache:warmup >/dev/null

    # php-fpm tourne sous www-data : il doit pouvoir écrire le cache et les logs
    chown -R www-data:www-data var
    echo "[entrypoint] Application prête sur http://localhost:${HTTP_PORT:-8080}"
fi

exec docker-php-entrypoint "$@"

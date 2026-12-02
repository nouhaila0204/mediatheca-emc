#!/bin/sh
set -eu
cd /app
php bin/console doctrine:migrations:migrate --no-interaction
# Only seed an empty, dedicated demo database. The existing guard also checks every entity table.
if [ "${MEDIATHECA_DOCKER_DEMO:-}" = 1 ]; then
    if php -r 'require "vendor/autoload.php"; $k = new App\Kernel("dev", false); $k->boot(); $c = $k->getContainer()->get("doctrine")->getConnection(); exit($c->fetchOne("SELECT 1 FROM catalog_work LIMIT 1") === false ? 0 : 10);'; then
        php bin/console doctrine:fixtures:load --append --env=dev --no-interaction
    else
        result=$?
        if [ "$result" -ne 10 ]; then exit "$result"; fi
        echo "Catalogue déjà peuplé : fixtures ignorées."
    fi
fi
exec "$@"

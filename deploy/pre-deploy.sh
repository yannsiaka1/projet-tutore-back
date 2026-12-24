#!/bin/sh
# Exécuté par Railway avant chaque mise en ligne.
# PostgreSQL peut être en veille : on réessaie pendant son réveil.

prepare() {
    php deploy/create-database.php \
        && php artisan migrate --force \
        && php artisan db:seed --class=RoleSeeder --force
}

for attempt in 1 2 3 4 5 6; do
    prepare && exit 0
    echo "Tentative $attempt échouée, nouvel essai dans 5 s."
    sleep 5
done

exit 1

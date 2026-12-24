# Déploiement du backend sur Railway

L'API Laravel tourne sur Railway, le frontend React sur Vercel. La base est créée sur un serveur PostgreSQL existant, séparée des autres projets.

## Variables du service

```text
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...
APP_URL=https://VOTRE_BACKEND.up.railway.app
FRONTEND_URL=https://projet-tutore-front.vercel.app
LOG_CHANNEL=stderr
DB_CONNECTION=pgsql
DB_HOST=${{Postgres.PGHOST}}
DB_PORT=${{Postgres.PGPORT}}
DB_USERNAME=${{Postgres.PGUSER}}
DB_PASSWORD=${{Postgres.PGPASSWORD}}
DB_DATABASE=projet_tutore
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
CODE_INVITATION_RESPONSABLE=...
RAILPACK_PHP_EXTENSIONS=pdo_pgsql
COMPOSER_NO_DEV=1
PHP_INI_SCAN_DIR=:/app/deploy/php
```

`FRONTEND_URL` accepte plusieurs domaines séparés par des virgules, sans `/api`. Un domaine absent est bloqué par le navigateur (CORS).

`CODE_INVITATION_RESPONSABLE` est le code à saisir pour créer un compte de responsable académique, qui administre toute l'application. À choisir long et à ne donner qu'aux personnes concernées ; vide, ce rôle ne peut pas s'inscrire.

## Commande de pré-déploiement

```bash
sh deploy/pre-deploy.sh
```

Elle crée la base si besoin, lance les migrations et crée les trois rôles.

## Fichiers envoyés

Les documents et rapports sont écrits dans `storage/app/private` : ils ne se téléchargent qu'à travers l'API, avec les droits de l'utilisateur connecté. Sans volume Railway monté sur `/app/storage/app/private`, ils disparaissent à chaque déploiement. Pour reprendre les fichiers d'une ancienne installation, les déplacer de `storage/app/public` vers ce dossier. La taille maximale est de 20 Mo (`deploy/php/uploads.ini`).

## Code de sécurité par e-mail

Chaque inscription envoie un code, exigé à la connexion. Railway bloque le SMTP hors offre Pro : il faut un service d'envoi par API HTTPS. Avec `MAIL_MAILER=log`, aucun e-mail ne part et le code s'affiche dans les logs du service.

## Tests

Les migrations ne sont pas compatibles avec SQLite. Pour lancer tous les tests, utiliser une base PostgreSQL vide réservée aux tests, car elle est effacée :

```bash
DB_CONNECTION=pgsql DB_DATABASE=projet_tutore_test DB_USERNAME=... DB_PASSWORD=... php artisan test
```

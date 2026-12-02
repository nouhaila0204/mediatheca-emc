# Mediatheca

Mediatheca est le projet individuel du **PFE Challenge 2026 d’Education Media Company (EMC)** pour le **sujet 4, Gestion d’un réseau de médiathèques**. Le projet vise à gérer le catalogue de deux sites, les adhérents et leurs abonnements, la circulation des exemplaires, les prêts, les retours, les prolongations, les réservations et les pénalités de retard.

## État du projet

Le modèle des 14 entités est documenté et mappé dans Doctrine. La migration initiale a été appliquée sur la base locale dédiée `mediatheca`, sous MySQL 8.0.46. Doctrine confirme que le schéma correspond au mapping. Le niveau 1 reste en cours. Le jeu de démonstration et les opérations du back-office restent à livrer et à valider. Les règles de circulation, les interfaces et l’import Open Library sont prévus dans les phases suivantes.

- [Modèle de données](docs/MODELE.md)
- [Décisions métier](docs/DECISIONS.md)
- [Feuille de route](docs/ROADMAP.md)

## Prérequis

PHP **8.4.1 ou supérieur**, extension `pdo_mysql`, Composer et Docker avec le plugin Compose. Le challenge accepte PHP 8.2 au minimum. Le PHPUnit verrouillé demande PHP 8.4.1 et les bundles Doctrine demandent PHP 8.4. L’environnement de vérification utilise PHP 8.6.0 et Symfony 7.4.25. Pour la circulation, configurer PHP en UTC (`date.timezone = UTC`).

## Démarrer avec MySQL en local

Lancer Docker Desktop sur macOS. Depuis la racine de Mediatheca, créer le fichier local uniquement s’il n’existe pas déjà.

```bash
test -f .env.local || cp .env.example .env.local
```

Dans `.env.local`, renseigner `APP_SECRET`, `MYSQL_PASSWORD` et `MYSQL_ROOT_PASSWORD` avec des valeurs distinctes générées localement. On peut générer chaque valeur avec `openssl rand -hex 32`. Dans `DATABASE_URL`, remplacer `LE_MOT_DE_PASSE` par la valeur de `MYSQL_PASSWORD`, encodée pour une URL si elle contient des caractères réservés. Laisser le nom de base `mediatheca` et le port `3307` pour utiliser la base dédiée du projet.

```bash
composer install
docker compose --env-file .env.local config --quiet
docker compose --env-file .env.local up -d --wait --wait-timeout 120 mysql
php bin/console dbal:run-sql 'SELECT DATABASE() AS local_database, VERSION() AS mysql_version'
```

Vérifier que la commande indique la base `mediatheca` sous MySQL 8 avant d’appliquer la migration.

```bash
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:schema:validate
php bin/console doctrine:migrations:status
```

Le service MySQL écoute sur `127.0.0.1:3307`. Le volume Compose `mediatheca-local_mysql_data` conserve les données lors d’un arrêt avec `docker compose --env-file .env.local stop mysql`. Les mots de passe MySQL sont pris en compte à la première initialisation du volume.

Pour lancer le serveur Symfony local, utiliser `php -S 127.0.0.1:8000 -t public`. La page d’accueil renvoie une réponse HTTP 404 tant que les routes métier restent à créer.

## Contrôles complémentaires

```bash
composer validate
composer check-platform-reqs
php bin/console lint:yaml config
php bin/console lint:container
php bin/console doctrine:mapping:info
php bin/phpunit
```

La suite PHPUnit contient actuellement le fichier d’amorçage et exécute zéro test. Pour les futurs tests utilisant MySQL, prévoir une connexion dans `.env.test.local` vers une base distincte. Doctrine applique le suffixe `_test` à cette connexion.

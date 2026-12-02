# Mediatheca

Mediatheca est le projet individuel du **PFE Challenge 2026 d’Education Media Company (EMC)** pour le **sujet 4, Gestion d’un réseau de médiathèques**. Le projet vise à gérer le catalogue de deux sites, les adhérents et leurs abonnements, la circulation des exemplaires, les prêts, les retours, les prolongations, les réservations et les pénalités de retard.

## État du projet

Le modèle des 14 entités et la migration initiale sont validés sur MySQL 8.0.46. Le niveau 1 est vérifié localement. La base contient le jeu de démonstration et le back-office EasyAdmin est disponible sur `/admin`. Les services de circulation, le catalogue public, l’espace adhérent et l’import Open Library relèvent des niveaux suivants.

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

## Charger la démonstration

Dans `.env.local`, renseigner `MEDIATHECA_DEMO_PASSWORD` avec une valeur fictive réservée à cette installation, par exemple générée avec `openssl rand -hex 16`. Les comptes de démonstration partagent ce mot de passe local, haché par Symfony à la création.

```bash
php bin/console doctrine:fixtures:load --append --env=dev --no-interaction
php tests/verify-demo.php
```

Le chargement accepte uniquement une base métier vide nommée `mediatheca` sur `127.0.0.1:3307`. Il ajoute les données sans purge et refuse un deuxième chargement sur la base peuplée. Pour retrouver le même calendrier sur une autre installation, indiquer `MEDIATHECA_DEMO_DATE=AAAA-MM-JJ` dans `.env.local` avant le chargement. Par défaut, les dates sont calculées à partir du jour UTC du chargement.

Le jeu contient 2 sites, 200 œuvres, 250 éditions, 400 exemplaires, 100 contributeurs, 3 formules, 50 abonnements, 53 comptes, 30 prêts actifs dont 10 en retard, 80 prêts historiques, 15 réservations, 10 pénalités et 6 transferts.

## Ouvrir le back-office

```bash
php bin/console assets:install public
php bin/console cache:clear
php -S 127.0.0.1:8000 -t public
```

Accéder à `http://127.0.0.1:8000/admin`. Le formulaire de connexion se trouve sur `/connexion`.

| Compte fictif | Usage |
| --- | --- |
| `admin@mediatheca.invalid` | Administrateur. Gère le catalogue et les comptes. |
| `bibliothecaire1@mediatheca.invalid`, `bibliothecaire2@mediatheca.invalid` | Bibliothécaires. Gèrent le catalogue et consultent la circulation. |
| `adherent01@mediatheca.invalid` à `adherent50@mediatheca.invalid` | Adhérents. Ces comptes servent notamment à vérifier le refus d’accès au back-office. |

La création et la modification couvrent le catalogue, les contributions et les formules. Les administrateurs gèrent aussi les comptes et leurs rôles. Les abonnements peuvent être créés puis restent consultables. Les prêts, réservations, transferts et pénalités sont consultables. L’édition et le site courant d’un exemplaire sont fixés à la création. Les mouvements ultérieurs passent par la circulation.

## Contrôles complémentaires

```bash
composer validate
composer check-platform-reqs
php bin/console lint:yaml config
php bin/console lint:container
php bin/console lint:twig templates
php bin/console debug:router
php bin/console doctrine:mapping:info
```

`php tests/verify-demo.php` contrôle les quantités de référence et la cohérence du jeu sur une base fraîchement peuplée. Quand le serveur local tourne, `php tests/verify-back-office.php` vérifie les accès, les formulaires, la recherche, les filtres, la pagination et la consultation de la circulation. Ce test crée puis supprime ses propres fiches de catalogue. Les parcours HTTP ont vérifié les 14 listes, les accès selon le rôle, la création et la modification d’une œuvre, d’une édition et d’un exemplaire, ainsi que la lecture seule des prêts et réservations. Des essais complémentaires ont vérifié la création d’un compte, le hachage du mot de passe et le refus du chevauchement d’abonnements. La suite PHPUnit des règles métier reste à développer.

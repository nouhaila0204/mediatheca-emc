# Mediatheca

Mediatheca est le projet individuel du **PFE Challenge 2026 d’Education Media Company (EMC)** pour le **sujet 4, Gestion d’un réseau de médiathèques**. Le projet vise à gérer le catalogue de deux sites, les adhérents et leurs abonnements, la circulation des exemplaires, les prêts, les retours, les prolongations, les réservations et les pénalités de retard.

## État du projet

Le modèle des 14 entités et les deux migrations sont validés sur MySQL 8.0.46. Les niveaux 1 à 3 sont vérifiés localement. Le niveau 4 est implémenté : les tests automatisés d’import bibliographique, la détection des doublons et un import réel par lot ont réussi. Le parcours individuel de création reste à confirmer par un essai manuel complet.

La base contient le jeu de démonstration. La circulation passe par les services métier, le catalogue est public et l’espace adhérent affiche les données du compte connecté. Le tableau de bord EasyAdmin varie selon le rôle. L’interface responsive utilise Twig, Stimulus et des graphiques alimentés par MySQL, avec des animations respectant `prefers-reduced-motion`.

La dernière exécution de PHPUnit (2 décembre 2026) a réussi : **40 tests, 230 assertions**. Le niveau 5 (conteneurisation complète et installation reproductible) reste à réaliser.

- [Modèle de données](docs/MODELE.md)
- [Décisions métier](docs/DECISIONS.md)
- [Feuille de route](docs/ROADMAP.md)
- [Tests et vérifications](docs/TESTS.md)
- [Interface et captures](docs/UI-UX.md)

## Démarrage Docker de démonstration

```bash
docker compose -f compose.demo.yaml up --build -d
```

Accès : http://127.0.0.1:8080/. Voir [INSTALL.md](INSTALL.md) pour les comptes fictifs, les vérifications et le dépannage. Cette configuration isolée est proposée ; sa validation sur un clone neuf reste à effectuer.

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

Accéder à `http://127.0.0.1:8000/` pour l’accueil et `/catalogue` pour le catalogue. La connexion sur `/connexion` ouvre `/admin` pour le personnel ou `/mon-espace` pour un adhérent.

| Compte fictif | Usage |
| --- | --- |
| `admin@mediatheca.invalid` | Administrateur. Gère le catalogue, les comptes et les paramètres des médiathèques. Peut remettre une pénalité. |
| `bibliothecaire1@mediatheca.invalid`, `bibliothecaire2@mediatheca.invalid` | Bibliothécaires. Gèrent le catalogue et les opérations de circulation. |
| `adherent01@mediatheca.invalid` à `adherent50@mediatheca.invalid` | Adhérents. Accèdent à leurs prêts, réservations, pénalités et abonnement. Peuvent demander une prolongation, réserver une édition et modifier leur nom affiché. |

Les formulaires de circulation sont accessibles depuis le tableau de bord et les fiches EasyAdmin. Ils permettent l’emprunt, le retour, la prolongation, la réservation, l’annulation, l’expiration, le transfert, l’envoi, la réception, la déclaration de perte ou de détérioration, le règlement simulé et la remise administrative. Les fiches d’historique sont protégées contre les modifications et suppressions directes.

La commande suivante traite les réservations prêtes dont le délai de retrait est écoulé. Elle peut être placée dans une tâche planifiée selon la fréquence voulue. Les services traitent aussi les expirations de l’édition concernée lors des opérations de circulation.

```bash
php bin/console app:reservations:expire
```

Les tableaux de bord lisent les données MySQL. Le tableau de bord administrateur propose l’activité sur 7 jours, 30 jours ou 12 mois, la répartition du stock, les œuvres les plus et jamais empruntées, l’activité des deux sites et la rotation. Le bibliothécaire voit les opérations à traiter pour la journée.

## Niveau 4 — Intégration Open Library

Mediatheca permet d’enrichir le catalogue bibliographique à partir de l’API Open Library. L’import est accessible depuis le back-office, via « Importer depuis Open Library » (`http://127.0.0.1:8000/admin/import/open-library`).

### Fonctionnalités

- Recherche par ISBN-10 ou ISBN-13, validation et normalisation des ISBN.
- Prévisualisation des métadonnées et validation manuelle de l’import individuel.
- Import par lot de cinq ISBN maximum, par saisie ou fichier CSV UTF-8 (16 Kio maximum).
- Récupération des titres, auteurs, éditeurs et couvertures selon les données disponibles.
- Conservation des identifiants Open Library, détection des doublons et protection des données existantes contre l’écrasement automatique.
- Gestion des réponses incomplètes, des erreurs réseau et rapport détaillé des imports.

L’import crée des fiches bibliographiques sans créer automatiquement d’exemplaires physiques. Les exemplaires sont ajoutés séparément dans le back-office. Les données ambiguës ou incomplètes nécessitent une vérification manuelle.

### Vérifications du 2 décembre 2026

| Contrôle | Résultat |
| --- | --- |
| Tests unitaires Open Library | 14 tests, 38 assertions |
| Tests d’intégration bibliographique | 4 tests, 30 assertions |
| Suite PHPUnit complète | 40 tests, 230 assertions — réussite |
| Mapping Doctrine et schéma MySQL | Valides et synchronisés |
| Migrations en attente (développement et test) | 0 |
| Recherche d’un ISBN déjà présent | Doublon signalé dans l’interface |
| Import réel par lot | 5 ISBN traités : 3 importés, 1 doublon, 1 ISBN invalide ; aucune erreur API signalée |

La persistance de quatre éditions portant un identifiant Open Library a été confirmée par une requête SQL sur la base locale. Les résultats d’import ne modifient pas les quantités initiales du jeu de démonstration documentées plus haut, qui décrivent les fixtures avant import.

### Limites

- Les lots sont volontairement limités à cinq ISBN.
- La disponibilité et la qualité des métadonnées dépendent du service externe.
- Le parcours individuel complet (recherche, prévisualisation et création d’une nouvelle fiche) reste à vérifier manuellement ; les tests automatisés d’import ont réussi.

Documentation officielle : [Open Library API](https://openlibrary.org/developers/api).

## Contrôles complémentaires

```bash
composer validate
composer check-platform-reqs
php bin/console lint:yaml config
php bin/console lint:container
php bin/console lint:twig templates
php bin/console debug:router
php bin/console doctrine:schema:validate
php bin/console doctrine:migrations:status
php bin/phpunit
```

`php tests/verify-demo.php` vérifie le jeu de démonstration. `php tests/verify-back-office.php` vérifie l’accès et le catalogue sur le serveur local du port 8000. Les tests des opérations métier utilisent la base séparée `mediatheca_test`. La [procédure des tests](docs/TESTS.md) décrit sa préparation et les contrôles sans purge de la démonstration.

Pour exécuter uniquement les tests bibliographiques sur la base de test dédiée :

```bash
php bin/phpunit tests/Unit/OpenLibraryTest.php
php bin/phpunit tests/Integration/BibliographicImportTest.php
```

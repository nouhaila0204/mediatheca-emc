# Mediatheca

Mediatheca est le projet individuel du **PFE Challenge 2026 d’Education Media Company (EMC)** pour le **sujet 4, Gestion d’un réseau de médiathèques**. Le projet vise à gérer le catalogue de deux sites, les adhérents et leurs abonnements, la circulation des exemplaires, les prêts, les retours, les prolongations, les réservations et les pénalités de retard.

## État du projet

Le squelette Symfony démarre en développement. Doctrine ORM, Doctrine Migrations, Twig, Symfony Security, Symfony HttpClient et PHPUnit sont installés. Aucun niveau EMC n’est validé à ce stade. Le modèle métier, le schéma MySQL, les données de démonstration, les interfaces, les règles de prêt, les tests métier, l’import Open Library et la livraison Docker restent à réaliser. Les critères et l’état de chaque niveau figurent dans la [feuille de route](docs/ROADMAP.md).

## Stack

- **Socle imposé par EMC** — Symfony 7.4, PHP 8.2 ou supérieur, MySQL 8, Doctrine ORM et Doctrine Migrations.
- **Environnement vérifié** — PHP 8.6.0 sur macOS ARM64 et Symfony 7.4.25 selon la console. Les versions verrouillées des bundles Doctrine exigent PHP 8.4 ou supérieur et PHPUnit exige PHP 8.4.1 ou supérieur. Pour reproduire cette phase, utiliser PHP 8.6 avec Composer et l’extension `pdo_mysql`.
- **Architecture** — Monolithe Symfony avec contrôleurs HTTP, services métier, dépôts Doctrine et vues Twig. EasyAdmin et Doctrine Fixtures sont envisagés au niveau 1, Bootstrap 5 au niveau 3 et Docker Compose pour l’environnement livré.

## Démarrer le squelette en local

Depuis la racine du dépôt, installer les dépendances et vérifier le démarrage de la console.

```bash
composer install
php bin/console about
php -S 127.0.0.1:8000 -t public
```

À ce stade, `http://127.0.0.1:8000/` renvoie une réponse HTTP 404. Le squelette fournit les routes techniques du profiler en développement.

Pour préparer une connexion MySQL 8 locale, copier `.env.example` vers `.env.local` si ce fichier n’existe pas. Renseigner `APP_SECRET` avec une valeur générée localement et adapter `DATABASE_URL` aux identifiants, au port et à la version du serveur MySQL. Encoder les caractères réservés des identifiants pour leur utilisation dans l’URL. Pour les futurs tests qui accèdent à MySQL, utiliser `.env.test.local` ou des variables fournies par l’environnement de test.

La configuration suivie dans `.env` utilise encore la recette PostgreSQL 16. `.env.example` décrit la cible MySQL 8 et `.env.local` permet de surcharger la recette localement. La connexion à un serveur MySQL 8 et la création du schéma restent à valider.

## Vérifications locales

```bash
composer validate --strict --no-check-publish
composer check-platform-reqs --lock
php bin/console lint:yaml config
php bin/console lint:twig templates
php bin/phpunit
```

PHPUnit se lance. La suite contient uniquement le fichier d’amorçage et exécute actuellement zéro test.

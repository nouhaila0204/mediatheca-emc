# Feuille de route EMC

État constaté le **2 décembre 2026**. Les cinq niveaux sont cumulatifs. Symfony est opérationnel en ligne de commande avec MySQL 8.0.46. Le niveau 1 est en cours.

| Niveau officiel | Critères de validation | État observé |
| --- | --- | --- |
| **1 — Modéliser** (15 points) | Concevoir et expliquer le modèle du réseau à deux sites, avec œuvres, éditions, exemplaires, adhérents, abonnements et circulation des exemplaires. Générer et appliquer les migrations sur MySQL 8. Charger quelques centaines de documents fictifs, avec des adhérents et des prêts en cours et passés. Vérifier les opérations de base du back-office sur les principaux objets. | **En cours.** Le modèle et les décisions sont documentés. Les 14 entités sont reconnues par Doctrine. La migration initiale a été appliquée sur la base dédiée locale et le schéma a été validé. Le jeu de fixtures et les opérations du back-office restent à réaliser et à valider. |
| **2 — Faire respecter les règles** (15 points) | Appliquer le plafond de prêts simultanés et la durée selon la formule d’abonnement. Servir la première réservation en attente au retour, autoriser la prolongation seulement en l’absence d’attente, gérer les pénalités de retard et les exemplaires perdus ou abîmés. Préserver l’intégrité des opérations et des transitions de statut, et couvrir les règles par des tests automatisés. | **À réaliser.** Le modèle comprend des transitions locales, un mécanisme de verrouillage transactionnel et une requête FIFO. Les services métier, les autorisations et leurs tests automatisés restent à implémenter. PHPUnit 13.4.8 se lance avec zéro test. |
| **3 — En faire un produit** (10 points) | Vérifier les accès pour les adhérents, bibliothécaires et administrateurs. Mettre à disposition un catalogue public consultable avec recherche, un espace adhérent avec prêts en cours, réservations et historique, ainsi que des statistiques sur le taux de rotation, les documents les plus empruntés et les documents jamais empruntés. | **À réaliser.** Twig et Symfony Security sont installés. Le fournisseur d’utilisateurs s’appuie sur l’entité Doctrine et les rôles sont déclarés. L’authentification, les contrôles d’accès et les routes métier restent à réaliser. |
| **4 — S’ouvrir au monde** (7 points) | Créer une fiche depuis un ISBN via l’API gratuite Open Library, avec titre, auteurs, éditeur et couverture, en import individuel et par lot. Documenter le traitement des réponses incomplètes ou divergentes. | **À réaliser.** Symfony HttpClient est installé. Aucun import Open Library. |
| **5 — Livrer** (8 points) | Installer et démarrer l’ensemble (PHP/Symfony, serveur web et MySQL) avec `docker compose up` ou une autre commande documentée. Appliquer les migrations et les données de démonstration automatiquement ou en une seule commande. Fournir `INSTALL.md` avec prérequis, procédure, comptes de démonstration et dépannage. Vérifier l’installation sur une machine propre. | **À réaliser.** Compose démarre le service MySQL 8 avec un volume persistant. Le conteneur PHP, le serveur web, l’installation complète et `INSTALL.md` restent à livrer. |

## Conception

Le [diagramme et les contraintes](MODELE.md) décrivent le modèle Doctrine. Le [journal des décisions](DECISIONS.md) répond aux cinq questions du sujet et consigne les hypothèses.

## Livrables et rendu

- **Méthode** (45 points) — Historique Git complet sur GitHub public (15), note conceptuelle (10), diagramme et explications dans `docs/MODELE.md` et journal `docs/DECISIONS.md` (10), tests automatisés dans `tests/` (10).
- **Dans le dépôt** — `README.md` avec l’avancement réel et le démarrage, `.env.example` sans secret et `INSTALL.md` au niveau 5.
- **À envoyer à `pfe@educationmedia.ma` avant le 2 décembre 2026 à 22 h, heure du Maroc** — Lien du dépôt public, sujet 4 et note conceptuelle d’une page en PDF. Le dernier commit poussé avant l’échéance fait foi.
- **Bonus IA** (jusqu’à 15 points) — Archive ZIP facultative des traces, expurgée des secrets et des données personnelles. Y joindre un `LISEZMOI.md` présentant les outils, le contenu de l’archive et trois enseignements sur l’usage de l’IA.

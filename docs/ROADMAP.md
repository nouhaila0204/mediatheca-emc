# Feuille de route EMC

État constaté le **2 décembre 2026**. Les cinq niveaux sont cumulatifs. Le squelette Symfony est opérationnel en ligne de commande. Aucun niveau métier n’est validé.

| Niveau officiel | Critères de validation | État observé |
| --- | --- | --- |
| **1 — Modéliser** (15 points) | Concevoir et expliquer le modèle du réseau à deux sites, avec œuvres, éditions, exemplaires, adhérents, abonnements et circulation des exemplaires. Générer et appliquer les migrations sur MySQL 8. Charger quelques centaines de documents fictifs, avec des adhérents et des prêts en cours et passés. Vérifier les opérations de base du back-office sur les principaux objets. | **À réaliser.** Doctrine ORM et les migrations sont installés. Aucun mapping métier, aucune migration applicative, aucune fixture ni aucun back-office. La configuration active par défaut cible PostgreSQL 16. |
| **2 — Faire respecter les règles** (15 points) | Appliquer le plafond de prêts simultanés et la durée selon la formule d’abonnement. Servir la première réservation en attente au retour, autoriser la prolongation seulement en l’absence d’attente, gérer les pénalités de retard et les exemplaires perdus ou abîmés. Préserver l’intégrité des opérations et des transitions de statut, et couvrir les règles par des tests automatisés. | **À réaliser.** Aucune règle métier. PHPUnit 13.4.8 se lance avec zéro test. |
| **3 — En faire un produit** (10 points) | Vérifier les accès pour les adhérents, bibliothécaires et administrateurs. Mettre à disposition un catalogue public consultable avec recherche, un espace adhérent avec prêts en cours, réservations et historique, ainsi que des statistiques sur le taux de rotation, les documents les plus empruntés et les documents jamais empruntés. | **À réaliser.** Twig et Symfony Security sont installés. Le fournisseur d’utilisateurs est le modèle en mémoire du squelette. Aucune route métier. |
| **4 — S’ouvrir au monde** (7 points) | Créer une fiche depuis un ISBN via l’API gratuite Open Library, avec titre, auteurs, éditeur et couverture, en import individuel et par lot. Documenter le traitement des réponses incomplètes ou divergentes. | **À réaliser.** Symfony HttpClient est installé. Aucun import Open Library. |
| **5 — Livrer** (8 points) | Installer et démarrer l’ensemble (PHP/Symfony, serveur web et MySQL) avec `docker compose up` ou une autre commande documentée. Appliquer les migrations et les données de démonstration automatiquement ou en une seule commande. Fournir `INSTALL.md` avec prérequis, procédure, comptes de démonstration et dépannage. Vérifier l’installation sur une machine propre. | **À réaliser.** Les versions des outils Docker et Compose sont détectées localement. Le dépôt ne contient ni configuration Docker ni `INSTALL.md`. |

## Décisions à documenter

Le journal `docs/DECISIONS.md` devra dater et justifier les réponses aux cinq questions du sujet.

1. Le lien entre une œuvre et les éditions d’un même roman.
2. La possibilité de réserver un document disponible exclusivement sur l’autre site.
3. La durée de mise de côté d’un document réservé après son retour.
4. La représentation des auteurs multiples, des traducteurs et des illustrateurs.
5. Le traitement des données Open Library incomplètes ou différentes du catalogue.

## Livrables et rendu

- **Méthode** (45 points) — Historique Git complet sur GitHub public (15), note conceptuelle (10), diagramme et explications dans `docs/MODELE.md` et journal `docs/DECISIONS.md` (10), tests automatisés dans `tests/` (10).
- **Dans le dépôt** — `README.md` avec l’avancement réel et le démarrage, `.env.example` sans secret et `INSTALL.md` au niveau 5.
- **À envoyer à `pfe@educationmedia.ma` avant le 2 décembre 2026 à 22 h, heure du Maroc** — Lien du dépôt public, sujet 4 et note conceptuelle d’une page en PDF. Le dernier commit poussé avant l’échéance fait foi.
- **Bonus IA** (jusqu’à 15 points) — Archive ZIP facultative des traces, expurgée des secrets et des données personnelles. Y joindre un `LISEZMOI.md` présentant les outils, le contenu de l’archive et trois enseignements sur l’usage de l’IA.

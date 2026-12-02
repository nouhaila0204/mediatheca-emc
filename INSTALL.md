# Installation Docker — Mediatheca

Cette configuration est destinée à une démonstration locale, pas à la production. Elle conserve le fichier `compose.yaml` de développement et utilise un projet Docker distinct (`mediatheca-demo`), sans exposer MySQL sur la machine hôte.

## Prérequis et démarrage

Docker Desktop ou Docker Engine avec Docker Compose v2, Git et une connexion Internet pour la première construction.

```bash
git clone https://github.com/nouhaila0204/mediatheca-emc.git
cd mediatheca-emc
docker compose -f compose.demo.yaml up --build -d
```

Les migrations et les fixtures d'une base vide sont lancées automatiquement. Le volume `demo_mysql_data` conserve les données. Les dépendances de développement sont incluses pour permettre le chargement des fixtures. La première construction télécharge les dépendances Composer et AssetMapper.

```bash
docker compose -f compose.demo.yaml ps
docker compose -f compose.demo.yaml logs --tail=80 app
```

Ouvrir http://127.0.0.1:8080/ (catalogue : `/catalogue`, connexion : `/connexion`, administration : `/admin`).

## Comptes fictifs

Mot de passe commun de démonstration : `MediathecaDemo2026!` (valeur publique, uniquement pour cette installation locale).

| Compte | Rôle |
|---|---|
| admin@mediatheca.invalid | Administrateur |
| bibliothecaire1@mediatheca.invalid | Bibliothécaire |
| adherent01@mediatheca.invalid | Adhérent |

Les valeurs Compose par défaut ne sont pas des secrets de production. Pour les remplacer avant le premier démarrage, exporter `DEMO_MYSQL_PASSWORD` (caractères alphanumériques pour compatibilité URL), `DEMO_MYSQL_ROOT_PASSWORD`, `DEMO_APP_SECRET` et `DEMO_LOGIN_PASSWORD` (12 caractères minimum). Ne pas modifier les mots de passe MySQL d'un volume existant sans procédure de rotation.

## Contrôles

```bash
docker compose -f compose.demo.yaml exec app php bin/console doctrine:schema:validate
docker compose -f compose.demo.yaml exec app php bin/console doctrine:migrations:status
docker compose -f compose.demo.yaml exec app php bin/console dbal:run-sql 'SELECT COUNT(*) FROM catalog_work'
curl -f http://127.0.0.1:8080/
```

Pour les tests PHPUnit complets, suivre `docs/TESTS.md` dans l'environnement de développement avec la base séparée `mediatheca_test`. La compatibilité des scripts de test avec le réseau Docker reste à vérifier ; ne pas les exécuter contre la base de démonstration.

## Arrêt et redémarrage

```bash
docker compose -f compose.demo.yaml stop
docker compose -f compose.demo.yaml up -d
```

Ne pas utiliser `down -v` si les données doivent être conservées. Les fixtures ne sont pas rechargées si le catalogue est déjà peuplé. Si une base partiellement peuplée empêche l'initialisation, examiner les journaux ; ne pas supprimer de données automatiquement.

## Dépannage

- Port 8080 occupé : `DEMO_HTTP_PORT=8081 docker compose -f compose.demo.yaml up -d`.
- Application indisponible : vérifier `ps` et `logs --tail=100 app mysql` avec le même fichier Compose.
- Échec de construction : vérifier l'accès réseau aux registres, à Packagist et aux ressources AssetMapper.
- Ne pas utiliser cette configuration de démonstration comme serveur de production (serveur PHP intégré et comptes fictifs publics).

## État de validation

Configuration proposée à partir du dépôt existant. La construction, le démarrage depuis un clone neuf et le redémarrage doivent être vérifiés avant de déclarer le niveau 5 terminé.

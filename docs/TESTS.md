# Vérifier Mediatheca

## Base MySQL isolée

Les tests d’intégration exigent `mediatheca_test` sur `127.0.0.1:3307`. Doctrine ajoute le suffixe `_test` en environnement `test`. Préparer `.env.test.local` avec les valeurs locales `APP_SECRET` et `DATABASE_URL`. L’URL pointe vers le nom de base avant suffixe, `mediatheca`. Les deux fichiers locaux sont ignorés par Git.

Depuis la racine du dépôt, avec le service Docker en marche, créer la base de test et accorder l’accès au seul schéma de test. Vérifier le nom retourné avant la migration.

```bash
docker compose --env-file .env.local exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "CREATE DATABASE IF NOT EXISTS mediatheca_test CHARACTER SET utf8mb4; GRANT ALL PRIVILEGES ON mediatheca_test.* TO mediatheca@\\"%\\";"'
php bin/console dbal:run-sql 'SELECT DATABASE() AS db' --env=test
php bin/console doctrine:migrations:migrate --env=test --no-interaction
php bin/phpunit
```

Les scénarios créent des lignes identifiables par un préfixe aléatoire et effacent uniquement leurs propres lignes. Les tests métier utilisent une horloge contrôlée. Pour la concurrence, deux processus PHP établissent des connexions MySQL indépendantes. Les tests les laissent attendre un verrou puis le libèrent et vérifient qu’une seule demande est validée. Ils couvrent le même exemplaire, le plafond sur deux éditions différentes et la réservation dupliquée.

La suite a donné **22 tests réussis et 162 assertions**. Le schéma et le statut des migrations ont également été vérifiés sur la base locale. La commande d’expiration a été exécutée sur la base de test. Le traitement d’une réservation réellement expirée a été exercé dans les scénarios métier et HTTP.

## Parcours HTTP métier

Démarrer le serveur de test dans un terminal séparé et lancer le scénario depuis la racine du dépôt dans un autre terminal.

```bash
php -S 127.0.0.1:8001 -t public tests/Support/http-test-router.php
```

```bash
php tests/verify-circulation-http.php
```

Le serveur est explicitement en environnement `test`. Le scénario confirme que le catalogue HTTP voit une fiche temporaire avant de soumettre des écritures. Il couvre prêt, retour, prolongation, réservation, annulation, expiration, transfert, expédition, réception, perte, détérioration, règlement et remise. Il vérifie aussi le rejet d’un jeton CSRF invalide et le refus de remise pour le bibliothécaire. Les lignes temporaires sont nettoyées par le scénario.

## Vérifications sur le serveur de démonstration

```bash
php tests/verify-demo.php
php tests/verify-back-office.php
```

La vérification du back-office doit trouver Symfony sur `127.0.0.1:8000`. Elle contrôle l’authentification, les contrôles d’accès et les CRUD avec ses propres fiches temporaires. Le jeu de démonstration reste en place.

## Vérifications navigateur

Les parcours ont été exécutés sur Chrome 158 aux largeurs de 1 440, 1 280, 768 et 390 pixels, soit 44 contrôles écran/largeur. Les ressources locales CSS, JavaScript et polices ont été vérifiées. Aucune erreur JavaScript ou HTTP n’a été relevée sur ce parcours. Le contrôle vérifie la largeur du document, le focus visible, le menu mobile, la recherche et les filtres, le bouton d’affichage du mot de passe, les périodes des graphiques et leurs infobulles, le compte à rebours ainsi que la réduction des animations. Les [captures réelles](UI-UX.md#captures-chrome) sont consultables dans le dépôt.

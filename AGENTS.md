# Consignes de développement de Mediatheca

## Référentiel et périmètre

- Respecter strictement les exigences du PFE Challenge 2026 d’Education Media Company pour le sujet 4, « Gestion d’un réseau de médiathèques ».
- Consulter les trois énoncés locaux dans `docs/brief/` et ne jamais les publier. Respecter l’ordre des niveaux du challenge et le périmètre de chaque phase demandé par la candidate.
- Maintenir Symfony sur la branche `7.4.*` et utiliser MySQL 8, Doctrine ORM et Doctrine Migrations. Respecter le minimum PHP du challenge et vérifier la compatibilité effective des dépendances verrouillées.

## Architecture et qualité

- Conserver un monolithe Symfony. Écrire du PHP typé, lisible et maintenable. Privilégier la simplicité et réutiliser les mécanismes Symfony et Doctrine adaptés.
- Placer le modèle dans `src/Entity/`, les requêtes dans `src/Repository/`, les règles métier dans `src/Service/`, le traitement HTTP dans `src/Controller/` et les formulaires et leur validation dans `src/Form/`.
- Placer l’authentification et les autorisations dans `src/Security/`, les statuts et types métier dans `src/Enum/`, les données de démonstration dans `src/DataFixtures/`, les vues Twig dans `templates/` et les tests unitaires et d’intégration dans `tests/`.
- Utiliser des transactions pour les opérations critiques. Valider les entrées côté serveur et appliquer les bonnes pratiques de sécurité Symfony, notamment la vérification des autorisations et la protection CSRF lorsque nécessaire.
- Ne jamais publier de secrets ou de données personnelles, y compris dans les traces IA. Utiliser exclusivement des données de démonstration fictives.
- Ne jamais inventer de résultats de tests. Déclarer une fonctionnalité terminée seulement avec des preuves de validation et rapporter les commandes effectivement exécutées.

## Git et documentation

- Préserver l’historique Git. Interdire `git rebase`, le squash des commits et `git push --force`. Ne jamais effectuer de commit ou de push sans l’autorisation explicite de la candidate.
- Préserver les fichiers existants et les modifications de la candidate. Éviter toute suppression ou réécriture inutile.
- Signaler les ambiguïtés du brief, dater et justifier les décisions et hypothèses dans `docs/DECISIONS.md` dès la conception. Tenir à jour `docs/ROADMAP.md` avec l’état réel de chaque niveau.
- Expliquer les choix techniques en français et rendre chaque fonctionnalité compréhensible par la candidate afin qu’elle puisse la présenter et la défendre lors de l’entretien technique.

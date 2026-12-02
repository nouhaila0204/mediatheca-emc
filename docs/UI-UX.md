# Interface de Mediatheca

L’interface combine Twig, EasyAdmin et le chargement AssetMapper des contrôleurs Stimulus. Les couleurs et polices proviennent des variables CSS de `public/styles/design-tokens.css`. Inter sert au texte et aux formulaires. Playfair Display sert aux titres éditoriaux. Les deux polices sont locales, avec leurs licences OFL et des polices de secours du système.

Les cartes de documents, couvertures de remplacement, états vides, badges, cartes de statistiques et pagination sont partagés via `templates/components/`. La navigation indique la page active et offre un menu mobile. Les tableaux adhérent sont défilables indépendamment de la page. Les alertes restent affichées après confirmation ou refus et peuvent être fermées. Le back-office utilise la palette claire commune. Une opération de circulation réussie peut mettre en valeur la ligne visible de l’élément modifié après la redirection.

Les graphiques reposent sur CSS et SVG. Ils affichent aussi leurs nombres en texte, et la série temporelle propose une liste détaillée. Les périodes sont de vraies navigations, utilisables au clavier. Les tooltips et la légende répondent au survol et au focus. Les animations de cartes, compteurs, barres et notifications respectent `prefers-reduced-motion`. Le compte à rebours utilise `expiresAt` avec une date d’expiration affichée même sans JavaScript.

## Captures Chrome

- [Connexion](screenshots/01_login.png)
- [Tableau de bord administrateur](screenshots/02_admin_dashboard.png)
- [Tableau de bord bibliothécaire](screenshots/03_librarian_dashboard.png)
- [Accueil public](screenshots/04_public_homepage.png)
- [Catalogue](screenshots/05_catalogue.png)
- [Fiche d’un document](screenshots/06_document_details.png)
- [Espace adhérent](screenshots/07_member_dashboard.png)
- [Emprunts](screenshots/08_member_loans.png)
- [Réservations](screenshots/09_reservations.png)
- [Catalogue à 390 px](screenshots/10_mobile_view.png)

## Visuel d’accueil

[Photo illustrative locale](../public/images/mediatheque.jpg), générée avec l’outil ImageGen intégré et compressée en JPEG pour l’accueil. Son sujet est une salle de lecture contemporaine dans une bibliothèque de quartier marocaine. Elle illustre le réseau de démonstration.

> Use case: photorealistic-natural. Asset type: right-hand photograph for the Mediatheca public catalogue hero, around 4:3. Editorial architectural photograph of a welcoming contemporary Moroccan neighborhood library reading room. A softly lit plaster arch with subtle Moroccan proportions frames tall honey-oak shelves filled with books, a round walnut reading table in the foreground with a modest stack of books, woven upholstery, soft late-afternoon sunlight, cream walls and a muted forest green accent. Quiet real materials, thoughtful architectural lines and natural photographic texture. No people, no brands, no lettering, no watermark. Keep the composition stand-alone because the website text appears in a separate column.

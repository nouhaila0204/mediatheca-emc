# Modèle de données de Mediatheca

Le réseau partage un catalogue et une file de réservation par édition. Chaque exemplaire appartient à une édition et possède un site courant. Un prêt conserve le site de départ et, après retour, celui de restitution.

```mermaid
erDiagram
    WORK ||..o{ EDITION : "déclinée en"
    EDITION ||..o{ COPY : "possède"
    LIBRARY ||..o{ COPY : "héberge"
    WORK ||..o{ WORK_CONTRIBUTION : "crédite"
    CONTRIBUTOR ||..o{ WORK_CONTRIBUTION : "intervient"
    EDITION ||..o{ EDITION_CONTRIBUTION : "crédite"
    CONTRIBUTOR ||..o{ EDITION_CONTRIBUTION : "intervient"
    USER ||..o{ SUBSCRIPTION : "souscrit"
    SUBSCRIPTION_PLAN ||..o{ SUBSCRIPTION : "définit"
    SUBSCRIPTION ||..o{ LOAN : "autorise"
    COPY ||..o{ LOAN : "fait l’objet de"
    LIBRARY ||..o{ LOAN : "site de départ"
    LIBRARY |o..o{ LOAN : "site de retour"
    USER ||..o{ RESERVATION : "demande"
    EDITION ||..o{ RESERVATION : "concerne"
    LIBRARY ||..o{ RESERVATION : "site de retrait"
    COPY |o..o{ RESERVATION : "affecté à"
    LOAN ||..o{ PENALTY : "entraîne"
    COPY ||..o{ TRANSFER : "circule via"
    LIBRARY ||..o{ TRANSFER : "site d’origine"
    LIBRARY ||..o{ TRANSFER : "site de destination"
    USER ||..o{ TRANSFER : "déclenche"
    RESERVATION |o..o{ TRANSFER : "motive"

    LIBRARY {
        int id PK
        string code UK
        string name
        string address
    }
    WORK {
        int id PK
        string title
        DocumentType documentType
    }
    EDITION {
        int id PK
        int workId FK
        string title
        string isbn UK "ISBN-13 facultatif"
        string publisher "facultatif"
        int publicationYear "facultatif"
        string coverUrl "facultatif"
    }
    COPY {
        int id PK
        int editionId FK
        int libraryId FK
        string barcode UK
        CopyStatus status
    }
    CONTRIBUTOR {
        int id PK
        string name
    }
    WORK_CONTRIBUTION {
        int id PK
        int workId FK
        int contributorId FK
        ContributorRole role "AUTHOR"
    }
    EDITION_CONTRIBUTION {
        int id PK
        int editionId FK
        int contributorId FK
        ContributorRole role "TRANSLATOR ou ILLUSTRATOR"
    }
    USER {
        int id PK
        string email UK
        string displayName
        string password "hachage"
        json roles
    }
    SUBSCRIPTION_PLAN {
        int id PK
        string name UK
        int maxConcurrentLoans
        int loanDurationDays
        int validityDays
    }
    SUBSCRIPTION {
        int id PK
        int memberId FK
        int planId FK
        datetime startsAt
        datetime endsAt
        int maxConcurrentLoans "figé à la souscription"
        int loanDurationDays "figé à la souscription"
    }
    LOAN {
        int id PK
        int copyId FK
        int subscriptionId FK
        int checkoutLibraryId FK
        int returnLibraryId FK "facultatif"
        datetime borrowedAt
        datetime dueAt
        datetime closedAt "facultatif"
        LoanStatus status
        int renewalCount
    }
    RESERVATION {
        int id PK
        int editionId FK
        int memberId FK
        int pickupLibraryId FK
        int assignedCopyId FK "facultatif"
        datetime createdAt
        datetime readyAt "facultatif"
        datetime expiresAt "facultatif"
        ReservationStatus status
    }
    PENALTY {
        int id PK
        int loanId FK
        PenaltyType type
        decimal amount "DECIMAL(10,2) en MAD"
        datetime createdAt
        PenaltyStatus status
    }
    TRANSFER {
        int id PK
        int copyId FK
        int originLibraryId FK
        int destinationLibraryId FK
        int requestedById FK
        int reservationId FK "facultatif"
        datetime requestedAt
        datetime sentAt "facultatif"
        datetime receivedAt "facultatif"
        TransferStatus status
    }
```

Les cardinalités côté collections autorisent zéro ligne pour la saisie progressive du catalogue et l’historique d’un objet neuf. Les identifiants internes sont des entiers auto-incrémentés. Les relations sont non identifiantes puisque les clés étrangères ne font pas partie des clés primaires. Les noms d’entités sont ceux du code. Les tables `catalog_work`, `catalog_copy`, `app_user` et `copy_transfer` portent des noms explicites.

## Intégrité du schéma

- Chaque clé étrangère est obligatoire sauf mention contraire. Les références utilisent `ON DELETE RESTRICT`. L’emprunteur est accessible par l’abonnement du prêt.
- L’ISBN-13 est unique si renseigné. Plusieurs éditions sans ISBN sont admises. Le code du site, le code-barres, l’adresse électronique et le nom de formule sont uniques. Deux œuvres peuvent partager un titre et un auteur.
- Le triplet cible, contributeur et rôle est unique dans chaque table de contributions. Une pénalité est unique par couple prêt et type.
- Des contraintes MySQL contrôlent les durées et plafonds positifs, la cohérence des dates de circulation, la mise de côté de 72 heures et le montant positif des pénalités.
- Les index couvrent la recherche par titre d’œuvre, les exemplaires par édition, statut et site, les prêts par exemplaire ou échéance, la validité des abonnements, la file FIFO, les expirations, les réservations d’un membre et les transferts d’un exemplaire ou d’un site.
- Les entités déclarent des contraintes Symfony sur les données saisies et contrôlent les transitions locales. Appeler le validateur avant de transmettre des données saisies à Doctrine. Les dates sont des `DateTimeImmutable` et le code de circulation doit travailler en UTC.

## Cohérence des opérations de circulation

`CirculationTransaction` ouvre la transaction et verrouille en écriture l’édition puis, si nécessaire, l’adhérent. Les écritures de circulation passent par cette transaction. Après les verrous, relire les données métier puis modifier conjointement les lignes concernées. Pour un rapprochement entre plusieurs prêts d’un même adhérent et le plafond du plan, acquérir aussi le verrou adhérent. La gestion des abonnements doit utiliser ce même verrou lors d’une création ou d’un renouvellement.

- Prêt et prolongation. Vérifier le demandeur, l’abonnement, le plafond, l’état de l’exemplaire et la file. Un exemplaire réservé est prêtable au seul bénéficiaire de la réservation prête et valide. À la remise, créer le prêt, passer la réservation à `COLLECTED` et l’exemplaire à `BORROWED` dans la même transaction.
- Retour et expiration. `CirculationRepository` charge les réservations actives par `createdAt` puis `id` sans filtre par site. `ReservationService` applique l’expiration et l’affectation dans cet ordre sous verrou. Un exemplaire déjà affecté reste bloqué pour les autres lecteurs. L’expiration et la réaffectation passent par une seule transaction. Si une réservation expire ou est annulée, conserver son historique et rendre l’exemplaire disponible pour la réservation suivante dès qu’il est physiquement disponible.
- Transfert. Le bibliothécaire déclenche la demande. À la réception, déplacer l’exemplaire vers le site de destination. Si la réservation est toujours active, la rendre `READY` et mettre l’exemplaire à `RESERVED`. Une réservation annulée en transit libère l’exemplaire après la réception.
- Contrôles sous verrou. Un exemplaire a au plus un prêt actif, une affectation active et un transfert en cours. Un transfert lié à une réservation porte sur le même exemplaire et le même site de destination. Les vérifications qui croisent plusieurs lignes et les autorisations sont centralisées dans `LoanService`, `ReservationService`, `TransferService` et `PenaltyService`. Après un échec transactionnel MySQL rejouable, relancer l’opération complète avec un gestionnaire Doctrine réinitialisé.

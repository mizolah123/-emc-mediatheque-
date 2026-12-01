# Modèle de données

## Vue d'ensemble

```mermaid
erDiagram
    WORK ||--o{ EDITION : "est publiée en"
    EDITION ||--o{ COPY : "existe en"
    WORK ||--o{ CONTRIBUTION : "créateurs"
    EDITION ||--o{ CONTRIBUTION : "traducteurs…"
    CONTRIBUTOR ||--o{ CONTRIBUTION : "participe à"
    SITE ||--o{ COPY : "possède (homeSite)"
    SITE ||--o{ COPY : "héberge (currentSite)"
    USER ||--o| MEMBER : "profil adhérent"
    SUBSCRIPTION_PLAN ||--o{ MEMBER : "formule"
    SITE ||--o{ MEMBER : "site de rattachement"
    MEMBER ||--o{ LOAN : emprunte
    COPY ||--o{ LOAN : "est prêté"
    MEMBER ||--o{ RESERVATION : réserve
    EDITION ||--o{ RESERVATION : "est réservée"
    COPY |o--o{ RESERVATION : "attribué à"
    MEMBER ||--o{ PENALTY : doit
    LOAN |o--o{ PENALTY : "origine"
    COPY ||--o{ TRANSFER : circule
    RESERVATION |o--o{ TRANSFER : "motive"

    WORK {
        int id
        string title
        enum type "livre | bd | dvd"
        text summary
        int firstPublishedYear
    }
    EDITION {
        int id
        string isbn UK "ISBN-13 normalisé"
        string publisher
        int publishedYear
        string language
        int pageCount
        string coverUrl
        int replacementPriceCents
    }
    COPY {
        int id
        string barcode UK
        enum status
        date acquiredAt
    }
    CONTRIBUTOR {
        int id
        string name
        string openLibraryKey
    }
    CONTRIBUTION {
        int id
        enum role "auteur | illustrateur | scenariste | realisateur | traducteur"
        int position
    }
    SITE {
        int id
        string name UK
    }
    SUBSCRIPTION_PLAN {
        int id
        string name UK
        int maxLoans
        int loanDurationDays
        int maxRenewals
        int yearlyPriceCents
    }
    USER {
        int id
        string email UK
        json roles
        string password
    }
    MEMBER {
        int id
        string cardNumber UK
        date subscriptionEndsAt
    }
    LOAN {
        int id
        datetime loanedAt
        datetime dueAt
        datetime returnedAt "NULL = en cours"
        int renewals
    }
    RESERVATION {
        int id
        enum status
        datetime createdAt "ordre de la file"
        datetime readyAt
        datetime expiresAt
    }
    PENALTY {
        int id
        enum reason "retard | perte | degradation"
        int amountCents
        datetime paidAt "NULL = impayée"
    }
    TRANSFER {
        int id
        enum status "en_cours | recu | annule"
        datetime sentAt
        datetime receivedAt
    }
```

## Les choix et leurs raisons

### Œuvre → Édition → Exemplaire
Trois niveaux, comme dans les catalogues de bibliothèque (modèle FRBR simplifié) :

| Niveau | Ce que c'est | Pourquoi ce niveau |
|---|---|---|
| **Work** (œuvre) | « Le Petit Prince », indépendamment de toute publication | Le catalogue public regroupe les éditions ; les statistiques se lisent à l'œuvre. |
| **Edition** | Folio 1999, ISBN 978… | L'ISBN, l'éditeur, la couverture et le prix de remplacement sont propres à une publication. C'est aussi le niveau de la **réservation** : on réserve « ce » document (même langue, même traduction). |
| **Copy** (exemplaire) | Code-barres TB000123, au site Talborjt | Seul l'exemplaire se prête, se perd, s'abîme ou voyage. |

### Contributions qualifiées par un rôle
Un champ texte « auteurs » ne permet ni la recherche par personne ni la distinction auteur/traducteur.
`Contribution` relie un `Contributor` à une **œuvre** (auteur, scénariste, illustrateur, réalisateur) ou à une **édition** (traducteur), avec un rôle et un ordre d'affichage. Une contrainte de validation impose l'un ou l'autre, jamais les deux.

### Deux sites par exemplaire
`homeSite` = site propriétaire (il ne change pas). `currentSite` = où se trouve l'exemplaire, ou **sa destination** pendant un transit. Cela suffit à savoir où ranger un document rendu et où il est attendu.

### Le prêt porte son historique
Un prêt n'est jamais supprimé : `returnedAt` NULL signifie « en cours ». L'historique de l'adhérent et les statistiques (rotation, documents les plus empruntés ou jamais empruntés) se calculent directement sur cette table.

### Montants en centimes (entiers)
Pas d'arrondi flottant sur les pénalités. 100 = 1,00 DH.

### Formule d'abonnement = paramètres de prêt
`SubscriptionPlan` porte le nombre de prêts simultanés, la durée et le nombre de prolongations. Les règles lisent ces valeurs : ajouter une formule ne demande aucun code.

### Compte et profil séparés
`User` sert à l'authentification et porte les rôles. Le personnel n'a pas de profil `Member`. Un adhérent a un `User` (rôle `ROLE_MEMBER`) et un `Member` (carte, formule, site).

## Cycles de vie

### Exemplaire

```mermaid
stateDiagram-v2
    [*] --> disponible
    disponible --> prete : prêt
    disponible --> mis_de_cote : réservation (même site)
    disponible --> en_transit : réservation (autre site) / transfert manuel
    prete --> disponible : retour, pas de file
    prete --> mis_de_cote : retour, 1er réservant retire ici
    prete --> en_transit : retour (réservant ailleurs, ou rendu hors de son site)
    en_transit --> mis_de_cote : réception pour une réservation
    en_transit --> disponible : réception sans réservation
    mis_de_cote --> prete : retrait par le réservant
    mis_de_cote --> mis_de_cote : délai expiré → réservant suivant
    mis_de_cote --> disponible : délai expiré, file vide
    prete --> perdu : déclaré perdu
    prete --> abime : rendu abîmé
    disponible --> abime : signalé à l'inventaire
```

### Réservation

```mermaid
stateDiagram-v2
    [*] --> en_attente : aucun exemplaire libre
    [*] --> a_retirer : exemplaire libre au site de retrait
    [*] --> en_transit : exemplaire libre sur l'autre site
    en_attente --> a_retirer : retour d'un exemplaire (1er de la file)
    en_attente --> en_transit : retour sur l'autre site
    en_transit --> a_retirer : réception du transfert
    a_retirer --> honoree : prêt à l'adhérent
    a_retirer --> expiree : 7 jours écoulés
    en_attente --> annulee
    en_transit --> annulee
    a_retirer --> annulee
```

## Où sont les règles ?

Les entités restent simples (état et petits calculs : `Loan::getDaysLate()`, `Member::isSubscriptionActive()`). Les règles sont dans des services, chacun testé :

| Service | Responsabilité |
|---|---|
| `LoanService` | prêt (quota, abonnement, blocage, site, état), retour, prolongation, perte, dégradation |
| `ReservationService` | réservation, annulation, expiration des mises de côté, position dans la file |
| `CirculationService` | ce que devient un exemplaire libéré : 1er de la file, mise de côté, transfert, retour au site propriétaire |
| `PenaltyService` | calcul et création des pénalités, blocage, encaissement |
| `IsbnImportService` | Open Library : création, comparaison, import par lot |
| `Transaction` | atomicité, avec rollback sans fermer l'EntityManager |

Chaque opération qui modifie un exemplaire pose un **verrou pessimiste** (`SELECT … FOR UPDATE`) dans une transaction : deux guichets ne peuvent pas prêter le même exemplaire en même temps. Les réservations d'une même édition sont sérialisées de la même façon, ce qui garantit l'ordre de la file.

## Index
- `copy_item.status`, `loan.returned_at`, `loan.due_at`, `reservation.status` : listes de travail du guichet (prêts en cours, en retard, file d'attente).
- `work.title`, `contributor.name` : recherche du catalogue.
- Uniques : `edition.isbn`, `copy_item.barcode`, `member.card_number`, `user.email`.

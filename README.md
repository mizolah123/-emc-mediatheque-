# Réseau de médiathèques — PFE Challenge EMC

**Sujet choisi : n° 4, Gestion d'un réseau de médiathèques.**
Symfony 7.4 · PHP 8.3 · MySQL 8 · Doctrine ORM et migrations · EasyAdmin 4 · Twig et Bootstrap · Docker

Deux médiathèques d'Agadir (Talborjt et Hay Mohammadi) partagent un catalogue d'œuvres, d'éditions et d'exemplaires. Les adhérents empruntent, prolongent et réservent, y compris un document de l'autre site, qui leur est alors acheminé. Les bibliothécaires tiennent la banque de prêt, et le réseau suit ses statistiques.

```bash
docker compose up -d --build     # puis http://localhost:8080 (3 à 6 min au premier lancement)
```
Guide détaillé, comptes de démonstration et dépannage : **[INSTALL.md](INSTALL.md)**.

## Niveaux atteints

| Niveau | État | Contenu |
|---|---|---|
| **1. Modéliser** | ✅ | 13 entités (Œuvre → Édition → Exemplaire, contributions avec rôle, formules, adhérents, prêts, réservations, pénalités, transferts). Migration Doctrine. Données de démo réalistes : 300 œuvres, 400 éditions, 830 exemplaires, 150 adhérents, 4 200 prêts sur un an, réservations, transferts, pénalités. Back-office EasyAdmin. |
| **2. Règles** | ✅ | Quotas et durées par formule · file de réservations (premier arrivé, premier servi) · mise de côté de 7 jours puis passage au suivant · prolongation refusée si quelqu'un attend · pénalités de retard plafonnées · perte (prix de remplacement) et dégradation · blocage au-delà de 50 DH impayés · transferts entre sites. Transactions avec verrous pessimistes. **113 tests automatisés** (règles métier, API simulée, contrôle d'accès, saisies limites des formulaires). |
| **3. Produit** | ✅ | Rôles adhérent, bibliothécaire et administrateur · catalogue public avec recherche (titre, auteur, traducteur, éditeur, ISBN) et filtres (type, disponibilité par site) · espace adhérent (prêts, prolongation, réservations avec position dans la file, historique, pénalités) · banque de prêt · tableau de bord (taux de rotation par type, documents les plus et jamais empruntés, prêts par mois et par site). |
| **4. API externe** | ✅ | Open Library : fiche créée depuis un ISBN, à l'unité (pré-remplissage, champs manquants signalés, comparaison champ par champ si l'ISBN existe) et par lot (un appel HTTP pour 20 ISBN, rapport détaillé). |
| **5. Livrer** | ✅ | `docker compose up` installe tout : dépendances, attente de MySQL, migrations, données de démo si la base est vide. [INSTALL.md](INSTALL.md) testé sur un clone propre. |

## Ce qui fonctionne

- **Catalogue public** `/` : recherche, disponibilité par site, fiche d'œuvre avec ses éditions, réservation avec choix du site de retrait.
- **Espace adhérent** `/mon-espace` : prêts en cours (retards signalés), prolongation, réservations (en attente avec position, en transit, à retirer avant une date), historique, pénalités.
- **Back-office** `/admin` (bibliothécaire, administrateur) :
  - tableau de bord statistique ;
  - **banque de prêt** : carte adhérent, prêt de plusieurs codes-barres d'un coup, retour (avec dégradation éventuelle), réservation au guichet, transfert manuel ;
  - CRUD du catalogue, des adhérents (compte et profil créés ensemble) et des contributeurs ;
  - actions métier en POST avec confirmation : retour, prolongation, perte, annulation de réservation, réception de transfert, encaissement d'une pénalité, expiration des mises de côté ;
  - import Open Library ;
  - administration (administrateur seulement) : formules, sites, comptes.

## Ce qui reste à faire

- Tâche planifiée (cron) pour expirer automatiquement les mises de côté. Aujourd'hui c'est un bouton du back-office qui appelle le même service.
- Notifications par email (document disponible, rappel avant échéance, retard).
- Paiement en ligne des pénalités, et renouvellement d'abonnement en libre-service.
- Recherche plein texte et pagination du back-office plus fine sur de gros volumes.
- Image Docker de production (environnement `prod`, assets compilés, sans fixtures).

## Lancer le projet

```bash
docker compose up -d --build                               # installation et lancement
docker compose logs -f php                                  # suivre l'initialisation
docker compose exec -u www-data php php bin/phpunit         # tests
```

## Documentation

| Fichier | Contenu |
|---|---|
| [docs/MODELE.md](docs/MODELE.md) | Diagramme Mermaid du modèle, cycles de vie (exemplaire, réservation), justification des choix |
| [docs/DECISIONS.md](docs/DECISIONS.md) | Journal daté des décisions et hypothèses, réponses argumentées aux 5 « Questions à trancher » |
| [INSTALL.md](INSTALL.md) | Prérequis, installation, comptes de démo, parcours de démonstration, dépannage |
| [tests/](tests/) | Tests unitaires, d'intégration (services, vraie base MySQL) et fonctionnels (HTTP) |

## Architecture en bref

```
src/
├── Entity/            13 entités Doctrine, sans logique métier lourde
├── Enum/              états et types (CopyStatus, ReservationStatus…)
├── Service/           règles métier : LoanService, ReservationService, CirculationService,
│                      PenaltyService, StatisticsService, IsbnImportService, Transaction
├── OpenLibrary/       client HTTP, validation ISBN, DTO
├── Controller/        catalogue public, espace adhérent, connexion
│   └── Admin/         EasyAdmin : tableau de bord, CRUD, banque de prêt, import ISBN
├── DataFixtures/      données de démonstration
└── Command/           chargement des données de démo si la base est vide
```

Les contrôleurs (publics comme EasyAdmin) ne modifient jamais directement l'état d'un exemplaire. Tout passe par les services, qui appliquent les règles dans une transaction. Les tests visent donc ces services.

## Usage de l'IA

Le projet a été développé avec **Claude Code** (agent de code en ligne de commande). Les commits produits avec l'IA portent le trailer `Co-Authored-By: Claude`. Les traces de session et un `LISEZMOI.md` (outils, contenu, enseignements) sont fournis séparément, dans l'archive jointe au rendu.

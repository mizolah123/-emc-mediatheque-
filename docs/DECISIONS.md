# Journal des décisions

Chaque entrée est datée. Les hypothèses sont notées dès qu'elles sont prises, puis révisées si besoin (on ajoute une entrée, on ne réécrit pas l'historique).

---

## 2026-12-01 — Cadrage

### Choix du sujet
**Sujet 4 — Réseau de médiathèques.** Le domaine est riche en règles métier testables (quotas, file d'attente, prolongations, pénalités, transferts entre sites), ce qui permet de montrer la conception du modèle et la rigueur des tests, les deux blocs les plus pondérés.

### Stack et environnement
- Symfony 7.4, PHP 8.3, MySQL 8.0, Doctrine ORM + migrations.
- **Docker dès le premier jour** (PHP-FPM + Nginx + MySQL) : la machine de développement n'a pas PHP installé, et cela garantit que l'environnement livré (niveau 5) est celui qui a servi à développer.
- Back-office : **EasyAdmin**, pour livrer vite un CRUD complet et concentrer l'effort sur les règles métier.
- Front public / adhérent : Twig.
- Données de démo : DoctrineFixturesBundle + Foundry.

### Découpage en sprints
| Sprint | Contenu |
|---|---|
| S0 | Dépôt, Docker, squelette |
| S1 | Niveau 1 : modèle, migrations, fixtures, back-office |
| S2 | Niveau 2 : règles métier + tests |
| S3 | Niveau 3 : comptes/rôles, catalogue public, espace adhérent, stats |
| S4 | Niveau 4 : Open Library (ISBN unitaire et par lot) |
| S5 | Niveau 5 : Docker clé en main + INSTALL.md |
| S6 | Rendu : README, note conceptuelle, traces IA |

Priorité donnée aux niveaux 1-2 et aux tests : « trois niveaux solides valent mieux que cinq bâclés ».

---

## Questions à trancher

### 1. Deux éditions d'un même roman sont-elles la même œuvre ?
**Oui.** Le modèle distingue trois niveaux :
- **Œuvre** : la création intellectuelle (titre original, auteurs, type).
- **Édition** : une publication de l'œuvre (ISBN, éditeur, année, langue, traducteur, couverture).
- **Exemplaire** : l'objet physique, avec un code-barres, un site et un état.

Le catalogue public affiche l'œuvre et regroupe ses éditions ; les statistiques peuvent s'agréger à l'œuvre (« le roman est-il emprunté ? ») ou à l'édition.

### 2. Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ?
**Oui.** L'adhérent choisit son **site de retrait**. Si l'exemplaire attribué se trouve sur l'autre site, un **Transfert** est créé et l'exemplaire passe à l'état « en transit » ; il n'est mis de côté qu'à sa réception. C'est précisément le besoin « faire circuler les exemplaires d'un site à l'autre ».

### 3. Combien de temps un document réservé reste-t-il mis de côté une fois revenu ?
**7 jours** (paramètre applicatif). Passé ce délai, la réservation expire et l'exemplaire est proposé au réservant suivant de la file, ou redevient disponible.

### 4. Comment représenter les auteurs multiples, les traducteurs, les illustrateurs ?
Une entité **Contributeur** (personne) et une entité de liaison **Contribution** portant un **rôle** (auteur, illustrateur, scénariste, réalisateur, traducteur…) et un ordre d'affichage.
- Les rôles de création (auteur, scénariste, réalisateur) sont rattachés à l'**œuvre**.
- Les rôles propres à une publication (traducteur, illustrateur d'une édition) sont rattachés à l'**édition**.

Cela évite les champs texte « auteurs » non exploitables et permet la recherche par contributeur.

### 5. Que faire quand Open Library renvoie des données incomplètes ou différentes de celles du catalogue ?
**Ne jamais écraser automatiquement.**
- Import unitaire : la fiche est **préremplie** ; les champs manquants sont signalés et laissés à compléter par le bibliothécaire, qui valide.
- ISBN déjà connu : les différences avec le catalogue sont **affichées côte à côte** ; le bibliothécaire choisit champ par champ.
- Import par lot : les fiches complètes sont créées ; les incomplètes ou en conflit sont listées dans un rapport pour traitement manuel. Les ISBN introuvables ou invalides sont signalés sans bloquer le reste du lot.

---

## Hypothèses métier (à affiner en S2)
- Les réservations portent sur une **édition** : l'adhérent réserve « ce » document, pas n'importe quelle traduction.
- Les pénalités de retard sont calculées par jour et par document, avec un plafond. Au-delà d'un seuil de pénalités impayées, l'adhérent ne peut plus emprunter.
- Exemplaire perdu : pénalité égale au prix de remplacement. Exemplaire abîmé : montant fixé par le bibliothécaire.

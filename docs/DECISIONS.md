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

## Hypothèses métier (prises le 1er décembre, implémentées et testées)
- Les réservations portent sur une **édition** : l'adhérent réserve « ce » document, pas n'importe quelle traduction.
- Les pénalités de retard sont calculées par jour et par document, avec un plafond. Au-delà d'un seuil de pénalités impayées, l'adhérent ne peut plus emprunter.
- Exemplaire perdu : pénalité égale au prix de remplacement. Exemplaire abîmé : montant fixé par le bibliothécaire.

---

## 2026-12-01 — Règles métier retenues (niveau 2)

Paramètres dans `config/services.yaml` (classe `LibraryPolicy`) :

| Règle | Valeur | Justification |
|---|---|---|
| Pénalité de retard | 1 DH / jour / document | Simple à expliquer au guichet. |
| Plafond par prêt | 30 DH | Un oubli ne doit pas coûter plus que le document. |
| Blocage | ≥ 50 DH impayés | Bloque prêts **et** réservations, sans bloquer les retours ni l'accès à l'espace adhérent. |
| Mise de côté | 7 jours | Voir question 3. |
| Le jour de l'échéance | encore à l'heure | Échéance fixée à 23:59:59 ; le retard se compte en jours calendaires. |

Formules de démonstration : Découverte (3 prêts, 14 j, 0 prolongation), Standard (5, 21 j, 1), Famille (10, 28 j, 2).

**Prêt refusé si** : abonnement expiré · blocage par pénalités · quota de la formule atteint · exemplaire absent du site du guichet · exemplaire non disponible · exemplaire mis de côté pour un autre adhérent.

**Prolongation refusée si** : prêt en retard · nombre maximal de prolongations atteint · **au moins une réservation en attente** sur l'édition (exigence de l'énoncé). La prolongation repart de l'échéance (et non d'aujourd'hui), pour ne pas récompenser une prolongation tardive.

**Réservation refusée si** : abonnement expiré · blocage · réservation active sur la même édition · document déjà en prêt chez l'adhérent · aucun exemplaire en circulation · nombre de réservations actives ≥ quota de prêts de la formule.

**Retour** : pénalité de retard calculée automatiquement → l'exemplaire va au 1er de la file (mise de côté si le site de retrait est celui du retour, sinon transfert) → sinon il rentre à son site propriétaire (transfert) ou redevient disponible.

**Invariant** : un exemplaire disponible ne coexiste jamais avec une réservation en attente sur la même édition. Une réservation prend immédiatement un exemplaire libre, et un exemplaire libéré sert immédiatement la file. Les données de démo sont vérifiées contre cet invariant (requête SQL dans l'historique de travail).

**Exemplaire « abîmé »** : il sort de la circulation (état `abime`) jusqu'à décision du bibliothécaire (réparation ou retrait). Les réservations restent servies par les autres exemplaires.

**Expiration des mises de côté** : bouton « Expirer les mises de côté échues » dans le back-office. En production, la même méthode serait appelée par une tâche planifiée (cron + commande Symfony).

## 2026-12-01 — Choix techniques

- **États des exemplaires non modifiables en CRUD.** Le champ « état » est en lecture seule dans le back-office. Les prêts, réservations et transferts ne se créent pas en CRUD libre : tout passe par les services (banque de prêt, actions métier en POST avec confirmation). Sinon EasyAdmin permettrait de contourner les règles.
- **Concurrence** : verrou pessimiste sur l'exemplaire (prêt, retour) et sur l'édition (réservation), dans une transaction. Deux guichets ne peuvent pas prêter le même exemplaire, et l'ordre de la file reste juste.
- **`App\Service\Transaction` plutôt que `EntityManager::wrapInTransaction()`.** Cette méthode ferme l'EntityManager à la moindre exception. Un refus métier est un cas normal : au guichet, un code-barres refusé ne doit pas faire échouer les suivants. Bug détecté par un test le 1er décembre, puis corrigé.
- **Statistiques en SQL agrégé** (DBAL) plutôt qu'en hydratant des milliers d'entités.
- **Taux de rotation** = prêts sur 12 mois ÷ exemplaires en circulation, par type de document.
- **Tests sur une vraie base MySQL** (pas SQLite), parce que les verrous `FOR UPDATE` et les types diffèrent. Chaque test tourne dans une transaction annulée (DAMA) avec une horloge figée (`MockClock`), ce qui rend les tests de délais déterministes.

## 2026-12-01 — Open Library (niveau 4)

- API utilisée : `GET /api/books?bibkeys=ISBN:…&format=json&jscmd=data`. **Un seul appel HTTP par lot de 20 ISBN**, ce qui reste respectueux du service gratuit. Un `User-Agent` explicite est envoyé, comme Open Library le demande.
- Les ISBN sont validés (clé de contrôle) et stockés en **ISBN-13**. Un ISBN-10 saisi est converti.
- **Même œuvre** : un ISBN importé dont le titre et un auteur correspondent à une œuvre existante devient une nouvelle édition de cette œuvre (cohérent avec la question 1).
- Les auteurs Open Library sont rapprochés par clé Open Library (`OL…A`), puis par nom, pour éviter les doublons de contributeurs.
- Open Library indisponible : message clair, et la saisie manuelle reste possible.
- Une valeur **absente** d'Open Library n'est jamais proposée comme « écart » : on ne propose pas d'effacer une donnée du catalogue.

## 2026-12-01 — Incident et garde-fou

Le premier lancement de PHPUnit s'est exécuté en environnement `dev`, parce que la variable `APP_ENV=dev` exportée par Docker était prioritaire. Le trait `ResetDatabase` a vidé la base de développement. Données de démo rechargées en une commande (`app:demo:load-if-empty`). Deux corrections : `phpunit.dist.xml` force aussi `<env APP_ENV=test>`, et `tests/bootstrap.php` refuse de démarrer hors environnement `test`.

## Ce que je ferais ensuite
- Commande planifiée pour expirer les mises de côté et envoyer des rappels (retards, document disponible) par email (Symfony Mailer + Messenger).
- Paiement des pénalités en ligne, et historique d'encaissement par bibliothécaire.
- Inventaire par lot (douchette), retrait d'exemplaires abîmés.
- Recherche plein texte (index FULLTEXT MySQL ou Meilisearch).

## 2026-12-01 (soir) — Robustesse des saisies

Le candidat a trouvé une erreur 400 en testant le site : `/?q=antigone&site=`. Sous Symfony 7, `InputBag::getInt()` rejette une chaîne vide, et le formulaire de recherche envoie `site=` quand « Tous les sites » est choisi. J'ai ensuite passé en revue tous les champs, avec des tests de saisies limites (vides, tableaux `q[]=`, jokers SQL, HTML, 5 000 caractères, montants négatifs). Trois autres défauts sont apparus :

| Défaut | Correction |
|---|---|
| Import ISBN : année ou nombre de pages laissés vides → 400 | Lecture tolérante `App\Http\Param` |
| Guichet : réservation avec un ISBN vide → `findOneBy(['isbn' => null])` réservait un DVD au hasard | ISBN vide refusé (« Édition introuvable ») |
| Guichet : dégradation « 12,50 » lue 12 DH, « -5 » ignoré en silence | Analyse du montant (virgule acceptée, négatif refusé, plafond de 10 000 DH) |
| Les 10 formulaires CRUD soumis vides → 500 | Un champ vidé arrive à `null` dans un setter typé non nullable, ce qui lève une `TypeError` avant la validation. Setters tolérants à `null`, contraintes `NotNull` et `Positive` ajoutées. |

**Règle retenue** : un filtre invalide est ignoré, et non signalé (catalogue public). Un champ de formulaire invalide produit un message de validation (HTTP 422), jamais une erreur serveur. Ces cas sont couverts par `CatalogInputTest`, `BackOfficeFormsTest` et `AdminCrudFormsTest`.

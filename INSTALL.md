# Installation

## Prérequis

| Outil | Version | Vérifier avec |
|---|---|---|
| Docker Desktop (Windows / macOS) ou Docker Engine + plugin Compose (Linux) | Docker 24+, Compose v2 | `docker compose version` |
| Git | toute version récente | `git --version` |
| Ports libres | **8080** (application) et **3307** (MySQL) | — |

Rien d'autre n'est nécessaire : PHP, Composer, Nginx et MySQL tournent dans les conteneurs.

## Installation en une commande

```bash
git clone https://github.com/mizolah123/-emc-mediatheque-.git emc-mediatheque
cd emc-mediatheque
docker compose up -d --build
```

Au **premier** démarrage, le conteneur `php` enchaîne automatiquement :
1. l'installation des dépendances Composer ;
2. l'attente de MySQL ;
3. les migrations Doctrine ;
4. le chargement des données de démonstration, **seulement si la base est vide** ;
5. l'installation des assets et le préchauffage du cache.

Comptez 3 à 6 minutes la première fois, selon la connexion. Pour suivre l'avancement :

```bash
docker compose logs -f php
```

L'application est prête quand le journal affiche :

```
[entrypoint] Application prête sur http://localhost:8080
NOTICE: ready to handle connections
```

Ouvrez ensuite **http://localhost:8080**.

## Comptes de démonstration

| Rôle | Email | Mot de passe | Accès |
|---|---|---|---|
| Administrateur | `admin@mediatheque.test` | `admin123` | Back-office complet, y compris formules, sites et comptes |
| Bibliothécaire | `biblio@mediatheque.test` | `biblio123` | Back-office : catalogue, adhérents, banque de prêt, import Open Library, statistiques |
| Adhérent | `adherent@mediatheque.test` | `adherent123` | Catalogue, réservation, espace adhérent (2 prêts dont 1 en retard, 1 pénalité) |

Les 149 autres adhérents générés ont le mot de passe `password`. Leur email est visible dans le back-office.

## Parcours de démonstration (5 minutes)

1. **Catalogue public** (`/`) : cherchez « camus », « Ben Jelloun » ou « Astérix », puis filtrez par type ou par disponibilité dans un site.
2. **Adhérent** : connectez-vous, ouvrez une œuvre et réservez-la avec un retrait dans l'autre site. Dans « Mon espace », vous voyez la réservation en transit, vos prêts (l'un est en retard, donc la prolongation est refusée) et vos pénalités.
3. **Bibliothécaire** :
   - Tableau de bord : taux de rotation, documents les plus empruntés et jamais empruntés.
   - **Banque de prêt** : saisissez la carte `C000001`, faites un prêt ou un retour par code-barres. Un retour sert automatiquement le premier réservant.
   - **Transferts** : réceptionnez un exemplaire en transit, ce qui le met de côté pour son réservant.
   - **Import Open Library** : ISBN `9780140328721` à l'unité, ou un lot (essayez d'y glisser un ISBN invalide et un ISBN déjà présent).
4. **Administrateur** : formules d'abonnement, sites, comptes du personnel.

## Commandes utiles

```bash
# Lancer les tests (base MySQL dédiée « mediatheque_test », créée automatiquement)
docker compose exec -u www-data php php bin/phpunit

# Réinitialiser les données de démonstration
docker compose exec -u www-data php php bin/console doctrine:fixtures:load --no-interaction

# Console Symfony (toujours avec -u www-data, pour garder le cache accessible à PHP-FPM)
docker compose exec -u www-data php php bin/console <commande>

# Arrêter / tout supprimer (y compris la base)
docker compose down
docker compose down -v
```

## Configuration

Les valeurs par défaut conviennent à une démonstration. Pour les changer, copiez `.env.example` en `.env.local` (lu par Symfony) ou exportez les variables avant `docker compose up` :

| Variable | Défaut | Rôle |
|---|---|---|
| `HTTP_PORT` | `8080` | Port de l'application |
| `MYSQL_PORT` | `3307` | Port MySQL exposé sur l'hôte |
| `MYSQL_DATABASE` / `MYSQL_USER` / `MYSQL_PASSWORD` / `MYSQL_ROOT_PASSWORD` | `mediatheque` / `app` / `app` / `root` | Identifiants MySQL (développement uniquement) |
| `LOAD_DEMO_DATA` | `1` | `0` pour démarrer sur une base vide |

Les règles métier (pénalité par jour, plafond, durée de mise de côté, seuil de blocage) sont dans `config/services.yaml`.

## Dépannage

| Symptôme | Cause probable | Solution |
|---|---|---|
| `Bind for 0.0.0.0:8080 failed: port is already allocated` | Port occupé | `HTTP_PORT=8081 docker compose up -d` (idem `MYSQL_PORT`) |
| `502 Bad Gateway` juste après le démarrage | PHP n'a pas fini son initialisation (Composer, fixtures) | Patienter, et suivre `docker compose logs -f php` |
| `[entrypoint] MySQL injoignable après 2 minutes` | MySQL lent à démarrer (premier lancement, machine chargée) | `docker compose restart php` |
| Erreur de cache ou `Permission denied` dans `var/` | Une commande a été lancée en root | `docker compose exec php chown -R www-data:www-data var` |
| Sous Windows : `exec /usr/local/bin/app-entrypoint: no such file or directory` | Fin de ligne CRLF | Le Dockerfile corrige déjà ce cas. Sinon : `git config core.autocrlf input`, puis cloner à nouveau. |
| Couvertures Open Library absentes | Pas d'accès Internet depuis le navigateur | Sans impact fonctionnel : une icône remplace la couverture. |
| Import Open Library : « Open Library ne répond pas » | API indisponible ou hors ligne | Réessayer plus tard. La saisie manuelle reste possible. |
| Données incohérentes après des essais | — | Recharger les fixtures (commande ci-dessus) |

## Installation testée sur machine propre

Procédure suivie le 1er décembre 2026 : clone dans un dossier vide, **sans volumes Docker existants** (projet Compose et ports différents), puis `docker compose up -d --build`. Résultat : application accessible, données de démo chargées, 60 tests au vert.

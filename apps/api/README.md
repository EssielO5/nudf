# apps/api - Backend Nùdutin

Backend Laravel 12 de la plateforme Nùdutin (découverte géolocalisée de restaurants, consultation de menus, commande en ligne, vitrine restaurateur, analytics).

**Stack :** Laravel 12 · PHP 8.4 (ADR-008) · PostgreSQL 16 + PostGIS · Redis 7 · Sanctum · Spatie (Permission, MediaLibrary, QueryBuilder, ActivityLog) · FedaPay. Pusher est configuré pour le broadcasting mais non consommé par l'interface actuelle ; Cloudinary est prévu ; Sentry n'est pas retenu au lancement (ADR-021).

## Pré-requis

| Outil | Version | Vérification |
|---|---|---|
| PHP | 8.4 (ADR-008 ; 8.4.25 vérifié en local) | `php -v` |
| Composer | 2.x | `composer --version` |
| PostgreSQL | 16 + extension PostGIS | `psql -c "SELECT postgis_version();"` |
| Redis | 7+ | `redis-cli ping` |

Node n'est **pas** requis pour l'API (pure JSON - le reliquat `package.json`/Vite du
squelette Laravel est supprimé au lot 0-B, cf. ADR-003).

L'environnement local (PostGIS, Redis, mailhog) est fourni par le `docker-compose.yml` à la racine du monorepo.

## Démarrage rapide

```bash
# 1. Variables d'environnement
cp .env.example .env             # CLI hors Docker : DB_HOST/REDIS_HOST/MAIL_HOST → 127.0.0.1
php artisan key:generate

# 2. Démarrer la stack locale (PostGIS + Redis + mailhog)
docker compose up -d

# 3. Dépendances PHP
composer install

# 4. Base de données (validation runtime lot 0-C)
php artisan migrate                # SANS fresh
php artisan db:seed

# 5. Serveur de dev
php artisan serve
```

L'API est alors servie sur `http://localhost:8000`.

## Architecture interne

| Couche | Rôle | Référence |
|---|---|---|
| `app/Http/Controllers/Api/V1/` | Endpoints REST versionnés | ADR-005 §3, `docs/annexes/endpoints-v1.md` |
| `app/Http/Requests/` | Validation Form Request (entrée) | - |
| `app/Http/Resources/` | Sérialisation JSON (sortie) | - |
| `app/Models/` | 4 modèles actifs : `User`, `Restaurant`, `Category`, `Dish` | ADR-004 |
| `app/MagicLink/` + `app/Mail/` | Lien magique restaurateur et relances | ADR-010 |
| `routes/api.php` | Routes `/api/v1/*` | ADR-005 §3 |
| `database/migrations/` | Tables actives et tables de roadmap (source unique) | ADR-004 |
| `database/seeders/` | Données de démonstration Cotonou | - |
| `config/` | Configuration par environnement | - |
| `tests/Feature/` + `tests/Unit/` | Tests PHPUnit des endpoints et parcours (≥ 80 % visés) | ADR-007 §2 |

## Conventions

- **Code style :** `vendor/bin/pint` (PSR-12).
- **Tests :** `vendor/bin/phpunit` (PHPUnit 11, base `nudutin_test` - à créer une fois, cf. `AGENTS.md`).
- **Pas de Blade, pas de Livewire** : API pure retournant du JSON (ADR-003).
- **Pas de table de tracking géoloc** : `?lat=&lng=` uniquement (ADR-002, privacy by design).
- **Sécurité :** Argon2id pour les mots de passe, rate limiting sur `/auth/*` (ADR-007, ADR-007a).
- **RGPD :** aucune coordonnée utilisateur persistée, aucune PII dans les logs. L'anonymisation et la purge seront livrées avec l'observabilité (ADR-021).

## Variables d'environnement

Toutes les variables sont documentées dans `.env.example`, regroupées par section :
- App (locale, debug, clé)
- Base de données (Postgres + PostGIS)
- Redis
- Mail (mailhog en local)
- Pusher (broadcasting configuré, non consommé)
- Cloudinary (stockage images, prévu au déploiement)
- Disque privé `media` + URL signée (photos locales, ticket #63), quota de
  300 Mo par restaurant et commandes `media:resign` / `media:prune`
- Sentry (variables présentes, package non installé au lancement - ADR-021)
- FedaPay (paiement, sandbox par défaut)

## Liens projet

- Vision produit : [`README.md`](../../README.md) + [`ADR-001`](../../DECISIONS/ADR-001-nudf-cadrage.md)
- Suivi : GitHub Issues/Projects (source unique depuis le lot 0-E)
- Décisions d'architecture : [`DECISIONS/`](../../DECISIONS/) - ADR-003 à ADR-022
- Annexes techniques : [`docs/annexes/`](../../docs/annexes/) - endpoints, codes d'erreur, mitigations OWASP
- Conventions agents : [`AGENTS.md`](../../AGENTS.md) (remplace `CONTRIBUTING.md` et la charte, cf. ADR-009)
- Licence : [`LICENSE`](../../LICENSE) (propriétaire stricte - © 2026 Nùdutin)

## Licence

© 2026 Nùdutin - Tous droits réservés. Licence propriétaire stricte. Voir [`LICENSE`](../../LICENSE).

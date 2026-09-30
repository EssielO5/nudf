# apps/api — Backend Nùdutin

Backend Laravel 12 de la plateforme Nùdutin (découverte géolocalisée de restaurants, consultation de menus, commande en ligne, vitrine restaurateur, analytics).

**Stack :** Laravel 12 · PHP 8.4 (ADR-008) · PostgreSQL 16 + PostGIS · Redis 7 · Sanctum · Spatie (Permission, MediaLibrary, QueryBuilder, ActivityLog) · Pusher Channels · Cloudinary · FedaPay · Sentry.

## Pré-requis

| Outil | Version | Vérification |
|---|---|---|
| PHP | 8.4 (ADR-008 ; 8.4.25 vérifié en local) | `php -v` |
| Composer | 2.x | `composer --version` |
| PostgreSQL | 16 + extension PostGIS | `psql -c "SELECT postgis_version();"` |
| Redis | 7+ | `redis-cli ping` |

Node n'est **pas** requis pour l'API (pure JSON — le reliquat `package.json`/Vite du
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
| `app/Http/Requests/` | Validation Form Request (entrée) | — |
| `app/Http/Resources/` | Sérialisation JSON (sortie) | — |
| `app/Models/` | 12 modèles Eloquent | ADR-004, `docs/annexes/schema-v1.sql` |
| `app/Policies/` | Autorisation par ressource | ADR-007a §3 |
| `app/Events/` + `app/Listeners/` | Broadcast Pusher | ADR-005 §6 |
| `routes/api.php` | Routes `/api/v1/*` | ADR-005 §3 |
| `database/migrations/` | Schéma DB (réplique exacte de `docs/annexes/schema-v1.sql`) | ADR-004 |
| `config/` | Configuration par environnement | — |
| `tests/Feature/` + `tests/Unit/` | Tests PHPUnit (≥ 80 % couverture cible) | ADR-007 §2 |

## Conventions

- **Code style :** `vendor/bin/pint` (PSR-12).
- **Tests :** `php artisan test` (PHPUnit 11, base `nudutin_test` — à créer une fois, cf. `AGENTS.md`).
- **Pas de Blade, pas de Livewire** : API pure retournant du JSON (ADR-003).
- **Pas de table de tracking géoloc** : `?lat=&lng=` uniquement (ADR-002, privacy by design).
- **Sécurité :** Argon2id pour les mots de passe, rate limiting sur `/auth/*`, masquage PII Sentry (ADR-007, ADR-007a, ADR-007b).
- **RGPD :** mécanisme d'anonymisation via `php artisan db:seed --class=AnonymizeCommand` (cf. ADR-002 §3, ADR-004 §5).

## Variables d'environnement

Toutes les variables sont documentées dans `.env.example`, regroupées par section :
- App (locale, debug, clé)
- Base de données (Postgres + PostGIS)
- Redis
- Mail (mailhog en local)
- Pusher (broadcasting temps réel)
- Cloudinary (stockage images)
- Sentry (PII masquée)
- FedaPay (paiement, sandbox par défaut)

## Liens projet

- Vision produit : [`README.md`](../../README.md) + [`ADR-001`](../../DECISIONS/ADR-001-nudf-cadrage.md)
- Suivi : GitHub Issues/Projects (lot 0-E ; `TASKS.md` gelé en attendant)
- Décisions d'architecture : [`DECISIONS/`](../../DECISIONS/) — ADR-003 à ADR-009
- Annexes techniques : [`docs/annexes/`](../../docs/annexes/) — endpoints, codes d'erreur, mitigations OWASP
- Conventions agents : [`AGENTS.md`](../../AGENTS.md) (remplace `CONTRIBUTING.md` et la charte, cf. ADR-009)
- Licence : [`LICENSE`](../../LICENSE) (propriétaire stricte — © 2026 Nùdutin)

## Licence

© 2026 Nùdutin — Tous droits réservés. Licence propriétaire stricte. Voir [`LICENSE`](../../LICENSE).

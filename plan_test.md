# Plan d'exécution Nùdutin - P0 → P1 → P2

> **Statut : plan historique. Les phases 0 à 2 sont livrées (MVP local
> `v0.4.0-mvp-local`) ; la suite vit dans GitHub Issues (#45 et suivantes).
> Les étapes ci-dessous restent un journal d'exécution, pas l'état courant.**
> Créé : 2026-09-30. Propriétaire : Russ.
> Document de référence : `analyse_russ_v1.md` (audit + recherches + directives).
>
> **Mise à jour 2026-11-22** : le MVP local est livré et tagué
> `v0.4.0-mvp-local`. Le chantier **MVP transactionnel** est cadré par
> ADR-017 à ADR-022 (comptes, back-office, panier, commande, paiement,
> abonnement, observabilité, sécurité). Les phases 0 à 2 ci-dessous restent
> l'historique. Les nouveaux lots seront créés dans GitHub Issues après la
> spec et les tickets.

## Décisions actées (2026-09-30)

1. **Turbo conservé** → ajouter un `package.json` racine avec `turbo` en devDependency.
2. **`apps/api/package.json` supprimé** (reliquat Vite/Tailwind du squelette Laravel, contraire à « API pure » d'ADR-003).
3. **Suivi de tâches sur GitHub Issues/Projects** ; `TASKS.md` supprimé après import.
4. **Modèle éco v1 : abonnement, zéro commission** (pas de prise sur les commandes).
5. **Priorité produit : découverte + fraîcheur des menus** (pas commande/paiement d'abord).

---

## Phase 0 - Assainissement (aucune feature avant sa fin)

### Étape 0.1 - Créer `analyse_russ_v1.md` - FAIT

Contenu : audit des incohérences (preuves `fichier:ligne`), décisions actées,
enseignements externes, veille concurrentielle, projets open source à piller,
directives inspirées des recherches, décisions à trancher plus tard, sources.

### Étape 0.2 - `.gitignore` : ignorer `examples/`

- Fichier : `.gitignore` → ajouter un bloc `# ----- Dépôts d'étude (non versionnés) -----` avec `examples/`.
- Contexte : le dossier contient 4 clones avec leurs `.git` imbriqués
  (`coopcycle-web`, `openorder`, `restaurants`, `TastyIgniter`) - sans ignore,
  git tenterait de les traiter comme sous-modules.
- Vérification : `git status --short` ne doit plus afficher `?? examples/`.

### Étape 0.3 - ADR-009 « Simplification documentaire & suivi GitHub Issues »

- Créer `DECISIONS/ADR-009-simplification-gouvernance.md` (les ADR sont immuables,
  on n'édite jamais ADR-000/000c).
- Le nouvel ADR acte :
  - les suppressions/fusions de l'étape 0.4 ;
  - la création d'`AGENTS.md` comme point d'entrée des agents ;
  - GitHub Issues/Projects comme source unique des tâches ;
  - l'allègement du cérémonial AICP/APC local (la rigueur reste : ADR + CHANGELOG + CI).

### Étape 0.4 - Nettoyage docs (dans cet ordre, après ADR-009)

| Fichier | Action | Raison |
|---|---|---|
| `README.md` | Réécrire | état réel, quickstart exact, liens utiles |
| `ARCHITECTURE.md` | Réécrire (garder le diagramme) | + section « données et évolution » |
| `DECISIONS/*.md` | Garder | mémoire immuable |
| `CHANGELOG.md` | Garder | on arrête d'y dupliquer les statuts de tâches |
| `LICENSE` | Garder | - |
| `AGENTS.md` | **Créer** (voir 0.5) | contexte agent IA |
| `analyse_russ_v1.md` | **Créé** (voir 0.1) | audit + recherches |
| `PROJECT_CONTEXT.md` | Supprimer après report de la vision dans README/ADR | redondant avec ADR-001 |
| `PROJECT_STATUS.md` | Supprimer | remplacé par GitHub Projects |
| `TASKS.md` | Supprimer après import des issues (voir 0.9) | doublons T-018, statuts faux |
| `CONTRIBUTING.md` | Supprimer après fusion dans AGENTS.md | redondant |
| `CODE_OF_CONDUCT.md` | Supprimer | projet privé/propriétaire, pas de contributeurs externes |
| `docs/README.md` | Supprimer | index inutile après réduction |
| `docs/standards/software-engineering-principles.md` | Supprimer après fusion des principes dans AGENTS.md | doctrine utile mais mal placée |
| `docs/annexes/schema-v1.sql` | Supprimer après validation DB (0.7) | doublon des migrations (source unique) |
| `docs/annexes/adr-divergences-locales.md` | Supprimer après 0.7/0.8 | divergences résolues ou arbitrées |
| `docs/annexes/endpoints-v1.md` | Garder | contrat API |
| `docs/annexes/error-codes.md` | Garder | contrat API |
| `docs/annexes/owasp-mitigations-v1.md` | Garder | contrat sécurité |
| `docs/annexes/README.md` | Réécrire (index des 3 annexes restantes) | - |
| `packages/eslint-config/` | Supprimer | dossier vide, inutilisé |
| `packages/shared-types/` | Garder | servira en Phase 1 |
| `apps/api/README.md`, `apps/web/README.md` | Garder et mettre à jour | setup local par app |
| `.ai/` | Ne pas recréer (reste gitignoré) | remplacé par AGENTS.md |

Résultat visé : ~8 documents suivis au lieu de 20+, sans perte d'information
(les renvois vers `.ai/` disparaissent avec CONTRIBUTING).

### Étape 0.5 - Créer `AGENTS.md`

Sections :
1. Carte du repo (où est quoi : `apps/web`, `apps/api`, `packages/`, `docs/annexes/`, `DECISIONS/`).
2. Commandes exactes : `pnpm install`, `docker compose up -d`, `composer install`,
   `php artisan migrate --seed`, `vendor/bin/phpunit`, `vendor/bin/pint`,
   `pnpm --filter web lint`, `pnpm --filter web typecheck`, `pnpm build`.
3. Conventions : PHP 8.4, Laravel Pint, ESLint, TypeScript strict,
   Conventional Commits, branches `feat|fix|docs|chore/<ticket>-<slug>`.
4. Où vivent les décisions (ADR, immuables) et les tâches (GitHub Issues).
5. Definition of Done : tests ajoutés/mis à jour, CI verte, doc/ADR mise à jour si besoin.
6. Pièges connus (renvoi vers `analyse_russ_v1.md` §1).

### Étape 0.6 - Build & CI

1. Créer `package.json` racine :
   - `private: true`, `name: "nudf"`,
   - `packageManager: "pnpm@<version locale réelle>"`,
   - `devDependencies: { "turbo": "^2" }`,
   - scripts : `build` → `turbo run build`, `lint` → `turbo run lint`,
     `test` → `turbo run test`, `dev` → `turbo run dev`.
2. `pnpm-workspace.yaml` : supprimer le champ invalide `allowBuilds` (placeholder
   commité) ; si pnpm l'exige, utiliser `onlyBuiltDependencies: [esbuild, unrs-resolver]`.
3. Supprimer `apps/api/package.json`, `apps/api/vite.config.js` et le dossier
   `apps/api/resources/` s'il ne sert plus (API pure, ADR-003) ;
   à `apps/web`, rien à changer (son `package.json` est sain).
4. `pnpm install` → committer le lockfile régénéré.
5. CI (`.github/workflows/ci.yml`) :
   - déclencheurs : `pull_request` + `workflow_dispatch` uniquement
     (retirer `push` sur main/develop → économie de minutes Actions sur repo privé) ;
   - version pnpm alignée sur `packageManager` (corepack) ;
   - remplacer `pnpm turbo run build` par `pnpm build` (script racine).
   - Garder les 4 jobs : `lint`, `test-api` (migrate + PHPUnit), `build`, `audit`.
6. **Acceptation** : `pnpm build` passe en local ; premier run CI vert sur une PR de test.

### Étape 0.7 - Base de données réellement exécutable

1. Prérequis outils (voir 0.10) : `php`, `composer`, `pnpm` doivent exister dans le shell.
2. Recréer à blanc et migrer :
   ```powershell
   docker compose down -v
   docker compose up -d
   docker compose ps                  # postgres healthy
   cd apps/api
   cp .env.example .env
   composer install
   php artisan key:generate
   php artisan migrate                # SANS fresh (consigne existante)
   php artisan db:seed
   ```
3. Corriger au fil de l'eau (problèmes déjà identifiés) :
   - `2026_08_11_000002_create_restaurants_table.php` : remplacer
     `AddGeometryColumn(...)` (qui crée `geometry`) par une colonne
     `geography(Point,4326)` + index GiST, conformément à ADR-004 et
     `docs/annexes/schema-v1.sql:120` ; `RestaurantSeeder` : `ST_GeogFromText`.
   - Supprimer `restaurants.subscription_plan` (doublon non prévu par ADR-004
     de `subscriptions.plan`) et ajuster `RestaurantSeeder`.
   - Vérifier `opening_hours` JSONB (insérer un objet JSON, pas une chaîne) et
     les méthodes `down()` des migrations.
4. Ajouter un test Feature « migrate + seed + `SELECT postgis_version()` +
   une requête `ST_DWithin` ».
5. **Acceptation** : `migrate --seed` vert sur volume vierge + test vert ;
   ensuite seulement, supprimer `schema-v1.sql` et `adr-divergences-locales.md`.

### Étape 0.8 - Sécurité & versions

- Créer `apps/api/config/hashing.php` (driver `argon2id`, paramètres mémoire/coût
  selon ADR-007a) + `HASH_DRIVER=argon2id` dans `.env.example`
  (aujourd'hui : bcrypt par défaut via `Hash::make`, non conforme).
- Créer `apps/api/config/cors.php` lisant `CORS_ALLOWED_ORIGINS`,
  sinon retirer la variable et corriger le commentaire de
  `apps/api/bootstrap/app.php:37` (fichier inexistant actuellement).
- PHP 8.4 partout : `.php-version` racine → `8.4`, créer
  `apps/api/.php-version` → `8.4`, `composer.json` → `php: ^8.4`,
  `name: nudutin/api`, `license: proprietary`.
- Node : `.nvmrc` et CI sur la même version (22 LTS recommandé) ;
  à défaut, documenter l'écart réel.

### Étape 0.9 - Suivi GitHub Issues

- `gh` n'est pas installé dans le shell d'exécution → soit
  `winget install GitHub.cli` + `gh auth login` (action propriétaire),
  soit création manuelle via l'interface.
- Créer les labels (`P0..P3`, `api`, `web`, `infra`, `docs`, `data`)
  et les milestones (`P0`, `P1`, `P2`).
- Importer T-025..T-040 depuis `TASKS.md` (chacune avec ses critères
  d'acceptation), créer aussi une issue « Activer Issues + Projects ».
- Puis supprimer `TASKS.md`.
- Activer Issues + Projects sur le dépôt distant (interface GitHub).

### Étape 0.10 - Vérifier les outils locaux

- Constat du 2026-09-30 : dans le shell d'exécution, `git` et `docker` OK,
  mais `php`, `composer`, `pnpm` introuvables (`node` v24 présent).
- Avant toute exécution : vérifier/réparer le PATH (ou réinstaller),
  sinon les étapes 0.6/0.7 sont impossibles.

---

## Phase 1 - Première tranche verticale (MVP Cotonou)

**Périmètre** : visiteur → géoloc → liste des restos proches → fiche + menu.
Pas d'auth client, pas de panier, pas de paiement.

Backend (`apps/api`) :
- 4 modèles seulement : `User`, `Restaurant`, `Category`, `Dish`
  (relations, casts `opening_hours` JSONB / `location` geography,
  API Resources, Policies minimales).
- Routes publiques :
  - `GET /api/v1/restaurants?lat&lng&radius&cuisine` - validation Form Request,
    `ST_DWithin` + tri distance KNN (`<->`), pagination Spatie QueryBuilder ;
  - `GET /api/v1/restaurants/{slug}` ;
  - `GET /api/v1/restaurants/{slug}/menu` (structure `{ categories: [ {category, dishes} ] }`).
- Seeders réalistes Cotonou (10-15 restos, menus crédibles en FCFA).
- `packages/shared-types` : types TS des réponses API + schémas Zod partagés
  (base réutilisable par une future app mobile).

Web (`apps/web`) :
- Accueil avec demande de géoloc + fallback saisie ville/quartier
  (conforme ADR-002 : coordonnées jamais persistées).
- Liste avec tri distance, filtres cuisine/prix ; fiche resto + menu groupé,
  badge « menu à jour » ; i18n `fr` uniquement.
- États loading/empty/error soignés ; OG tags (fiche partageable WhatsApp -
  outil anti cold-start côté restaurateur).

Tests : Feature par endpoint (géoloc, filtres, 404, pagination) + 1 E2E
Playwright (géoloc → fiche → menu). Lighthouse ≥ 90 mobile.
**Acceptation** : parcours complet en local et en preview, CI verte.

## Phase 2 - Différenciation « fraîcheur des menus »

- Migration `restaurants.menu_updated_at` via **ADR-010** (ADR-004 immuable) ;
  badge public « vérifié il y a X jours » + filtre « menus à jour ».
- Outil restaurateur minimal : lien magique mobile-first
  (« menu vérifié aujourd'hui », toggle disponibilité d'un plat) ;
  bot WhatsApp en étape suivante.
- Job planifié de relance J+7/J+14 + mini-stats restaurateur (vues fiche, clics).
- ADR à écrire : livraison hors-scope v1 ; abonnement zéro commission ;
  admin / i18n `en` / paiement hors-scope v1.

## Stratégie données long terme

- Garder les 12 migrations existantes comme contrat de roadmap, mais
  **n'implémenter les modèles qu'au besoin** ; documenter dans
  `ARCHITECTURE.md` la liste « active v1 / dormante ».
- Règles d'évolution : migrations additives uniquement (jamais modifier une
  migration déjà appliquée), index sur chaque FK, timestamps + soft delete
  partout, montants en centimes, tout changement structurel = nouvel ADR.
- Générer les types de `packages/shared-types` depuis l'API
  (ex. `dedoc/scramble` pour un OpenAPI Laravel) → une seule vérité de contrat
  pour web, futurs packages et mobile.

## Actions restant au propriétaire

1. Régler le PATH / installer `php`, `composer`, `pnpm` (et éventuellement `gh`).
2. Activer Issues + Projects sur le dépôt GitHub distant.
3. Fournir les secrets à partir de la Phase 2 seulement
   (Pusher, Cloudinary, Sentry, FedaPay) - inutiles avant.

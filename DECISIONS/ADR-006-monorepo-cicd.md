```
Version      : 1.0
Auteur       : Propriétaire (décision), Claude (miniMax-M3) (intégration)
Date         : 2026-07-30
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : Brief propriétaire — Phase 1 — Fondation technique
Promotion   : BROUILLON (2026-07-28) → REVIEW (2026-07-30) → Accepté (2026-07-30)
```

# ADR-006 — Monorepo, outillage et CI/CD du projet `nudf`

## Titre
**Structure monorepo Turborepo, Docker, GitHub Actions et stratégie de déploiement pour la v1.**

## Contexte
ADR-003 fixe la stack, ADR-004 les données, ADR-005 l'API. Il reste à figer l'**organisation des sources** (où vit le code, comment il est partagé, comment il est déployé) pour passer de zéro à un dépôt fonctionnel reproductible.

## Décision

### 1. Outils d'orchestration
- **pnpm workspaces** + **Turborepo** (`turbo.json`) — builds et caches incrémentaux.
- Workspaces :
  - `apps/web` — Next.js 14
  - `apps/api` — Laravel 12
  - `packages/shared-types` — types TS générés depuis les Form Requests Laravel
  - `packages/eslint-config` — config ESLint partagée

### 2. Structure du dépôt
```
nudutin/
├── apps/
│   ├── web/                # Next.js (cf. ADR-003 §Frontend)
│   └── api/                # Laravel 12 (cf. ADR-003 §Backend)
├── packages/
│   ├── shared-types/
│   └── eslint-config/
├── docs/annexes/           # annexes ADR (hors limite de taille)
├── .github/workflows/      # CI/CD
├── docker-compose.yml      # environnement local dev
├── pnpm-workspace.yaml
├── turbo.json
└── README.md
```

### 3. Conventions Git
- **Conventional Commits** (format : `<type>(<scope>): <sujet>`).
- Branches : `feat/<id>-<slug>` · `fix/<id>-<slug>` · `chore/<id>-<slug>` · `docs/<id>-<slug>` · `refactor/<id>-<slug>`.
- PR obligatoire pour `merge` sur `main`.
- **Squash and merge** uniquement.
- Pas de push direct sur `main`.

### 4. Environnements
- **local** : `docker-compose.yml` (Postgres + PostGIS + Redis) ; Laravel via `php artisan serve` ; Next.js via `pnpm dev`.
- **staging** : Render (API + Postgres + Redis) + Vercel preview (front).
- **production** : Render (API + Postgres + Redis) + Vercel prod (front) + Cloudinary + Pusher (cluster `eu`).

### 5. CI — GitHub Actions
Trois jobs obligatoires sur PR :

| Job | Déclencheur | Étapes |
|---|---|---|
| `lint` | Tout push/PR | ESLint, Prettier, Pint (Laravel) |
| `test` | Tout push/PR | Jest (frontend), PHPUnit Feature (backend), PostGIS en service |
| `build` | Tout push/PR | `turbo run build`, `composer install`, vérif typage TS strict |

### 6. CD — déploiement
- **PR ouverte** → déploiement preview (Vercel + Render preview services).
- **Merge sur `main`** → déploiement staging (auto) + production (manuel via `workflow_dispatch`).
- **Migrations DB** : exécutées par commande manuelle au déploiement, **avec confirmation** — pas de `php artisan migrate --force` en prod sans backup réussi.
- Variables d'env gérées par Render / Vercel ; aucune valeur d'env commitée (cf. ADR-007).

### 7. Conventions de code (rappel synthétique)
- Front : TS strict, `any` interdit, server-first, Tailwind uniquement, `react-hook-form` + Zod.
- Back : PHP 8.3 strict types, Form Requests pour validation, API Resources pour réponses, Policies pour autorisation, Services + Repositories, tests Feature pour chaque endpoint, zéro logique métier dans les controllers.

### 8. Code & propriété intellectuelle
- Aucune partie du code n'est commitée sans revue préalable.
- Toute dépendance est déclarée (`composer.json`, `package.json`).

## Conséquences
- **Positives** : un seul dépôt, un seul pipeline, types partagés entre client et serveur ; reproductibilité locale `docker-compose up`.
- **Négatives** : cohabitation Node (Vercel) et PHP (Render) — deux runtimes à coordonner via Turborepo.
- **Permanentes** : la structure `apps/*` + `packages/*` est **immuable** une fois Acceptée ; tout nouveau workspace ou renommage crée un nouvel ADR.

## Alternatives rejetées
- *Multi-repo (un par app)* — complique le partage de types ; multiplie les pipelines.
- *Nx à la place de Turborepo* — équivalent ; choix propriétaire tranché pour Turborepo.
- *GitLab CI / CircleCI* — GitHub Actions retenu pour proximité avec le code.
- *Déploiement automatique en prod sur merge* — refusé par le propriétaire (validation manuelle requise).

## Notes
- `T-005` (initialisation Git) sort de BACKLOG dès Acceptation de cet ADR.
- `T-007` (CI/CD) sort de BACKLOG et devient `READY` après Acceptation.
- La sécurité transversale (CSP, rotation des secrets, chiffrement, audit) est traitée par **ADR-007** — ne pas la disperser ici.

# AGENTS.md - Point d'entrée des agents (humains et IA)

> Source : ADR-009. Ce fichier remplace `CONTRIBUTING.md`, `.ai/AGENT_RULES.md`
> et `docs/standards/software-engineering-principles.md` (fusionnés ici le 2026-09-30, lot 0-A).
> En cas de conflit avec un ADR Accepté, **l'ADR prime**.
>
> **État au 2026-11-22** : MVP local tagué `v0.4.0-mvp-local` (découverte,
> fraîcheur, écran restaurateur). Chantier **MVP transactionnel** ouvert
> (ADR-017 à ADR-022) : comptes, back-office, panier, commande, paiement,
> abonnement et observabilité. **Aucun déploiement engagé.**

## 1. Carte du repo

```
nudf/                          Monorepo Turborepo + pnpm (ADR-006)
├── apps/web/                  Next.js 15.5 (App Router) + PWA - discovery + menus
├── apps/api/                  Laravel 12, API pure JSON (pas de Blade/Vite) - ADR-003
├── packages/shared-types/     Types TS + Zod du contrat API v1 (définitions manuelles, génération prévue)
├── docs/annexes/              Contrat technique : endpoints-v1, error-codes, owasp-mitigations-v1
├── docs/security-checklist.md Checklist sécurité opposable (ADR-022)
├── docs/research/             Recherches sourcées (paiements, hébergement, monitoring)
├── DECISIONS/                 ADR immuables (ne jamais éditer ; nouvel ADR en cas de revirement)
├── docker-compose.yml         Postgres 16 + PostGIS, Redis 7, mailhog (dev local)
├── plan_test.md               Plan historique d'exécution (phases 0 à 2 livrées)
└── analyse_russ_v1.md         Audit historique (§1 soldé) - ne décrit pas l'état courant
```

`examples/` (clones d'étude : CoopCycle, OpenOrder, restaurants, TastyIgniter) est
**non versionné** (cf. `.gitignore`) - s'en inspirer, ne jamais en importer tel quel
(licences tierces).

## 2. Commandes exactes

Versions locales vérifiées (lot 0-Z) : PHP 8.4 · Composer 2.10 (2.11.1 dans le
conteneur API depuis #43) · pnpm 12.8 · Node 24
(`.nvmrc`/CI = Node 20 LTS per ADR-006 ; local 24 = écart accepté - tranché lot 0-D).

```powershell
docker compose up -d                 # postgres:5432, redis:6379, mailhog:1025/8025
docker compose down                # arrêt (données conservées) ; down -v = reset à blanc
pnpm install                         # dépendances workspaces (depuis la racine)

cd apps/api
cp .env.example .env                 # CLI hors Docker : DB_HOST/REDIS_HOST/MAIL_HOST → 127.0.0.1
composer install
php artisan key:generate
php artisan migrate                  # SANS fresh (consigne projet)
php artisan db:seed
# Base de test (une fois) : docker compose exec postgres psql -U nudutin -d postgres -c "CREATE DATABASE nudutin_test;"
vendor/bin/phpunit                   # ou : php artisan test (base nudutin_test, cf. phpunit.xml)
# Depuis le conteneur, phpunit.xml fixe DB_HOST=127.0.0.1 : forcer l'hôte compose.
docker compose exec -e DB_HOST=postgres api vendor/bin/phpunit
vendor/bin/pint                      # CI : vendor/bin/pint --test (dry-run)
```

```powershell
pnpm --filter web dev                # Next.js :3000
pnpm --filter web lint               # ESLint, warnings interdits en CI
pnpm --filter web typecheck          # tsc --noEmit (src + e2e, cf. tsconfig.e2e.json)
pnpm --filter web build
```

```powershell
pnpm check:guardrails                # e2e : helper unique, URL API centralisée (audit manuel)
pnpm test:hooks                      # tests des scripts de garde (dont seuils, e2e et secrets)
pnpm check:secrets                   # scan des .env, clés et tokens commités
pnpm check:security                  # audits dépendances + scan de secrets
pnpm check:ci                        # gate local : lint, types, tests, garde-fous, sécurité
pnpm check:ci:full                   # gate complet, API incluse (Docker requis)
```

La CI GitHub est **manuelle** depuis le 2026-11-22 (`workflow_dispatch`
uniquement). Aucun déclenchement automatique, pour ne pas notifier le
propriétaire du dépôt. Le gate obligatoire est local : `pnpm check:ci` pour
le quotidien, `pnpm check:ci:full` avant de fusionner un lot quand Docker et
les serveurs sont disponibles.

E2E Playwright (`@playwright/test` 1.63.0 en devDependency) : API + web
allumés, puis depuis `apps/web` (navigateur = Edge installé via
`channel: msedge`, cf. `playwright.config.ts`) : `pnpm exec playwright test`.
Repli si pnpm est bloqué : `npx -y @playwright/test@1.63.0 test` avec
`NODE_PATH` vers le cache npx. **Hygiène obligatoire** : tuer tout occupant de
`:3000` avant (sinon un serveur zombie fausse les runs).

Lighthouse mobile (même prérequis serveurs, Edge via `CHROME_PATH`) :
`npx -y lighthouse@13.5.0 <url> --locale=fr-FR --output=json --quiet
--chrome-flags="--headless=new --no-sandbox"`.
Seuil Phase 1 : ≥ 90 (perf/a11y/best-practices/seo).

Scripts racine `pnpm build|lint|test|dev` (turbo, installé au lot 0-B).
Issues GitHub : `gh issue …` (labels `P0..P3`, `api|web|infra|docs|data` ; milestones `P0|P1|P2`) - lot 0-E.

## 3. Conventions

- **Stack** : PHP 8.4 + Laravel Pint (PSR-12) · TypeScript strict · ESLint · Conventional Commits.
- **Branches** : `feat|fix|docs|chore/<ticket>-<slug>` (ex. `feat/P1-12-menu-groupe`).
  Commits : `<type>(<scope>): <sujet>` + body si besoin.
- **`main` intouchable** (décision propriétaire 2026-10-01, absolue, tout le plan) :
  tout le travail se fait sur `russ_playground` ; ni push, ni PR, ni merge vers `main`.
  La CI GitHub est **manuelle** depuis le 2026-11-22 (`workflow_dispatch`
  uniquement, aucun déclenchement automatique). Le gate est local
  (`pnpm check:ci`), pour ne pas notifier le propriétaire du dépôt.
- **Sécurité obligatoire** (ADR-022, décision propriétaire 2026-11-22) :
  chaque spec et chaque ticket contient une section sécurité, lit
  `docs/security-checklist.md`, prévoit ses tests négatifs et passe une revue
  sécurité dédiée avant fusion. Un endpoint sans Policy, un webhook sans
  signature, un upload sans contrôle, un secret dans le code ou un test
  négatif manquant bloque. `pnpm check:security` et `pnpm check:ci` sont des
  gates, pas des options.
- **Commits séparés par lot** : chaque ticket peut commiter son périmètre
  dès qu'il est vert et cohérent ; la finition du lot a son propre commit.
  Les commits restent atomiques et organisés, sans regrouper des travaux
  indépendants ; revue requise avant fusion ; changement d'architecture = ADR préalable.
- **TDD, toujours** (décision propriétaire 2026-10-03) : test écrit AVANT le code,
  cycle rouge → vert → refactor ; toute spec/issue inclut ses critères de test ;
  aucun lot sans tests verts.
- **SDD = document du propriétaire, jamais de l'agent** (2026-10-03) : avant toute
  grosse tâche, exiger une spec claire (ADR, annexe, issue avec critères). Si elle
  manque, **rappeler au propriétaire de fournir le SDD et attendre** - ne jamais
  l'inventer à sa place.
- **Critères d'acceptation figés** (2026-11-05) : un seuil, un budget ou un
  critère de test ne change que par décision propriétaire datée dans le plan
  ou un ADR, citée au commit (`Owner-decision: AAAA-MM-JJ plan §... | ADR-...`).
  Un test rouge ne se verdit pas en déplaçant son seuil : le ticket se déclare
  **bloqué** et un ticket de suite est proposé. La revue applique
  `CODING_STANDARDS.md`.
- **Checklist architecture et performance** (2026-11-06) : toute nouvelle page
  publique ou modification d'un layout partagé respecte `ARCHITECTURE.md` §6.
  Points bloquants : navigation interne via `next/link` sauf bug Next documenté,
  images via `next/image` avec `sizes` explicite et lazy par défaut, pas de
  nouveau `use client` sans nécessité, pas de fetch lourd dans un layout ou un
  header partagé, aucun prefetch complet de `?fresh=1`, respect des budgets
  existants (navigation à chaud, p95 API). Une mesure avant/après et une entrée
  `CHANGELOG.md` sont exigées. Le détail est dans `ARCHITECTURE.md` §6 et
  `CODING_STANDARDS.md` §6.
- **Principes d'ingénierie** (ex-charte, opposables ; toute dérogation = justification écrite + périmètre + revoyure) :
  1. **Responsabilité unique** : un fichier = une raison de changer ; organiser par domaine
     (restaurants, commandes…), pas par couche technique ; ajouter plutôt que déformer l'existant.
  2. **Comprendre avant d'agir** : lire les artefacts concernés ; signaler toute lecture
     incomplète au lieu de supposer ; ne jamais inventer de contexte.
  3. **Vérifier, proportionné à l'ampleur** : impact avant, non-régression + conformité ADR après.
     Rien n'est « terminé » sans vérification effective.
  4. **Simplicité par défaut** : la solution la plus simple qui répond au besoin ; toute
     complexité supplémentaire doit être justifiée par un besoin présent.
  5. **Transparence** : dire « je ne sais pas » plutôt que rassurer sans preuve.
- **Cycle d'intervention** : READ → UNDERSTAND → VALIDATE → PLAN → EXECUTE → VERIFY → DOCUMENT.
  Une PR qui change un comportement sans mettre à jour la doc associée est incomplète.
- **Données** : montants en centimes · `timestamps` + soft delete partout · index sur chaque FK ·
  migrations **additives uniquement** (jamais modifier une migration appliquée) ·
  géoloc utilisateur **jamais persistée** (ADR-002) · PostGIS : `ST_DWithin` + GiST + `geography`, tri KNN `<->`.
- **Commandes et paiements** (ADR-017, ADR-019) : un panier = un restaurant ·
  prix et total recalculés côté serveur · instantané du nom et du prix dans
  `order_items` · référence marchande unique · webhooks signés, idempotents et
  dédupliqués · aucune donnée carte stockée · tout paiement, remboursement et
  changement de statut journalisé dans `audit_events`.
- **Tirets interdits** : jamais de tiret cadratin ni demi-cadratin dans les
  fichiers produits (points de code U+2014 et U+2013). Garde-fou :
  `node scripts/setup-git-hooks.mjs` active `.githooks/` (pre-commit,
  commit-msg et pre-push) ; `pnpm check:dashes` scanne tout le projet. Les ADRs
  immuables sont exclus du scan global ; le pre-commit couvre leurs nouvelles
  lignes.
- **Secrets** : aucun `.env` commité (cf. `.gitignore`, ADR-007b).

## 4. Où vivent les décisions et les tâches

| Quoi | Où | Règle |
|---|---|---|
| Décisions d'architecture | `DECISIONS/ADR-*.md` | Immuables ; revirement = nouvel ADR (`*-supersede-*`) ; ≤ 3 pages (ADR-000c) |
| Contrat API / sécu | `docs/annexes/` (endpoints, error-codes, owasp) | Toute déviation du code appelle un ADR |
| Checklist sécurité | `docs/security-checklist.md` | Obligatoire par ticket (ADR-022) |
| Revue sécurité | `.opencode/skills/security-review/SKILL.md` | Bloquante avant fusion (ADR-022) |
| Revue de code | `CODING_STANDARDS.md` | Lue en revue, pas en implémentation ; règles bloquantes et jugements |
| Tâches | GitHub Issues/Projects (labels `P0..P3` + zone, milestones `P0..P2`) | Source unique depuis le lot 0-E (`TASKS.md` supprimé) |
| Historique des changements | `CHANGELOG.md` | Chaque lot y ajoute une entrée |
| Plan historique | `plan_test.md` (phases 0 à 2 livrées) + audit `analyse_russ_v1.md` (soldé) | - |

## 5. Definition of Done (par lot)

1. Tests **écrits avant le code** (TDD, toujours : rouge → vert → refactor), verts
   en local (`vendor/bin/phpunit`, `pnpm --filter web …`) ; critères de test dans chaque spec/issue.
2. Gate local vert sur le périmètre du lot : `pnpm check:ci`, puis
   `pnpm check:ci:full` quand Docker et les serveurs sont disponibles.
3. Section sécurité remplie, `docs/security-checklist.md` respectée, tests
   négatifs verts, revue sécurité dédiée faite (ADR-022).
4. Doc mise à jour si besoin (`README.md` / `ARCHITECTURE.md` / annexes) + entrée CHANGELOG.
5. Nouvel ADR si changement structurel (données, API, sécu, gouvernance).
6. Commits séparés et atomiques par ticket, plus un commit de finition, et rapport **fait / bloqué / reste**.
7. Lot propre : arbre de travail vide et branche poussée
   (`node scripts/check-lot-clean.mjs`).

## 6. Pièges connus

Détail historique : `analyse_russ_v1.md` §1 (soldé) ; pièges courants ci-dessous.
- `restaurants.location` passé en `geography(Point,4326)` au lot 0-C (mètres vérifiés ; `AddGeometryColumn` banni).
- Mots de passe en argon2id depuis le lot 0-D (`config/hashing.php`, ADR-007a).
- `pnpm-workspace.yaml` : `allowBuilds` corrigé en booléens au lot 0-B (pnpm ≥ 10 bloque les postinstall).
- `apps/api/package.json` + Vite supprimés au lot 0-B (API pure).
- `.nvmrc`/CI = Node 20 LTS (ADR-006, conservé au lot 0-D) ; local 24 = écart accepté.
- Job CI `audit` toujours en non-bloquant (CI rangée), mais l'audit est vert
  depuis #41/#43 : `pnpm audit --prod --audit-level=high` sans high/critical
  (Next 15.5.29, `serialize-javascript` 7 par override), `composer audit` sans
  avis depuis le patch Symfony du lot #43.
- Paiements : FedaPay live exige le KYC (RCCM/IFU). Le sandbox ne prouve pas
  le live. Webhooks : signature, idempotence, rejeu, montant serveur. FedaPay
  ne rembourse automatiquement que MTN.
- Seeds de démo : `db:seed` crée `admin@demo.nudutin.test` avec le mot de passe
  `password`, 50 restaurants, 850 plats et des emails dans le domaine réservé
  `.test` (téléphones fictifs `+22900`). Les seeders refusent tout `APP_ENV`
  hors `local` et `testing` (staging et production compris, ticket #49).
- Throttle API (#54) : lectures publiques 300 req/min par IP, clics 60,
  écritures du lien magique 60 par restaurant signé (après validation de la
  signature), `sanctum-csrf` 10, auth 10, `api` 60 par utilisateur authentifié.
  Chaque route API porte son limiteur nommé (test dédié qui vérifie aussi que
  le limiteur existe). Le SSR Next envoie `X-NuDF-SSR-Key` (`SSR_SERVICE_KEY`
  côté API, `API_SERVICE_KEY` côté web, jamais `NEXT_PUBLIC_`) et
  `X-NuDF-Client-IP` ; l'API applique 300/min par IP visiteuse et un plafond
  global de 6000/min, avec `SSR_ALLOWED_IPS` pour restreindre la source de la
  clé. `TRUSTED_PROXIES` est obligatoire en production (ou `direct`), et les
  CIDR `/0` sont refusés. Seules la liste et le menu publics sont cacheables
  60 s, hors géolocalisation et `fresh=1`, avec `Vary: Cookie, Authorization`.
  Détail : `docs/annexes/rate-limits-v1.md`.
- Encodage Windows : PowerShell 5.1 lit les `.ps1` UTF-8 sans BOM en Windows-1252
  (accents corrompus - incident lot 0-E). Textes accentués vers `gh` : uniquement
  via fichiers UTF-8 (`--body-file`, `gh api --input`), jamais en ligne de commande.
- Binaires natifs bloqués par Device Guard depuis le lot 1-Web (`pnpm.exe`,
  `php_*.dll`, `turbo`) : `pnpm install` remplacé par 2 jonctions locales
  (gitignorées, `CI = vérité`), outils appelés en direct (`tsc`/`next` via `.ps1`,
  PHP via `docker compose exec api`, `next build` direct). Lockfile régénérable
  via conteneur (`node:24-alpine` + corepack, `--lockfile-only`). Blocage
  intermittent : `pnpm` a de nouveau répondu au lot #43 - tester avant de
  recourir aux jonctions.
- `.env` local sur noms compose (`postgres`…) : `php artisan serve` semble ignorer
  les `-e` Docker - CLI Windows = repasser en `127.0.0.1` (cf. §2).
- Ne jamais `migrate:fresh` ni pré-remplir `migrations` ; `docker compose down -v` uniquement pour repartir à blanc (lot 0-C).

<!-- BEGIN:turborepo-agent-rules -->

# This is NOT the Turborepo you know

Turborepo configuration, task behavior, and CLI commands can vary between installed versions and may differ from your training data. Resolve the `turbo` package from this file's directory or relevant workspace; in monorepos, it may not be visible from the repository root. For example, run `node -p "require.resolve('turbo/package.json')"` from a workspace that depends on `turbo`.

Read `docs/README.md` inside that installed package first, then read the relevant pages from its `docs/` directory before changing Turborepo configuration or commands. Heed deprecation notices. These bundled docs match the installed package version and are available without network access.

This block is written and re-added by `turbo` before repository-scoped commands when an AI agent is detected. In the Turborepo source repository, its template is defined in `crates/turborepo-cli/src/cli/agent_guidance.rs`. Removing the managed block while updates are enabled means a later qualifying invocation will add it again. Set `"agentGuidance": false` in the root `turbo.json` or `turbo.jsonc` to opt out; this does not remove an existing block. Keep the block committed with your work to avoid an uncommitted change on the next agent invocation.
<!-- END:turborepo-agent-rules -->

# CLAUDE.md - Point d'entrée de Nùdutin (`nudf`)

> Ce fichier est lu à chaque session : il reste court. L'état du chantier est
> dans `docs/ETAT.md`, le détail technique dans `ARCHITECTURE.md`, les
> décisions dans `DECISIONS/`. En cas de conflit avec un ADR Accepté, **l'ADR
> prime**.

## 1. Le projet en trois lignes

Foodtech Bénin : découverte géolocalisée de restaurants, menus frais, puis
commande et paiement (Mobile Money via FedaPay, cash en repli). Pilote à
Cotonou, abonnement restaurateur sans commission. **Aucun déploiement engagé.**

```
nudf/                      Monorepo Turborepo + pnpm (ADR-006)
├── apps/web/              Next.js 15.5 (App Router) + PWA
├── apps/api/              Laravel 12, API pure JSON (ADR-003)
├── packages/shared-types/ Types TS + Zod du contrat API v1
├── docs/                  ETAT.md, annexes (contrat), security-checklist.md, specs, research
├── DECISIONS/             ADR immuables (revirement = nouvel ADR)
├── .claude/skills/        security-review (revue sécurité bloquante, ADR-022)
└── examples/              Clones d'étude non versionnés : s'en inspirer, ne jamais importer
```

## 2. Commandes

Windows, PowerShell. Docker requis pour l'API et les E2E.

```powershell
docker compose up -d                 # postgres:5432, redis:6379, mailhog:1025/8025, api, worker
pnpm install
cd apps/api; cp .env.example .env    # CLI hors Docker : DB_HOST/REDIS_HOST/MAIL_HOST = 127.0.0.1
php artisan migrate                  # JAMAIS migrate:fresh
php artisan db:seed                  # local et testing uniquement
docker compose exec -e DB_HOST=postgres api vendor/bin/phpunit   # tests API (base nudutin_test)
vendor/bin/pint                      # CI : pint --test
```

```powershell
pnpm --filter web dev | lint | typecheck | build
pnpm check:ci                        # gate quotidien : lint, types, tests, garde-fous, sécurité
pnpm check:ci:full                   # gate complet avec l'API (Docker requis), avant de clore un lot
pnpm check:security | check:secrets | check:dashes | check:lot
cd apps/web; pnpm exec playwright test   # E2E (Edge), API :8000 et build web servi sur :3000
```

Avant les E2E : tuer tout occupant de `:3000`, démarrer le web avec
`pnpm start` après `pnpm build`. Lighthouse mobile : seuil ≥ 90 (ADR-014).

## 3. Règles de travail

- **Branches** : tout se fait sur `russ_playground`. **`main` est intouchable**
  (ni push, ni PR, ni merge, décision propriétaire du 2026-10-01). La CI GitHub
  est manuelle (`workflow_dispatch`) : le gate est local.
- **Commits** : Conventional Commits `<type>(<scope>): <sujet>`, atomiques,
  un par ticket plus un de finition. Fin de lot : `pnpm check:lot` (arbre propre).
- **TDD** : test écrit avant le code (rouge, vert, refactor). Aucun lot sans
  tests verts.
- **Spec** : avant une grosse tâche, une spec claire doit exister (ADR, annexe,
  issue avec critères). Si elle manque, la demander au propriétaire, ne pas
  l'inventer.
- **Critères figés** : un seuil, budget ou critère de test ne change que par
  décision propriétaire datée (`Owner-decision: AAAA-MM-JJ ...` au commit). Un
  test rouge ne se verdit pas en déplaçant son seuil : déclarer le ticket bloqué.
- **Sécurité obligatoire** (ADR-022) : chaque ticket a une section sécurité, lit
  `docs/security-checklist.md`, prévoit ses tests négatifs (401, 403, 404, 422,
  429, isolation, XSS, webhook, upload) et passe la revue du skill
  `security-review` avant fusion. Endpoint sans Policy, webhook sans signature,
  upload sans contrôle, secret dans le code : bloquant.
- **Architecture et performance** : toute page publique ou layout partagé suit
  `ARCHITECTURE.md` §6 (`next/link`, `next/image` avec `sizes`, pas de `use
  client` inutile, pas de fetch lourd dans un layout, mesure avant/après,
  entrée CHANGELOG). La revue applique `CODING_STANDARDS.md`.
- **Doc** : un changement de comportement met à jour la doc concernée. Un lot
  ajoute une entrée courte au CHANGELOG. Changement structurel : nouvel ADR.
- **Principes** : une responsabilité par fichier, organisation par domaine ;
  lire avant d'agir ; vérifier avant de dire « terminé » ; la solution la plus
  simple ; dire « je ne sais pas » plutôt que rassurer sans preuve.
- **Tirets interdits** : jamais de tiret cadratin ni demi-cadratin (U+2014,
  U+2013) dans les fichiers produits. Hooks : `node scripts/setup-git-hooks.mjs`.
- **Secrets** : aucun `.env` commité.

### Données, commandes et paiements

Montants en centimes · `timestamps` et soft delete partout · index sur chaque FK
· migrations additives uniquement (jamais modifier une migration appliquée) ·
géoloc utilisateur jamais persistée (ADR-002) · PostGIS `geography` avec
`ST_DWithin` et GiST · un panier = un restaurant · prix et total recalculés côté
serveur · instantané nom et prix dans `order_items` · webhooks signés,
idempotents, dédupliqués · aucune donnée carte stockée · tout paiement,
remboursement et changement de statut journalisé dans `audit_events`
(ADR-017, ADR-019, ADR-032).

## 4. Méthode de session (Claude Code)

- Une session par ticket : lire le ticket et les fichiers qu'il cite, pas le
  CHANGELOG ni les ADR en entier. Ne pas lancer deux sessions qui écrivent dans le
  même dossier ; en parallèle, utiliser un worktree.
- Après l'implémentation, revue sécurité dans une session séparée, puis
  corrections, puis fermeture du ticket avec la preuve du gate.
- Modèle : Sonnet par défaut.

## 5. Où vivent les choses

| Quoi | Où |
|---|---|
| État du chantier, ce qui reste | `docs/ETAT.md` |
| Tâches | GitHub Issues (labels `P0..P3` + zone, milestones) |
| Spec du chantier | `docs/specs/mvp-transactionnel.md` (issue #45) |
| Contrat API, erreurs, quotas, audit | `docs/annexes/` |
| Décisions | `DECISIONS/ADR-*.md` (immuables, ≤ 3 pages) |
| Checklist sécurité | `docs/security-checklist.md` |
| Standards de revue | `CODING_STANDARDS.md` |
| Vocabulaire métier | `GLOSSARY.md` |
| Historique | `CHANGELOG.md` |

## 6. Pièges connus

- Seeds de démo : `admin@demo.nudutin.test` / `password`, 50 restaurants, 850
  plats, emails `.test`. Les seeders refusent tout `APP_ENV` hors `local` et
  `testing`. Ne jamais les lancer ailleurs.
- Fixtures E2E : ne pas réutiliser les cuisines du seed (casse le compteur
  public), utiliser « Cuisine E2E ». Le test qui arrête l'API peut flaker en
  parallèle : relancer la suite complète avant de conclure.
- Throttle API (`docs/annexes/rate-limits-v1.md`) : le SSR Next envoie
  `X-NuDF-SSR-Key` (`API_SERVICE_KEY` côté web, jamais `NEXT_PUBLIC_`) et
  `X-NuDF-Client-IP`. `TRUSTED_PROXIES` obligatoire en production, CIDR `/0`
  refusés. Chaque route API porte un limiteur nommé.
- Paiements : FedaPay live exige le KYC (RCCM/IFU) ; le sandbox ne prouve pas le
  live. Remboursement automatique MTN seulement. Frais FedaPay à la charge du
  restaurant. Le faux provider (`PAYMENT_PROVIDER=fake`) est refusé en staging et
  production. Secrets FedaPay uniquement en variables d'environnement.
- `subscriptions.plan` (ancien ENUM) reste en base comme trace : le domaine lit
  `plan_id`. Lire ADR-028 avant d'ajouter un statut de commande (l'ENUM
  `order_status` reste la référence de stockage).
- Mots de passe en argon2id (ADR-007a). Node local 24, CI et `.nvmrc` = 20 LTS
  (écart accepté).
- Encodage Windows : PowerShell 5.1 lit les `.ps1` UTF-8 sans BOM en
  Windows-1252. Textes accentués vers `gh` : via fichiers UTF-8 (`--body-file`),
  jamais en ligne de commande.
- Binaires natifs parfois bloqués par Device Guard (`pnpm.exe`, `php_*.dll`) :
  tester avant de recourir à Docker ou aux outils directs.
- `.env` local sur noms compose (`postgres`) : `php artisan serve` hors Docker
  exige `127.0.0.1`.
- Ne jamais `migrate:fresh`. `docker compose down -v` uniquement pour repartir
  à blanc.

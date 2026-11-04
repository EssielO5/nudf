# Nùdutin (`nudf`)

Foodtech Bénin : **découverte géolocalisée de restaurants + menus frais**, puis commande.
Marché pilote : Cotonou.

> **État réel (2026-11-04) : Phase 1 livrée en local, Phase 2 quasi terminée.**
> Frontend migré sur **Next.js 15.5, React 19 et next-intl 4** (ADR-015) : audit
> `pnpm audit --prod --audit-level=high` vert (aucun high/critical), PWA et lien
> magique inchangés. MVP découverte fonctionnel : accueil géolocalisé, liste
> filtrable (cuisine, prix, **menus à jour**, tri, pagination), fiche + menu, vrai
> 404 sur une fiche inexistante, direction visuelle **MAQUIS**, photos de
> démonstration. Backend = API de découverte + lien magique restaurateur ;
> **pas encore** de compte, panier, commande ni paiement (ADR-012). CI rangée
> volontairement ; vérifications locales : PHPUnit 65/65, E2E 37/37 (dont 7
> scénarios restaurateur), Vitest 49/49, Lighthouse mobile ≥ 90 (écran
> restaurateur : SEO exclu car page `noindex` voulue, ADR-014). Lot restaurateur
> clos (#33, #34, #35, #36) ; migration Next 15 close (#40, #41, #42, #43) ;
> reste preview/déploiement et vraies photos.
> Exécution par lots : `plan_test.md` ; audit : `analyse_russ_v1.md`.

## Vision

Trouver un bon restaurant à proximité est frustrant : infos dispersées, menus pas à jour,
restos locaux sans présence numérique. **Nùdutin** lève ces deux frictions symétriques :
- **utilisateurs** : un point d'entrée unique, géolocalisé - découvrir, consulter des
  menus fiables et à jour, comparer, commander ;
- **restaurateurs** : visibilité locale, vitrine numérique pérenne (fiche, menu, photos,
  horaires), mini-stats d'activité.

Détail produit : `DECISIONS/ADR-001-nudf-cadrage.md` (fait foi).

## Décisions produit actées (2026-09-30)

- **Modèle éco v1 : abonnement, zéro commission** (pas de prise sur les commandes).
- **Priorité : découverte + fraîcheur des menus** (pas commande/paiement d'abord).
- **Turbo conservé** ; `apps/api/package.json` + Vite supprimés - API pure JSON (ADR-003).
- Géoloc utilisateur **jamais persistée** (ADR-002) ; v1 **francophone**, PWA avant tout natif.

## Stack

| Couche | Techno | Référence |
|---|---|---|
| Web | Next.js 15.5 (App Router), React 19, TS strict, Tailwind + shadcn/ui, TanStack Query, Zustand, Zod 4, next-intl 4, next-pwa | ADR-015 |
| API | Laravel 12, PHP 8.4, Sanctum, Spatie (Permission, QueryBuilder, MediaLibrary, ActivityLog) | ADR-003, ADR-008 |
| Données | PostgreSQL 16 + PostGIS (`geography`), Redis 7 | ADR-004 |
| Monorepo | pnpm workspaces + Turborepo, CI GitHub Actions | ADR-006 |
| Services | Pusher, Cloudinary, FedaPay, Sentry (à partir de la Phase 2 - inutiles avant) | ADR-003 |

## Démarrage rapide

> Procédure prescrite - validation runtime au lot 0-C (`migrate --seed` sur volume vierge).

```powershell
docker compose up -d     # postgres+PostGIS :5432, redis :6379, mailhog :1025/:8025
pnpm install             # dépendances workspaces (racine)

cd apps/api
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate      # SANS fresh
php artisan db:seed
php artisan serve        # API : http://localhost:8000
```

```powershell
pnpm --filter web dev    # Web : http://localhost:3000
```

Prérequis : PHP 8.4 · Composer 2 · pnpm 12 · Node (`.nvmrc` = 20 ; écart local documenté en `AGENTS.md`) · Docker.

Hygiène : `node scripts/setup-git-hooks.mjs` active `.githooks/` (garde-fou des
tirets : `pre-commit`, `commit-msg` et `pre-push`). Scan global :
`pnpm check:dashes`. Fin de lot : `pnpm check:lot`.

## Documentation (~8 docs suivis - ADR-009)

| Document | Rôle |
|---|---|
| `AGENTS.md` | **Point d'entrée agents** : carte, commandes, conventions, Definition of Done |
| `ARCHITECTURE.md` | Vue technique + données et évolution |
| `DECISIONS/` | ADR immuables (conflit → l'ADR prime) |
| `docs/annexes/` | Contrat technique : endpoints-v1, error-codes, owasp-mitigations-v1 |
| `CHANGELOG.md` | Historique des changements (un lot = une entrée) |
| `plan_test.md` | Plan d'exécution par lots |
| `analyse_russ_v1.md` | Audit + pièges (à archiver une fois soldé) |
| [Issues GitHub](https://github.com/EssielO5/nudf/issues) | Source unique des tâches (labels, milestones) - importées de `TASKS.md` au lot 0-E |

Suivi des tâches : GitHub Issues (labels `P0..P3` + zones, milestones). Le board
Projects reste à activer côté propriétaire (token `gh` sans scope `project`).

## Licence

**Propriétaire - Tous droits réservés.** Copyright © 2026 Nùdutin.
Voir [`LICENSE`](./LICENSE). Aucune redistribution, modification ou utilisation
concurrentielle sans autorisation écrite. Contact : **contact@nudutin.com**

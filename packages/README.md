# packages/

Packages partagés entre `apps/web` et `apps/api`.

| Répertoire | Contenu | Source |
|---|---|---|
| [`shared-types/`](./shared-types) | Types TypeScript générés depuis les Form Requests Laravel | [ADR-006 §1](../DECISIONS/ADR-006-monorepo-cicd.md) |
| [`eslint-config/`](./eslint-config) | Configuration ESLint partagée | [ADR-006 §1](../DECISIONS/ADR-006-monorepo-cicd.md) |

Les packages sont consommés via pnpm workspaces et orchestrés par Turborepo.

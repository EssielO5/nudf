# packages/

Packages partagés entre `apps/web` et `apps/api`.

| Répertoire | Contenu | Source |
|---|---|---|
| [`shared-types/`](./shared-types) | Types TypeScript + schémas Zod synchronisés avec le contrat API v1 | [ADR-006 §1](../DECISIONS/ADR-006-monorepo-cicd.md) |

> `packages/eslint-config/` (mentionné par ADR-006 §1) a été supprimé au lot 0-A
> (dossier vide, inutilisé - cf. ADR-009). La config ESLint vit dans `apps/web`.

Les packages sont consommés via pnpm workspaces et orchestrés par Turborepo.

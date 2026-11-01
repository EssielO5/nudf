# packages/shared-types

Types TypeScript + schémas Zod du contrat API v1
(cf. `docs/annexes/endpoints-v1.md` §2 : liste, fiche, menu).

- `src/restaurants.ts` : types + Zod (validés à l'exécution côté web).
- Consommé par `apps/web` via workspace (`@nudf/shared-types`) ;
  vérifié par le `typecheck` du web.
- Stratégie long terme : génération automatique depuis l'API (cf. plan Phase 1).
  En attendant, définitions **manuelles synchronisées avec l'annexe** -
  toute évolution d'endpoint met à jour les deux.

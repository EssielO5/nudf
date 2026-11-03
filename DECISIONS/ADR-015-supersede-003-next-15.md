```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (rédaction)
Date         : 2026-11-03
Statut       : Accepté
Immuable     : Oui (cf. APC 15 + ADR-000c)
Source       : Issue #19, audit CI, ADR-003
Supersède    : ADR-003, section Frontend (Next.js 14, React 18, next-intl 3)
Promotion    : BROUILLON (2026-11-03) -> REVIEW (2026-11-03) -> Accepté (2026-11-03)
```

# ADR-015 : Passage du frontend à Next.js 15.5, React 19 et next-intl 4

## Titre

**Mise à jour de la stack frontend pour fermer les vulnérabilités de Next.js 14 et débloquer le MVP public.**

## Contexte

L'audit de sécurité de `apps/web` remonte encore 11 vulnérabilités high ou critical :

- `next@14.2.35` cumule 8 high et 2 critical, corrigés dans la ligne 15.5.x ;
- `serialize-javascript@6` ajoute 1 high, corrigé en 7.x.

Le job CI `audit` est non bloquant depuis le lot 0-D2. L'issue #19 est le seul P0 restant et conditionne #28, le MVP public. Rester sur Next 14 prolonge une stack non supportée et empêche de fermer l'audit.

ADR-003 fixe Next.js 14, React 18 et next-intl 3. Il est immuable. Une nouvelle décision est donc nécessaire pour superséder uniquement sa section Frontend.

Le code utilise déjà le motif `requestLocale` de next-intl et un nombre limité de routes App Router. La migration est bornée, mais elle touche les signatures asynchrones, le cache, les types React et la PWA.

## Décision

### 1. Cible

- Next.js **15.5.x**, dernière version patchée de la ligne 15, avec App Router.
- React **19** et `@types/react` 19.
- next-intl **4**.
- `eslint-config-next` 15.
- Node 20 LTS inchangé.

Next 16 est hors périmètre de #19. Il fera l'objet d'une décision séparée après le MVP public.

### 2. Périmètre de migration

- Passer les `params` et `searchParams` des routes serveur et de `generateMetadata` à la forme asynchrone de Next 15.
- Adapter les usages next-intl 4, notamment `getRequestConfig`, `requestLocale`, `setRequestLocale` et le middleware.
- Vérifier les nouveaux défauts de cache de Next 15. Le lien magique reste `force-dynamic`, `no-store`, `noindex` et `no-referrer`.
- Conserver la règle PWA `NetworkOnly` sur `/fr/r/` : le lien magique ne doit jamais être mis en cache par le service worker.
- Vérifier la compatibilité de `@ducanh2912/next-pwa` avec Next 15. Si elle est insuffisante, choisir une alternative maintenue ou ouvrir un ADR avant de retirer la PWA.

### 3. Sécurité et audit

- `pnpm audit --prod --audit-level=high` doit être vert.
- Aucune dérogation high ou critical n'est acceptée pour ce lot.
- `serialize-javascript@6` doit être résolu par mise à jour de la dépendance porteuse ou, si nécessaire, par un override pnpm prouvé compatible. Un override non testé ne suffit pas.
- Si `serialize-javascript` reste bloqué par la brique PWA, la brique PWA doit être mise à jour ou remplacée, pas laissée en risque.

### 4. Vérification

- `pnpm audit --prod --audit-level=high` vert.
- `pnpm --filter web build`, `lint` et `typecheck` verts.
- Playwright, Vitest et PHPUnit verts.
- Les parcours Visiteur et Restaurateur restent fonctionnels.
- Lighthouse mobile reste conforme à ADR-014 pour les écrans concernés.
- Le lockfile est régénéré via le conteneur Node, à cause du blocage local de `pnpm` par Device Guard.

### 5. Gouvernance

- ADR-003 reste immuable. Seule sa section Frontend est supersédée.
- Aucun changement de schéma, de données ou de contrat API.
- Le passage à Next 16, le retrait de la PWA ou un changement de stratégie de cache exigent un nouvel ADR.
- Le job CI `audit` peut devenir bloquant après un run vert. La réactivation de la CI reste une décision séparée.

## Conséquences

- **Positives** : ferme les vulnérabilités connues, remet le frontend sur une ligne supportée, débloque #28 et aligne React et next-intl sur les versions attendues.
- **Négatives** : migration des routes serveur, vérification du cache, risque de compatibilité PWA, régénération du lockfile et run CI manuel.
- **Permanentes** : toute nouvelle montée majeure de Next.js ou tout changement de PWA passe par un nouvel ADR. Le retour à Next 14 n'est pas une option durable.

## Alternatives rejetées

- **Rester sur Next 14** : rejeté, les vulnérabilités high et critical restent ouvertes et #28 reste bloqué.
- **Passer directement à Next 16** : rejeté pour #19, car le périmètre et les compatibilités augmentent. Décision séparée après le MVP public.
- **Corriger Next 14 manuellement** : rejeté, maintenance impossible et nouvelle faille probable.
- **Retirer la PWA** : rejeté sans ADR, car c'est une régression produit et le service worker protège aussi le lien magique.

## Notes

- Le rollback est limité au code et au lockfile : aucun schéma, aucune donnée, aucune migration.
- Rester sur Next 14 après ce lot ne doit pas être présenté comme un rollback acceptable, seulement comme un retour temporaire avec risque de sécurité.
- Si la ligne 15.5.x n'est plus supportée au moment de l'implémentation, le lot s'arrête et la cible est réévaluée dans un nouvel ADR.
- Le job CI `audit` reste non bloquant tant que la CI n'est pas réactivée. Le run vert local ou manuel est la preuve attendue pour ce lot.
- Ce document n'autorise pas le code avant son acceptation.
- La mise à jour doit rester un lot unique et traçable, avec un commit de finition distinct.

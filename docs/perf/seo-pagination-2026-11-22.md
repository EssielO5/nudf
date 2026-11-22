# SEO et pagination publiques, issue #46 (2026-11-22)

Objectif : poser le socle SEO public (sitemap, robots, canonical, Open Graph,
JSON-LD, pagination stable) sans dégrader la navigation ni le budget API.
Périmètre : `apps/web` et `apps/api`. Aucun seuil existant n'est déplacé.

## Critères

- Lighthouse mobile SEO ≥ 90 sur la liste et la fiche (issue #46, ADR-016).
- Navigation à chaud sous 1500 ms (budget existant).
- API liste p95 sous 300 ms sur 20 appels consécutifs (budget existant).

## Protocole

- Windows, Docker Desktop, conteneurs `nudf-api`, `nudf-postgres`,
  `nudf-redis`.
- Build de production : `pnpm --filter web build`, puis
  `pnpm --filter web start`.
- Lighthouse 13.5.0, Edge via `CHROME_PATH`, profil mobile par défaut.
- API : 20 `GET /api/v1/restaurants?per_page=12&sort=name` séquentiels,
  à chaud, cache applicatif vidé avant.
- Navigation : suite Playwright complète sur le build de production ; les
  mesures viennent des logs de `e2e/navigation.spec.ts`.

## Lighthouse

| Page | SEO avant | SEO après | Perf après | A11y après | BP après |
|---|---|---|---|---|---|
| `/fr/restaurants` | 91 | 100 | 94 | 96 | 100 |
| `/fr/restaurants/le-palais-beninois` | 100 | 100 | 96 | 100 | 100 |

Avant : métadonnées streamées en fin de `<body>` pour un UA non listé comme
bot. Après : `htmlLimitedBots` force les métadonnées dans `<head>` pour tous
les clients. Le seul écart d'accessibilité de la liste (contraste d'une
pastille de carte) est antérieur à ce ticket.

## API

- n = 20, min 178,4 ms, p50 195,4 ms, p95 260,9 ms, max 303,2 ms.
- p95 sous le budget de 300 ms. Le tri stable (note, nom puis id) n'ajoute
  aucun aller-retour.

## Navigation

- CTA `/fr` vers `/fr/restaurants` : 45 ms clic vers visible, prefetch servi,
  aucun rechargement document.
- Carte de liste vers fiche : 269 ms.
- CTA `?fresh=1` : 353 ms.
- Budget de 1500 ms respecté sur les trois parcours.

## Sitemap

- 12 fiches actives = 1 appel API (`per_page=100`).
- Borne dure de 50 pages si le catalogue grandit.
- `unstable_cache` de 300 s : un crawler ne peut pas consommer le throttle de
  60 requêtes par minute à chaque hit de `/sitemap.xml`.

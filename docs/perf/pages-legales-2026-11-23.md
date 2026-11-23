# Pages légales, issue #52 (2026-11-23)

Objectif : quatre pages publiques indexables et un pied de page enrichi de
quatre liens, sans dégrader la navigation ni le budget API.

## Critères

- Lighthouse mobile ≥ 90 sur une page légale et sur l'accueil, dont le pied de
  page partagé a changé (ARCHITECTURE.md §6.4).
- Navigation à chaud sous 1500 ms (budget existant).
- Aucun appel API pour les pages légales : elles sont statiques et ne portent
  aucune donnée de restaurant.

## Protocole

- Windows, Docker Desktop, build de production `next build` puis `next start`.
- Lighthouse 13.5.0, Edge via `CHROME_PATH`, profil mobile par défaut.
- Pages mesurées : `/fr/legal/confidentialite` et `/fr`, le pied de page étant
  présent sur toutes les pages.
- Navigation : suite Playwright complète sur le même build de production, les
  mesures venant des logs de `e2e/navigation.spec.ts`.

## Lighthouse mobile

| Page | Perf | A11y | Bonnes pratiques | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| `/fr/legal/confidentialite` | 96 | 100 | 100 | 100 | 2,7 s | 0 | 70 ms |
| `/fr` (pied de page modifié) | 95 | 100 | 100 | 100 | 2,9 s | 0 | 40 ms |

Avant #52, l'accueil mesuré au lot 1 était à 95/100/100/100 : le pied de page
enrichi ne dégrade aucune catégorie. Les pages légales sont rendues
statiquement, sans requête API et sans JavaScript client propre.

## Navigation

| Parcours | Mesure |
|---|---|
| CTA `/fr` vers `/fr/restaurants` | 103 ms |
| CTA 5 s après le prefetch | 101 ms |
| CTA mobile 390 x 844 | 67 ms |
| CTA `?fresh=1` | 661 ms |
| Carte de liste vers fiche | 352 ms |

Les cinq parcours restent sous le budget de 1500 ms, sans rechargement
document.

## Poids et indexation

- Page légale : 161 B de page, First Load JS 108 kB (partagé inchangé à
  105 kB).
- `/sitemap.xml` : 56 URLs en local, dont les quatre pages légales françaises.
  Les quatre routes `/en/legal/*` renvoient 404 (textes français uniquement en
  v1) et ne sont pas listées.
- Suite Playwright : 77/77 sur le build de production.

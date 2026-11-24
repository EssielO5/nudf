# En-têtes de sécurité, issue #53 (2026-11-23)

Objectif : CSP à nonce, HSTS et en-têtes navigateur sur le web et l'API, sans
régression Lighthouse ni navigation.

## Protocole

- Windows, Docker Desktop, `next build` puis `next start` sur `:3000`, API
  Docker sur `:8000`.
- Lighthouse 13.5.0, Edge via `CHROME_PATH`, profil mobile par défaut,
  `--locale=fr-FR`.
- Comparaison « avant » : même arbre, mêmes données, build sans les
  changements web de #53 (`git stash` du middleware, du layout et des pages
  légales), serveur redémarré. « Après » : build de #53.
- Fiche mesurée plusieurs fois : Lighthouse varie de plusieurs points sur la
  même page (LCP piloté par l'image et l'API).

## Lighthouse mobile

| Page | Avant | Après | LCP après | TBT après |
|---|---|---|---|---|
| `/fr` | 95 / 100 / 100 / 100 | 95 / 100 / 100 / 100 | 2,9 s | 40 ms |
| `/fr/restaurants` | non mesurée | 92 / 100 / 100 / 100 | 3,3 s | 50 ms |
| `/fr/restaurants/le-palais-beninois` | 90 puis 87 | 89, 90 puis 90 | 3,4 s | 30 à 80 ms |
| `/fr/legal/confidentialite` | 97 / 100 / 100 / 100 | 95 / 100 / 100 / 100 | 2,9 s | 80 ms |

- Accueil et fiche : aucun écart attribuable à #53. La fiche reste au seuil
  dans les deux builds (87 à 90 avant, 89 à 90 après) ; aucun critère de #53
  ne touche son image ni son appel API. Une mesure à 89 n'est pas une
  régression, mais elle laisse la fiche au seuil et à surveiller.
- Pages légales : elles passent de prérendues à rendues à la demande, parce
  qu'une CSP à nonce ne peut pas réutiliser un HTML prérendu. Le score perd
  2 points mais reste à 95, au-dessus du seuil de 90, avec un LCP à 2,9 s au
  lieu de 2,5 s. Le cache de ces pages devient `private, no-store`.
- Seuil Phase 1 (≥ 90) : accueil, liste et pages légales le tiennent ; la
  fiche oscille autour (87 à 90) dans les deux builds, sans régression #53.

## Navigation

Suite Playwright complète sur le build de production (#53, 91 tests) :

| Parcours | Mesure | Budget |
|---|---|---|
| CTA `/fr` vers `/fr/restaurants` | 86 ms | 1500 ms |
| CTA 5 s après le prefetch | 78 ms | 1500 ms |
| CTA mobile 390 x 844 | 63 ms | 1500 ms |
| CTA `?fresh=1` | 694 ms | 1500 ms |
| Carte de liste vers fiche | 384 ms | 1500 ms |

Les cinq parcours restent en navigation client, sans rechargement document.

## E2E et CSP

- 91/91 tests Playwright verts, dont 12 pour #53 (8 livrés avec le lot,
  4 ajoutés par la revue du 2026-11-24).
- Aucune violation CSP pendant le parcours public (accueil, géoloc, liste,
  fiche, clic contact), le parcours restaurateur ni l'enregistrement du
  service worker PWA. La sonde est partagée par `e2e/csp.ts` et branchée sur
  les parcours existants (`journey.spec.ts`, `restaurateur.spec.ts`).
- En-têtes vérifiés sur l'accueil, la liste, la fiche et le lien magique ;
  nonce présente sur tous les scripts exécutables ; 404 applicative avec nonce
  pour un chemin inconnu ; iframe refusée ; caméra et micro refusés par l'API
  Permissions et par `getUserMedia`.
- La 404 globale prérendue de Next n'est plus servie pour un chemin inconnu
  sous une locale : la route attrape-tout `[locale]/[...rest]` rend la 404
  applicative dynamique. Elle ne reste que pour les chemins hors middleware
  (fichiers, `_next`), qui ne sont pas des pages.

## Poids

- Middleware : 53,1 kB (inchangé côté page, la politique est dans le bundle
  middleware).
- Les pages légales passent de 161 B prérendus à un rendu serveur local, sans
  appel API.

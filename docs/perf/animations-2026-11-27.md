# Animations et finition du parcours : mesure (#76)

Date : 2026-11-27
Périmètre : retour d'ajout au panier sur la fiche publique, panier, checkout,
confirmation et suivi. Référence : `ARCHITECTURE.md` §6.4, décision
propriétaire du 2026-11-05 (seuil Phase 1 ≥ 90), baseline #72 dans
`docs/perf/panier-commande-2026-11-27.md`.

## Protocole

- Build de production (`pnpm --filter web build`) servi par `next start` sur
  `http://localhost:3000` ; API Laravel locale sur `http://localhost:8000`,
  seed de démonstration.
- Lighthouse 13.5.0, profil mobile par défaut, Edge headless
  (`CHROME_PATH` vers `msedge.exe`), locale `fr-FR`, mêmes catégories que #72.
- Trois runs sur la fiche `le-palais-beninois`, deux runs sur le panier vide.
- Parcours privé mesuré dans Chromium 390 x 844 avec `PerformanceObserver`
  (`layout-shift`), navigation client réelle depuis la fiche : ajout au panier,
  ouverture du panier, puis checkout. Confirmation et suivi mesurés sur un
  chargement direct avec un ordre de test.

## Résultats Lighthouse

### Fiche publique (retour d'ajout et compteur du panier)

| Run | Performance | Accessibilité | Bonnes pratiques | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| Avant #72 (mesure #63) | 90 | 100 | 100 | 100 | 3378 ms | 0 | - |
| Après #72, médiane | 90 | 100 | 100 | 100 | 3356 ms | 0 | 18 ms |
| Après #76, run 1 | 90 | 100 | 100 | 100 | 3389 ms | 0 | 49 ms |
| Après #76, run 2 | 90 | 100 | 100 | 100 | 3371 ms | 0 | 31 ms |
| Après #76, run 3 | 89 | 100 | 100 | 100 | 3390 ms | 0 | 112 ms |

La médiane reste à 90, avec un LCP dans la variance des mesures #72. Le run 3
à 89 est porté par un TBT de 112 ms (variance locale déjà observée au run 1 de
#72). Aucun CLS n'est introduit par la pastille d'ajout ni par le compteur.

### Panier vide (écran privé)

| État | Performance | Accessibilité | Bonnes pratiques | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| Avant #72 (premier jet) | 79 | 100 | 100 | 63 | 3031 ms | 0,299 | 21 ms |
| Après #72 (squelette stable) | 96 | 100 | 100 | 63 | 2684 ms | 0,005 | 54 ms |
| Après #76, run 1 | 97 | 100 | 100 | 63 | 2536 ms | 0,005 | 63 ms |
| Après #76, run 2 | 96 | 100 | 100 | 63 | 2705 ms | 0,005 | 91 ms |

Le squelette du panier garde la hauteur de l'état vide ; la mesure ne régresse
pas. Le SEO à 63 reste volontaire (`robots: noindex, nofollow`).

## CLS et LCP du parcours privé

Mesure Chromium 390 x 844, `layout-shift` sans interaction récente :

| Étape | CLS |
|---|---|
| Fiche → panier (navigation client après ajout) | 0 |
| Panier → checkout (navigation client) | 0 |
| Confirmation (chargement direct, commande de test) | 0 |
| Suivi après recherche (résultat client) | 0 |

Le checkout a reçu un squelette aligné sur le formulaire : sans lui, la
bascule d'hydratation d'un chargement direct produisait 0,344 de CLS. Une
ouverture directe de `/{locale}/panier` avec un panier déjà stocké conserve la
bascule historique du squelette vide vers le panier rempli (0,139 mesuré) :
ce cas sort du parcours de navigation, qui reste à 0. Le corriger demanderait
un rendu serveur du panier local, incompatible avec ADR-028.

Aucun titre, aucune image LCP et aucun conteneur de page ne démarre en
opacité 0 : les animations ne portent que sur des blocs sous le titre. Le LCP
du panier vide reste dans la plage #72 (2,5 à 2,7 s) et celui de la fiche
publique reste à 3,37 à 3,39 s.

## Poids

- Panier : page 2,19 kB, First Load JS 131 kB (2,14 kB et 131 kB après #72).
- Checkout : page 7,23 kB, First Load JS 157 kB (6,09 kB et 155 kB après #72).
- Confirmation : page 1,13 kB, First Load JS 157 kB.
- Suivi : page 177 B, First Load JS 156 kB.
- Fiche publique : page 3,02 kB, First Load JS 128 kB.
- First Load JS partagé : 105 kB, inchangé.

Aucune dépendance n'est ajoutée : le mouvement est en CSS, le rail de statut
et la copie utilisent les primitives et `lucide-react` déjà présents.

## Tests

- Vitest : `orderProgressFor` (5 cas), parité i18n, suite web complète 188/188.
- Playwright `order-motion.spec.ts` : 4/4 (parcours animé, changement de statut,
  mouvement réduit, contenus longs et HTML).
- Playwright `cart.spec.ts` : 5/5, `order-lifecycle.spec.ts` : 3/3.
- Suite complète : 118/120 au moment de la mesure. Les deux échecs sont hors
  #76 : `admin-orders.spec.ts` appartient au lot #75 en cours dans l'arbre de
  travail, et le test de comptage de la liste Béninoise est sensible aux
  fixtures parallèles (8/8 lorsqu'il tourne seul).

## Sécurité

- Les animations ne reçoivent aucun HTML : classes fixes, libellés i18n et
  référence serveur. La copie transmet la référence par l'API presse-papiers,
  avec repli texte, jamais un contenu saisi.
- Les tests négatifs vérifient qu'un nom, une note ou une adresse très longs
  restent du texte, ne provoquent aucun débordement horizontal à 360 px et
  n'exécutent pas de HTML.
- Aucune commande, aucun téléphone et aucune adresse dans une animation ou un
  journal. Le rail et la région live n'annoncent que le statut.

## Suivi

Mesure locale Edge headless. La variance des runs Lighthouse reste la même
qu'en #72 ; la mesure sur preview reste à faire au lot 6 avec le même protocole.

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
- Trois runs sur la fiche `le-palais-beninois`, trois runs sur le panier vide.
- Parcours privé mesuré dans Chromium 390 x 844 avec `PerformanceObserver`
  (`layout-shift`) : ouverture directe du panier et du checkout avec un panier
  stocké, navigation client réelle depuis la fiche (ajout, panier, checkout),
  confirmation et recherche de suivi avec une commande de test.
- Le contenu web mesuré correspond à l'arbre du commit de revue de #76 sur
  `russ_playground`. Les seules modifications non commitées de l'arbre sont des
  routes API du lot #74, absentes du bundle web.

## Résultats Lighthouse

### Fiche publique (retour d'ajout et compteur du panier)

| Run | Performance | Accessibilité | Bonnes pratiques | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| Avant #72 (mesure #63) | 90 | 100 | 100 | 100 | 3378 ms | 0 | - |
| Après #72, médiane | 90 | 100 | 100 | 100 | 3356 ms | 0 | 18 ms |
| Après #76, run 1 | 90 | 100 | 100 | 100 | 3373 ms | 0 | 43 ms |
| Après #76, run 2 | 90 | 100 | 100 | 100 | 3383 ms | 0 | 45 ms |
| Après #76, run 3 | 90 | 100 | 100 | 100 | 3386 ms | 0 | 46 ms |

Les trois runs sont à 90, avec un LCP dans la variance des mesures #72. Aucun
CLS n'est introduit par la pastille d'ajout ni par le compteur.

### Panier vide (écran privé)

| État | Performance | Accessibilité | Bonnes pratiques | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| Avant #72 (premier jet) | 79 | 100 | 100 | 63 | 3031 ms | 0,299 | 21 ms |
| Après #72 (squelette stable) | 96 | 100 | 100 | 63 | 2684 ms | 0,005 | 54 ms |
| Après #76, run 1 | 95 | 100 | 100 | 63 | 2866 ms | 0 | 73 ms |
| Après #76, run 2 | 95 | 100 | 100 | 63 | 2746 ms | 0 | 90 ms |
| Après #76, run 3 | 95 | 100 | 100 | 63 | 2830 ms | 0 | 42 ms |

Le panier réserve désormais une toile de hauteur stable ; le CLS tombe à 0. Le
SEO à 63 reste volontaire (`robots: noindex, nofollow`).

## CLS et LCP du parcours privé

Mesure Chromium 390 x 844, `layout-shift` sans interaction récente :

| Étape | CLS |
|---|---|
| Ouverture directe du panier avec un panier stocké | 0 |
| Ouverture directe du checkout avec un panier stocké | 0 |
| Fiche → panier (navigation client après ajout) | 0 |
| Panier → checkout (navigation client) | 0 |
| Confirmation (chargement direct, commande de test) | 0 |

La toile du panier (42 rem sur mobile, 18 rem sur desktop) et la largeur
réservée du compteur d'en-tête suppriment les deux décalages mesurés avant
revue : 0,139 sur le panier direct et 0,029 sur la bascule du compteur. Le
checkout avait reçu un squelette aligné sur le formulaire ; sans lui, un
chargement direct produisait 0,344 de CLS.

Le remplacement du formulaire de suivi par le résultat peut déplacer le pied
de page quand la réponse dépasse la fenêtre de 500 ms après le clic (0,32
mesuré sur un run lent, 0 sur un run rapide). Ce décalage vient de l'insertion
du résultat, pas de l'animation : le rail et la notice n'ajoutent aucun
déplacement. Aucun titre, aucune image LCP et aucun conteneur de page ne
démarre en opacité 0 ; les animations ne portent que sur des blocs sous le
titre.

Le LCP du panier vide reste entre 2,75 et 2,87 s (2,5 à 2,7 s après #72) : la
toile est plus haute mais le titre LCP n'est pas déplacé, et le score reste à
95. Le LCP de la fiche publique reste entre 3,37 et 3,39 s.

## Poids

- Panier : page 2,20 kB, First Load JS 131 kB (2,14 kB et 131 kB après #72).
- Checkout : page 7,23 kB, First Load JS 157 kB (6,09 kB et 155 kB après #72).
- Confirmation : page 1,13 kB, First Load JS 157 kB.
- Suivi : page 177 B, First Load JS 156 kB.
- Fiche publique : page 3,02 kB, First Load JS 128 kB.
- First Load JS partagé : 105 kB, inchangé.

Aucune dépendance n'est ajoutée : le mouvement est en CSS, le rail de statut
et la copie utilisent les primitives et `lucide-react` déjà présents.

## Tests

- Vitest : `orderProgressFor` (6 cas), `copyText` (4 cas), parité i18n et suite
  web complète verte.
- Playwright `order-motion.spec.ts` : 4/4 (parcours animé, changement de statut,
  mouvement réduit, contenus longs et HTML, copie asynchrone et repli).
- Playwright `cart.spec.ts` : 5/5, `order-lifecycle.spec.ts` : 3/3.
- Suite complète : 118/120 au moment de la mesure. Les deux échecs sont hors
  #76 : `admin-orders.spec.ts` relève de #75 (échec observé avant son commit),
  et le test de comptage de la liste Béninoise est sensible aux fixtures
  parallèles (8/8 lorsqu'il tourne seul). Les 12 parcours du présent ticket
  passent après les correctifs de revue.

## Sécurité

- Les animations ne reçoivent aucun HTML : classes fixes, libellés i18n et
  référence serveur. La Permissions-Policy autorise l'écriture du presse-papiers
  pour l'origine (`clipboard-write=(self)`, ADR-030) et refuse sa lecture ; la
  copie utilise l'API asynchrone en priorité, avec repli zone texte et
  `document.execCommand("copy")`, déclenchée par le bouton, jamais une lecture
  du presse-papiers.
- Les tests négatifs vérifient qu'un nom, une note, une adresse et un motif
  d'annulation très longs ou HTML restent du texte, ne provoquent aucun
  débordement horizontal à 360 px et n'exécutent pas de HTML.
- Aucune commande, aucun téléphone et aucune adresse dans une animation ou un
  journal. La notice du suivi n'annonce que le statut ; le rail ne porte pas de
  région live et n'ajoute aucune donnée.

## Suivi

Mesure locale Edge headless. La variance des runs Lighthouse reste la même
qu'en #72 ; la mesure sur preview reste à faire au lot 6 avec le même protocole.

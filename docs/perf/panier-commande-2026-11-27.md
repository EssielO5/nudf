# Panier et commande invitée : mesure Lighthouse (#72)

Date : 2026-11-27
Périmètre : fiche publique avec contrôles d'ajout au panier, en-tête avec
lien panier, et nouveaux écrans privés panier, checkout, confirmation et
suivi. Référence : `ARCHITECTURE.md` §6.4, décision propriétaire du
2026-11-05 (seuil Phase 1 ≥ 90).

## Protocole

- Build de production (`pnpm --filter web build`) servi par `next start` sur
  `http://localhost:3000`.
- API Laravel locale sur `http://localhost:8000`, seed de démonstration.
- Lighthouse 13.5.0, profil mobile par défaut, Edge headless
  (`CHROME_PATH` vers `msedge.exe`), locale `fr-FR` :

```powershell
$env:CHROME_PATH="C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"
npx -y lighthouse@13.5.0 http://localhost:3000/fr/restaurants/le-palais-beninois `
  --locale=fr-FR --output=json --output-path=lighthouse-menu.json --quiet `
  --chrome-flags="--headless=new --no-sandbox" `
  --only-categories=performance,accessibility,best-practices,seo
```

La fiche `le-palais-beninois` est la même que la mesure du ticket #63, ce qui
donne une comparaison avant/après sur la page publique modifiée. Les écrans
panier, checkout, confirmation et suivi sont des pages privées `noindex` :
leur score SEO bas est attendu et ne relève pas du seuil de découverte.

## Résultats

### Fiche publique (contrôles d'ajout et en-tête)

| Run | Performance | Accessibilité | Bonnes pratiques | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| Avant #72 (mesure #63, même fiche) | 90 | 100 | 100 | 100 | 3378 ms | 0 | - |
| Après #72, run 1 | 88 | 100 | 100 | 100 | 3710 ms | 0 | 31 ms |
| Après #72, run 2 | 90 | 100 | 100 | 100 | 3356 ms | 0 | 18 ms |
| Après #72, run 3 | 90 | 100 | 100 | 100 | 3349 ms | 0 | 12 ms |

La médiane est à 90, comme avant le ticket. Le run 1 à 88 est une variance
locale (LCP 3,7 s) ; les deux runs suivants reviennent à 90 avec un LCP proche
de la mesure #63. Aucun CLS n'est introduit par les boutons ou par le compteur
du panier.

### Panier vide (écran privé)

| État | Performance | Accessibilité | Bonnes pratiques | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| Avant squelette (premier jet) | 79 | 100 | 100 | 63 | 3031 ms | 0,299 | 21 ms |
| Après squelette stable | 96 | 100 | 100 | 63 | 2684 ms | 0,005 | 54 ms |

Le premier jet remplaçait un paragraphe de chargement par l'état vide complet,
ce qui provoquait un décalage de 0,299. Le squelette réserve maintenant la
hauteur de l'état vide : le CLS tombe à 0,005 et le score passe à 96. Le SEO
reste à 63 à cause de `robots: noindex, nofollow`, volontaire pour un panier
et un checkout.

## Poids

- Panier : page 2,14 kB, First Load JS 131 kB.
- Checkout : page 6,09 kB, First Load JS 155 kB.
- Fiche publique : page 2,79 kB, First Load JS 128 kB.
- First Load JS partagé : 105 kB, inchangé.

## Navigation et tests

- Suite Playwright complète sur le build de production : 111/111 avant les
  derniers durcissements de revue, sans rechargement document sur les
  parcours de navigation existants.
- Après les durcissements (focus du dialogue, store externe, squelette) :
  spec panier 4/4, dont le parcours clavier, sur le même build.
- Le panier n'appelle aucune API à l'ajout : les lectures et écritures
  réseau restent le menu public et la création de commande.

## Suivi

La mesure reste locale (Edge headless). Une mesure sur la preview du lot 6
reste à faire avec le même protocole. Les écrans privés ne sont pas indexés ;
si le SEO devient un objectif pour eux, il faudra une décision propriétaire
distincte.

# État du chantier

> Page unique d'état. Mise à jour par le dernier lot clos. Dernière vérification
> complète : **2026-12-02**, branche `russ_playground`.

## Où on en est

MVP local de découverte tagué `v0.4.0-mvp-local`. Le chantier **MVP
transactionnel** (spec : `docs/specs/mvp-transactionnel.md`, issue #45) est codé
en local, lots 1 à 5 clos. **Aucun déploiement, aucun merge vers `main`.**

| Lot | Contenu | État |
|---|---|---|
| 1 | Socle, SEO, pagination, analytics, 50 restaurants et 850 plats de démo | Clos |
| 2 | Pages légales, en-têtes de sécurité, throttle, journal d'audit, journal d'erreurs | Clos |
| 3 | Comptes restaurateur, onboarding, validation admin, fiche, menu, photos, dashboard | Clos |
| 4 | Panier, commande invitée, cycle de commande, compte client, admin commandes | Clos |
| 5 | Paiement FedaPay sandbox, expiration et relance, remboursements, reversements, plans et abonnement gratuit (#82 à #85) | Clos |
| 6 | Déploiement : hébergement, domaine, sauvegardes, monitoring | Non commencé |

## Mode démo (2026-12-03)

`PAYMENT_PROVIDER=demo` (ADR-035) permet de tester le MVP sans payer : les
commandes Mobile Money et la souscription d'offres sont validées tout de suite,
sans réseau ni checkout, avec un bandeau « paiement simulé ». Refusé en staging
et production. Offres Essentiel, Pro, Premium : **prix provisoires, non
décidés** (#70 reste ouvert). Pour l'activer en local : `PAYMENT_PROVIDER=demo`
dans `apps/api/.env`, `php artisan migrate`, `php artisan db:seed
--class=PaidPlanSeeder`. Pour revenir au réel : `PAYMENT_PROVIDER=fedapay`.
Non couvert : la souscription payée réelle (FedaPay) reste à construire.

## Dernière vérification (2026-12-02)

- `pnpm check:ci:full` vert : Pint, ESLint, TypeScript, Vitest, garde-fous,
  sécurité, PHPUnit 726 tests (13 977 assertions).
- Playwright sur build de production : 128 réussis, 3 ignorés, 0 échec (lot 5). Depuis : 769 tests PHPUnit verts.
- Migrations appliquées sur une base vierge sans erreur.

## Ce qui reste

**Faisable sans décision externe** (dettes de revue) : #80 (recherche restaurant au-delà de 500 fiches), parties code de #66, #71 et #69, et les suites #88, #89 et #90 (tests, TRUNCATE, audit pnpm). Traités le 2026-12-03 : #87, #86, #81, #58, #67, #88 et la part technique de #89, #90, #80, #66, #71, #69 (leurs tickets restent ouverts pour les décisions). Lighthouse mobile mesuré sous Edge le 2026-12-03 : 97 à 98 (3 runs), seuil 90 tenu.

**Bloqué par une décision ou un credential du propriétaire** :
- #77 anti-spam de la commande invitée (CAPTCHA, OTP ou autre) ;
- #68 re-modération après changement de position, #70 prix des offres payantes, anonymisation RGPD du journal (#90), TTL des liens de paiement (#89) ;
- #78 et #65 OTP SMS (fournisseur, coût, couverture Bénin) ;
- #27 taxonomie locale (spec et ADR à fournir) ;
- FedaPay live (KYC, credentials) et Google OAuth (credentials).

**Lié au déploiement (lot 6)** : #57, #79, #28 et la part exploitation de #65.
Décisions attendues : hébergement (Vercel + Render, environ 13 $/mois, ou Hetzner
+ Coolify, environ 5 à 7 €/mois mais exploitation à charge), domaine, Postgres et
Redis managés, sauvegardes, SMTP réel, monitoring. Recherche :
`docs/research/2026-11-20-paiements-hebergement-monitoring.md`.

**Avant toute ouverture publique** : vrai contenu et vraies photos, suppression
des données de démo, entité juridique et mentions légales validées, droits photos,
KYC FedaPay.

## Décisions produit actées

- Abonnement restaurateur, **zéro commission**. Pilote gratuit : plan `free`,
  aucune fonctionnalité bloquée, prix des offres payantes non décidés.
- Un panier = un restaurant. Pas de flotte de livraison Nùdutin : retrait ou
  livraison gérée par le restaurant.
- Commande invitée possible, compte client optionnel. Restaurateur validé par
  l'admin avant publication.
- Paiement FedaPay (Mobile Money, carte) avec cash en repli. Frais FedaPay à la
  charge du restaurant. Remboursement automatique MTN seulement.
- Français uniquement, PWA avant tout natif.

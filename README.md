# Nùdutin (`nudf`)

Foodtech Bénin : **découverte géolocalisée de restaurants + menus frais**, puis commande.
Marché pilote : Cotonou.

> **État réel (2026-11-22) : MVP local livré et tagué `v0.4.0-mvp-local`.**
> Le parcours découverte et fraîcheur fonctionne en local : accueil
> géolocalisé, liste filtrable (cuisine, prix, **menus à jour**, tri,
> pagination), fiche + menu, vrai 404, direction visuelle **MAQUIS**, PWA, lien
> magique restaurateur, vérification du menu, disponibilité des plats, relances
> et mini-stats. État vert du tag : PHPUnit 65/65, E2E 42/42 (1 ignoré),
> Vitest 49/49, Lighthouse mobile ≥ 90.
>
> **Comptes restaurateur livrés sur `russ_playground` (2026-11-25)** :
> inscription, vérification d'email, connexion par email ou téléphone,
> déconnexion, réinitialisation par jeton signé, rôles serveur et ADR-026.
> Onboarding et validation admin livrés (#60) : soumission en attente,
> approbation, refus motivé et suspension, avec ADR-027. Fiche et horaires
> modifiables par le restaurateur (#61), validation jour par jour et fiche
> publique mise à jour. Toujours sans déploiement ni merge vers `main`.
>
> **Chantier en cours : MVP transactionnel** (ADR-017 à ADR-022). Il ajoute les
> comptes client et restaurateur, le back-office, le panier, la commande, le
> paiement FedaPay et le modèle d'abonnement. **Aucun déploiement n'est
> engagé.** La sécurité est un gate obligatoire par ticket
> (`docs/security-checklist.md`), et la CI GitHub est volontairement manuelle :
> le contrôle est local (`pnpm check:ci`).
>
> Le contenu réel, les photos, le cadre légal et l'hébergement restent à faire
> avant une ouverture publique. Plan historique : `plan_test.md` ; audit
> historique : `analyse_russ_v1.md` ; recherche : `docs/research/`.

## Vision

Trouver un bon restaurant à proximité est frustrant : infos dispersées, menus pas à jour,
restos locaux sans présence numérique. **Nùdutin** lève ces deux frictions symétriques :
- **utilisateurs** : un point d'entrée unique, géolocalisé - découvrir, consulter des
  menus fiables et à jour, comparer, commander ;
- **restaurateurs** : visibilité locale, vitrine numérique pérenne (fiche, menu, photos,
  horaires), mini-stats d'activité.

Détail produit : `DECISIONS/ADR-001-nudf-cadrage.md` (fait foi).

## Décisions produit actées (2026-09-30)

- **Modèle éco v1 : abonnement, zéro commission** (pas de prise sur les commandes).
- **Priorité : découverte + fraîcheur des menus** (pas commande/paiement d'abord).
- **Turbo conservé** ; `apps/api/package.json` + Vite supprimés - API pure JSON (ADR-003).
- Géoloc utilisateur **jamais persistée** (ADR-002) ; v1 **francophone**, PWA avant tout natif.

## Stack

| Couche | Techno | Référence |
|---|---|---|
| Web | Next.js 15.5 (App Router), React 19, TS strict, Tailwind + shadcn/ui, TanStack Query, Zustand, Zod 4, next-intl 4, next-pwa | ADR-015 |
| API | Laravel 12, PHP 8.4, Sanctum, Spatie (Permission, QueryBuilder, MediaLibrary, ActivityLog) | ADR-003, ADR-008 |
| Données | PostgreSQL 16 + PostGIS (`geography`), Redis 7 | ADR-004 |
| Monorepo | pnpm workspaces + Turborepo, CI GitHub Actions | ADR-006 |
| Services | FedaPay (paiements, sandbox d'abord), Cloudinary et Pusher plus tard, Sentry non retenu au lancement ; photos sur disque privé et URL signée en local | ADR-003, ADR-019, ADR-021 |

## Démarrage rapide

> Procédure prescrite - validation runtime au lot 0-C (`migrate --seed` sur volume vierge).

```powershell
docker compose up -d     # postgres+PostGIS :5432, redis :6379, mailhog :1025/:8025
pnpm install             # dépendances workspaces (racine)

cd apps/api
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate      # SANS fresh
php artisan db:seed
php artisan serve        # API : http://localhost:8000
```

```powershell
pnpm --filter web dev    # Web : http://localhost:3000
```

Prérequis : PHP 8.4 · Composer 2 · pnpm 12 · Node (`.nvmrc` = 20 ; écart local documenté en `AGENTS.md`) · Docker.

Paiement en ligne (ADR-032) : renseigner `FEDAPAY_SECRET_KEY`,
`FEDAPAY_WEBHOOK_SECRET` et `FEDAPAY_ENV=sandbox` dans `apps/api/.env` pour
le parcours FedaPay sandbox. Sans clés, `PAYMENT_PROVIDER=fake` permet le
checkout Mobile Money et les tests e2e sans réseau, uniquement en local et en
test : staging et production refusent le faux provider. En staging et en
production, les deux secrets FedaPay sont obligatoires et
`PAYMENTS_RETURN_URL` doit être HTTPS. `FEDAPAY_ENV=live` est attendu en
production ; un sandbox de démonstration exige `PAYMENTS_ALLOW_SANDBOX=true`
et le boot journalise un avertissement. Smoke sandbox, quand les clés sont
fournies : créer une commande Mobile Money, payer avec un numéro de test
FedaPay, vérifier que la page de retour affiche « Payé », que le restaurant ne
voit la commande qu'après, et qu'un `payment_events` traité existe avec le
payload expurgé.

## Jeu de démonstration

`php artisan db:seed` produit un catalogue crédible pour tester pagination,
filtres, performances et parcours de commande :

- **50 restaurants actifs**, marqués `is_demo = true` dans l'API et signalés
  « Démo » dans la liste et sur la fiche.
- **850 plats** (17 par restaurant : 4 entrées, 8 plats, 3 desserts,
  2 boissons), prix en centimes XOF, ingrédients et allergènes renseignés.
- **9 cuisines** et **4 villes** (Cotonou, Abomey-Calavi, Ouidah,
  Porto-Novo), plusieurs gammes de prix et des horaires variés.
- Contacts et emails de démonstration uniquement : emails en `.test`
  (domaine réservé), téléphones en `+22900` (préfixe national non attribué),
  clés FedaPay sandbox `demo_*`.
- Les notes sont fictives : elles restent visibles côté API pour la démo,
  mais ne produisent **aucun `aggregateRating`** dans le JSON-LD.
- Les seeders sont **déterministes et idempotents** et refusent de tourner
  hors des environnements `local` et `testing` (`APP_ENV=staging` et
  production compris). Deux exécutions ne doublent aucune ligne.
- Les 12 photos existantes sont réutilisées par cuisine, sans nouvelle
  licence (voir `apps/web/public/images/CREDITS.md`).

Pour repartir d'un catalogue vierge : `docker compose down -v` puis
`docker compose up -d`, `php artisan migrate` et `php artisan db:seed`.

Hygiène : `node scripts/setup-git-hooks.mjs` active `.githooks/` (tirets et
scan de secrets sur `pre-commit`). Scan global : `pnpm check:dashes`.
Gate local : `pnpm check:ci` (lint, types, tests, garde-fous, sécurité), puis
`pnpm check:ci:full` avec Docker pour l'API. Fin de lot : `pnpm check:lot`.
La CI GitHub est manuelle (`workflow_dispatch`), sans déclenchement automatique.

## SEO et indexation

- `NEXT_PUBLIC_SITE_URL` (repli `http://localhost:3000`) fixe l'origine des
  canonical, Open Graph, `sitemap.xml` et `robots.txt`. À définir avant toute
  ouverture publique.
- `/sitemap.xml` liste l'accueil, la liste non filtrée, les quatre pages
  légales et les fiches actives. Aucun lien magique `/r/`, aucune route admin,
  aucune page `?fresh=1`.
- `/robots.txt` autorise le public et interdit `/admin`, `/*/admin` et `/api`.
  Le lien magique `/r/` reste crawlable pour que son `noindex` soit lu, et
  conserve `no-referrer` et `no-store`.
- Accueil, liste et fiche portent un canonical absolu et un Open Graph. La
  pagination expose `rel=prev`/`rel=next` ; les filtres `?fresh=1` passent en
  `noindex`.
- Le JSON-LD décrit le restaurant et son menu, sans note ni avis inventés.

## Pages légales

- Quatre pages publiques françaises, liées depuis le pied de page et
  indexables : `/[locale]/legal/mentions-legales`,
  `/[locale]/legal/confidentialite`, `/[locale]/legal/cookies` et
  `/[locale]/legal/conditions-utilisation`.
- Les textes sont des brouillons explicitement marqués comme non validés
  juridiquement. Les informations inconnues (entité, RCCM, IFU, adresse,
  hébergeur, responsable du traitement) restent des champs « À compléter ».
- Les textes sont publiés en français uniquement en v1 : les routes
  `/en/legal/*` renvoient 404 et le pied de page pointe vers la version
  française depuis toutes les locales.
- Audit cookies du 2026-11-23 : aucun cookie déposé, aucun traceur tiers,
  aucune bannière de consentement nécessaire. Les routes publiques de l'API
  sont stateless : elles ne créent ni session ni cookie de session. Le
  stateful Sanctum est réservé aux routes authentifiées. Détail et date de
  révision sur la page Cookies. Aucun cookie non essentiel ne doit être ajouté
  sans consentement préalable.
- Rétentions publiées dans la politique de confidentialité : analytics bruts
  90 jours, journal d'audit 12 mois (ADR-021), jobs d'audit en échec 48 heures,
  sessions de connexion 2 heures.
- Mesure : Lighthouse mobile 96/100/100/100 sur la page de confidentialité,
  accueil inchangé à 95/100/100/100 ; pages statiques sans appel API. Détail :
  `docs/perf/pages-legales-2026-11-23.md`.

Vérification locale (API et web démarrés) :
`pnpm --filter web test`, `pnpm exec playwright test e2e/seo.spec.ts` depuis
`apps/web`, puis Lighthouse sur `/fr/restaurants` et une fiche.

## Documentation

| Document | Rôle |
|---|---|
| `AGENTS.md` | **Point d'entrée agents** : carte, commandes, conventions, Definition of Done |
| `ARCHITECTURE.md` | Vue technique + données et évolution |
| `DECISIONS/` | ADR immuables (conflit → l'ADR prime) |
| `docs/annexes/` | Contrat technique : endpoints-v1, error-codes, owasp-mitigations-v1 |
| `docs/security-checklist.md` | **Checklist sécurité obligatoire** par ticket (ADR-022) |
| `docs/specs/` | Specs de chantier, dont le MVP transactionnel (issue #45) |
| `docs/research/` | Recherches sourcées : paiements, hébergement, monitoring |
| `CHANGELOG.md` | Historique des changements (un lot = une entrée) |
| `plan_test.md` | Plan historique d'exécution (phases 0 à 2 livrées) |
| `analyse_russ_v1.md` | Audit historique (§1 soldé), recherches et directives |
| [Issues GitHub](https://github.com/EssielO5/nudf/issues) | Source unique des tâches (labels, milestones) - importées de `TASKS.md` au lot 0-E |

Suivi des tâches : GitHub Issues (labels `P0..P3` + zones, milestones). Le board
Projects reste à activer côté propriétaire (token `gh` sans scope `project`).

## Licence

**Propriétaire - Tous droits réservés.** Copyright © 2026 Nùdutin.
Voir [`LICENSE`](./LICENSE). Aucune redistribution, modification ou utilisation
concurrentielle sans autorisation écrite. Contact : **contact@nudutin.com**

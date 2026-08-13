```
Version      : 0.1.0
Auteur       : Joker
Date         : 2026-07-26
Compatibilité: AICP 1.x · APC 1.x
Statut       : Bootstrap
```

# TASKS

> Liste de tâches du projet, conformément à l'APC §16.
> Statuts : **BACKLOG · READY · IN PROGRESS · BLOCKED · DONE · CANCELLED**

---

## Légende des priorités

- **P0** — bloquant, à traiter immédiatement
- **P1** — important, à planifier rapidement
- **P2** — souhaitable, à planifier
- **P3** — nice-to-have

---

## Tâches actives

### T-000 — Bootstrap documentaire
- **Description :** Créer l'ensemble de l'infrastructure documentaire conforme à l'AICP et à l'APC.
- **Priorité :** P0
- **Statut :** DONE
- **Responsable :** Joker
- **Dépendances :** aucune
- **Date d'ouverture :** 2026-07-26
- **Date de clôture :** 2026-07-26
- **Commentaires :** Bootstrap complet. Reste à valider par le propriétaire.

### T-001 — Décrire le projet (vision, domaine, public)
- **Description :** Compléter `PROJECT_CONTEXT.md` §1 (Vision), §2 (Objectifs), §7 (Glossaire — définir NUDF), et `README.md` (vue d'ensemble).
- **Priorité :** P0
- **Statut :** DONE
- **Responsable :** Joker
- **Dépendances :** aucune
- **Date d'ouverture :** 2026-07-26
- **Date de clôture :** 2026-07-26
- **Commentaires :** Cadrage Nùdutin intégré (F-002). Cf. `DECISIONS/ADR-001-nudf-cadrage.md` (renuméroté depuis ADR-002 le 2026-07-28).

### T-002 — Valider la stack technique
- **Description :** Décider langage(s), framework(s), base de données, infrastructure, et finaliser `DECISIONS/ADR-003-stack-technique.md`.
- **Priorité :** P0
- **Statut :** DONE
- **Responsable :** Propriétaire
- **Dépendances :** T-001 *(DONE)*
- **Date d'ouverture :** 2026-07-26
- **Date de clôture :** 2026-07-30
- **Commentaires :** **BROUILLON levé.** Tous les ADR Phase 1 (003..007+007a+007b) sont **Acceptés** le 2026-07-30. Cf. `CHANGELOG.md` (entrée « Acceptation ADR Phase 1 + Licence propriétaire »). Tâches techniques Strate A/B créées (T-020..T-040) et déblocables dès T-019.

### T-003 — Décrire l'état d'avancement métier
- **Description :** Compléter `PROJECT_STATUS.md` avec l'état réel si code existant, ou confirmer le démarrage à zéro.
- **Priorité :** P1
- **Statut :** CANCELLED
- **Responsable :** Propriétaire
- **Dépendances :** aucune
- **Date d'ouverture :** 2026-07-26
- **Date de clôture :** 2026-07-26
- **Commentaires :** Annulée — démarrage à zéro confirmé par F-002.

### T-004 — Définir les conventions de code
- **Description :** Compléter `CONTRIBUTING.md` avec les conventions de nommage, formatage (linter/formatter), tests, revues.
- **Priorité :** P1
- **Statut :** BACKLOG
- **Responsable :** Propriétaire
- **Dépendances :** T-002
- **Date d'ouverture :** 2026-07-26
- **Date de clôture :** —

### T-005 — Initialiser le dépôt Git
- **Description :** `git init`, premier commit, `.gitignore` adapté à la stack, `LICENSE` à choisir.
- **Priorité :** P1
- **Statut :** BACKLOG
- **Responsable :** Propriétaire
- **Dépendances :** T-002, T-004
- **Date d'ouverture :** 2026-07-26
- **Date de clôture :** —

### T-006 — Définir la licence
- **Description :** Choisir la licence (MIT, Apache-2.0, GPL, propriétaire…) et l'inscrire dans `LICENSE` et `README.md`.
- **Priorité :** P2
- **Statut :** DONE
- **Responsable :** Propriétaire (décision), Joker (rédaction)
- **Dépendances :** aucune
- **Date d'ouverture :** 2026-07-26
- **Date de clôture :** 2026-07-30
- **Commentaires :** **Licence propriétaire stricte (option P1)** retenue le 2026-07-30. `LICENSE` créé (© 2026 Nùdutin, tous droits réservés, juridiction béninoise, contact `contact@nudutin.com`). `README.md` §Licence mis à jour. La licence interdit explicitement la redistribution, la modification par des tiers et la désactivation des mécanismes d'audit (cf. art. 6 du LICENSE).

### T-007 — Mettre en place la CI/CD
- **Description :** Configurer pipeline d'intégration et de déploiement continus, conforme à la stack.
- **Priorité :** P2
- **Statut :** BACKLOG
- **Responsable :** —
- **Dépendances :** T-002, T-005
- **Date d'ouverture :** 2026-07-26
- **Date de clôture :** —

### T-008 — Décomposer le périmètre produit en user stories
- **Description :** Découper `PROJECT_CONTEXT.md` §2.2 (découverte géolocalisée, menus, comparaison, commande, vitrine, analytics) en user stories techniques, chacune avec critères d'acceptation.
- **Priorité :** P1
- **Statut :** BACKLOG
- **Responsable :** Propriétaire
- **Dépendances :** T-002
- **Date d'ouverture :** 2026-07-26
- **Date de clôture :** —

### T-009 — Modéliser les données (restaurants, menus, commandes, utilisateurs)
- **Description :** Schéma entités-relations, dictionnaire de données, contraintes d'intégrité. Source : `PROJECT_CONTEXT.md` §2.2.
- **Priorité :** P1
- **Statut :** BLOCKED
- **Responsable :** —
- **Dépendances :** T-002, T-008

### T-010 — Concevoir l'API (publique + restaurateur)
- **Description :** Endpoints REST/GraphQL, auth, contrats, pagination, schémas d'erreur. Cohérent avec §2.2.
- **Priorité :** P1
- **Statut :** BLOCKED
- **Responsable :** —
- **Dépendances :** T-002, T-008

### T-011 — Concevoir l'expérience géolocalisée
- **Description :** Stratégie de géolocalisation (GPS navigateur, IP, saisie d'adresse), rayon de recherche, performance. À documenter dans `docs/operations.md`.
- **Priorité :** P1
- **Statut :** BLOCKED
- **Responsable :** —
- **Dépendances :** T-002, T-008

### T-012 — Stratégie menu « régulièrement mis à jour »
- **Description :** Workflow restaurateur pour éditer le menu, fréquence, notification utilisateurs, versionning. Engagement de fraîcheur — point différenciant du positionnement.
- **Priorité :** P1
- **Statut :** BACKLOG
- **Responsable :** —
- **Dépendances :** T-008

### T-013 — Conformité RGPD & données personnelles
- **Description :** Données de géolocalisation = données personnelles. Définir base légale, consentement, durée de conservation, droit à l'oubli, DPO s'il y a lieu.
- **Priorité :** P0
- **Statut :** DONE
- **Responsable :** Propriétaire (décision), Joker (intégration)
- **Dépendances :** T-002
- **Date d'ouverture :** 2026-07-26
- **Date de clôture :** 2026-07-28
- **Commentaires :** Politique fixée par `ADR-002 — Politique de gestion des données de localisation utilisateur` (Accepté). Privacy by design : géolocalisation temporaire, jamais persistée, pas de table `user_locations`. Les engagements opérationnels (anonymisation, conservation des commandes, suppression des favoris/tokens) sont implémentés via `ADR-004 §5` et `ADR-007 §13`.

### T-014 — Rédiger ADR Phase 1 (Stack, Données, API, Monorepo, Sécurité)
- **Description :** Produire les 5 ADR (003-007) accompagnant T-002.
- **Priorité :** P0
- **Statut :** DONE
- **Responsable :** Propriétaire (décision), Joker (rédaction)
- **Dépendances :** T-001, T-013
- **Date d'ouverture :** 2026-07-28
- **Date de clôture :** 2026-07-28
- **Commentaires :** 5 ADR en BROUILLON. En attente de passage en REVIEW puis ACCEPTÉ. Annexes à créer (`docs/annexes/schema-v1.sql`, `docs/annexes/endpoints-v1.md`, `docs/annexes/error-codes.md`, `docs/annexes/owasp-mitigations-v1.md`) — sous-tâches T-014a..d.

### T-015 — Formaliser ADR-000c (cycle de vie ADR + limite 3 pages)
- **Description :** Amendement de la gouvernance : `BROUILLON → REVIEW → ACCEPTÉ`, max 3 pages.
- **Priorité :** P0
- **Statut :** DONE
- **Responsable :** Propriétaire (décision), Joker (rédaction)
- **Dépendances :** aucune
- **Date d'ouverture :** 2026-07-28
- **Date de clôture :** 2026-07-28
- **Commentaires :** ADR-000c Accepté le 2026-07-28.

### T-016 — Implémenter l'architecture de sécurité (ADR-007)
- **Description :** Mettre en œuvre les engagements d'ADR-007 : Argon2id, CSP, HSTS, HTTPS, rate limiting, audit log, rotation des secrets, masquage PII Sentry.
- **Priorité :** P0
- **Statut :** BLOCKED
- **Responsable :** —
- **Dépendances :** T-002 (ADR-007 ACCEPTÉ), T-005
- **Date d'ouverture :** 2026-07-28
- **Date de clôture :** —

### T-017 — Annexes des ADR (hors limite de taille)
- **Description :** Produire les annexes référencées par ADR-003..007 :
  - `docs/annexes/schema-v1.sql` (ADR-004)
  - `docs/annexes/endpoints-v1.md` (ADR-005)
  - `docs/annexes/error-codes.md` (ADR-005)
  - `docs/annexes/owasp-mitigations-v1.md` (ADR-007)
- **Priorité :** P1
- **Statut :** DONE
- **Responsable :** Joker
- **Dépendances :** T-014 (DONE)
- **Date d'ouverture :** 2026-07-28
- **Date de clôture :** 2026-07-28
- **Commentaires :** 4 annexes + `docs/annexes/README.md` produits. Aucun ADR Accepté n'a été modifié. Annexes prêtes à servir de référence à l'implémentation dès Acceptation des ADR parents.

### T-018 — Décomposer Strates A et B en tâches techniques
- **Description :** Découper les Strates A (8 fondations) et B (13 cœur produit) du brief propriétaire en tâches techniques granulaires, chacune avec critères d'acceptation et estimation.
- **Priorité :** P1
- **Statut :** BACKLOG
- **Responsable :** —
- **Dépendances :** T-002 (ADR-003..007 ACCEPTÉ)

### T-018 — Décomposer Strates A et B en tâches techniques
- **Description :** Découper les Strates A (8 fondations) et B (13 cœur produit) en tâches techniques T-020..T-040.
- **Priorité :** P1
- **Statut :** DONE
- **Responsable :** Joker
- **Dépendances :** T-014 (DONE), T-017 (DONE)
- **Date d'ouverture :** 2026-07-28
- **Date de clôture :** 2026-07-28
- **Commentaires :** 21 tâches créées (T-020..T-040), toutes `BACKLOG` et `BLOCKED` par l'Acceptation des ADR-003..007+007a+007b. Estimation : XS (≤ 2h) / S (≤ 1 jour) / M (1-3 jours) / L (1 semaine). Priorités recalibrées : P0 = sécurité/auth/setup, P1 = cœur produit, P2 = polish.

### T-019 — Initialiser le monorepo (T-005)
- **Description :** Former la structure `apps/web`, `apps/api`, `packages/`, `pnpm-workspace.yaml`, `turbo.json`, `docker-compose.yml`, premier commit (sans code applicatif, juste la structure et la documentation existante).
- **Priorité :** P0
- **Statut :** DONE
- **Responsable :** Propriétaire (signal de démarrage), Joker (exécution)
- **Dépendances :** T-002 (DONE — ADR-006 Accepté)
- **Date d'ouverture :** 2026-07-28
- **Date de clôture :** 2026-07-30
- **Commentaires :** **DONE** — exécuté sans remote (instruction propriétaire 2026-07-30, plateforme Git = GitHub). Outils locaux vérifiés : Node 22.14.0, npm 11.13.0, pnpm 11.18.0 (installé via `npm i -g pnpm@latest`), Composer 2.8.10, PHP 8.4.10, Git 2.49.0, Docker 29.2.1, Docker Compose v5.0.2. Structure créée : `apps/{web,api}` + `packages/{shared-types,eslint-config}` (placeholders README), `pnpm-workspace.yaml`, `turbo.json` (license `UNLICENSED`), `docker-compose.yml` (PostGIS 16-3.4-alpine, Redis 7-alpine, mailhog), `.gitignore` durci (Node, PHP, Laravel, Next.js, env, IDE, OS, `.claude/`), `.nvmrc` (20), `.php-version` (8.3), `.editorconfig`. Commits sur `main` : `67f8a49 chore(gouvernance): bootstrap documentaire initial` (33 fichiers) ; `8f5ecc1 chore(monorepo): bootstrap structure Turborepo + Docker` (12 fichiers). Branche par défaut renommée `master → main` (cf. ADR-006 §3). Divergences locales documentées dans `docs/annexes/adr-divergences-locales.md` (Node 22 vs 20 LTS, PHP 8.4 vs 8.3, identité Git @gmail.com vs @nudutin.com). Remote GitHub à ajouter ultérieurement. **B-009 levé**. Déblocage des T-020..T-040 (Strates A+B). Cf. CHANGELOG.md entrée 2026-07-30.

---

## Strate A — Fondations (P0)

### T-020 — Initialiser le projet Laravel 12 (apps/api)
- **Description :** `composer create-project laravel/laravel apps/api`, configuration PHP 8.3, `.env.example`, install Sanctum, Spatie Permission, MediaLibrary, QueryBuilder, Pusher PHP, FedaPay SDK.
- **Critères d'acceptation :** `php artisan --version` affiche Laravel 12 ; `composer.lock` committé ; `.env.example` documente toutes les variables.
- **Estimation :** S
- **Priorité :** P0
- **Statut :** BACKLOG
- **Dépendances :** ADR-003 Accepté, T-019

### T-021 — Initialiser le projet Next.js 14 (apps/web)
- **Description :** `pnpm create next-app apps/web --typescript --tailwind --app`, install TanStack Query, Zustand, Zod, next-intl, next-pwa, shadcn/ui, configuration TypeScript strict (`strict: true`, `noUncheckedIndexedAccess: true`).
- **Critères d'acceptation :** `pnpm dev` démarre ; `tsc --noEmit` passe sans erreur ; `tailwind.config.ts` configuré ; `next.config.js` avec PWA + i18n.
- **Estimation :** S
- **Priorité :** P0
- **Statut :** DONE (2026-08-11)
- **Dépendances :** ADR-003 Accepté, T-019
- **Clôturée par :** Joker — see CHANGELOG entry « Bootstrap Next.js 14 (T-021) ». Stack applicative complète installée (TanStack Query 5, Zustand 5, Zod 3, next-intl 3, `@ducanh2912/next-pwa`, shadcn/ui), `noUncheckedIndexedAccess: true`, middleware i18n, manifest PWA. Icônes PWA `icon-192.png` / `icon-512.png` à fournir par le design.

### T-022 — Setup environnement local (docker-compose)
- **Description :** `docker-compose.yml` avec services Postgres 16 (extensions PostGIS/uuid-ossp/pgcrypto activées par la migration Laravel 000001 — l'auto-chargement `initdb.d/` est **désactivé** depuis F-012 du 2026-08-13), Redis 7, mailhog. Ports et volumes documentés.
- **Critères d'acceptation :** `docker compose up -d` démarre les 3 services ; après `php artisan migrate` (côté API), `psql -c 'SELECT postgis_version();'` répond ; `redis-cli ping` répond PONG.
- **Estimation :** S
- **Priorité :** P0
- **Statut :** BACKLOG
- **Dépendances :** ADR-003 Accepté, T-019, F-012 (convergence schéma)

### T-023 — Configurer le pipeline CI (GitHub Actions)
- **Description :** `.github/workflows/ci.yml` avec 3 jobs : `lint` (ESLint + Prettier + Pint), `test` (Jest + PHPUnit avec Postgres+PostGIS en service), `build` (`turbo run build`, `composer install`, `tsc --noEmit`). Bloqueur si vulnérabilité Dependabot critical/high non résolue.
- **Critères d'acceptation :** PR ouverte déclenche les 3 jobs ; badge dans README ; premier `turbo run build` réussit.
- **Estimation :** M
- **Priorité :** P0
- **Statut :** BACKLOG
- **Dépendances :** T-020, T-021, T-022

### T-024 — Implémenter la base de données (migrations + seeders)
- **Description :** Migrations Laravel — source de vérité applicative unique depuis F-012 (2026-08-13). 13 fichiers déjà en place (cf. `apps/api/database/migrations/2026_08_11_000001..000013`) — diff structurel avec `schema-v1.sql` = 0 (validé). Reste à écrire les **seeders** : 1 admin, 3 restaurants de test, 1 client, 8 plats, 2 catégories par restaurant.
- **Critères d'acceptation :** `php artisan migrate` (sans `fresh`) crée toutes les tables sur volume vierge ; `php artisan db:seed` peuple les données de test ; tests d'intégrité passent.
- **Estimation :** M
- **Priorité :** P0
- **Statut :** BACKLOG
- **Dépendances :** T-020, F-012, ADR-004 Accepté

### T-025 — Authentification multi-rôle (Sanctum + Spatie)
- **Description :** Endpoints `/api/v1/auth/{register,login,logout,forgot-password,reset-password,me}` avec validation Form Request, hashing Argon2id (≥ 10 chars), rate limiting `/auth/*` 10 req/min, émet token Sanctum, vérifie e-mail obligatoire pour endpoints protégés.
- **Critères d'acceptation :** Tests Feature par endpoint (succès, échec credentials, échec email non vérifié, rate limit) ; `php artisan test --filter=Auth` 100 % green ; OWASP A07 couvert.
- **Estimation :** L
- **Priorité :** P0
- **Statut :** BACKLOG
- **Dépendances :** T-024, T-020, ADR-007a Accepté

### T-026 — Modèle Eloquent + Policies + Resources
- **Description :** 12 modèles Eloquent (Users, Restaurants, Categories, Dishes, Orders, OrderItems, Reviews, Favorites, Conversations, Messages, Subscriptions, PaymentGateways) avec relations, casts (JSONB, geography), soft delete, et **Policy** par modèle ressource (RestaurantPolicy, DishPolicy, OrderPolicy, ReviewPolicy, MessagePolicy, etc.).
- **Critères d'acceptation :** `php artisan policy:list` liste toutes les policies ; tests `actingAs` pour chaque policy couvrent les 3 cas (allowed, denied, owner) ; API Resources pour toutes les réponses.
- **Estimation :** L
- **Priorité :** P0
- **Statut :** BACKLOG
- **Dépendances :** T-024, T-025

### T-027 — Configuration Pusher + Cloudinary + Sentry
- **Description :** Configurer les variables d'env Pusher (`PUSHER_*`), Cloudinary (`CLOUDINARY_URL`), Sentry (masquage PII côté `beforeSend`). Test d'envoi de message et d'upload d'image bout-en-bout.
- **Critères d'acceptation :** Message Pusher émis reçu côté client ; image uploadée sur Cloudinary accessible publiquement ; événement Sentry de test 5xx visible avec PII filtrée (email, lat/lng, token absents).
- **Estimation :** S
- **Priorité :** P0
- **Statut :** BACKLOG
- **Dépendances :** T-020, ADR-003 Accepté, ADR-007 Accepté

---

## Strate B — Cœur produit (P1)

### T-028 — Page d'accueil + recherche géolocalisée
- **Description :** Page `/` avec champ de recherche, bouton « restaurants à proximité » (demande permission géoloc navigateur), fallback saisie manuelle (ville, quartier, nom).
- **Critères d'acceptation :** Demande de permission conforme ADR-002 §2.1 ; refus → alternatives visibles ; localisation envoyée via `?lat=&lng=&radius=` ; Lighthouse perf ≥ 90 sur mobile.
- **Estimation :** M
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-025, T-026, T-021

### T-029 — Liste des restaurants (filtres, tri, pagination)
- **Description :** Page `/restaurants` consommant `GET /api/v1/restaurants`, filtres (cuisine, prix, distance), tri (`-rating`, `distance`), pagination (cf. ADR-005 §5).
- **Critères d'acceptation :** Filtres fonctionnels ; tri respecte whitelist serveur ; pagination Spatie QueryBuilder ; tests E2E Playwright couvrent 5 scénarios de filtre.
- **Estimation :** M
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-028

### T-030 — Page détail restaurant + menu structuré
- **Description :** Page `/restaurants/[slug]` consommant `GET /api/v1/restaurants/{slug}` + `/menu`, affiche catégories groupées, horaires, géoloc, plats, avis.
- **Critères d'acceptation :** Schema.org `Restaurant` JSON-LD présent ; OG tags corrects ; menu structuré `{ categories: [ {category, dishes} ] }` rendu sans état intermédiaire ; SEO Lighthouse ≥ 95.
- **Estimation :** M
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-029

### T-031 — Page détail plat + recherche de plats
- **Description :** Page `/dishes/[id]` + page `/dishes/search?q=`. Affichage ingrédients, allergènes, prix, disponibilité.
- **Critères d'acceptation :** Recherche full-text sur `name`, `description` ; plat indisponible clairement signalé ; lien vers restaurant parent.
- **Estimation :** S
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-029

### T-032 — Panier persistant (localStorage + DB)
- **Description :** Store Zustand `useCartStore` avec persistance localStorage. Au login, fusion avec panier DB. Vérification disponibilité et prix à chaque étape.
- **Critères d'acceptation :** Panier survit à un refresh ; fusion client ↔ DB sans doublons ; alerte si prix changé (`ORDER_DISH_PRICE_CHANGED`).
- **Estimation :** M
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-025, T-031

### T-033 — Checkout + intégration FedaPay
- **Description :** Page `/checkout`, validation adresse, choix paiement, `POST /api/v1/payment/init`, redirection vers FedaPay, gestion retour + webhook.
- **Critères d'acceptation :** Mode sandbox par défaut en dev/staging ; live uniquement en production ; signature webhook vérifiée ; commande créée en `pending` puis `confirmed` après `payment_status = captured`.
- **Estimation :** L
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-032, ADR-003 Accepté

### T-034 — Confirmation commande + notification restaurant
- **Description :** Page `/orders/[id]` côté client, push Pusher `private-restaurant.{id}` événement `order.created`, email récapitulatif (via mailhog en dev).
- **Critères d'acceptation :** Restaurant reçoit notification < 5 s après paiement ; client voit confirmation avec timeline ; tests Feature sur transition de statut.
- **Estimation :** M
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-033, T-027

### T-035 — Dashboard restaurant (stats de base)
- **Description :** Page `/restaurant/dashboard`, agrégations SQL (commandes du jour, CA, panier moyen, top plats), `GET /api/v1/restaurant/dashboard/stats?period=...`.
- **Critères d'acceptation :** Stats cohérentes avec table `orders` ; cache Redis 5 min ; tests Feature sur calculs.
- **Estimation :** M
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-026, T-029

### T-036 — CRUD catégories + plats (côté restaurant)
- **Description :** Pages `/restaurant/menu`, composants liste/édition, upload image plat vers Cloudinary via signed upload preset.
- **Critères d'acceptation :** Soft delete respecté ; ordre d'affichage modifiable (drag & drop) ; image redimensionnée par Cloudinary (max 1200x1200).
- **Estimation :** L
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-035, T-027

### T-037 — Gestion des commandes côté restaurant
- **Description :** Page `/restaurant/orders`, filtres par statut, transitions valides uniquement (`pending → confirmed → preparing → ready → delivered`), push Pusher `order.status_changed` vers le client.
- **Critères d'acceptation :** Transitions invalides bloquées avec `ORDER_INVALID_TRANSITION` ; Pusher émis < 2 s ; tests Feature par transition.
- **Estimation :** M
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-034, T-035

### T-038 — Messagerie temps réel client ↔ restaurant (Pusher)
- **Description :** Page `/messages`, channel `private-conversation.{id}`, `POST /api/v1/client/conversations/{id}/messages`, broadcast `message.new`, `is_read` géré.
- **Critères d'acceptation :** Latence < 1 s ; auth channel via Sanctum ; messages persistés en DB ; pas de WebSocket si refus client (fallback polling 30 s).
- **Estimation :** M
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-026, T-027

### T-039 — Avis client après commande
- **Description :** Page de notation accessible 1 jour après livraison, `POST /api/v1/client/orders/{id}/review`, réponse restaurateur via `POST /api/v1/restaurant/reviews/{id}/respond`, recalcul `rating_average` via observer.
- **Critères d'acceptation :** 1 seul avis par commande (`UNIQUE order_id`) ; note recalculée atomiquement ; tests sur trigger/observer.
- **Estimation :** S
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-034

### T-040 — Favoris
- **Description :** Page `/favorites`, `POST /api/v1/client/favorites` (toggle), `DELETE /api/v1/client/favorites/{restaurant_id}`, affichage liste paginée.
- **Critères d'acceptation :** UNIQUE(client_id, restaurant_id) respecté ; toggle idempotent (POST = ajout, DELETE = retrait) ; tests Feature sur toggle.
- **Estimation :** S
- **Priorité :** P1
- **Statut :** BACKLOG
- **Dépendances :** T-029, T-025

---

## Tâches terminées

| ID | Titre | Clôturée le | Auteur |
|---|---|---|---|
| T-000 | Bootstrap documentaire | 2026-07-26 | Joker |
| T-001 | Description fonctionnelle du projet | 2026-07-26 | Joker |
| T-013 | Conformité RGPD & données personnelles | 2026-07-28 | Propriétaire (décision) + Joker |
| T-014 | ADR Phase 1 (003-007) | 2026-07-28 | Propriétaire (décision) + Joker |
| T-015 | ADR-000c (gouvernance) | 2026-07-28 | Propriétaire (décision) + Joker |
| T-017 | Annexes des ADR (4 fichiers) | 2026-07-28 | Joker |
| T-018 | Décomposition Strates A + B (T-020..T-040) | 2026-07-28 | Joker |
| T-002 | Validation de la stack technique (Acceptation ADR-003..007) | 2026-07-30 | Propriétaire (décision) + Joker |
| T-006 | Définition de la licence (propriétaire P1) | 2026-07-30 | Propriétaire (décision) + Joker |
| T-019 | Initialisation du monorepo (T-005) | 2026-07-30 | Propriétaire (signal) + Joker |
| T-020 | Initialiser le projet Laravel 12 (`apps/api`) | 2026-08-11 | Joker |
| T-021 | Initialiser le projet Next.js 14 (`apps/web`) | 2026-08-11 | Joker |
| F-012 | Convergence `schema-v1.sql` → migrations Laravel | 2026-08-13 | Joker |

---

## Tâches annulées

*Aucune.*

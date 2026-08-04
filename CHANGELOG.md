```
Version      : 0.1.1
Auteur       : Joker
Date         : 2026-07-30
Compatibilité: AICP 1.x · APC 1.x
Statut       : Bootstrap
```

# CHANGELOG

> Journal de toutes les modifications du projet.
> Conformément à l'AICP §3 et à l'APC, **toute intervention** y est consignée.

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le versionnement [SemVer](https://semver.org/lang/fr/) (à partir de la version 0.2.0).

---

## [Non publié] — Charte d'ingénierie adoptée (En vigueur)

### Ajouté
- **`docs/standards/software-engineering-principles.md`** — Charte d'ingénierie logicielle du projet `nudf`, statut **En vigueur**. Document distinct des ADR : il encode une **doctrine permanente** (principes opposables) là où les ADR figent des décisions ponctuelles.
- 10 sections, principes couverts : principes fondateurs, modularité/SRP, procédure de refactorisation, lecture complète et gestion du contexte, vérification systématique, simplicité, architecture cible, communication, articulation avec les autres documents, exceptions et dérogations, entrée en vigueur.
- Ajustements intégrés suite à revue propriétaire : suppression de la mention « Auteur : Joker », ajout d'une section « Principes fondateurs » (prévalence sur préférences individuelles), reformulation des §3 (compréhension suffisante) et §4 (analyse d'impact proportionnée), ajout d'un §5 « Simplicité », correction de la coquille « priorité równi ».

### Modifié
- `docs/README.md` — D-000 passe de **Brouillon** à **En vigueur**.
- `docs/standards/software-engineering-principles.md` — bloc d'en-tête simplifié (Auteur retiré), renumérotation des sections, références croisées internes corrigées (§8.1 au lieu de §7.1, §4.2 au lieu de §4), références à `docs/annexes/adr-divergences-locales.md` remplacées par « entrée dédiée dans CHANGELOG.md ».

### Sécurité
- Aucune modification de sécurité. Les principes adoptés incluent ceux déjà couverts par ADR-007 et 007a/007b (séparation des responsabilités, vérification systématique), sans les contredire.

---

## [Non publié] — Initialisation du monorepo Git (T-019)

### Ajouté
- **T-019 — Initialisation du monorepo** (DONE). Sans code applicatif, conformément à ADR-006 et à l'instruction propriétaire « Aucun code applicatif avant mon signal pour T-019 ».
- Structure monorepo :
  - `apps/web/` + `apps/api/` (placeholders README, code applicatif à venir — T-020/T-021)
  - `packages/shared-types/` + `packages/eslint-config/` (placeholders README)
- Fichiers de configuration racine :
  - `pnpm-workspace.yaml` — workspaces `apps/*` + `packages/*` (ADR-006 §1)
  - `turbo.json` — tasks `build`/`lint`/`test`/`dev`/`clean`, license `UNLICENSED`, `globalDependencies: [tsconfig.json, .env]`
  - `.nvmrc` — `20` (Node 20 LTS imposé par ADR-006 §7)
  - `.php-version` — `8.3` (ADR-003 §Backend)
  - `.editorconfig` — conventions communes (ADR-006 §7)
  - `.gitignore` — durci (Node, PHP, Laravel, Next.js, env, IDE, OS, `.claude/`)
- `docker-compose.yml` — Postgres `postgis/postgis:16-3.4-alpine` (cf. ADR-004), Redis 7-alpine, mailhog. Healthchecks, volumes nommés, réseau `nudf-network`. Vérifié par `docker compose config`.
- `docs/annexes/adr-divergences-locales.md` — divergences locales documentées (Node 22 vs 20 LTS, PHP 8.4 vs 8.3, identité Git @gmail.com vs @nudutin.com) **sans modifier** d'ADR Accepté (cf. APC §15 + ADR-000c).

### Modifié
- `TASKS.md` — T-019 → DONE (date de clôture 2026-07-30, entrée ajoutée au tableau récapitulatif).
- `PROJECT_STATUS.md` — version 0.4.0 → 0.4.1 ; F-008 ajoutée (monorepo Git, 2 commits, branche `main`) ; B-009 levé ; section « Prochaines actions » réécrite pour pointer vers T-020 (Laravel) puis T-021 (Next.js).
- `README.md` — non modifié à ce stade (la section « Démarrage rapide » reste générique jusqu'à T-020).

### Commits (branche `main`)
- `67f8a49 chore(gouvernance): bootstrap documentaire initial` — 33 fichiers (ADR, LICENSE, README, docs/, annexes/, .ai/)
- `8f5ecc1 chore(monorepo): bootstrap structure Turborepo + Docker` — 12 fichiers (config monorepo, docker-compose, placeholders apps/packages)
- Branche par défaut renommée `master → main` (cf. ADR-006 §3).
- **Remote GitHub** non configuré (instruction propriétaire « procede pour le moment sans remote » ; plateforme cible = GitHub).

### Sécurité
- Aucun changement de sécurité. La licence propriétaire `LICENSE` (art. 6) interdit toute désactivation des mécanismes d'audit `ADR-007b §5` ; inchangé.
- `.gitignore` exclut `.env*`, `node_modules/`, `vendor/`, `storage/framework/cache/`, `storage/logs/`, `.claude/`, `coverage/`, etc. — aucun secret applicatif ne peut être commité par erreur.
- `docs/annexes/adr-divergences-locales.md` consigne l'identité Git locale `@gmail.com` et la mitigation prévue (passage à `@nudutin.com` dès que l'alias développeur sera actif).

---

## [Non publié] — Acceptation ADR Phase 1 + Licence propriétaire

### Ajouté
- **Licence propriétaire** — fichier `LICENSE` créé (option P1, « Tous droits réservés »). © 2026 Nùdutin — `contact@nudutin.com`. Couvre : réservation exclusive, utilisations internes autorisées, utilisations tierces interdites, propriété intellectuelle, lien avec les engagements RGPD (ADR-002) et sécurité (ADR-007/007a/007b), absence de garantie, juridiction béninoise.

### Modifié
- **Promotion `REVIEW → ACCEPTÉ`** des 7 ADR de la Phase 1, le 2026-07-30, par décision explicite du propriétaire (Option B — cycle `BROUILLON → REVIEW → ACCEPTÉ` respecté, cf. ADR-000c) :
  - `ADR-003` — Stack technique *(Accepté)*
  - `ADR-004` — Architecture des données *(Accepté)*
  - `ADR-005` — Stratégie API *(Accepté)*
  - `ADR-006` — Monorepo & CI/CD *(Accepté)*
  - `ADR-007` — Architecture de sécurité *(Accepté, parent)*
  - `ADR-007a` — Authentification & autorisation *(Accepté, enfant)*
  - `ADR-007b` — Chiffrement, secrets, audit, backups *(Accepté, enfant)*
- `README.md` — bascule en Phase 2 (Implémentation prête) ; section « Licence » renseignée (référence à `LICENSE` + adresse de contact) ; section « Démarrage rapide » pré-renseignée pour T-019. Version 0.3.0 → 0.4.0.
- `PROJECT_STATUS.md` — version 0.3.0 → 0.4.0 ; F-006 → DONE ; B-007 levé ; phase → 2. *(cf. MAJ détaillées dans fichier).*
- `TASKS.md` — T-002 → DONE ; T-006 → DONE *(à reporter).*

### Sécurité
- Aucun changement de sécurité. La promotion des ADR en `Accepté` **gèle** leurs engagements et rend toute modification ultérieure nécessairement créatrice d'un ADR `supersede-*` (cf. APC §15 + ADR-000c).
- La licence propriétaire interdit explicitement (art. 6) toute désactivation ou altération des mécanismes d'audit et de journalisation prévus par `ADR-007b §5`.

---

## [Non publié] — Phase 1 : Annexes + décomposition technique (BROUILLON)

### Ajouté
- **Annexes ADR** (référencées par ADR-003..007+007a+007b, hors limite de taille — ADR-000c §2) :
  - `docs/annexes/README.md` — index des annexes
  - `docs/annexes/schema-v1.sql` — schéma SQL complet des 12 tables + PostGIS + indexes + ENUM + triggers, **exécutable** (`BEGIN; ... COMMIT;`) — ADR-004
  - `docs/annexes/endpoints-v1.md` — catalogue exhaustif des ~50 endpoints REST v1, regroupés par domaine (auth, restaurants, dishes, client, restaurant, admin, payment, realtime) — ADR-005
  - `docs/annexes/error-codes.md` — ~80 codes d'erreur applicatifs (`AUTH_*`, `ORDER_*`, `PAYMENT_*`, `GEO_*`, etc.), format uniforme `{ error: { code, message, details } }` — ADR-005
  - `docs/annexes/owasp-mitigations-v1.md` — matrice OWASP Top 10 × mitigations Nùdutin, indicateurs de suivi — ADR-007
- **21 tâches techniques T-020..T-040** dans `TASKS.md` :
  - **Strate A (P0)** — T-020 init Laravel 12, T-021 init Next.js 14, T-022 docker-compose, T-023 CI, T-024 migrations+seeders, T-025 auth multi-rôle, T-026 modèles/Policies/Resources, T-027 Pusher+Cloudinary+Sentry
  - **Strate B (P1)** — T-028 home + géoloc, T-029 liste restaurants, T-030 détail restaurant + menu, T-031 détail plat + recherche, T-032 panier persistant, T-033 checkout FedaPay, T-034 confirmation + notif, T-035 dashboard resto, T-036 CRUD catégories/plats, T-037 gestion commandes, T-038 messagerie temps réel, T-039 avis, T-040 favoris
- T-017 → DONE ; T-018 → DONE.

### Modifié
- `TASKS.md` — section « Strate A — Fondations (P0) » + « Strate B — Cœur produit (P1) » ajoutée ; table « Tâches terminées » augmentée (T-017, T-018).
- `TASKS.md` — lien cassé `T-001 §Commentaires` (référençait `ADR-002-nudf-cadrage.md` au lieu de `ADR-001-nudf-cadrage.md`) corrigé.
- `PROJECT_STATUS.md` — F-006 enrichie (« Annexes prêtes ») ; B-008 levé ; section 6 « Dette technique » mise à jour (annexes sorties, B-008 levé) ; section 8 « Prochaines actions » réordonnée.
- `docs/annexes/README.md` — créé (index des annexes).

### Corrigé
- Lien cassé `TASKS.md §T-001` vers `ADR-002-nudf-cadrage.md` (ancien chemin pré-renumérotation) — corrigé en `ADR-001-nudf-cadrage.md`.

### Sécurité
- Aucune modification de sécurité. Les annexes `owasp-mitigations-v1.md` et `error-codes.md` **documentent** les engagements d'ADR-007 / 007a / 007b mais ne les modifient pas.

---

## [Non publié] — Phase 1 : Fondation technique (BROUILLON)

### Ajouté
- **ADR-000b** — Renumérotation des ADR (Accepté). Libère ADR-002 pour la politique RGPD.
- **ADR-000c** — Amendement de la gouvernance (Accepté). Cycle `BROUILLON → REVIEW → ACCEPTÉ` ; limite 3 pages par ADR.
- **ADR-001** — Cadrage produit Nùdutin (Accepté, renuméroté depuis ADR-002). Nom commercial `Nùdutin`, slug `nudf`, périmètre v1.
- **ADR-002** — Politique de gestion des données de localisation utilisateur (Accepté). Privacy by design : géoloc temporaire, jamais persistée.
- **ADR-003** — Stack technique (BROUILLON). Frontend Next.js 14 + TS strict + Tailwind/shadcn + TanStack Query + Zustand + Zod + next-intl + next-pwa. Backend Laravel 12 + PHP 8.3 + Sanctum + Spatie × 3 + Pusher + FedaPay. PostgreSQL 16 + PostGIS + Redis. Vercel + Render + Cloudinary + Sentry.
- **ADR-004** — Architecture des données (BROUILLON). 12 tables, `geography(Point, 4326)`, JSONB, soft delete, anonymisation sur suppression de compte.
- **ADR-005** — Stratégie API (BROUILLON). REST, `/api/v1/...`, Sanctum token, pagination, format d'erreur uniforme, Pusher pour temps réel, rate limiting.
- **ADR-006** — Monorepo & CI/CD (BROUILLON). Turborepo + pnpm workspaces, structure `apps/{web,api}` + `packages/{shared-types,eslint-config}`, GitHub Actions (lint/test/build), Docker, Render + Vercel, Conventional Commits, squash and merge.
- **ADR-007** — Architecture de sécurité (BROUILLON, **parent**). Gouvernance, OWASP Top 10, politique de dépendances, Sentry avec masquage PII systématique (emails, IP, GPS, tokens, `Authorization`), politique de mises à jour.
- **ADR-007a** — Authentification & autorisation (BROUILLON, **enfant** de 007). Argon2id, mots de passe ≥ 10 chars, Sanctum, Spatie Permission, sessions, cookies, HTTPS, HSTS, CSP, CSRF, SameSite=Lax.
- **ADR-007b** — Chiffrement, secrets, audit, backups (BROUILLON, **enfant** de 007). Chiffrement au repos et en transit, rotation trimestrielle des secrets, audit log 12 mois, backups quotidiens (RPO ≤ 24h), stratégie de clés.
- 7 nouvelles tâches dans `TASKS.md` : **T-013** (RGPD, DONE), **T-014** (ADR Phase 1, DONE), **T-015** (ADR-000c, DONE), **T-016** (sécurité, BLOCKED), **T-017** (annexes, BACKLOG), **T-018** (Strates A+B, BACKLOG), **T-019** (init monorepo, BLOCKED).

### Modifié
- `README.md` — bascule en Phase 1 BROUILLON ; section « Démarrage rapide » pré-renseignée.
- `PROJECT_CONTEXT.md` — §5 référence désormais ADR-000b/000c/001-007 ; §6 « Architecture (résumé) » référence ADR-003..007 au lieu d'un placeholder.
- `ARCHITECTURE.md` — diagramme C0 de haut niveau inséré (utilisateur → Vercel/Next.js → Render/Laravel → Postgres+PostGIS / Redis / Pusher / Cloudinary). §3 et §4 pointent vers les ADR.
- `PROJECT_STATUS.md` — Phase 0.2 → Phase 1. F-003 (RGPD), F-004 (rénumérotation), F-005 (gouvernance amendée) ajoutées. F-006 en cours. Blocages recalculés (B-007..B-009). Dette technique recomptabilisée. Version 0.2.0 → 0.3.0.
- `TASKS.md` — T-013 → DONE. T-002 reste BLOCKED mais avec rédaction signalée. T-014..T-019 ajoutées. Tâches terminées mises à jour.
- `ADR-003-stack-technique.md` — précision « Laravel 12 » (vs Laravel 11 initialement indiqué) pour cohérence avec Next.js 14.

### Corrigé
- Liens cassés entre `PROJECT_CONTEXT.md` §5, `ARCHITECTURE.md` §4 et les fichiers `ADR-*.md` après la renumérotation (ADR-001 / ADR-002 pointaient encore vers les anciens chemins).
- Incohérence entre `TASKS.md` (T-013 BACKLOG) et `ADR-002 §Notes` (T-013 marqué DONE par l'ADR) — alignement appliqué.
- Incohérence entre `HANDOVER.md` (« B-006 RGPD ouvert ») et l'état réel (B-006 levé par ADR-002 Accepté) — corrigé par l'ajout d'une nouvelle entrée session.

### Sécurité
- Aucun changement de code (aucun code applicatif n'est écrit).
- **Politique de sécurité** désormais centralisée dans **ADR-007** (BROUILLON) couvrant : Argon2id, mots de passe ≥ 10 caractères, HTTPS obligatoire, HSTS 1 an, CSP strict, CSRF, SameSite=Lax, audit log 12 mois, rotation trimestrielle des secrets, Sentry avec `sendDefaultPii: false` et masquage explicite de `email`, `phone`, `lat`, `lng`, `token`, `Authorization`, `cookies`.
- **Droit à l'effacement** : mécanisme d'anonymisation `users` + cascade favoris/messages, avec conservation des commandes pour obligations comptables (cf. ADR-004 §5, ADR-007 §13).

---

## [Non publié] — Phase 0.2 : Cadrage métier Nùdutin

### Ajouté
- **ADR-002** *(renuméroté ADR-001 le 2026-07-28)* — Adoption du nom commercial `Nùdutin`, du slug technique `nudf`, et du périmètre fonctionnel v1 (utilisateurs : découverte géolocalisée, menus à jour, comparaison, commande ; restaurateurs : vitrine, visibilité, analytics).
- 6 nouvelles tâches dans `TASKS.md` :
  - **T-008** — Décomposer le périmètre produit en user stories (P1, BLOCKED par T-002)
  - **T-009** — Modéliser les données (P1, BLOCKED)
  - **T-010** — Concevoir l'API (P1, BLOCKED)
  - **T-011** — Concevoir l'expérience géolocalisée (P1, BLOCKED)
  - **T-012** — Stratégie menu « régulièrement mis à jour » (P1, BACKLOG)
  - **T-013** — Conformité RGPD & données personnelles (P0, BACKLOG) — **BLOCANT JURIDIQUE**

### Modifié
- `README.md` — adoption du nom `Nùdutin`, ajout d'une section « Description produit » synthétisant la proposition de valeur utilisateur et restaurateur. Version 0.1.0 → 0.2.0.
- `PROJECT_CONTEXT.md` — §1 Vision, §2.1 Objectif principal, §2.2 Objectifs secondaires, §7 Glossaire (NUDF / Nùdutin) complétés. §2.3, §3, §6 restent dépendants de T-002.
- `PROJECT_STATUS.md` — Phase 0 → Phase 0.2 « Cadrage métier ». B-001 levé. Ajout blocages B-003, B-004, B-005. Section 1.1 — F-002 ajoutée.
- `TASKS.md` — T-001 → DONE. T-003 → CANCELLED (démarrage à zéro confirmé). T-008..T-013 ajoutées.

### Corrigé
- Chaîne de caractères parasites insérée involontairement dans une cellule du glossaire (`PROJECT_CONTEXT.md` §7) et dans `ADR-002 §Décision/1` — corrigée en relecture de phase VERIFY. Consignée ici pour transparence (AICP §10).

### Sécurité
- Aucune modification de sécurité à ce stade. **Alerte** : la géolocalisation utilisateur déclenche la tâche **T-013** (conformité RGPD, P0).

---

## [Non publié] — Phase 0 : Bootstrap documentaire

### Ajouté
- Création de l'infrastructure documentaire conforme à l'AICP et à l'APC :
  - `README.md` — point d'entrée
  - `PROJECT_CONTEXT.md` — vision, objectifs, contraintes
  - `PROJECT_STATUS.md` — état d'avancement
  - `CHANGELOG.md` — ce fichier
  - `TASKS.md` — liste de tâches
  - `ARCHITECTURE.md` — architecture technique
  - `CONTRIBUTING.md` — guide de contribution
  - `CODE_OF_CONDUCT.md` — règles de conduite
  - `docs/README.md` — index documentaire
  - `DECISIONS/ADR-000-bootstrap-gouvernance.md` — première décision
  - `DECISIONS/ADR-001-stack-technique.md` — première décision technique (à compléter)
  - `.ai/INDEX.md`, `.ai/AGENT_RULES.md`, `.ai/HANDOVER.md`, `.ai/SESSION_LOG.md`, `.ai/PROMPT_CONTEXT.md`
- Création de l'arborescence `docs/`, `DECISIONS/`, `.ai/`

### Modifié
- *Aucun (projet vide).*
- *(Phase DOCUMENT, post-vérification)* Correction d'un lien cassé dans `PROJECT_CONTEXT.md` §5 (ADR-001 pointait vers `ADR-001.md` au lieu de `ADR-001-stack-technique.md`).

### Déprécié
- *Aucun.*

### Supprimé
- *Aucun.*

### Corrigé
- *Aucun.*

### Sécurité
- *Aucun changement à ce stade.*

---

## Historique des entrées

| Date | Version | Auteur | Résumé |
|---|---|---|---|
| 2026-07-26 | 0.1.0 | Joker | Bootstrap documentaire initial conforme AICP + APC |
| 2026-07-26 | 0.2.0 | Joker | Cadrage métier Nùdutin (vision, périmètre, nom) |
| 2026-07-28 | 0.3.0 | Propriétaire (décision) + Joker | Phase 1 BROUILLON — Fondation technique : ADR-000b, ADR-000c, ADR-001..007 |
| 2026-07-30 | 0.4.0 | Propriétaire (décision) + Joker | Acceptation ADR-003..007+007a+007b ; licence propriétaire P1 |
| 2026-07-30 | 0.4.1 | Propriétaire (signal) + Joker | Initialisation du monorepo Git (T-019), 2 commits sur `main`, sans remote |
| 2026-07-30 | 0.4.2 | Propriétaire (validation) + Joker | Charte d'ingénierie adoptée (`docs/standards/software-engineering-principles.md`, En vigueur) |

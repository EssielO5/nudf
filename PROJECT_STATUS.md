```
Version      : 0.4.3
Auteur       : Joker + Propriétaire (décisions)
Date         : 2026-08-13
Dernière MÀJ : 2026-08-13
Compatibilité: AICP 1.x · APC 1.x
Statut       : Phase 2 — Implémentation en cours (T-020, T-021 closes ; convergence schéma 2026-08-13)
```

# PROJECT_STATUS

> **État d'avancement en temps réel** du projet `nudf`.
> Contrairement à `PROJECT_CONTEXT.md`, ce fichier contient des informations **temporaires** (statuts, progression, blocages courants).

---

## Résumé exécutif

| Indicateur | Valeur |
|---|---|
| Phase actuelle | **2 — Implémentation prête** |
| Code applicatif | Aucun |
| Tests | Aucun |
| Build / CI | Non démarré (en attente de T-020..T-027) |
| Version courante | 0.4.2 |
| Dernière mise à jour | 2026-07-30 |
| Blocages actifs | **0** (en attente du signal propriétaire pour démarrer T-020) |

---

## 1. Fonctionnalités

### 1.1 Terminées

| ID | Fonctionnalité | Date |
|---|---|---|
| F-001 | Initialisation de la gouvernance documentaire (AICP + APC) | 2026-07-26 |
| F-002 | Cadrage métier Nùdutin (vision, périmètre fonctionnel, glossaire) | 2026-07-26 |
| F-003 | Adoption de la politique RGPD privacy by design (ADR-002) | 2026-07-28 |
| F-004 | Renumérotation des ADR (ADR-000b) | 2026-07-28 |
| F-005 | Formalisation du cycle de vie ADR + limite 3 pages (ADR-000c) | 2026-07-28 |
| F-006 | Phase 1 — Fondation technique (ADR-003..007+007a+007b) — tous **Acceptés** | 2026-07-30 |
| F-007 | Licence propriétaire P1 (`LICENSE` créé, © 2026 Nùdutin) | 2026-07-30 |
| F-008 | Initialisation du monorepo Git (T-019) — branche `main`, 2 commits, sans remote, plateforme GitHub | 2026-07-30 |
| F-009 | Charte d'ingénierie adoptée — `docs/standards/software-engineering-principles.md`, statut **En vigueur** | 2026-07-30 |
| F-010 | Initialisation de `apps/api` (Laravel 12) — T-020 | 2026-08-11 |
| F-011 | Initialisation de `apps/web` (Next.js 14 + stack frontend) — T-021 | 2026-08-11 |
| F-012 | Convergence `schema-v1.sql` → migrations Laravel (extensions PG intégrées à 000001, annexe en archive) | 2026-08-13 |

### 1.2 En cours

*T-020 (Laravel init) et T-021 (Next.js init) closes le 2026-08-11. F-012 (convergence schéma) close le 2026-08-13. Prochaines tâches P0 : T-022 (docker-compose env local — partiellement fait), T-023 (CI GitHub Actions), T-024 (migrations + seeders).*

### 1.3 Prévues

Cadrage fonctionnel identifié mais non encore décomposé en tâches techniques. Voir [`TASKS.md`](./TASKS.md) et `ADR-001-nudf-cadrage.md`.

**Périmètre produit (source de vérité : `PROJECT_CONTEXT.md` §2.2) :**

Côté utilisateur :
- Découverte géolocalisée des restaurants à proximité
- Consultation de menus à jour
- Comparaison d'options
- Commande de repas

Côté restaurateur :
- Vitrine numérique (fiche, menu, photos, horaires)
- Visibilité accrue
- Outils d'analyse (fréquentation, commandes, performance menu)

---

## 2. Phase en cours : Implémentation (en attente de T-020)

**Objectif :** passer de la documentation figée à la première ligne de code applicatif, en respectant strictement les ADR Acceptés.

**Livrables de la phase précédente (tous Acceptés le 2026-07-30) :** `ADR-003` (stack), `ADR-004` (données), `ADR-005` (API), `ADR-006` (monorepo+CI/CD), `ADR-007` (sécurité, parent), `ADR-007a` (auth), `ADR-007b` (chiffrement, secrets, audit, backups). Licence propriétaire P1 (`LICENSE`). Annexes : `docs/annexes/{schema-v1.sql (ARCHIVE 2026-08-13), endpoints-v1.md, error-codes.md, owasp-mitigations-v1.md}`.

**Statut :** ✅ Phase 1 (fondation technique) fermée. ✅ F-008 (monorepo Git, T-019) close le 2026-07-30 — branche `main`, 2 commits, sans remote. ✅ F-010 (Laravel 12, T-020) + F-011 (Next.js 14, T-021) closes le 2026-08-11. ✅ F-012 (convergence `schema-v1.sql` → migrations Laravel) close le 2026-08-13 : 13 migrations Laravel sont la source de vérité applicative ; `docs/annexes/schema-v1.sql` est passé en `ARCHIVE` ; auto-chargement `initdb.d/` désactivé dans `docker-compose.yml` ; extensions PG (`postgis`, `uuid-ossp`, `pgcrypto`) désormais créées par la migration 000001. ⏸️ Phase 2 se poursuit avec T-022 (docker-compose, partiellement fait), T-023 (CI), T-024 (migrations + seeders — bootstrap Laravel déjà en place, reste l'exécution).

---

## 3. Bugs connus

*Aucun — aucun code applicatif.*

---

## 4. Blocages actifs

*Aucun.* Tous les blocages structurels de la phase 1 sont levés.

**Blocages levés** : B-001 (cadrage) par F-002 ; B-002 (stack) par F-006 (ADR-003 Accepté) ; B-003 (conventions) par F-006 (ADR-006 Accepté) ; B-004 (RGPD) par F-003 (ADR-002 Accepté) ; B-005 (gouvernance) par F-005 (ADR-000c Accepté) ; B-006 (licence) par F-007 (T-006 DONE) ; B-007 (ADR Phase 1) par F-006 (Acceptation des 7 ADR) ; B-008 (annexes) par T-017 (4 annexes livrées) ; B-009 (dépôt Git) par F-008 (T-019 DONE le 2026-07-30) ; **B-010 (dual source de vérité schéma) par F-012 (convergence 2026-08-13)**.

---

## 5. Risques

| Risque | Probabilité | Impact | Atténuation |
|---|---|---|---|
| Bootstrap avec zones inconnues | Élevée | Faible | Zones balisées `[À COMPLÉTER — blocant]`, pas d'invention (cf. APC §21) |
| Documentation déviée de la pratique | Moyenne | Moyen | Phase VERIFY systématique + revue propriétaire |

---

## 6. Dette technique

Placeholders `[À COMPLÉTER — blocant]` recalculés au 2026-07-30 :

| Fichier | Placeholders ouverts |
|---|---|
| `PROJECT_CONTEXT.md` §2.3 | 5 cellules (objectifs non fonctionnels) |
| `PROJECT_CONTEXT.md` §3.1/§3.2/§3.3 | 3 sections (contraintes techniques, organisationnelles, légales) |
| `PROJECT_CONTEXT.md` §8 | 1 (hors-scope v1) |
| `CONTRIBUTING.md` §3 | 1 section (branches — partiellement couverte par ADR-006 §3, à reporter en clair) |
| `CONTRIBUTING.md` §5 | 1 section (tests — dépend de l'implémentation) |
| `docs/operations.md` | 0 (n'a pas encore été créé) |

**Annexes livrées (T-017 DONE) :** `docs/annexes/{README.md, schema-v1.sql, endpoints-v1.md, error-codes.md, owasp-mitigations-v1.md}`.

**Dette cachée : aucune.** Tout est tracé dans `TASKS.md` (T-006, T-019 faits). Divergences locales documentées dans `docs/annexes/adr-divergences-locales.md`.

---

## 7. Métriques

| Métrique | Valeur | Cible |
|---|---|---|
| Couverture documentaire | ~95 % (structure) | 100 % |
| Couverture de code | N/A | — |
| Tests passants | N/A | — |
| Temps de compréhension par un nouvel agent | *À mesurer après complétion* | < 30 min (APC §25) |

---

## 8. Prochaines actions recommandées

1. **Propriétaire** : donner le signal pour démarrer **T-020** (initialisation Laravel 12 dans `apps/api`).
2. **Joker** : exécuter T-020 — `composer create-project laravel/laravel apps/api`, configuration PHP 8.3, install Sanctum/Spatie/MediaLibrary/QueryBuilder/Pusher PHP/FedaPay SDK. Suivi immédiatement de T-021 (Next.js 14 dans `apps/web`).
3. Strate A (T-022..T-027, P0) : docker-compose CI, migrations + seeders, auth Sanctum+Spatie, Eloquent+Policies+Resources, Pusher+Cloudinary+Sentry.
4. Strate B (T-028..T-040, P1) : accueil géolocalisé, liste/détail restaurants, plats, panier, checkout FedaPay, confirmation + push, dashboard restaurant, CRUD menu/commandes, messagerie, avis, favoris.

> **Note :** l'ajout du remote GitHub (`git remote add origin https://github.com/<owner>/nudf.git` + `git push -u origin main`) reste à faire par le propriétaire (création préalable du dépôt privé GitHub). Cf. T-019 §Commentaires.

### 8.1 — Procédure de validation de la convergence schéma (F-012)

Une fois la convergence `schema-v1.sql` → migrations Laravel validée par le propriétaire, la base de données locale peut être recréée **à blanc** et initialisée **uniquement** via les migrations Laravel. À exécuter par le propriétaire depuis la racine du monorepo, après avoir commité F-012 :

```powershell
# 1. Couper les conteneurs et supprimer le volume PostgreSQL.
docker compose down -v

# 2. Relancer les conteneurs (Postgres sera recréé à vide, sans
#    auto-chargement schema-v1.sql — extensions désactivées dans PG).
docker compose up -d

# 3. Attendre que Postgres soit healthy (healthcheck : pg_isready).
docker compose ps

# 4. Côté API : installer les dépendances, configurer .env, puis migrer.
cd apps/api
cp .env.example .env
composer install
php artisan key:generate
# Éditer .env : DB_* pointant sur le service `postgres` du compose.
php artisan migrate     # ← crée les 12 tables, 8 ENUM, 3 extensions PG,
                        #   7 CHECK, 17 index, 10 triggers, depuis les
                        #   13 fichiers de apps/api/database/migrations/.
```

**À NE PAS FAIRE** (consigne propriétaire explicite) :
- `php artisan migrate:fresh` tant que la convergence n'est pas validée.
- Pré-remplissage manuel de la table `migrations` (laisser `migrate` la remplir).
- Réactivation de l'auto-chargement `initdb.d/` dans `docker-compose.yml`.

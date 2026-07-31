```
Version      : 0.4.0
Auteur       : Claude (miniMax-M3) + Propriétaire (décisions)
Date         : 2026-07-30
Dernière MÀJ : 2026-07-30
Compatibilité: AICP 1.x · APC 1.x
Statut       : Phase 2 — Implémentation prête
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
| Build / CI | Non démarré (en attente de T-019 init monorepo) |
| Version courante | 0.4.0 |
| Dernière mise à jour | 2026-07-30 |
| Blocages actifs | **1 — dépôt Git non initialisé (T-019)** |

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

### 1.2 En cours

*Aucune — phase 1 (fondation technique) et F-007 (licence) closes. Phase 2 (implémentation) en attente de T-019.*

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

## 2. Phase en cours : Implémentation (en attente de T-019)

**Objectif :** passer de la documentation figée à la première ligne de code applicatif, en respectant strictement les ADR Acceptés.

**Livrables de la phase précédente (tous Acceptés le 2026-07-30) :** `ADR-003` (stack), `ADR-004` (données), `ADR-005` (API), `ADR-006` (monorepo+CI/CD), `ADR-007` (sécurité, parent), `ADR-007a` (auth), `ADR-007b` (chiffrement, secrets, audit, backups). Licence propriétaire P1 (`LICENSE`). Annexes : `docs/annexes/{schema-v1.sql, endpoints-v1.md, error-codes.md, owasp-mitigations-v1.md}`.

**Statut :** ✅ Phase 1 (fondation technique) fermée. ⏸️ Phase 2 (implémentation) en attente du signal propriétaire pour démarrer T-019 (initialisation du dépôt Git). Aucune ligne de code applicatif n'est encore écrite.

---

## 3. Bugs connus

*Aucun — aucun code applicatif.*

---

## 4. Blocages actifs

| ID | Blocage | Origine | Levée attendue par |
|---|---|---|---|
| B-009 | Dépôt Git non initialisé — bloque le premier commit et donc tout code applicatif | Propriétaire | T-019 |

**Blocages levés** : B-001 (cadrage) par F-002 ; B-002 (stack) par F-006 (ADR-003 Accepté) ; B-003 (conventions) par F-006 (ADR-006 Accepté) ; B-004 (RGPD) par F-003 (ADR-002 Accepté) ; B-005 (gouvernance) par F-005 (ADR-000c Accepté) ; B-006 (licence) par F-007 (T-006 DONE) ; B-007 (ADR Phase 1) par F-006 (Acceptation des 7 ADR) ; B-008 (annexes) par T-017 (4 annexes livrées).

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

**Dette cachée : aucune.** Tout est tracé dans `TASKS.md` (T-006 fait, T-019 en attente).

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

1. **Propriétaire** : donner le signal pour démarrer **T-019** (initialisation du dépôt Git).
2. **Claude (miniMax-M3)** : exécuter T-019 (cf. plan détaillé dans handover #5) — formation de la structure `apps/web` + `apps/api` + `packages/`, `pnpm-workspace.yaml`, `turbo.json`, `docker-compose.yml`, premier commit (sans code applicatif, juste le bootstrap + la documentation existante).
3. Premier code applicatif selon l'ordre **Strate A (T-020..T-027, P0)** puis **Strate B (T-028..T-040, P1)**. Critères d'acceptation et estimations déjà fixés dans `TASKS.md`.

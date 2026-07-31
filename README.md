# Nùdutin

> **Statut actuel : Phase 2 — Implémentation prête**
> Toutes les ADR de Phase 1 sont **Acceptées** (`ADR-001..007` + `ADR-007a` + `ADR-007b`). Les annexes contractuelles sont rédigées (`docs/annexes/`). Licence propriétaire définie. Aucune ligne de code applicatif n'est encore écrite — en attente du signal propriétaire pour T-019 (initialisation du dépôt Git). Cf. `TASKS.md` et `CHANGELOG.md`.

---

## Vue d'ensemble

**Nom commercial :** **Nùdutin**
**Nom de code (slug technique) :** `nudf`
**Type de projet :** Application/webapp géolocalisée (mobile-first pressenti — à confirmer T-002)
**Domaine fonctionnel :** Foodtech — découverte et commande auprès de restaurants de proximité

---

## Démarrage rapide

> Cette section sera activée dès l'initialisation du dépôt Git (T-019) et le premier code applicatif (Strate A — T-020..T-027).

```bash
# Prérequis : pnpm >= 9 · composer >= 2 · PHP 8.3 · Node 20 · Docker
docker compose up -d        # Postgres+PostGIS, Redis (ADR-006)
pnpm install
pnpm --filter api run dev   # Laravel (php artisan serve) — Strate A · T-020
pnpm --filter web run dev   # Next.js (next dev)               — Strate A · T-021
```

## Description produit

**Nùdutin** est une plateforme géolocalisée qui met en relation les utilisateurs avec les restaurants situés à proximité.

**Pour les utilisateurs :**
- Découverte des restaurants autour de soi
- Consultation de menus régulièrement mis à jour
- Comparaison des options
- Commande de repas

**Pour les restaurateurs :**
- Visibilité accrue
- Vitrine numérique pérenne
- Outils d'analyse pour le développement de l'activité

Détail dans [`PROJECT_CONTEXT.md`](./PROJECT_CONTEXT.md).

---

## Documentation

La documentation suit la **AI Collaboration Protocol (AICP)** et l'**AI Project Constitution (APC)**. Elle prévaut sur toute conversation.

| Document | Rôle |
|---|---|
| [README.md](./README.md) | Point d'entrée, vue d'ensemble |
| [PROJECT_CONTEXT.md](./PROJECT_CONTEXT.md) | Vision, objectifs, contraintes, décisions durables |
| [PROJECT_STATUS.md](./PROJECT_STATUS.md) | État d'avancement en temps réel |
| [ARCHITECTURE.md](./ARCHITECTURE.md) | Architecture technique et choix de conception |
| [TASKS.md](./TASKS.md) | Tâches, priorités, dépendances |
| [CHANGELOG.md](./CHANGELOG.md) | Journal de toutes les modifications |
| [CONTRIBUTING.md](./CONTRIBUTING.md) | Guide de contribution |
| [CODE_OF_CONDUCT.md](./CODE_OF_CONDUCT.md) | Règles de conduite de la communauté |
| [docs/](./docs/) | Documentation détaillée |
| [DECISIONS/](./DECISIONS/) | Architecture Decision Records (ADR) |
| [.ai/](./.ai/) | Espace de travail des agents IA |

### Pour les agents IA — procédure obligatoire

Avant toute intervention, lire dans l'ordre :

1. `README.md`
2. `PROJECT_CONTEXT.md`
3. `PROJECT_STATUS.md`
4. `TASKS.md`
5. `ARCHITECTURE.md`
6. `DECISIONS/` (ADR les plus récents)
7. `.ai/HANDOVER.md` (dernier passation)
8. `.ai/SESSION_LOG.md` (historique)

Toute intervention doit se conformer à l'AICP et à l'APC, et **doit se terminer par une mise à jour documentaire** (cf. `.ai/AGENT_RULES.md`).

---

## Licence

**Propriétaire — Tous droits réservés.**

Copyright © 2026 Nùdutin. Tous droits réservés.

Voir [`LICENSE`](./LICENSE) pour le texte complet. Le code source n'est **pas** placé sous licence libre ; aucune redistribution, modification, ingénierie inverse ou utilisation concurrentielle n'est permise sans autorisation écrite préalable.

Pour toute demande d'autorisation : **contact@nudutin.com**

---

## Versions de la documentation

```
Version : 0.2.0 (cadrage métier)
Auteur  : Claude (miniMax-M3)
Date    : 2026-07-26
Statut  : Cadrage métier
```

> Conformément à l'APC §14, chaque document porte son propre versionnement en en-tête.

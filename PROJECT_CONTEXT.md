```
Version      : 0.1.0
Auteur       : Claude (miniMax-M3)
Date         : 2026-07-26
Dernière MÀJ : 2026-07-26
Compatibilité: AICP 1.x · APC 1.x
Statut       : Bootstrap — sections à compléter
```

# PROJECT_CONTEXT

> **Source officielle de vérité** pour la vision, les objectifs, les contraintes et les décisions durables du projet `nudf`.
> Conformément à l'APC §18, ce document **ne contient aucune information temporaire** ; l'état d'avancement vit dans `PROJECT_STATUS.md`.

---

## 1. Vision

**Nùdutin** répond à une friction quotidienne : *trouver un bon restaurant à proximité est souvent frustrant*. Les informations sont dispersées, les menus ne sont pas à jour et de nombreux restaurants locaux — qui proposent pourtant une excellente cuisine — ne disposent d'aucune présence numérique et peinent à attirer de nouveaux clients.

**Promesse de valeur :**
- Pour les **utilisateurs** : un point d'entrée unique et géolocalisé pour découvrir les restaurants autour d'eux, consulter des menus fiables et à jour, comparer les options, et commander.
- Pour les **restaurateurs** : une visibilité nouvelle, une véritable vitrine numérique, et des outils d'analyse utiles au développement de leur activité.

**Raison d'être :** réconcilier les consommateurs avec l'offre de restauration locale de qualité, en levant deux frictions symétriques — la *découverte* côté utilisateur, et la *visibilité* côté restaurateur.

---

## 2. Objectifs

### 2.1 Objectif principal

Devenir la **plateforme de référence** pour la découverte et la commande auprès des restaurants de proximité, en combinant géolocalisation, fraîcheur des menus, et outils d'analyse pour les restaurateurs.

### 2.2 Objectifs secondaires

Côte **utilisateur** :
- Découvrir les restaurants à proximité immédiate (rayon paramétrable).
- Consulter des menus **régulièrement mis à jour** (fraîcheur de l'information).
- Comparer les options (cuisine, prix, notation, distance).
- Passer commande directement depuis la plateforme.

Côte **restaurateur** :
- Profiter d'une **meilleure visibilité** auprès des clients locaux.
- Disposer d'une **vitre numérique** pérenne (fiche établissement, menu, photos, horaires).
- Accéder à des **informations analytiques** sur la fréquentation, les commandes, les performances de menu.

### 2.3 Objectifs non fonctionnels

| Catégorie | Cible | Statut |
|---|---|---|
| Performance | *À COMPLÉTER* | — |
| Sécurité | *À COMPLÉTER* | — |
| Accessibilité | *À COMPLÉTER* | — |
| Internationalisation | *À COMPLÉTER* | — |
| Scalabilité | *À COMPLÉTER* | — |

---

## 3. Contraintes

### 3.1 Contraintes techniques

*À COMPLÉTER — blocant.* (langages imposés, hébergements, dépendances imposées, etc.)

### 3.2 Contraintes organisationnelles

*À COMPLÉTER — blocant.* (équipe, délais, budget, conformité réglementaire, etc.)

### 3.3 Contraintes légales

*À COMPLÉTER — blocant.* (licence, RGPD, propriété intellectuelle, etc.)

---

## 4. Hypothèses

> Les hypothèses sont des croyances tenues pour vraies en attendant validation. Toute hypothèse invalidée devient une **décision de revue** (ADR).

| ID | Hypothèse | Date | Validée ? | Propriétaire |
|---|---|---|---|---|
| H-001 | La gouvernance AICP/APC s'applique intégralement | 2026-07-26 | ✅ | Projet |
| H-002 | Le projet démarre d'un dossier vide | 2026-07-26 | ✅ | Projet |
| H-003 | *À COMPLÉTER — blocant* | — | — | — |

---

## 5. Décisions architecturales

Les décisions durables sont consignées dans [`DECISIONS/`](./DECISIONS/) sous forme d'ADR. Voir en particulier :

- [ADR-000 — Initialisation de la gouvernance documentaire](./DECISIONS/ADR-000-bootstrap-gouvernance.md)
- [ADR-000b — Renumérotation des ADR](./DECISIONS/ADR-000b-renumerotation-adr.md)
- [ADR-000c — Amendement de la gouvernance (cycle 3 états + limite 3 pages)](./DECISIONS/ADR-000c-gouvernance-amendement.md) *(Accepté — gèle le cycle BROUILLON → REVIEW → ACCEPTÉ)*
- [ADR-001 — Cadrage produit Nùdutin](./DECISIONS/ADR-001-nudf-cadrage.md) *(Accepté)*
- [ADR-002 — Politique de gestion des données de localisation utilisateur](./DECISIONS/ADR-002-rgpd-geolocalisation.md) *(Accepté — privacy by design)*
- [ADR-003 — Stack technique](./DECISIONS/ADR-003-stack-technique.md) *(BROUILLON — en attente de passage en REVIEW)*
- [ADR-004 — Architecture des données](./DECISIONS/ADR-004-architecture-donnees.md) *(BROUILLON)*
- [ADR-005 — Stratégie API](./DECISIONS/ADR-005-strategie-api.md) *(BROUILLON)*
- [ADR-006 — Monorepo & CI/CD](./DECISIONS/ADR-006-monorepo-cicd.md) *(BROUILLON)*
- [ADR-007 — Architecture de sécurité](./DECISIONS/ADR-007-architecture-securite.md) *(BROUILLON — parent)*
- [ADR-007a — Authentification & autorisation](./DECISIONS/ADR-007a-authentification-autorisation.md) *(BROUILLON — enfant)*
- [ADR-007b — Chiffrement, secrets, audit, backups](./DECISIONS/ADR-007b-chiffrement-secrets-audit-backups.md) *(BROUILLON — enfant)*

---

## 6. Architecture (résumé)

Le détail vit dans [`ARCHITECTURE.md`](./ARCHITECTURE.md) et dans les ADR de Phase 1.

**Vue d'ensemble figée par les ADR (BROUILLON) en attente d'Acceptation :**

| Domaine | ADR de référence |
|---|---|
| Stack technique (Next.js 14, Laravel 12, Postgres+PostGIS, Redis, Pusher, Cloudinary, Sentry, Render, Vercel) | ADR-003 |
| Modèle de données (12 tables, PostGIS `geography(Point,4326)`, JSONB) | ADR-004 |
| API REST, Sanctum, pagination, versionnement `/api/v1` | ADR-005 |
| Monorepo Turborepo, GitHub Actions, Render + Vercel | ADR-006 |
| Sécurité (Argon2id, CSP, HSTS, audit, Sentry PII) | ADR-007 (parent) + ADR-007a (auth) + ADR-007b (chiffrement, secrets, audit, backups) |

Tant que les ADR 003-007 ne sont pas `ACCEPTÉ`, les choix ci-dessus sont **non figés** et peuvent être amendés (cf. ADR-000c).

---

## 7. Glossaire

| Terme | Définition |
|---|---|
| APC | AI Project Constitution — Constitution de gouvernance des agents IA |
| AICP | AI Collaboration Protocol — Spécification de continuité de contexte |
| ADR | Architecture Decision Record — décision architecturale immuable |
| NUDF | Nom de code / slug technique du projet Nùdutin. Utilisé dans les chemins, identifiants techniques, DNS internes, et toute référence machine. |
| Nùdutin | Nom commercial du projet. Désigne le produit côté utilisateurs. |

---

## 8. Hors-scope (v1)

Éléments explicitement exclus de la version 1, à reconsidérer plus tard :

*À COMPLÉTER — blocant.*

---

## 9. Évolution de ce document

- Toute modification d'une **décision durable** crée ou modifie un ADR, jamais ce fichier directement.
- Toute modification d'un **objectif** est consignée ici, datée et référencée par un ADR si impactante.
- Les **informations temporaires** (tâches, bugs, statut courant) ne doivent jamais apparaître ici — elles vivent dans `TASKS.md` et `PROJECT_STATUS.md`.

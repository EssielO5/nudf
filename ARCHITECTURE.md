```
Version      : 0.1.0
Auteur       : Claude (miniMax-M3)
Date         : 2026-07-26
Compatibilité: AICP 1.x · APC 1.x
Statut       : Bootstrap — à compléter après T-002
```

# ARCHITECTURE

> Description technique de l'architecture du projet `nudf`.
> Ce document **vit en miroir** des ADR `ACCEPTÉ` de Phase 1 (ADR-003 à ADR-007). En cas de divergence, **l'ADR prime**.

---

## 1. Vue d'ensemble

```
Utilisateur (mobile/PWA)               Restaurateur (mobile/PWA)               Admin (web)
        │                                       │                              │
        ▼                                       ▼                              ▼
┌────────────────────────────────────────────────────────────────────────────────────┐
│                              Vercel — apps/web (Next.js 14)                        │
│   App Router · TanStack Query · Zustand · Zod · next-intl · next-pwa · shadcn/ui   │
└────────────────────────────────────────────────────────────────────────────────────┘
        │                       │                                │
        │ HTTPS / Bearer        │ HTTPS / Bearer + rôle          │
        ▼                       ▼                                ▼
┌────────────────────────────────────────────────────────────────────────────────────┐
│                         Render — apps/api (Laravel 12)                             │
│   Sanctum · Spatie Permission · Spatie QueryBuilder · Pusher · FedaPay · Sentry    │
└────────────────────────────────────────────────────────────────────────────────────┘
        │                       │                                │
        ▼                       ▼                                ▼
┌─────────────────┐   ┌─────────────────────────┐   ┌────────────────────────────────┐
│  PostgreSQL 16  │   │  Redis (cache/session/  │   │  Pusher Channels (messagerie   │
│  + PostGIS      │   │  queues)                │   │  temps réel, notifications)    │
│  Render managé  │   │  Render managé          │   │  Cluster `eu`                  │
└─────────────────┘   └─────────────────────────┘   └────────────────────────────────┘
                                │
                                ▼
                    ┌─────────────────────────┐
                    │  Cloudinary (images     │
                    │  plats, logos, photos)  │
                    └─────────────────────────┘
```

**Sources de vérité :** ADR-003 (stack) · ADR-004 (données) · ADR-005 (API) · ADR-006 (monorepo+CI/CD) · ADR-007 (sécurité).

---

## 2. Contraintes architecturales imposées par la gouvernance

Ces contraintes sont **non négociables** et s'appliquent à toute technologie retenue.

### 2.1 Documentation as Code
- Toute la documentation vit dans le dépôt.
- Toute modification de code **doit** s'accompagner d'une mise à jour documentaire (cf. `PROJECT_CONTEXT.md`, `PROJECT_STATUS.md`, `CHANGELOG.md`, ADR concerné).

### 2.2 Traçabilité des décisions
- Toute décision d'architecture (langage, framework, base de données, protocole, modèle de déploiement, sécurité, performance) crée un **ADR** dans `DECISIONS/`.
- Les ADR sont **immuables** ; tout revirement crée un nouvel ADR qui annule le précédent (APC §15).

### 2.3 Interopérabilité IA
- La documentation ne doit dépendre d'aucun outil, format ou jargon propriétaire d'une IA particulière (APC §23).
- Le Markdown brut, les diagrammes en texte, et les formats ouverts sont privilégiés.

### 2.4 Reproductibilité
- Une commande de setup doit permettre de reconstruire l'environnement complet à partir d'un clone (à documenter dans `README.md` après T-002).

### 2.5 Sécurité
- Aucun secret n'est commité.
- Les dépendances sont épinglées.
- Les vulnérabilités connues sont documentées dans `PROJECT_STATUS.md` §3.

---

## 3. Architecture cible

Détaillée dans les ADR suivants :

- **3.1 Modèle de données** — voir **ADR-004** (12 tables, PostGIS, JSONB).
- **3.2 API** — voir **ADR-005** (REST, Sanctum, `/api/v1/...`, pagination, erreurs).
- **3.3 Sécurité** — voir **ADR-007** (parent — gouvernance, OWASP, Sentry PII), **ADR-007a** (auth, mots de passe, sessions, CSP, HSTS), **ADR-007b** (chiffrement, secrets, audit, backups).
- **3.4 Déploiement** — voir **ADR-006** (Vercel + Render + Render Postgres + Redis + Cloudinary + Pusher).

---

## 4. Décisions liées

- [ADR-000 — Initialisation de la gouvernance documentaire](./DECISIONS/ADR-000-bootstrap-gouvernance.md)
- [ADR-000b — Renumérotation des ADR](./DECISIONS/ADR-000b-renumerotation-adr.md)
- [ADR-000c — Amendement de la gouvernance](./DECISIONS/ADR-000c-gouvernance-amendement.md)
- [ADR-001 — Cadrage produit Nùdutin](./DECISIONS/ADR-001-nudf-cadrage.md) *(Accepté)*
- [ADR-002 — Politique de gestion des données de localisation utilisateur](./DECISIONS/ADR-002-rgpd-geolocalisation.md) *(Accepté)*
- [ADR-003 — Stack technique](./DECISIONS/ADR-003-stack-technique.md) *(BROUILLON)*
- [ADR-004 — Architecture des données](./DECISIONS/ADR-004-architecture-donnees.md) *(BROUILLON)*
- [ADR-005 — Stratégie API](./DECISIONS/ADR-005-strategie-api.md) *(BROUILLON)*
- [ADR-006 — Monorepo & CI/CD](./DECISIONS/ADR-006-monorepo-cicd.md) *(BROUILLON)*
- [ADR-007 — Architecture de sécurité](./DECISIONS/ADR-007-architecture-securite.md) *(BROUILLON — parent)*
- [ADR-007a — Authentification & autorisation](./DECISIONS/ADR-007a-authentification-autorisation.md) *(BROUILLON — enfant)*
- [ADR-007b — Chiffrement, secrets, audit, backups](./DECISIONS/ADR-007b-chiffrement-secrets-audit-backups.md) *(BROUILLON — enfant)*

---

## 5. Évolution de ce document

- Toute modification d'architecture **MUST** être précédée d'un nouvel ADR.
- Le sommaire de ce fichier **MUST** rester à jour.

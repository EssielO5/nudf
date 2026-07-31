```
Version      : 1.0
Auteur       : Propriétaire (décision), Claude (miniMax-M3) (intégration)
Date         : 2026-07-30
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : Brief propriétaire — Phase 1 — Fondation technique
Promotion   : BROUILLON (2026-07-28) → REVIEW (2026-07-30) → Accepté (2026-07-30)
```

# ADR-003 — Stack technique du projet `nudf`

## Titre
**Fixation de la stack technique de Nùdutin pour la v1.**

## Contexte
ADR-001 (cadrage produit) et ADR-002 (RGPD) sont Acceptés. Aucun choix de stack n'a encore été fait ; le brief RGPD mentionnait Laravel + Next.js + PostGIS à titre indicatif. Le 2026-07-28, le propriétaire tranche la stack effective.

## Décision

### Frontend — `apps/web`
- Next.js 14 (App Router) + TypeScript strict
- Tailwind CSS + shadcn/ui
- TanStack Query (fetching)
- Zustand (state global léger)
- Zod (validation côté client)
- next-intl (i18n) — français par défaut, anglais au MVP
- next-pwa (PWA installable)

### Backend — `apps/api`
- **Laravel 12** sur PHP 8.3 (mise à jour 2026-07-28 : la première version de cet ADR mentionnait Laravel 11, aligné par le propriétaire sur Laravel 12 pour cohérence avec Next.js 14)
- API pure : aucun rendu Blade, aucun Livewire
- Laravel Sanctum (auth par token)
- Spatie Laravel Permission (rôles)
- Spatie MediaLibrary (uploads)
- Spatie QueryBuilder (filtrage)
- Pusher Channels (temps réel — messagerie, notifications)
- FedaPay (paiement, sandbox hors prod, live en prod)

### Données
- PostgreSQL 16 avec extension PostGIS activée
- Redis : cache, sessions, queues

### Infrastructure
- Frontend : Vercel
- Backend Laravel : Render
- PostgreSQL managé : Render
- Redis : Render
- Stockage images : Cloudinary
- Monitoring : Sentry (masquage PII — voir ADR-007)

### Locale & pays
- Pays principal : Bénin (BJ)
- Devise : XOF
- Langues MVP : français + anglais

## Conséquences
- **Positives** : décision unique et traçable ; débloque ADR-004 (données), ADR-005 (API), ADR-006 (CI/CD).
- **Négatives** : engagement cloud multi-fournisseurs (Vercel + Render + Cloudinary + Pusher) — surface de coût et de conformité à maîtriser (cf. ADR-007).
- **Permanentes** : toute évolution crée un `ADR-XXX-supersede-003`.

## Alternatives rejetées
- *Symfony / Express / Django* — équivalent fonctionnel, stack retenue par préférence propriétaire.
- *Vercel Postgres* — non retenu ; cohabitation avec Render Postgres évitée.
- *MongoDB / MySQL spatial* — inadaptés à PostGIS.

## Notes
- **Cohérence avec ADR-002 (RGPD)** : PostGIS est utilisé ; aucune table `user_locations`, `tracking_history`, `user_positions` ne doit apparaître dans le MVP. Les coordonnées sont transmises par requête (`?lat=&lng=`) et non persistées.
- Le détail des extensions et schémas de données vit dans **ADR-004**.
- Le détail des endpoints vit dans **ADR-005**.
- Le détail du déploiement vit dans **ADR-006**.
- La politique de sécurité transversale (auth, hashing, CSP, Sentry PII) vit dans **ADR-007**.

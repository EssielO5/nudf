```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (intégration)
Date         : 2026-10-03
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : plan_test.md Phase 2 (« mini-stats restaurateur »), ADR-010 (reporté)
```

# ADR-013 — Mini-stats restaurateur (compteurs, pas d'events)

## Titre
**Vues fiche + clics : deux compteurs dénormalisés, pas de table d'événements.**

## Contexte
ADR-010 a reporté les mini-stats (« nouvelle table ou colonnes = nouvel ADR »).
Le besoin : donner au restaurateur une preuve de valeur (sa fiche est vue,
ses boutons sont cliqués) avec le minimum de données — et **sans persister de
géoloc ni de PII** (ADR-002).

## Décision
1. Deux colonnes additives sur `restaurants` (migration dédiée) :
   `views_count INTEGER NOT NULL DEFAULT 0`, `clicks_count INTEGER NOT NULL
   DEFAULT 0`. Pas d'index (jamais filtrés/triés), pas de table d'events.
2. `views_count` : **+1 côté serveur à chaque `GET /api/v1/restaurants/{slug}`**
   (pas d'endpoint dédié, pas de JS). Limite assumée : bots et refreshes comptent
   (ordre de grandeur, pas de l'audit).
3. `clicks_count` : **+1 via `POST /api/v1/restaurants/{slug}/click`** avec
   `{target: phone|address}` (validation stricte, 422 sinon) ; le web l'appelle
   au clic (tel:, adresse) en *fire-and-forget*, puis laisse le comportement
   natif (pas de blocage UX). Réponse `{ ok: true }`.
4. Exposés en lecture dans `RestaurantResource` (`views_count`, `clicks_count`,
   entiers) — preuve sociale publique, comme `rating_count`.
5. Seeders : compteurs à 0 partout (aucune fausse preuve).

## Conséquences
- **Positives** : 2 colonnes, 1 endpoint, 0 PII, requêtes triviales ; suffisant
  pour « ma fiche a été vue N fois » en rendez-vous commercial.
- **Négatives** : pas d'historique, pas d'anti-bot, pas d'unicité visiteur —
  si le besoin analytics grandit, table d'events = nouvel ADR (refonte assumée).
- **Permanentes** : tout tracking visiteur individualisé (cookie, fingerprint,
  géoloc persistée) reste **interdit** sans nouvel ADR + revue ADR-002.

## Alternatives rejetées
- *Table `restaurant_events`* (1 ligne/vue) — volumétrie, purge RGPD, requêtes
  d'agrégation : disproportionné pour « N vues ».
- *Analytics tiers (GA, Plausible…)* — dépendance externe + cookies + PII pour
  un besoin que 2 entiers couvrent.
- *Vues via le lien magique uniquement* — sous-compte (la découverte publique
  est justement le trafic à prouver).

## Notes
- Ne modifie aucun ADR existant (immuables, cf. ADR-000c).
- Implémentation : lot code suivant (TDD : tests du compteur, du clic 422,
  de l'exposition Resource).

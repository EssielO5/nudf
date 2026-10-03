```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (intégration)
Date         : 2026-10-03
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : plan_test.md Phase 2 + décisions propriétaire 2026-09-30 (priorité découverte + fraîcheur des menus)
Complète     : ADR-004 (sans le modifier — migration additive uniquement)
```

# ADR-010 — Fraîcheur des menus (`menu_updated_at`)

## Titre
**Tracer la dernière vérification explicite de chaque menu et l'exposer
(badge public, filtre) pour faire de la fraîcheur l'angle défendable de Nùdutin.**

## Contexte
La livraison est déjà servie au Bénin (BéninRestoo, Kangoo) ; l'angle
**découverte + menus frais** est le plus défendable (`analyse_russ_v1.md` §4).
Or rien ne distingue aujourd'hui un menu tenu à jour d'un menu abandonné :
`restaurants.updated_at` bouge à chaque écriture (trigger `set_updated_at()`)
et ne prouve aucune vérification humaine. Le badge « vérifié » actuel
(`is_verified`, Phase 1) atteste l'établissement, pas le menu.

## Décision
1. **Nouvelle colonne `restaurants.menu_updated_at` (TIMESTAMP NULLABLE)** via
   migration additive dédiée (ADR-004 immuable, jamais modifié) + index simple
   (filtre). `NULL` = jamais vérifié. **Seule une action explicite du
   restaurateur** la pose (jamais les seeders en prod, jamais `updated_at`).
   Seeders de dev : dates échelonnées déterministes (2 j, 9 j, 20 j, NULL) pour
   exercer badge + relances.
2. **Badge public « Menu vérifié il y a X jours »** (X = jours entiers) :
   vert si ≤ 7 j, orange si 8–30 j, **aucun badge fraîcheur** au-delà ou si NULL
   (le badge « Établissement vérifié » reste, indépendant).
3. **Filtre « menus à jour »** : `GET /api/v1/restaurants?fresh=1` =
   `menu_updated_at >= now() - 7 jours` (NULL exclus). Exposé aussi dans
   `RestaurantResource` (`menu_updated_at`, `freshness_days` nullable).
4. **Outil restaurateur minimal (lien magique, mobile-first)** : URL signée
   Laravel à durée limitée (30 j), sans compte requis, 2 actions uniquement —
   « menu vérifié aujourd'hui » (pose `menu_updated_at = now()`) et toggle
   `dishes.is_available`. Distribution initiale manuelle (onboarding concierge,
   c'est le point dur n°1 — `analyse_russ_v1.md` §3.2, pas un problème tech).
5. **Relances automatiques** : J+7 (rappel) et J+14 (relance insistante) après la
   dernière vérification, job planifié Laravel (`schedule`), canal e-mail
   (mailhog en local ; prod à câbler au lot d'implémentation).

## Conséquences
- **Positives** : preuve publique de fraîcheur (là où OpenMenu/AllMenus ont
  échoué) ; rituel ultra-simple côté restaurateur ; filtre différenciant.
- **Négatives** : un rituel reste un rituel — sans relances + terrain, les dates
  pourrissent (d'où §4-5, pas de la tech pour la tech).
- **Permanentes** : tout changement de seuils (7/30 j) ou de sémantique crée un
  nouvel ADR ; `menu_updated_at` n'est jamais écrite par migration/seed de prod.

## Alternatives rejetées
- *Réutiliser `updated_at`* — bouge à chaque écriture (prix, toggle), ne prouve
  rien ; le trigger empêcherait toute distinction vérifié/non-vérifié.
- *`NOT NULL DEFAULT now()`* — mentirait pour tous les restos existants.
- *Bot WhatsApp d'emblée* — étape suivante explicite, pas le MVP fraîcheur.
- *Compteurs `views_count`/`clicks_count` dans ce lot* — mini-stats reportées à
  un lot Phase 2 ultérieur (nouvelle table ou colonnes = nouvel ADR si besoin).

## Notes
- **Hors-scope de cet ADR (et de sa Phase 2 immédiate)** : livraison (flotte
  propre ou non), programme de fidélité, multi-villes, i18n `en`, app native,
  admin complet, paiement en prod.
- Le modèle éco (abonnement, zéro commission — acté 2026-09-30) et ces
  hors-scopes feront l'objet d'ADR dédiés (cf. plan Phase 2).
- Ne modifie aucun ADR existant (immuables, cf. ADR-000c).

```
Version      : 1.0
Auteur       : Propriétaire (décision), Claude (miniMax-M3) (intégration)
Date         : 2026-07-30
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : Brief propriétaire — Phase 1 — Fondation technique
Promotion   : BROUILLON (2026-07-28) → REVIEW (2026-07-30) → Accepté (2026-07-30)
```

# ADR-004 — Architecture des données du projet `nudf`

## Titre
**Schéma relationnel, géographie PostGIS, JSONB et contraintes d'intégrité de la v1.**

## Contexte
ADR-003 fixe la stack. Il manque le modèle de données servant de **contrat** entre `apps/web` et `apps/api`. Sans lui, les migrations, les tests et le typage TypeScript partagé (`packages/shared-types`) ne peuvent pas démarrer.

## Décision

### 1. Conventions générales
- Toutes les tables portent `id` (BIGSERIAL PK), `created_at`, `updated_at`.
- Soft delete : `deleted_at` (TIMESTAMP NULL) sur toutes les tables métier.
- Toutes les clés étrangères ont un **index**.
- Toutes les colonnes monétaires sont en **centimes XOF** (INTEGER), pas en FLOAT.
- `country` par défaut `'BJ'` (Bénin) ; `currency` par défaut `'XOF'`.

### 2. Géolocalisation PostGIS
- Colonne dédiée : `location geography(Point, 4326)` — **SRID 4326 obligatoire** (WGS84).
- Index GiST : `CREATE INDEX ... USING GIST(location)`.
- Recherche de proximité : `ST_DWithin(location, ST_MakePoint(?, ?)::geography, ?)`.
- **Aucune** table de tracking (`user_locations`, `tracking_history`, `user_positions`) — cf. ADR-002.

### 3. Schéma des 12 tables
Détail exhaustif annexé à `docs/annexes/schema-v1.sql`. Résumé :

| Table | Rôle | Champs spécifiques |
|---|---|---|
| `users` | Auth multi-rôle | `name`, `email` UNIQUE, `phone`, `password`, `role` ENUM(client/restaurant/admin), `email_verified_at`, `phone_verified_at` |
| `restaurants` | Vitrine restaurateur | `owner_id` FK users, `slug` UNIQUE, `address`, `city`, `country` default `'BJ'`, `location geography(Point,4326)`, `cuisine_type` ENUM, `price_range` SMALLINT 1-4, `opening_hours` JSONB, `is_verified`, `is_active` |
| `categories` | Catégories de plats | `restaurant_id` FK, `display_order` |
| `dishes` | Plats | `restaurant_id` FK, `category_id` FK, `ingredients` JSONB, `allergens` JSONB, `is_available`, `is_featured`, `preparation_time` |
| `orders` | Commandes | `reference` UNIQUE, `client_id` FK, `restaurant_id` FK, `status` ENUM(pending/confirmed/preparing/ready/delivered/cancelled), `subtotal`, `delivery_fee`, `total`, `currency` default `'XOF'`, `payment_method`, `payment_status`, `payment_id`, `confirmed_at`, `prepared_at`, `delivered_at` |
| `order_items` | Lignes de commande | `order_id` FK, `dish_id` FK, `quantity`, `unit_price`, `total_price`, `special_instructions` |
| `reviews` | Avis | `order_id` FK UNIQUE (1 avis max par commande), `client_id` FK, `restaurant_id` FK, `rating` SMALLINT 1-5, `comment`, `response_from_restaurant`, `is_verified` |
| `favorites` | Favoris | `client_id` FK, `restaurant_id` FK, UNIQUE(client_id, restaurant_id) |
| `conversations` | Fils de discussion | `client_id` FK, `restaurant_id` FK, `last_message_at` |
| `messages` | Messages | `conversation_id` FK, `sender_id` FK, `sender_type` ENUM(client/restaurant), `content` TEXT, `is_read`, `read_at` |
| `subscriptions` | Abonnements restaurateurs | `restaurant_id` FK, `plan` ENUM(essentiel/pro/elite), `starts_at`, `ends_at`, `is_active`, `payment_id` |
| `payment_gateways` | Config paiement | `restaurant_id` FK, `provider` ENUM(fedapay), `mode` ENUM(sandbox/live), `is_active` |

### 4. JSONB — schémas imposés
- `restaurants.opening_hours` :
  ```json
  { "lundi": {"open":"11:00","close":"23:00"}, "mardi": {...} }
  ```
  Validation Zod côté frontend, Form Request côté backend.
- `dishes.ingredients` : `string[]` (libellé multilingue futur).
- `dishes.allergens` : `string[]` (codes standardisés, ex. `gluten`, `lactose`, `arachide`).

### 5. Politique de suppression (cf. ADR-002)
- Soft delete par défaut (`deleted_at`).
- Suppression effective des données personnelles (anonymisation `users` + cascade sur favoris, conversations, messages) à la demande — conservations des `orders` pour obligations comptables.

## Conséquences
- **Positives** : migrations figeables ; `packages/shared-types` générable ; tests Feature reproductibles.
- **Négatives** : 12 tables = surface d'audit large ; revues obligatoires tables par tables avant promotion en `ACCEPTÉ`.
- **Permanentes** : tout changement de schéma ultérieur crée `migration` + `ADR-XXX-supersede-004` (cf. APC §15).

## Alternatives rejetées
- *NoSQL (Mongo)* — incompatible PostGIS et reporting SQL.
- *Schéma élargi (multi-tenants, multi-pays natifs)* — déborde MVP ; reporté v2.

## Notes
- Le schéma SQL complet est l'**annexe 1** de cet ADR (`docs/annexes/schema-v1.sql`), hors limite de taille (cf. ADR-000c).
- Le détail des endpoints consommant ces tables vit dans **ADR-005**.
- Toute colonne ajoutée post-`ACCEPTÉ` = nouvelle migration + nouvel ADR.

```
Version      : 1.0
Auteur       : Propriétaire (décision), Claude (miniMax-M3) (intégration)
Date         : 2026-07-30
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : Brief propriétaire — Phase 1 — Fondation technique
Promotion   : BROUILLON (2026-07-28) → REVIEW (2026-07-30) → Accepté (2026-07-30)
```

# ADR-005 — Stratégie API du projet `nudf`

## Titre
**Conventions REST, authentification Sanctum, pagination, gestion d'erreurs et versionnement pour la v1.**

## Contexte
ADR-003 fixe Laravel 12 + Sanctum + Spatie. ADR-004 fixe les tables. Reste à fixer le **contrat externe** consommé par `apps/web` : format, auth, conventions, erreurs, versionnement. Sans ce contrat, le client HTTP (`apps/web/lib/api/*`) et `packages/shared-types` divergent.

## Décision

### 1. Style
- REST, ressources nommées au pluriel (`/restaurants`, `/orders`).
- Pas de GraphQL, pas de RPC JSON, pas de SOAP.
- Format unique : `application/json; charset=utf-8` ; UTF-8 obligatoire.

### 2. Versionnement
- Préfixe de version : `/api/v1/...`.
- Tout changement incompatible crée `/api/v2/...` ; la v1 reste figée pendant la migration.
- La redirection `v0 → v1` est **interdite** (pas de compat cachée).

### 3. Authentification
- **Laravel Sanctum** — token bearer (`Authorization: Bearer <token>`).
- Trois rôles : `client`, `restaurant`, `admin` — gérés par Spatie Permission.
- Endpoints publics : préfixe `/api/v1/restaurants/*`, `/api/v1/dishes/*`.
- Endpoints protégés : préfixe `/api/v1/client/*` (role: client), `/api/v1/restaurant/*` (role: restaurant), `/api/v1/admin/*` (role: admin).

### 4. Endpoints clés (rappel synthétique — la liste exhaustive vit dans `docs/annexes/endpoints-v1.md`)
- `POST /api/v1/auth/register|login|logout|forgot-password|reset-password`
- `GET  /api/v1/auth/me`
- `GET  /api/v1/restaurants` (filtres `?lat=&lng=&radius=`) + `/nearby`
- `GET  /api/v1/restaurants/{slug}` + `/dishes` + `/reviews`
- `GET  /api/v1/dishes/{id}` + `/featured` + `/search`
- `POST /api/v1/client/orders` + `PATCH .../{id}/cancel`
- `POST /api/v1/client/favorites` (toggle) + `GET`
- `POST /api/v1/client/conversations/{id}/messages`
- `GET  /api/v1/restaurant/dashboard/stats`
- `PATCH /api/v1/restaurant/orders/{id}/status`
- `CRUD /api/v1/restaurant/categories|dishes`
- `POST /api/v1/payment/init` (FedaPay) + `/payment/webhook/fedapay`

### 5. Pagination
- Query params : `?page=1&per_page=20`. `per_page` plafonné à **100**.
- Réponse paginée : `{ "data": [...], "meta": { "current_page", "total", "per_page", "last_page" } }`.

### 6. Erreurs
- Format uniforme :
  ```json
  { "error": { "code": "string_snake_case", "message": "Lisible humain", "details": { ... } } }
  ```
- Codes HTTP standards (400, 401, 403, 404, 409, 422, 429, 500).
- Codes d'erreur applicative **documentés** dans `docs/annexes/error-codes.md`.
- 422 réservé aux erreurs de validation (Form Request Laravel).

### 7. Filtres & tri
- Spatie QueryBuilder — whitelist côté serveur (jamais de `OrderBy` arbitraire depuis la requête).
- Tri multi-critères : `?sort=distance,-rating` (signe `-` = descendant).

### 8. Temps réel
- **Pusher Channels** exclusivement, pour messagerie client↔restaurant + notifications commande.
- Channels nommés : `private-conversation.{id}`, `private-restaurant.{id}`, `private-client.{id}`.
- Authentification channel via endpoint Sanctum `/broadcasting/auth`.

### 9. CORS, rate limiting, idempotence
- CORS : whitelist explicite (domaine prod + domaine dev) — **pas de `*`**.
- Rate limiting : `throttle:api` (60 req/min par IP pour endpoints publics) ; `/auth/*` renforcé (10 req/min).
- Idempotence sur création de ressource sensible : header `Idempotency-Key` (optionnel v1, obligatoire dès que la passerelle FedaPay est en mode live).

## Conséquences
- **Positives** : client HTTP et backend partagent le même contrat ; documentation OpenAPI générable.
- **Négatives** : toute dérive de convention = breaking change (migration v1→v2).
- **Permanentes** : la liste d'endpoints exhaustive grandit avec de nouveaux ADR (pas de patch silencieux).

## Alternatives rejetées
- *GraphQL* — complexité de mise en cache, dépassement du besoin MVP.
- *Versionnement par header* — moins lisible, plus difficile à router côté CDN.
- *Pas de versionnement* — incompatible avec évolution itérative réelle.

## Notes
- Les détails non fonctionnels (timeouts, retries, idempotence) sont volontairement minimaux au MVP ; complétés par ADR-007 si nécessaire.
- Toute la sécurité applicative (CSP, masquage PII, rotation de token) vit dans **ADR-007**.

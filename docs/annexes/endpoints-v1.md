```
Version      : 0.1
Auteur       : Joker
Date         : 2026-07-28
Compatibilité: AICP 1.x · APC 1.x
Statut       : Phase 1 BROUILLON - Annexes ADR
Parent       : DECISIONS/ADR-005-strategie-api.md
```

# Annexe 2 - Endpoints API v1 (catalogue exhaustif)

> Référencé par **ADR-005 §4**. Tous les endpoints sont préfixés par `/api/v1/`.
> Auth par **Sanctum token bearer** sauf mention « Public ».
>
> Les routes publiques et le lien magique sont sans session (stateless) : ils
> ne créent ni session ni cookie de session. Le stateful Sanctum est réservé
> aux routes authentifiées, dont `/api/v1/restaurant/dashboard/stats`.
>
> Quotas et cache HTTP (#54) : 300 lectures publiques par minute et par IP,
> 60 clics, 60 écritures du lien magique par restaurant signé, 10 requêtes
> CSRF et 10 tentatives d'authentification ; liste et menu sont cacheables
> 60 s avec `Vary: Cookie, Authorization`, le reste sort en `no-store,
> private`. Le clic public exige un corps JSON. Les appels SSR de confiance
> portent la clé `X-NuDF-SSR-Key` et l'IP visiteuse `X-NuDF-Client-IP` ; ils
> sont limités par visiteur et par un plafond global. Détail :
> `docs/annexes/rate-limits-v1.md`.

---

## Légende
- 🔓 = Public (pas d'auth requise)
- 👤 = `auth:sanctum` (utilisateur authentifié, rôle indifférent)
- 🧑 = `auth:sanctum` + rôle `client`
- 🏪 = `auth:sanctum` + rôle `restaurant`
- 🛡️ = `auth:sanctum` + rôle `admin`
- `📍` = géolocalisation utilisée (cf. ADR-002 - pas de persistance serveur)

---

## 1. Auth

Routes stateful Sanctum (`EnsureFrontendRequestsAreStateful`) : connexion et
inscription ouvrent une session web et déposent les cookies de session. Un
client sans session (futur mobile) peut demander `device_name` et reçoit un
token révocable à la place. Quota `auth` : 10 req/min par IP (ADR-007a).

| Méthode | Path | Auth | Corps / Query | Réponse 2xx |
|---|---|---|---|---|
| POST | `/api/v1/auth/register` | 🔓 | `{ name, email?, phone?, password, password_confirmation, role?: client\|restaurant, locale?: fr\|en, device_name? }` | `{ user }` ou `{ user, token }` (201) ; rôle `restaurant` par défaut, `client` sur demande explicite ; un client donne au moins un email ou un téléphone, un restaurateur donne les deux ; email comparé sans tenir compte de la casse après normalisation ; 409 `AUTH_EMAIL_ALREADY_USED` / `AUTH_PHONE_ALREADY_USED` |
| POST | `/api/v1/auth/login` | 🔓 | `{ identifier, password, device_name? }` ; `identifier` = email ou téléphone | `{ user }` ou `{ user, token }` (200) ; 401 `AUTH_INVALID_CREDENTIALS` identique pour un compte inconnu et un mauvais mot de passe ; email comparé sans tenir compte de la casse |
| POST | `/api/v1/auth/logout` | 👤 | - | `{ ok: true }` (200) ; invalide la session et révoque le token courant |
| GET  | `/api/v1/auth/me` | 👤 | - | `{ user }` (200) ; 401 `AUTH_UNAUTHENTICATED` |
| POST | `/api/v1/auth/forgot-password` | 🔓 | `{ email }` | `{ ok: true }` (200) ; broker appelé pour tout email, connu ou inconnu, afin de ne pas créer d'oracle temporel |
| POST | `/api/v1/auth/reset-password` | 🔓 | `{ token, email, password, password_confirmation }` | `{ ok: true }` (200) ; 400 `AUTH_RESET_TOKEN_INVALID` ; email comparé sans tenir compte de la casse ; révoque tokens et sessions |
| GET  | `/api/v1/auth/email/verify/{id}/{hash}` | 🔓 (URL signée temporaire) | `?expires=&signature=` | `{ ok: true }` si `Accept: application/json`, sinon 302 vers `{FRONTEND_URL}/{FRONTEND_LOCALE}/auth/verify-email?status=verified` ; 403 `AUTH_EMAIL_VERIFICATION_INVALID` |
| POST | `/api/v1/auth/email/resend` | 👤 | - | `{ ok: true }` (200) ; sans effet si l'email est déjà vérifié ; quota `auth` |

L'objet `user` expose `id`, `name`, `email` (nullable pour un client sans
email), `phone`, `role`, `locale`, `email_verified`, `email_verified_at` et
`created_at`. Il ne contient jamais de mot de passe, de hash, de jeton de
session ni de secret.

L'onboarding restaurateur est bloqué tant que `email_verified` est faux :
toute route de `/api/v1/restaurant/*` répond 403 `AUTH_EMAIL_NOT_VERIFIED`.
Un compte client n'a pas besoin de vérifier son email pour commander.

Google OAuth reste **différé** : aucune route ni aucun bouton n'est livré tant
que les credentials OAuth ne sont pas fournis (ADR-030 §8).

---

## 2. Restaurants (public) - implémentés au lot 1-API

| Méthode | Path | Auth | Query | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/restaurants` | 🔓 | `?lat=&lng=&radius=5000` (mètres, optionnels, requis ensemble) `&cuisine_type=&city=&price_range=1..4&is_verified=&fresh=` (menus à jour, ≤ 7 j) `&sort=-rating\|name\|distance` (distance exige geo) `&page=1..10000&per_page=1..100` (`per_page` défaut 15 ; hors bornes : 422 `VALIDATION_FAILED`) 📍 | `{ data: [restaurant], meta }` ; `meta = { current_page, total, per_page, last_page, prev, next }` ; `prev`/`next` sont des URL API absolues ou `null` aux bornes ; tri stable (nom puis id en départage) ; tri distance auto si geo, sinon `-rating` ; `distance_m` + `freshness_days` présents si dispo |
| GET | `/api/v1/restaurants/{slug}` | 🔓 | - | `{ restaurant }` (404 : `RESTAURANT_NOT_FOUND`) |
| GET | `/api/v1/restaurants/{slug}/menu` | 🔓 | - | `{ categories: [ {category, dishes} ] }` ; menu complet structuré ; plats triés par `name` croissant au sein de chaque catégorie |
| POST | `/api/v1/restaurants/{slug}/click` | 🔓 | `{ target: phone\|address }` | `{ ok: true }` ; +1 `clicks_count` (ADR-013, fire-and-forget) |

L'objet `restaurant` expose `is_demo` (booléen, ticket #49) : `true` pour les
fiches du jeu de démonstration. Les notes de ces fiches sont fictives ; elles
ne doivent jamais alimenter un `aggregateRating` JSON-LD. Le champ est additif
et ne change aucun filtre public.

Depuis #72 (ADR-028), l'objet `restaurant` expose aussi `delivery_fee` :
frais de livraison du restaurant en centimes XOF, entier positif ou nul. Il
vaut 0 quand le restaurant ne facture pas sa livraison ; le retrait ne
facture jamais de frais.

L'objet `restaurant` expose aussi, depuis #50, `card_variant`
(`standard|featured|compact`) et `menu_variant` (`sections|columns|accordion`).
Ces valeurs sont contrôlées par une liste fermée en base. Elles choisissent une
mise en page côté web et ne changent ni le tri, ni les filtres, ni le contenu
du menu public.

Depuis #60 (ADR-027), la découverte publique ne rend que les fiches dont
`onboarding_status = approved` et `is_active = true`. Une fiche `pending`,
`rejected` ou `suspended` se comporte comme un slug inconnu : `404
RESTAURANT_NOT_FOUND` sur la fiche et le menu, aucune ligne dans la liste ni
dans le sitemap. Le lien magique signé reste accessible à son propriétaire
pour une fiche active, même non approuvée.

Notes lot 1-API (décision propriétaire 2026-09-30, plan Phase 1) : la route dédiée
`/restaurants/nearby` est **fusionnée** dans `/restaurants` (geo optionnelle) ; le
menu se lit par `{slug}` (pas `{id}`). Spatie QueryBuilder : params nus traduits en
`filter[]` côté serveur (whitelist stricte `cuisine_type`, `price_range`, `is_verified`).

### À venir (lots suivants - contrat inchangé, non implémenté)

| Méthode | Path | Auth | Query | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/restaurants/{id}/dishes` | 🔓 | `?category_id=&is_available=1&is_featured=1&page=&per_page=` | `{ data: [dish], meta }` |
| GET | `/api/v1/restaurants/{id}/reviews` | 🔓 | `?page=&per_page=&sort=-created_at` | `{ data: [review], meta }` |

---

## 9. Lien magique restaurateur (ADR-010, lot fraîcheur)

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/r/{slug}` | 🔓 (URL signée, expiration 30 j obligatoire) | - | `{ restaurant, categories: [ { category, dishes: [ dish, toggle_url ] } ], verify_url }` ; lecture seule, `views_count` jamais incrémenté ; plats triés par `name` croissant au sein de chaque catégorie (comme le menu public) ; `category` vaut `null` pour les plats sans catégorie existante (absente, supprimée ou rattachée à un autre restaurant), dans un bucket final ; 403 `AUTH_MAGIC_LINK_INVALID` si signature invalide, expirée ou sans `expires`, 404 `RESTAURANT_NOT_FOUND` si slug inconnu ou restaurant désactivé (`is_active = false`) |
| POST | `/api/v1/r/verify/{slug}` | 🔓 (URL signée, expiration 30 j obligatoire) | - | `{ restaurant }` (`menu_updated_at` = maintenant) ; 404 `RESTAURANT_NOT_FOUND` si slug inconnu ou restaurant désactivé |
| PATCH | `/api/v1/r/verify/{slug}/dishes/{dish}` | 🔓 (URL signée, expiration 30 j obligatoire) | - | `{ dish }` (`is_available` inversé) ; 404 `RESTAURANT_NOT_FOUND` si slug inconnu ou restaurant désactivé, 404 `DISH_NOT_FOUND` si plat inconnu, 422 `DISH_NOT_OWNED_BY_RESTAURANT` si hors resto |

Signature invalide, expirée ou sans `expires` → 403 `AUTH_MAGIC_LINK_INVALID` : un lien
permanent n'est jamais accepté (ADR-010 fixe 30 jours). Liens générés via
`php artisan restaurant:link {slug}` (distribution manuelle, onboarding concierge) : la
commande imprime une **URL web** `{FRONTEND_URL}/fr/r/{slug}?expires=…&signature=…`,
jamais une URL API. La page web transmet `expires` et `signature` à la route de lecture
ci-dessus ; `verify_url` et chaque `toggle_url` renvoyés par la lecture réutilisent la
même expiration que le lien. La route publique `GET /api/v1/restaurants/{slug}/menu`
garde sa forme historique et n'expose jamais `toggle_url`. Les emails de relance
J+7 et J+14 (`restaurants:remind-stale`) reprennent exactement la même URL web
signée et la même expiration ; sans email restaurateur renseigné (restaurateur
absent ou email vide), aucun email n'est envoyé et la commande continue.

---

## 2 bis. Commandes invitées (implémenté #72, cycle #73, ADR-028)

Routes publiques stateless, sans session ni cookie, corps JSON obligatoire.
Aucun compte n'est nécessaire. Le checkout propose `cash` et `mobile_money`.
Une commande en ligne reste `pending` avec `payment_status = pending` et
n'entre chez le restaurant qu'après un paiement réussi (ADR-032). Un moyen
inconnu répond `422 PAYMENT_METHOD_UNAVAILABLE`. Une commande en ligne sans
tentative de paiement est annulée après la fenêtre de checkout
(`PAYMENTS_CHECKOUT_TTL_MINUTES`), avec le motif de paiement.

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| POST | `/api/v1/orders` | 🌐 | `{ restaurant_id, fulfillment_type: pickup\|restaurant_delivery, customer_name, customer_phone, delivery_address?, delivery_notes?, payment_method: cash\|mobile_money, idempotency_key, items: [{ dish_id, quantity, unit_price? }] }` | `{ order }` (201 création, 200 rejeu de la même clé) ; `unit_price` est un prix attendu, jamais utilisé pour le calcul ; 404 `RESTAURANT_NOT_FOUND`, 403 `RESTAURANT_INACTIVE` ou `RESTAURANT_UNVERIFIED`, 404 `DISH_NOT_FOUND`, 422 `ORDER_RESTAURANT_MISMATCH`, 409 `DISH_UNAVAILABLE`, 409 `ORDER_DISH_PRICE_CHANGED`, 409 `ORDER_IDEMPOTENCY_CONFLICT`, 422 `PAYMENT_METHOD_UNAVAILABLE`, 422 `VALIDATION_FAILED`, 429 `RATE_LIMITED` |
| POST | `/api/v1/orders/track` | 🌐 | `{ reference, phone }` | `{ order }` ; 404 `ORDER_NOT_FOUND` pour une référence inconnue ou un téléphone différent, 422 `VALIDATION_FAILED`, 429 `RATE_LIMITED` |
| POST | `/api/v1/orders/cancel` | 🌐 | `{ reference, phone, reason? }` (`reason` de 3 à 500 caractères) | `{ order }` ; annulation autorisée uniquement avant acceptation ; 404 `ORDER_NOT_FOUND` si le couple ne correspond pas, 409 `ORDER_CANCEL_TOO_LATE` après acceptation, 409 `ORDER_INVALID_TRANSITION` si la commande est déjà annulée ou terminée, 422 `VALIDATION_FAILED`, 429 `RATE_LIMITED` |

`order` expose `reference`, `status`, `fulfillment_type`, `payment_method`,
`payment_status`, `paid_at`, `payment`, `payment_start_url`, `is_guest`,
`customer_name`, `customer_phone` masqué, `delivery_address`,
`delivery_notes`, `cancellation_reason`, `subtotal`, `delivery_fee`, `total`,
`currency` (`XOF`), `restaurant` (`id`, `name`, `slug`, `phone`, `address`,
`city`, `delivery_fee`), `items` (`dish_id`, `dish_name`, `quantity`,
`unit_price`, `total_price`), `timeline` et `created_at`. Il ne porte aucun
identifiant interne, aucune clé d'idempotence et aucun téléphone en clair.
`customer_name` et `customer_phone` deviennent nuls après l'anonymisation
au-delà de la rétention (ADR-028).

`payment` est nul hors paiement en ligne et, sinon, résume la dernière
tentative sans donnée sensible : `reference` marchande, `status` (voir
ADR-032), `amount`, `currency`, `expires_at`, `paid_at` et
`refund_required`. `payment_status` reste la valeur historique de la commande
(`pending`, `captured`, `failed`, `refunded`). `payment_start_url` est une URL
signée et temporaire, présente uniquement pour une commande en ligne non
payée : `POST` dessus démarre ou reprend le paiement sans renvoyer le
téléphone.

`timeline` liste les transitions dans l'ordre, sous la forme
`{ status, action, at }`. `action` distingue `created`, `accepted`,
`preparing`, `ready`, `completed`, `rejected`, `cancelled` et `expired`, alors
que `status` reste la valeur de l'ENUM historique. Le motif d'annulation est
affiché dans `cancellation_reason`.

Le serveur recalcule `subtotal` (prix du plat multiplié par la quantité),
`delivery_fee` (frais du restaurant en livraison, 0 en retrait) et `total`.
Chaque ligne conserve le nom et le prix du plat au moment de la commande. Le
client peut envoyer `items[].unit_price` comme prix attendu : un écart avec
le prix courant répond `409 ORDER_DISH_PRICE_CHANGED`, sans jamais utiliser
cette valeur. `subtotal`, `delivery_fee`, `total`, `currency`, `status`,
`payment_status`, `payment_id`, `reference` et `client_id` sont refusés
(`422 VALIDATION_FAILED`).

La clé d'idempotence est stockée sous forme d'empreinte SHA-256 avec un index
unique partiel. Rejouer la même clé avec le même téléphone et le même
restaurant renvoie la commande existante en 200 ; un autre téléphone ou un
autre restaurant répond `409 ORDER_IDEMPOTENCY_CONFLICT` sans révéler la
commande. Le téléphone du suivi reste dans le corps JSON, jamais dans l'URL,
et la réponse le masque.

Choix de remise : `pickup` (retrait sur place, sans frais) ou
`restaurant_delivery` (livraison organisée par le restaurant, adresse
obligatoire). La référence publique a la forme `NUD-AAAAMMJJ-XXXXXXXXXX`,
avec 10 caractères aléatoires environ 51 bits pour freiner l'énumération. Le
suivi public ne renvoie que les commandes invitées (`client_id` nul) : une
commande liée à un compte répond le même `404 ORDER_NOT_FOUND` et passe par
l'historique du compte.

---

## 2 ter. Paiement en ligne (implémenté #82, ADR-032)

URLs signées et temporaires (`signed`), corps JSON non requis. La signature
est la preuve d'accès : aucun téléphone ni identifiant interne ne voyage. Une
signature absente ou modifiée répond `403 PAYMENT_LINK_INVALID`. Le provider
`fake` est réservé au local et aux tests.

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| POST | `/api/v1/payments/start/{order}` | 🔏 signé | - | `{ order, payment }` ; `order` est minimal (`reference`, `status`, `is_guest`, `payment_status`, `paid_at`, ni nom, adresse, notes, lignes ni `payment_start_url`, #86) ; démarre ou reprend la tentative active. `payment` porte `reference`, `status`, `amount`, `currency`, `checkout_url`, `expires_at`, `paid_at`, `refund_required`, `status_url` et `retry_url` ; 404 `ORDER_NOT_FOUND`, 409 `PAYMENT_ALREADY_SUCCEEDED`, 409 `PAYMENT_ORDER_CANCELLED`, 409 `PAYMENT_ORDER_NOT_PAYABLE`, 422 `PAYMENT_METHOD_UNAVAILABLE` pour une commande cash, 502 `PAYMENT_INIT_FAILED`, 502 `PAYMENT_STATUS_FETCH_FAILED` si une tentative existante ne peut pas être vérifiée, 429 `RATE_LIMITED` |
| GET | `/api/v1/payments/{payment}/status` | 🔏 signé | - | `{ order, payment }` minimal : `order` porte `reference`, `status`, `is_guest`, `payment_status`, `paid_at` ; `payment` porte `reference`, `status`, `amount`, `currency`, `expires_at`, `paid_at`, `refund_required` ; ni nom, ni téléphone, ni adresse, ni notes, ni lignes, ni `payment_start_url`, et aucun lien re-signé. Relit le statut auprès du prestataire ; une panne garde le dernier statut connu et répond `200` ; 404 `PAYMENT_NOT_FOUND`, 429 `RATE_LIMITED` |
| POST | `/api/v1/payments/{payment}/retry` | 🔏 signé | - | `{ order, payment }` minimal ; reprend une tentative en attente ou en crée une nouvelle après échec, expiration ou annulation de la tentative, tant que la commande reste payable. Une nouvelle tentative renvoie `checkout_url`, `status_url` et `retry_url` pour elle seule ; 409 `PAYMENT_ALREADY_SUCCEEDED` pour une commande payée, 409 `PAYMENT_ORDER_CANCELLED` pour une commande annulée, 502 `PAYMENT_STATUS_FETCH_FAILED` si l'ancienne tentative ne peut pas être vérifiée, 429 `RATE_LIMITED` |
| POST | `/api/v1/webhooks/fedapay` | 🌐 signature HMAC | payload brut FedaPay | `{ ok: true }` ; signature `X-FEDAPAY-SIGNATURE` et timestamp vérifiés (300 s), événement dédupliqué, montant et devise comparés au serveur, paiement et commande mis à jour ; 401 `PAYMENT_WEBHOOK_SIGNATURE_INVALID`, 400 `PAYMENT_WEBHOOK_PAYLOAD_INVALID`, 422 `PAYMENT_INVALID_AMOUNT`, 429 `RATE_LIMITED` ; un rejeu répond `200` sans retraitement |

Le montant et la devise viennent de `orders.total` et `orders.currency`,
jamais du client ni du webhook. Une commande en ligne n'est visible du
restaurant qu'après `paid_at` : la liste et le détail du restaurant la
renvoient en `404 ORDER_NOT_FOUND` avant paiement. Le retour navigateur
(web `/{locale}/paiement/retour`) affiche le statut lu par
`status_url` ; les paramètres `id` et `status` de FedaPay ne font pas
autorité. La table `payment_events` conserve un payload expurgé, sans nom,
téléphone, email, adresse ni donnée carte.

L'expiration (`orders:expire`) relit toutes les tentatives de la commande chez
le prestataire avant de conclure : une tentative approuvée en retard crédite la
commande au lieu de l'annuler. La réconciliation est fermée par défaut : si une
lecture échoue ou si le statut reçu ne correspond pas au montant, à la devise,
à la référence ou à la transaction, la tentative reste en attente, la commande
n'est ni expirée ni annulée, et l'expiration est retentée au passage suivant.
Un `approved` non vérifiable marque le remboursement à traiter
(`payment_refund_required`, motif `PAYMENT_UNVERIFIED_APPROVAL`) au lieu de
créditer ou d'annuler à l'aveugle. `start` et `retry` répondent
`502 PAYMENT_STATUS_FETCH_FAILED` plutôt que d'ouvrir une nouvelle tentative
non prouvée.

Chaque transition terminale est auditée (`payment_failed`, avec
`PAYMENT_EXPIRED`, `PAYMENT_DECLINED` ou `PAYMENT_CANCELLED`) une seule fois,
même en cas de rejeu ou de course. Le client lié à un compte reçoit un email de
statut de paiement (`PaymentStatusUpdate`) ; un invité garde le suivi par
référence et téléphone. Une commande en ligne jamais payée ne produit ni email
de nouvelle commande ni email d'annulation au restaurant. Après un échec, une
annulation ou une expiration d'une tentative, `retry` réutilise la commande et
crée une nouvelle référence marchande tant que la commande reste payable ; une
commande déjà payée ou annulée répond `409`. Les réponses de statut et de
relance ne contiennent aucune PII de commande et ne re-signent pas les liens à
chaque lecture.

---

## 3. Dishes (public)

| Méthode | Path | Auth | Query | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/dishes/{id}` | 🔓 | - | `{ dish }` |
| GET | `/api/v1/dishes/featured` | 🔓 | `?city=&limit=20` | `{ data: [dish] }` ; plats `is_featured = true` |
| GET | `/api/v1/dishes/search` | 🔓 | `?q=&restaurant_id=&page=&per_page=` | `{ data: [dish], meta }` ; full-text sur `name`, `description` |

---

## 4. Client (implémenté #74, ADR-030)

Routes stateful Sanctum réservées au rôle `client`. Aucune route ne porte
d'identifiant utilisateur : la cible est toujours la session. Un restaurateur
ou un admin reçoit 403 ; un visiteur reçoit 401. L'email vérifié n'est pas
exigé.

### Inscription et session

L'inscription utilise `POST /api/v1/auth/register` avec `role: client`
(voir §1). Un client fournit au moins un email ou un téléphone. La connexion,
la déconnexion et la réinitialisation restent les routes d'authentification
communes.

### Profil et préférences

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/client/profile` | 🧑 | - | `{ user }` ; `id`, `name`, `email` nullable, `phone`, `role`, `locale`, `email_verified` |
| PUT | `/api/v1/client/profile` | 🧑 | `{ name?, email?, phone?, locale?: fr\|en, current_password? }` | `{ user }` ; `current_password` obligatoire pour changer l'email ou le téléphone ; un compte garde au moins un identifiant ; 409 `AUTH_EMAIL_ALREADY_USED` / `AUTH_PHONE_ALREADY_USED`, 422 `VALIDATION_FAILED` |

Le mot de passe actuel n'est jamais renvoyé. Changer l'email remet
`email_verified_at` à null. La mise à jour est auditée sous
`client_profile_updated` avec les noms des champs modifiés, jamais leurs
valeurs. Un changement d'email ou de téléphone alerte l'ancienne adresse
email quand elle existe et révoque les autres sessions et tokens du compte ;
la session ou le token qui effectue la modification reste valide.

### Commandes

Le contrat de création est celui d'ADR-028, à l'exception du `client_id` :
il vient de la session et reste interdit dans le corps. La liste et le détail
ne renvoient que les commandes du compte, par référence publique.

| Méthode | Path | Auth | Corps / Query | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/client/orders` | 🧑 | `?page=&per_page=` (1..50, défaut 20) | `{ data: [order], meta }` ; tri des plus récentes aux plus anciennes ; 422 `VALIDATION_FAILED` hors bornes |
| POST | `/api/v1/client/orders` | 🧑 | même charge que `POST /api/v1/orders` (`restaurant_id`, `fulfillment_type`, `customer_name`, `customer_phone`, `delivery_address?`, `delivery_notes?`, `payment_method: cash\|mobile_money`, `idempotency_key`, `items`) | `{ order }` (201 création, 200 rejeu de la même clé) ; `client_id` posé par le serveur ; mêmes erreurs qu'ADR-028 ; 409 `ORDER_IDEMPOTENCY_CONFLICT` si la clé appartient à un autre compte ou à une commande invitée |
| GET | `/api/v1/client/orders/{reference}` | 🧑 | - | `{ order }` ; 404 `ORDER_NOT_FOUND` pour une commande d'un autre client, une commande invitée ou une référence inconnue |
| POST | `/api/v1/client/orders/{reference}/cancel` | 🧑 | `{ reason? }` (3 à 500 caractères) | `{ order }` ; autorisé avant acceptation ; 409 `ORDER_CANCEL_TOO_LATE` après acceptation, 409 `ORDER_INVALID_TRANSITION` si la commande est déjà annulée ou terminée, 404 `ORDER_NOT_FOUND` hors compte |
| GET | `/api/v1/client/orders/{reference}/refunds` | 🧑 | - | `{ data: [refund] }` ; statut des remboursements de la commande ; 404 `ORDER_NOT_FOUND` hors compte ; 429 `RATE_LIMITED` |

Le statut du remboursement est aussi présent dans le détail de la commande
(`order.refunds`), dans l'historique du compte et dans le suivi public par
référence et téléphone. L'objet `refund` visible par le client porte
`reference`, `amount`, `currency`, `method`, `channel`, `status`,
`requested_at` et `processed_at` : ni motif libre, ni identifiant interne, ni
référence prestataire. Le restaurant ne reçoit pas `refunds` : son contrat de
commande reste inchangé et il n'a pas à connaître le remboursement du client.
Un remboursement manuel annonce un délai de 3 à 10 jours ouvrés (ADR-019).

L'objet `order` est celui d'ADR-028 : aucun identifiant interne, aucune clé
d'idempotence, téléphone masqué, lignes et frise comprises. Le suivi public
référence + téléphone continue de refuser toute commande `client_id` non nul.

### Extensions prévues, non livrées

Les contrats ci-dessous restent au catalogue pour les lots suivants. Aucune
route n'est active au ticket #74.

**Favoris**

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/client/favorites` | 🧑 | - | `{ data: [restaurant], meta }` |
| POST | `/api/v1/client/favorites` | 🧑 | `{ restaurant_id }` | `{ favorited: true }` (201) |
| DELETE | `/api/v1/client/favorites/{restaurant_id}` | 🧑 | - | `{ favorited: false }` (200) |

**Messagerie**

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/client/conversations` | 🧑 | - | `{ data: [conversation], meta }` |
| POST | `/api/v1/client/conversations` | 🧑 | `{ restaurant_id }` | `{ conversation }` (201/200) ; idempotent |
| GET | `/api/v1/client/conversations/{id}/messages` | 🧑 | `?page=&per_page=` | `{ data: [message], meta }` |
| POST | `/api/v1/client/conversations/{id}/messages` | 🧑 | `{ content }` | `{ message }` (201) ; broadcast Pusher |
| POST | `/api/v1/client/conversations/{id}/read` | 🧑 | - | `{ ok: true }` ; marque `is_read = true` |

**Avis**

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| POST | `/api/v1/client/orders/{reference}/review` | 🧑 | `{ rating, comment? }` | `{ review }` (201) ; autorisé si commande `delivered` |

**Notifications**

| Méthode | Path | Auth | Réponse |
|---|---|---|---|
| GET | `/api/v1/client/notifications` | 🧑 | `{ data: [notification], meta }` |
| POST | `/api/v1/client/notifications/{id}/read` | 🧑 | `{ ok: true }` |
| POST | `/api/v1/client/notifications/read-all` | 🧑 | `{ ok: true }` |

**Mot de passe et suppression de compte**

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| PUT | `/api/v1/client/password` | 🧑 | `{ current_password, new_password, new_password_confirmation }` | `{ ok: true }` |
| POST | `/api/v1/client/account/delete` | 🧑 | `{ password, reason? }` | `{ ok: true }` ; déclenche l'anonymisation (ADR-002, ADR-004 §5) |

---

## 5. Restaurant (auth requise, rôle `restaurant`)

### Dashboard

| Méthode | Path | Auth | Query | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/restaurant/dashboard/stats` | 🏪 | `?period=today\|7d\|30d` (défaut `7d`, `period=` vide retombe sur `7d`) `&restaurant={slug}` (optionnel, premier restaurant actif du compte par défaut) | `{ restaurant: {id, name, slug, onboarding_status, is_active, is_public, menu_updated_at, freshness_days}, period, from, to, currency: "XOF", plan: {code, name, price, currency, period, is_free, billing: "none", status}, totals: {views, clicks, orders, revenue}, daily: [{date, views, clicks, orders, revenue}] }` ; le plan vient de `plans` avec le plan `free` par défaut (#85, ADR-033) ; agrégats quotidiens recalculés par `analytics:aggregate`, journées dans `Africa/Porto-Novo` ; 401 `AUTH_UNAUTHENTICATED` sans session, 403 `AUTH_FORBIDDEN` pour un client ou le restaurant d'un autre, 404 `RESTAURANT_NOT_FOUND` si le slug est inconnu ou la fiche désactivée, 422 `VALIDATION_FAILED` si `period` ou `restaurant` est invalide, 429 `RATE_LIMITED` au-delà du quota |

`avg_basket` et `top_dishes` restent des extensions prévues (lot 3) ; le
ticket #48 livre les quatre agrégats demandés par la spec (vues, clics,
commandes, chiffre d'affaires).

### Onboarding (implémenté #60, ADR-027)

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/restaurant/onboarding` | 🏪 | - | `{ restaurant: onboardingRestaurant \| null }` ; `null` tant qu'aucune fiche n'existe ; 403 `AUTH_EMAIL_NOT_VERIFIED` si l'email n'est pas vérifié |
| POST | `/api/v1/restaurant/onboarding` | 🏪 | `{ name, description?, phone, email?, address, city, cuisine_type, price_range?, lat?, lng? }` | `{ restaurant }` (201) ; la fiche est créée en `pending`, `owner_id` et `slug` posés par le serveur ; 409 `ONBOARDING_ALREADY_SUBMITTED` si le compte possède déjà une fiche ; 422 `VALIDATION_FAILED` (champs serveur `owner_id`, `slug`, `onboarding_status`, `is_active`, `is_verified` interdits) ; `lat` et `lng` vont ensemble |

L'objet `onboardingRestaurant` expose `id`, `name`, `slug`, `description`,
`phone`, `email`, `address`, `city`, `country`, `cuisine_type`, `price_range`,
`is_active`, `onboarding_status` (`pending|approved|rejected|suspended`),
`onboarding_reason`, `onboarding_reviewed_at`, `created_at` et `updated_at`.
Il n'expose jamais l'identifiant du compte admin qui a tranché.

### Commandes (implémenté #73, ADR-028)

Le périmètre est toujours la fiche du compte connecté : aucune route ne porte
d'identifiant de restaurant. Une commande d'un autre restaurant répond 404
`ORDER_NOT_FOUND`, jamais 403, pour ne pas révéler son existence. Chaque action
est validée par `OrderLifecycle` dans une transaction verrouillée et tracée
dans `order_status_events`, `audit_events` et `analytics_events`.

| Méthode | Path | Auth | Corps / Query | Réponse |
|---|---|---|---|---|
| GET  | `/api/v1/restaurant/orders` | 🏪 | `?status=pending\|confirmed\|preparing\|ready\|delivered\|cancelled&from=AAAA-MM-JJ&to=AAAA-MM-JJ&page=&per_page=` | `{ data: [order], meta }` ; tri des plus récentes aux plus anciennes ; `per_page` 1..100 (défaut 20) ; 422 `VALIDATION_FAILED`, 429 `RATE_LIMITED` |
| GET  | `/api/v1/restaurant/orders/{id}` | 🏪 | - | `{ order }` avec client, téléphone complet, lignes, montants, mode et frise ; 404 `ORDER_NOT_FOUND` hors périmètre |
| POST | `/api/v1/restaurant/orders/{id}/accept` | 🏪 | - | `{ order }` ; `pending` vers `confirmed` dans le délai d'acceptation ; 409 `ORDER_INVALID_TRANSITION` hors délai ou mauvais statut |
| POST | `/api/v1/restaurant/orders/{id}/reject` | 🏪 | `{ reason }` (3 à 500 caractères) | `{ order }` ; `pending` vers `cancelled`, motif obligatoire ; 422 `VALIDATION_FAILED`, 409 `ORDER_INVALID_TRANSITION` |
| POST | `/api/v1/restaurant/orders/{id}/transition` | 🏪 | `{ status: preparing\|ready\|delivered }` | `{ order }` ; séquence stricte `confirmed` vers `preparing`, `preparing` vers `ready`, `ready` vers `delivered` ; 422 hors liste, 409 `ORDER_INVALID_TRANSITION` |
| POST | `/api/v1/restaurant/orders/{id}/cancel` | 🏪 | `{ reason }` (3 à 500 caractères) | `{ order }` ; annulation après acceptation, depuis `confirmed`, `preparing` ou `ready` ; 422 `VALIDATION_FAILED`, 409 `ORDER_INVALID_TRANSITION` |

Une commande `pending` sans réponse depuis `orders.acceptance_timeout_minutes`
(10 minutes par défaut) est annulée par la commande planifiée `orders:expire`,
avec l'action `expired`, un acteur `system` et le motif « Délai d'acceptation
dépassé. ». L'expiration et l'acceptation se sérialisent sur le verrou de la
ligne : une seule transition aboutit.

Le client lié à un compte reçoit un email à chaque changement de statut s'il a
une adresse email ; la commande invitée n'a pas d'adresse email et son suivi
reste référence + téléphone (ADR-028). Le restaurant reçoit chaque nouvelle
commande et les annulations. Le suivi et l'historique d'une commande liée à un
compte client sont livrés par le ticket #74 (section 4), sans rouvrir la route
publique.

### Menu privé, catégories et plats (implémenté #62)

Toutes ces routes sont réservées au rôle `restaurant` vérifié et agissent sur
la fiche du compte connecté : aucun identifiant de restaurant dans l'URL, donc
aucun IDOR. Une catégorie ou un plat d'un autre restaurant répond 404
(`CATEGORY_NOT_FOUND` ou `DISH_NOT_FOUND`). Chaque écriture est auditée
(`category_created`, `category_updated`, `category_deleted`,
`categories_reordered`, `dish_created`, `dish_updated`, `dish_deleted` et
`dish_availability_toggled`).

| Méthode | Path | Auth | Corps / Query | Réponse |
|---|---|---|---|---|
| GET    | `/api/v1/restaurant/menu` | 🏪 | - | `{ restaurant: {id, name, slug}, menu_updated_at, freshness_days, categories: [ { category \| null, dishes: [dish] } ] }` ; toutes les catégories actives et tous les plats, y compris indisponibles et sans catégorie ; `dish.category_id` est exposé pour l'éditeur |
| POST   | `/api/v1/restaurant/menu/verify` | 🏪 | - | `{ menu_updated_at, freshness_days: 0 }` ; pose `menu_updated_at = now()` et écrit `menu_verified` |
| GET    | `/api/v1/restaurant/categories` | 🏪 | - | `{ data: [category] }` |
| POST   | `/api/v1/restaurant/categories` | 🏪 | `{ name, description?, display_order? }` | `{ category }` (201) ; `display_order` par défaut = fin de liste ; 409 `CATEGORY_DUPLICATE_NAME` si le nom existe déjà, même supprimé |
| PUT    | `/api/v1/restaurant/categories/order` | 🏪 | `{ ids: [int, ...] }` | `{ data: [category] }` ; la liste doit contenir exactement les catégories actives, dans le nouvel ordre ; 422 `VALIDATION_FAILED` sinon |
| GET    | `/api/v1/restaurant/categories/{id}` | 🏪 | - | `{ category }` ; 404 `CATEGORY_NOT_FOUND` si hors resto |
| PUT    | `/api/v1/restaurant/categories/{id}` | 🏪 | `{ name?, description?, display_order? }` | `{ category }` ; 404 `CATEGORY_NOT_FOUND` si hors resto, 409 `CATEGORY_DUPLICATE_NAME` si le nom existe déjà (même supprimé) |
| DELETE | `/api/v1/restaurant/categories/{id}` | 🏪 | - | `{ ok: true }` (200) ; soft delete ; 409 `CATEGORY_HAS_DISHES` si la catégorie contient encore un plat actif |
| GET    | `/api/v1/restaurant/dishes` | 🏪 | `?category_id=&page=&per_page=` | `{ data: [dish], meta }` ; `per_page` 1..100 (défaut 30) ; 404 `CATEGORY_NOT_FOUND` si le filtre vise une catégorie hors resto |
| POST   | `/api/v1/restaurant/dishes` | 🏪 | `{ category_id, name, description?, price, ingredients?, allergens?, is_available?, is_featured?, preparation_time? }` | `{ dish }` (201) ; `price` en centimes, entier 1..100000000 ; `category_id` obligatoire, car un plat sans catégorie ne serait pas visible dans le menu public ; 404 `CATEGORY_NOT_FOUND` si la catégorie est hors resto ; `image` est refusé dans le JSON, la photo passe par `POST /dishes/{id}/image` (ticket #63) |
| GET    | `/api/v1/restaurant/dishes/{id}` | 🏪 | - | `{ dish }` ; `category_id` inclus |
| PUT    | `/api/v1/restaurant/dishes/{id}` | 🏪 | mêmes champs que POST, tous optionnels, mais `category_id` ne peut pas redevenir `null` | `{ dish }` ; 404 `DISH_NOT_FOUND` si hors resto |
| PATCH  | `/api/v1/restaurant/dishes/{id}/availability` | 🏪 | `{ is_available: bool }` | `{ dish }` ; valeur explicite, idempotente, auditée |
| DELETE | `/api/v1/restaurant/dishes/{id}` | 🏪 | - | `{ ok: true }` (200) ; soft delete |
| POST   | `/api/v1/restaurant/dishes/{id}/image` | 🏪 | `multipart/form-data`, champ `photo` | `{ dish }` ; remplace la photo unique ; 404 `DISH_NOT_FOUND` si le plat est hors resto ; 413 `UPLOAD_FILE_TOO_LARGE`, 415 `UPLOAD_INVALID_MIME`, 422 `VALIDATION_FAILED` (`details.photo`) |
| DELETE | `/api/v1/restaurant/dishes/{id}/image` | 🏪 | - | `{ dish }` avec `image: null` ; idempotent ; 404 `DISH_NOT_FOUND` si le plat est hors resto |

Les listes `ingredients` et `allergens` sont bornées (30 et 15 entrées), chaque
libellé est court et sans doublon. Les allergènes sont limités aux codes
standardisés d'ADR-004 §4 (`arachide`, `crustacé`, `fruits à coque`, `gluten`,
`lactose`, `mollusque`, `poisson`, `sésame`, `soja`, `œuf`), normalisés en
minuscules ; un code inconnu répond `VALIDATION_FAILED` avec
`details.allergens.<index>`. Un menu est plafonné à 50 catégories et 500 plats
par restaurant ; au-delà, la création répond 422 `VALIDATION_FAILED` avec
`details.menu`. Le champ `image` reste interdit dans les charges JSON : la
photo passe uniquement par l'endpoint multipart dédié (ticket #63). Une charge
utile hors contrat répond 422 `VALIDATION_FAILED` avec `details.<champ>`.

### Avis

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| GET  | `/api/v1/restaurant/reviews` | 🏪 | `?page=&per_page=&rating=` | `{ data: [review], meta }` |
| POST | `/api/v1/restaurant/reviews/{id}/respond` | 🏪 | `{ response }` | `{ review }` ; 1 seule réponse par avis |

### Messagerie

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| GET  | `/api/v1/restaurant/conversations` | 🏪 | - | `{ data: [conversation], meta }` |
| GET  | `/api/v1/restaurant/conversations/{id}/messages` | 🏪 | `?page=&per_page=` | `{ data: [message], meta }` |
| POST | `/api/v1/restaurant/conversations/{id}/messages` | 🏪 | `{ content }` | `{ message }` (201) ; broadcast Pusher |
| POST | `/api/v1/restaurant/conversations/{id}/read` | 🏪 | - | `{ ok: true }` |

### Profil (fiche et horaires implémentés #61)

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| GET  | `/api/v1/restaurant/profile` | 🏪 | - | `{ restaurant: profileRestaurant }` ; 404 `RESTAURANT_NOT_FOUND` si le compte n'a pas encore de fiche |
| PUT  | `/api/v1/restaurant/profile` | 🏪 | `{ name?, description?, phone?, email?, address?, city?, cuisine_type?, price_range?, delivery_fee?, opening_hours?, lat?, lng? }` | `{ restaurant: profileRestaurant }` ; mise à jour partielle, une sauvegarde auditée ; `lat` et `lng` vont ensemble (-90/90 et -180/180), deux `null` retirent la position, un seul des deux : 422 (#67) |
| POST | `/api/v1/restaurant/profile/logo` | 🏪 | `multipart/form-data`, champ `photo` | `{ restaurant }` ; remplace le logo unique |
| DELETE | `/api/v1/restaurant/profile/logo` | 🏪 | - | `{ restaurant }` avec `logo: null` ; idempotent |
| POST | `/api/v1/restaurant/profile/cover` | 🏪 | `multipart/form-data`, champ `photo` | `{ restaurant }` ; remplace la couverture unique |
| DELETE | `/api/v1/restaurant/profile/cover` | 🏪 | - | `{ restaurant }` avec `cover_image: null` ; idempotent |

L'objet `profileRestaurant` expose `id`, `name`, `slug`, `description`, `phone`,
`email`, `address`, `city`, `country`, `cuisine_type`, `price_range`,
`delivery_fee`, `cover_image`, `logo`, `opening_hours`, `onboarding_status`,
`is_active`, `is_public` (calculé par le serveur : `approved` et actif) et
`updated_at`. Il n'expose jamais `owner_id`, le réviseur admin ni la
géométrie brute `location`.

Repositionnement (#67) : `lat` et `lng` mettent à jour `location` avec
`ST_SetSRID(ST_MakePoint(lng, lat), 4326)::geography`, donc la liste, le filtre
de rayon et la distance suivent. L'audit `restaurant_updated` porte
`location: { lat, lng }` avant et après, seulement si la position change. La
position du visiteur n'est jamais persistée (ADR-002). Pas de re-modération au
changement de position (arbitrage laissé à #68).

### Photos (implémenté #63)

Les photos sont contrôlées par contenu, jamais par le type MIME déclaré. Les
formats acceptés sont JPEG, PNG, WebP et AVIF. La limite est de 25 Mo pour la
couverture et le logo, 5 Mo pour un plat. Toute image acceptée est décodée puis
réencodée en WebP (qualité 82, côté maximal 2000 px pour la couverture, 512 px
pour le logo, 1600 px pour un plat) : les métadonnées EXIF, commentaires et
charges embarquées disparaissent, et l'orientation EXIF d'un JPEG de téléphone
est appliquée. Le SVG, le GIF, un nom à double extension dangereuse
(`photo.php.jpg`) et une image de plus de 20 mégapixels sont refusés.

Le fichier est stocké sur le disque privé `media` (`storage/app/private/media`),
jamais sous `public/`. Le nom publié est généré (`cover-<uuid>.webp`,
`logo-<uuid>.webp`, `dish-<uuid>.webp`) : il ne reprend aucune donnée du nom
client. La colonne `cover_image`, `logo` ou `image` garde une URL relative
signée (`/api/v1/media/{uuid}/{fichier}?signature=...`), rendue absolue par la
ressource. La route publique vérifie la signature HMAC et le nom du fichier
avant de streamer le disque ; une signature absente, un fichier inconnu ou un
parent supprimé répondent 404, sans révéler l'existence du média. Une fiche en
attente ou suspendue ne liste jamais ces URLs publiquement : elles ne sont
renvoyées qu'au propriétaire authentifié, pour son aperçu. L'URL signée reste
une capacité porteur, comme toute photo publique.

Le remplacement prépare le nouveau fichier dans une collection `*_staging`,
puis sauvegarde la colonne avant de supprimer l'ancien média : une panne de
sauvegarde laisse l'ancienne photo et son URL intactes. Un upload, un
remplacement et une suppression écrivent `restaurant_cover_uploaded`,
`restaurant_cover_deleted`, `restaurant_logo_uploaded`,
`restaurant_logo_deleted`, `dish_photo_uploaded` ou `dish_photo_deleted` avec
les métadonnées du média (jamais le nom d'origine ni l'URL signée).

| Méthode | Path | Auth | Corps / Query | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/media/{uuid}/{fichier}` | publique, signature, `public-media` (900/min/IP) | `?signature=` HMAC | fichier `image/webp` ; `Cache-Control: max-age=3600, must-revalidate, public` ; 404 si signature, fichier ou parent invalide ; 429 au-delà du quota |

Les erreurs d'upload suivent `docs/annexes/error-codes.md` : 413
`UPLOAD_FILE_TOO_LARGE`, 415 `UPLOAD_INVALID_MIME`, 422 `VALIDATION_FAILED`
(nom, dimensions ou quota) et 502 `UPLOAD_FAILED` si le disque échoue. Les deux
routes de photo de fiche utilisent la Policy `updateProfile`, celles d'un plat
la Policy `update` de `DishPolicy` : un plat d'un autre restaurant répond 404
`DISH_NOT_FOUND`.

Le quota de stockage par restaurant est de 300 Mo par défaut
(`MEDIA_MAX_BYTES_PER_RESTAURANT`) : couverture, logo et photos de plats
confondus. Un dépassement répond 422 `VALIDATION_FAILED` avec
`details.photo`, sans créer de média. Les uploads et suppressions sont limités
à 10 req/min par utilisateur et 30 req/min par IP (`throttle:uploads`).

Après une rotation d'`APP_KEY`, exécuter `php artisan media:resign` pour
régénérer les URLs signées depuis les lignes `media`. Les brouillons de
staging orphelins sont purgés chaque jour par `php artisan media:prune`.

Le nom modifié ne change pas le slug : les liens publics déjà partagés restent
valides. `country`, `slug`, `owner_id`, les champs d'onboarding, `is_active`,
`is_verified`, `is_demo` et `location` sont refusés par
`prohibited` (422 `VALIDATION_FAILED`).

`opening_hours` suit ADR-004 §4 : exactement les sept clés `lundi` à
`dimanche`, une seule plage par jour. Une journée ouverte vaut
`{ "open": "HH:MM", "close": "HH:MM" }` ; une fermeture complète vaut
`{ "open": null, "close": null }`. Une fermeture après minuit est valide
(`18:00` - `01:30`). Les heures identiques, une demi-plage, un jour manquant,
un jour inconnu ou une clé supplémentaire renvoient 422 `VALIDATION_FAILED`
avec `details.opening_hours.<jour>`. Le `PUT` partiel ne touche que les champs
envoyés, mais `opening_hours`, lorsqu'il est présent, doit porter les sept jours
(une mise à jour d'un seul jour ne peut pas laisser les autres indéfinis). La
page web envoie toujours la fiche et les sept jours pour ne rien perdre. Le
formulaire valide les horaires avec le schéma Zod partagé avant l'appel API
(ADR-004 §4), puis l'API revalide.

Chaque `PUT` qui modifie un champ métier écrit un événement
`restaurant_updated` avec l'avant et l'après ; le téléphone, l'email et
l'adresse restent expurgés par `AuditPayload` (ADR-021).

### Paiement

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| GET  | `/api/v1/restaurant/payment-gateway` | 🏪 | - | `{ gateway }` ou `null` |
| POST | `/api/v1/restaurant/payment-gateway` | 🏪 | `{ provider: fedapay, public_key, secret_key, mode: sandbox\|live }` | `{ gateway }` (201) |
| PUT  | `/api/v1/restaurant/payment-gateway` | 🏪 | (mêmes champs) | `{ gateway }` |
| DELETE | `/api/v1/restaurant/payment-gateway` | 🏪 | - | `{ ok: true }` |

### Abonnement (implémenté #85, ADR-033)

| Méthode | Path | Auth | Réponse |
|---|---|---|---|
| GET | `/api/v1/config` | 🌐 | `{ payment: { demo_mode } }` ; seul champ exposé, jamais le prestataire ni un secret (ADR-035) ; 429 `RATE_LIMITED` |
| GET | `/api/v1/restaurant/plans` | 🏪 | `{ plans: [{code, name, price, currency, period, is_free}], demo_mode }` ; offres actives, prix relus en base, sans limites internes ; 401 `AUTH_UNAUTHENTICATED`, 403 `AUTH_FORBIDDEN`, 404 `RESTAURANT_NOT_FOUND`, 429 `RATE_LIMITED` (ADR-035) |
| POST | `/api/v1/restaurant/subscription/checkout` | 🏪 | Corps `{ plan_code }` seul (prix, montant, devise, nom, données carte : 422) ; **mode démo uniquement** (ADR-035). 201 `{ subscription, payment: {reference, status: approved, method: demo, amount, currency, paid_at} }`, 200 si l'offre est déjà active et payée (rejeu idempotent) ; 409 `SUBSCRIPTION_PAYMENT_UNAVAILABLE` hors démo, 422 `PLAN_NOT_FOUND`, `PLAN_INACTIVE`, `PLAN_NOT_PAYABLE` (plan gratuit), 401, 403, 404 `RESTAURANT_NOT_FOUND`, 429 `RATE_LIMITED` |
| GET | `/api/v1/restaurant/subscription` | 🏪 | `{ subscription: { plan: {code, name, price, currency, period, is_free}, status, is_active, billing: "none", starts_at, ends_at } }` ; lecture seule, plan `free` par défaut sans ligne d'abonnement ; 401 `AUTH_UNAUTHENTICATED`, 403 `AUTH_FORBIDDEN`, 429 `RATE_LIMITED` |

Le restaurateur ne peut ni changer son plan ni fournir un prix. Aucune
facturation automatique n'existe pendant le pilote : `status` peut valoir
`trialing`, `active`, `past_due`, `cancelled` ou `expired`, sans blocage de
fonctionnalité. Aucune donnée de paiement, aucun identifiant de prestataire et
aucun secret n'entre dans cette réponse. Aucune route d'écriture restaurateur
n'est exposée : la future facturation ajoutera son endpoint après un nouvel
ADR.

---

## 6. Admin (auth requise, rôle `admin`)

### Utilisateurs

| Méthode | Path | Auth | Query | Réponse |
|---|---|---|---|---|
| GET    | `/api/v1/admin/users` | 🛡️ | `?role=&email=&page=&per_page=` | `{ data: [user], meta }` |
| GET    | `/api/v1/admin/users/{id}` | 🛡️ | - | `{ user }` |
| PATCH  | `/api/v1/admin/users/{id}/role` | 🛡️ | `{ role: client\|restaurant\|admin }` | `{ user }` ; audité (cf. ADR-007b §5) |
| POST   | `/api/v1/admin/users/{id}/ban` | 🛡️ | `{ reason }` | `{ user }` ; `email_verified_at = NULL`, `is_active = false` côté restaurant |
| POST   | `/api/v1/admin/users/{id}/unban` | 🛡️ | - | `{ user }` |

### Validation d'onboarding (implémenté #60, ADR-027)

| Méthode | Path | Auth | Query / Corps | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/admin/restaurants` | 🛡️ | `?onboarding_status=pending\|approved\|rejected\|suspended&city=&q=&page=&per_page=` | `{ data: [adminRestaurant], meta }` ; demandes en attente d'abord, puis refus et suspensions, puis fiches publiées ; `q` cherche dans le nom ; `per_page` 1..100, défaut 15 ; chaque lecture est auditée (`admin_restaurants_listed`, noms des filtres seulement, #66) ; 401 `AUTH_UNAUTHENTICATED`, 403 `AUTH_FORBIDDEN` pour un client ou un restaurateur (sans audit), 422 `VALIDATION_FAILED` |
| POST | `/api/v1/admin/restaurants/{id}/approve` | 🛡️ | - | `{ restaurant }` ; statut `approved`, motif effacé ; 409 `ONBOARDING_ALREADY_APPROVED` si déjà approuvé ; 404 `RESTAURANT_NOT_FOUND` si l'identifiant est inconnu |
| POST | `/api/v1/admin/restaurants/{id}/reject` | 🛡️ | `{ reason }` (3..500 caractères) | `{ restaurant }` ; statut `rejected`, motif visible par le restaurateur ; réservé à une fiche `pending` ; 409 `ONBOARDING_INVALID_TRANSITION` sinon ; 422 `VALIDATION_FAILED` sans motif |
| POST | `/api/v1/admin/restaurants/{id}/suspend` | 🛡️ | `{ reason }` (3..500 caractères) | `{ restaurant }` ; statut `suspended`, disparition publique immédiate ; réservé à une fiche `approved` ; 409 `ONBOARDING_INVALID_TRANSITION` sinon ; 422 `VALIDATION_FAILED` sans motif |

L'objet `adminRestaurant` reprend les champs de `onboardingRestaurant`, ajoute
`is_verified`, `is_demo`, `owner` (`{ id, name, email, phone }`) et `plan`
(`{ code, name, is_free }` ou `null`). Le téléphone et l'email du responsable
servent à vérifier une demande ; ils sont renvoyés pour une fiche `pending`,
`rejected` ou `suspended`, et remis à `null` pour une fiche `approved` afin de
limiter les PII dans la liste. Ils ne sont jamais recopiés dans le journal
d'audit.

### Plans et abonnement gratuit (implémenté #85, ADR-033)

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/admin/plans` | 🛡️ | - | `{ data: [adminPlan] }` ; `adminPlan` porte `id`, `code`, `name`, `price` en centimes, `currency`, `period` (`none\|month\|year`), `is_free`, `limits`, `is_active`, `created_at` et `updated_at` ; 401 `AUTH_UNAUTHENTICATED`, 403 `AUTH_FORBIDDEN`, 429 `RATE_LIMITED` |
| POST | `/api/v1/admin/restaurants/{restaurant}/plan` | 🛡️ | `{ plan: code }` uniquement | `{ subscription }` ; active le plan choisi et le rattache à la fiche ; le serveur relit le prix et la devise en base ; 404 `RESTAURANT_NOT_FOUND`, 422 `PLAN_NOT_FOUND`, 422 `PLAN_INACTIVE`, 422 `VALIDATION_FAILED` si `price`, `currency`, `name`, `payment_id` ou une donnée carte est fourni, 429 `RATE_LIMITED` |

Le plan `free` est créé par la migration depuis `config/plans.php`. Tout
restaurant sans abonnement actif le reçoit par défaut, et l'onboarding crée la
ligne gratuite. L'assignation est réservée à l'admin et journalisée en
`subscription_changed`, y compris une réassignation identique : les instantanés
avant et après sont capturés sous le verrou de la fiche. Aucun prix fourni par
le client n'est accepté, aucune facturation automatique n'est déclenchée et
aucune fonctionnalité n'est bloquée pendant le pilote.

**Contrainte d'exploitation (#87)** : la ligne `free` est protégée par un trigger
PostgreSQL (`trg_plans_protect_free`). Suppression physique ou logique,
désactivation et changement de code sont refusés (`free_plan_protected`), par
tout chemin d'écriture ligne par ligne (Eloquent, query builder, SQL manuel, future route de gestion des plans). `TRUNCATE plans` (y compris `CASCADE` depuis une autre table) est refusé par un trigger de niveau instruction (`trg_plans_forbid_truncate`, #88). Limite connue : `ALTER TABLE ... DISABLE TRIGGER` et un superuser contournent les triggers ; aucune route ne l'expose. Le nom,
le prix et les limites restent modifiables. Sans cette ligne, toute lecture
d'abonnement répondrait 500.

### Commandes (implémenté #75, ADR-022)

Lecture seule : l'admin consulte les commandes pour le support, mais ne peut ni
accepter, ni préparer, ni modifier une commande à la place du restaurant.
Aucune route de mutation n'existe dans ce périmètre. Chaque accès au détail
écrit `admin_order_viewed` ; chaque révélation écrit en plus
`admin_order_personal_data_revealed`, y compris l'accès au détail qui
l'accompagne. Le payload `admin_order_viewed` porte le statut et le mode de
remise, jamais la référence publique ni une valeur personnelle ; le payload de
révélation ne porte que la liste des champs révélés. Aucune valeur personnelle
n'entre dans le journal.

| Méthode | Path | Auth | Query / Corps | Réponse |
|---|---|---|---|---|
| GET  | `/api/v1/admin/orders` | 🛡️ | `?status=pending\|confirmed\|preparing\|ready\|delivered\|cancelled&restaurant_id=&from=AAAA-MM-JJ&to=AAAA-MM-JJ&page=&per_page=` | `{ data: [adminOrderSummary], meta }` ; tri des plus récentes aux plus anciennes ; `per_page` 1..100 (défaut 20) ; 401 `AUTH_UNAUTHENTICATED`, 403 `AUTH_FORBIDDEN` pour un client ou un restaurateur, 422 `VALIDATION_FAILED` ; 429 `RATE_LIMITED` |
| GET  | `/api/v1/admin/orders/restaurants` | 🛡️ | `?q=&limit=&restaurant_id=` | `{ data: [{ id, name }] }` ; options du filtre restaurant, fiches supprimées logiquement comprises ; `q` filtre par nom (max 100 caractères), `limit` 1..500 (défaut 100) ; `restaurant_id` garde la fiche sélectionnée en tête, hors recherche et hors limite (#80) ; aucun contact ni PII ; 401, 403, 422 `VALIDATION_FAILED`, 429 |
| GET  | `/api/v1/admin/orders/{id}` | 🛡️ | - | `{ order: adminOrder }` ; coordonnées masquées par défaut ; 404 `ORDER_NOT_FOUND` si l'identifiant est inconnu ; chaque accès est audité |
| POST | `/api/v1/admin/orders/{id}/reveal` | 🛡️ | - | `{ order: adminOrder }` avec téléphone, adresse, note et motif d'annulation complets ; action explicite, auditée de façon synchrone et bornée par un quota plus strict ; 404 `ORDER_NOT_FOUND` |
| GET  | `/api/v1/admin/errors` | 🛡️ | `?level=warning\|error\|critical&type=&q=&request_id=&from=AAAA-MM-JJ&to=AAAA-MM-JJ&page=&per_page=` | `{ data: [adminErrorSummary], meta }` ; tri des plus récentes aux plus anciennes ; `per_page` 1..100 (défaut 20) ; `q` (max 200) cherche dans le message, le type et l'URL, jokers traités comme du texte ; **ni `request` ni `trace`**, seulement `has_request` et `has_trace` ; 401 `AUTH_UNAUTHENTICATED`, 403 `AUTH_FORBIDDEN` pour un client ou un restaurateur, 422 `VALIDATION_FAILED`, 429 `RATE_LIMITED` ; chaque accès est audité (`admin_error_events_listed`, noms des filtres seulement) |
| GET  | `/api/v1/admin/errors/{id}` | 🛡️ | - | `{ error_event: adminErrorEvent }` avec `revealed: false`, `request: null` et `trace: null` ; 404 `ERROR_EVENT_NOT_FOUND` ; quota `admin-errors` ; chaque accès est audité (`admin_error_event_viewed`) |
| POST | `/api/v1/admin/errors/{id}/reveal` | 🛡️ | - | `{ error_event: adminErrorEvent }` avec `revealed: true`, `request` et `trace` ; action explicite, auditée de façon synchrone avant la réponse (`admin_error_event_revealed`, noms des champs seulement) et bornée par un quota plus strict ; 404 `ERROR_EVENT_NOT_FOUND` |

Le journal d'erreurs admin (#58) est en lecture seule : aucune route ne crée,
ne modifie ni ne supprime une erreur (`405` sur ces méthodes). `message`,
`url`, `request` et `trace` sont des textes non fiables, pilotables par un
attaquant : l'API les renvoie en JSON et l'écran les rend comme du texte.
Détail : `docs/annexes/error-events.md` §7.

L'objet `adminOrderSummary` porte `id`, `reference`, `status`,
`fulfillment_type`, `payment_method`, `payment_status`, `is_guest`, `total`,
`currency`, `restaurant` et `created_at`. La liste n'expose ni nom du client,
ni téléphone, ni adresse, ni note, ni ligne de commande.

L'objet `adminOrder` ajoute `customer_phone`, `delivery_address`,
`delivery_notes`, `cancellation_reason`, `subtotal`, `delivery_fee`, `items`,
`timeline`, `personal_data` et `updated_at`. Tant que la révélation n'a pas eu
lieu, `personal_data.revealed` vaut `false`, `personal_data.masked_fields`
nomme les champs réellement renseignés mais cachés (`customer_phone`,
`delivery_address`, `delivery_notes`, `cancellation_reason`), le téléphone
garde sa forme masquée et l'adresse, la note comme le motif valent `null`. Une
lecture suivante remasque tout : la révélation n'est jamais persistée.
Depuis #84, il ajoute `payments` : chaque tentative porte `id`, `reference`,
`status`, `method`, `amount`, `currency`, `paid_at`, `refundable_amount` et
`refunds` (`AdminRefundResource`), pour préparer un remboursement sans exposer
de donnée carte.

### Remboursements et reversements (implémenté #84, ADR-019)

Un remboursement est une décision admin. MTN est tenté automatiquement via
FedaPay ; Moov, Celtiis et carte restent manuels. Le montant ne peut jamais
dépasser le montant encore remboursable du paiement, et la clé d'idempotence
empêche un double remboursement. Le motif libre reste en base, l'audit n'en
garde que la présence et la longueur. Aucune donnée carte n'est acceptée ni
stockée.

| Méthode | Path | Auth | Corps | Réponse |
|---|---|---|---|---|
| POST  | `/api/v1/admin/payments/{payment}/refunds` | 🛡️ | `{ amount, reason, idempotency_key }` | `{ refund: adminRefund }` (201 première demande, 200 rejeu de la même clé) ; `amount` en centimes, `reason` 3..500, clé 8..64 ; 404 `PAYMENT_NOT_FOUND`, 409 `PAYMENT_NOT_REFUNDABLE`, 409 `PAYMENT_ALREADY_SETTLED`, 422 `REFUND_AMOUNT_EXCEEDS_PAYMENT` (`details.remaining`), 409 `REFUND_IDEMPOTENCY_CONFLICT`, 422 `VALIDATION_FAILED`, 429 `RATE_LIMITED` |
| PATCH | `/api/v1/admin/refunds/{refund}` | 🛡️ | `{ status: completed\|failed, provider_reference? }` | `{ refund: adminRefund }` ; clôture manuelle ou confirmation du prestataire ; 404 `REFUND_NOT_FOUND`, 409 `REFUND_INVALID_TRANSITION`, 422 `VALIDATION_FAILED`, 429 |
| GET   | `/api/v1/admin/settlements` | 🛡️ | `?restaurant_id=&page=&per_page=` | `{ data: [settlement], meta }` ; 401, 403, 422, 429 |
| POST  | `/api/v1/admin/settlements` | 🛡️ | `{ restaurant_id, period_start, period_end, notes? }` | `{ settlement }` (201) ; le serveur calcule `gross_amount` depuis les paiements approuvés non reversés, `fee_amount` depuis `payments.fees`, `net_amount = gross - fees` ; 404 `RESTAURANT_NOT_FOUND`, 422 `SETTLEMENT_EMPTY` si aucun paiement, 422 `VALIDATION_FAILED`, 429 |

`adminRefund` porte `id`, `payment_id`, `reference`, `payment_reference`,
`amount`, `currency`, `method`, `channel` (`automatic|manual`), `status`
(`processing|manual|completed|failed`), `reason`, `provider_reference`,
`failure_reason`, `requested_at` et `processed_at`. Le motif est visible par
l'admin seul, jamais par le client ; l'audit n'en garde que la présence et la
longueur. Le remboursement terminé qui couvre tout le paiement le passe à `refunded` et la commande à
`payment_status = refunded` ; un remboursement partiel laisse le paiement
approuvé. `settlement` porte `reference`, `restaurant`, `gross_amount`,
`fee_amount`, `net_amount`, `currency`, `payment_count`, `period_start`,
`period_end`, `notes` et `recorded_at`. Un paiement ne peut entrer
que dans un seul reversement (`payments.settlement_id`), et un paiement déjà
reversé ne peut plus être remboursé (`PAYMENT_ALREADY_SETTLED`).

FedaPay n'expose pas d'API de remboursement de transaction : le canal
automatique MTN est un payout Mobile Money vers le client, dont le mode est
configuré par `PAYMENTS_FEDAPAY_REFUND_MODE` (défaut `mtn_open`). Un échec
laisse le paiement approuvé, trace `refund_failed` et permet à l'admin de
clore la demande manuellement. Aucune promesse d'instantané n'est affichée
pour les autres moyens.

### Restaurants (compléments à venir)

| Méthode | Path | Auth | Query / Corps | Réponse |
|---|---|---|---|---|
| GET   | `/api/v1/admin/restaurants/{id}` | 🛡️ | - | `{ restaurant, owner, stats }` |
| POST  | `/api/v1/admin/restaurants/{id}/verify` | 🛡️ | - | `{ restaurant }` ; `is_verified = true` |
| POST  | `/api/v1/admin/restaurants/{id}/unverify` | 🛡️ | `{ reason }` | `{ restaurant }` |
| POST  | `/api/v1/admin/restaurants/{id}/deactivate` | 🛡️ | `{ reason }` | `{ restaurant }` ; `is_active = false` |
| POST  | `/api/v1/admin/restaurants/{id}/reactivate` | 🛡️ | - | `{ restaurant }` |

### Dashboard global

| Méthode | Path | Auth | Réponse |
|---|---|---|---|
| GET | `/api/v1/admin/dashboard/stats` | 🛡️ | `{ users_count, restaurants_count, orders_count, revenue, ... }` |
| GET | `/api/v1/admin/dashboard/health` | 🛡️ | `{ api: ok, db: ok }` ; Redis, Pusher et FedaPay seront ajoutés avec le back-office complet |

### Audit

| Méthode | Path | Auth | Query | Réponse |
|---|---|---|---|---|
| GET | `/api/v1/admin/audit-log` | 🛡️ | `?actor_id=&action=&subject_type=&from=&to=&page=&per_page=` | `{ data: [audit_entry], meta }` ; cf. ADR-007b §5 |

---

## 7. Payment (FedaPay)

Le contrat du lot 5 remplace l'ébauche `payment/init` : voir
[2 ter. Paiement en ligne](#2-ter-paiement-en-ligne-implémenté-82-adr-032).
Les routes `/api/v1/payment/init`, `/api/v1/payment/{id}/status` et
`/api/v1/payment/webhook/fedapay` ne sont pas livrées.

---

## 8. Realtime (Pusher channels, cf. ADR-005 §8)

| Channel | Auth requise | Événements émis |
|---|---|---|
| `private-client.{userId}` | Sanctum | `order.status_changed`, `message.new`, `notification.new` |
| `private-restaurant.{restaurantId}` | Sanctum | `order.created`, `order.status_changed`, `message.new`, `review.created` |
| `private-conversation.{conversationId}` | Sanctum + participant | `message.new`, `message.read` |
| `private-admin` | Sanctum + role=admin | `restaurant.verified`, `user.banned` |

Endpoint d'auth channel (Sanctum) : `POST /broadcasting/auth` (non versionné, géré par Laravel).

---

## Notes
- Cette liste est **exhaustive** pour le MVP. Tout endpoint ajouté crée une ligne ici **et** un ADR (ou amendement) le justifiant.
- Les payloads détaillés (champs optionnels, types exacts) sont dans `packages/shared-types/` une fois généré.
- Les codes d'erreur sont catalogués dans [`error-codes.md`](./error-codes.md).

```
Version      : 0.1
Auteur       : Joker
Date         : 2026-07-28
Compatibilité: AICP 1.x · APC 1.x
Statut       : Phase 1 BROUILLON - Annexes ADR
Parent       : DECISIONS/ADR-005-strategie-api.md
```

# Annexe 3 - Catalogue des codes d'erreur applicatifs (v1)

> Référencé par **ADR-005 §6**. Format d'erreur uniforme :
> ```json
> { "error": { "code": "string_snake_case", "message": "Lisible humain", "details": { } } }
> ```

## Règles

1. **snake_case** + préfixe par domaine (`AUTH_*`, `RESTAURANT_*`, etc.).
2. Code **stable** une fois publié. Tout renommage = nouvel ADR.
3. `message` localisable (français par défaut, anglais possible). `details` est libre (champs, IDs, etc.).
4. Les codes HTTP standards restent prioritaires (400, 401, 403, 404, 409, 422, 429, 500, 503).
5. **422** réservé aux erreurs de validation (`details` contient alors un objet `errors` par champ).

---

## AUTH_* - Authentification

| Code | HTTP | Message (FR) | Notes |
|---|---|---|---|
| `AUTH_INVALID_CREDENTIALS` | 401 | Identifiants incorrects. | Login |
| `AUTH_EMAIL_NOT_VERIFIED` | 403 | Adresse e-mail non vérifiée. | Endpoints protégés |
| `AUTH_EMAIL_VERIFICATION_INVALID` | 403 | Lien de vérification invalide ou expiré. | Vérification email signée (ticket #59) |
| `AUTH_TOKEN_INVALID` | 401 | Token d'authentification invalide ou expiré. | |
| `AUTH_TOKEN_MISSING` | 401 | Token d'authentification manquant. | |
| `AUTH_EMAIL_ALREADY_USED` | 409 | Cette adresse e-mail est déjà utilisée. | Register |
| `AUTH_PHONE_ALREADY_USED` | 409 | Ce numéro de téléphone est déjà utilisé. | |
| `AUTH_PASSWORD_TOO_WEAK` | 422 | Le mot de passe doit comporter au moins 10 caractères. | cf. ADR-007a §1 |
| `AUTH_PASSWORD_MISMATCH` | 422 | Les mots de passe ne correspondent pas. | `password_confirmation` |
| `AUTH_RESET_TOKEN_INVALID` | 400 | Lien de réinitialisation invalide ou expiré. | |
| `AUTH_LOGIN_RATE_LIMITED` | 429 | Trop de tentatives. Réessayez dans une minute. | 10 req/min (cf. ADR-007a §1) |
| `AUTH_FORBIDDEN_ROLE` | 403 | Votre rôle ne vous autorise pas cette action. | |
| `AUTH_ACCOUNT_BANNED` | 403 | Compte désactivé. Contactez le support. | |
| `AUTH_FORBIDDEN` | 403 | Vous n'avez pas les droits requis pour cette action. | Mapping générique des 403 |
| `AUTH_MAGIC_LINK_INVALID` | 403 | Lien invalide ou expiré. | Lien magique restaurateur (ADR-010) : signature absente, invalide, expirée ou sans `expires` |

---

## USER_* - Utilisateurs

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `USER_NOT_FOUND` | 404 | Utilisateur introuvable. | |
| `USER_ALREADY_DELETED` | 410 | Ce compte a été supprimé. | Anonymisation (cf. ADR-002) |
| `USER_DELETE_PASSWORD_INVALID` | 422 | Mot de passe incorrect. | Suppression de compte |
| `USER_PROFILE_UPDATE_INVALID` | 422 | Données de profil invalides. | |

---

## RESTAURANT_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `RESTAURANT_NOT_FOUND` | 404 | Restaurant introuvable. | |
| `RESTAURANT_INACTIVE` | 403 | Ce restaurant n'accepte pas de commandes actuellement. | `is_active = false` |
| `RESTAURANT_UNVERIFIED` | 403 | Ce restaurant n'a pas encore été vérifié. | `is_verified = false` (consultation publique OK, commande bloquée) |
| `RESTAURANT_NOT_OWNER` | 403 | Vous n'êtes pas le restaurateur de ce restaurant. | |
| `RESTAURANT_GEO_OUT_OF_RANGE` | 422 | Aucun restaurant à proximité pour ces coordonnées. | |
| `RESTAURANT_OPENING_HOURS_INVALID` | 422 | Plages d'horaires invalides. | Format `opening_hours` (cf. ADR-004 §4) ; réservé aux traitements hors formulaire. La mise à jour du profil (#61) renvoie `VALIDATION_FAILED` avec `details.opening_hours.<jour>` |

---

## DISH_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `DISH_NOT_FOUND` | 404 | Plat introuvable. | |
| `DISH_UNAVAILABLE` | 409 | Ce plat n'est plus disponible. | `is_available = false` |
| `DISH_PRICE_INVALID` | 422 | Prix invalide. | Doit être ≥ 0 |
| `DISH_ALLERGEN_INVALID` | 422 | Code allergène inconnu. | Liste standardisée ; les écritures du menu (#62) renvoient `VALIDATION_FAILED` avec `details.allergens.<index>` |
| `DISH_NOT_OWNED_BY_RESTAURANT` | 422 | Ce plat n'appartient pas à ce restaurant. | |

---

## CATEGORY_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `CATEGORY_NOT_FOUND` | 404 | Catégorie introuvable. | |
| `CATEGORY_DUPLICATE_NAME` | 409 | Une catégorie porte déjà ce nom dans ce restaurant. | UNIQUE (restaurant_id, name) ; inclut les catégories supprimées logiquement (#62) |
| `CATEGORY_HAS_DISHES` | 409 | Cette catégorie contient encore des plats. | Suppression refusée tant qu'un plat actif y reste (#62) |

---

## ORDER_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `ORDER_NOT_FOUND` | 404 | Commande introuvable. | |
| `ORDER_EMPTY` | 422 | La commande doit contenir au moins un plat. | |
| `ORDER_INVALID_TRANSITION` | 409 | Transition de statut non autorisée. | Séquence stricte `pending → confirmed → preparing → ready → delivered` ; refus restaurant depuis `pending` ; annulation restaurant depuis `confirmed`, `preparing` ou `ready` ; expiration système depuis `pending` (#73) |
| `ORDER_CANCEL_TOO_LATE` | 409 | Cette commande ne peut plus être annulée. Contactez le restaurant. | Annulation client refusée dès que la commande est `confirmed`, `preparing` ou `ready` (#73) |
| `ORDER_DISH_PRICE_CHANGED` | 409 | Le prix d'un plat a changé. Veuillez reconfirmer. | Le prix attendu du client diffère du prix courant ; le serveur ne l'utilise jamais (#72) |
| `ORDER_RESTAURANT_MISMATCH` | 422 | Tous les plats doivent provenir du même restaurant. | Un plat d'un autre restaurant est refusé (#72) |
| `ORDER_IDEMPOTENCY_CONFLICT` | 409 | Cette clé d'idempotence est déjà utilisée par une autre commande. | Même clé, autre téléphone ou autre restaurant ; aucune donnée de la commande existante n'est renvoyée (#72) |
| `ORDER_ALREADY_REVIEWED` | 409 | Vous avez déjà noté cette commande. | UNIQUE (order_id) sur reviews |
| `ORDER_NOT_DELIVERED` | 422 | Vous ne pouvez noter qu'une commande livrée. | |

---

## REVIEW_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `REVIEW_NOT_FOUND` | 404 | Avis introuvable. | |
| `REVIEW_RATING_INVALID` | 422 | La note doit être comprise entre 1 et 5. | |
| `REVIEW_ALREADY_RESPONDED` | 409 | Vous avez déjà répondu à cet avis. | 1 seule réponse |

---

## FAVORITE_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `FAVORITE_ALREADY_EXISTS` | 409 | Ce restaurant est déjà dans vos favoris. | |
| `FAVORITE_NOT_FOUND` | 404 | Ce favori n'existe pas. | |

---

## CONVERSATION_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `CONVERSATION_NOT_FOUND` | 404 | Conversation introuvable. | |
| `CONVERSATION_NOT_PARTICIPANT` | 403 | Vous n'êtes pas participant de cette conversation. | |
| `CONVERSATION_MESSAGE_EMPTY` | 422 | Le message ne peut pas être vide. | |

---

## PAYMENT_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `PAYMENT_INIT_FAILED` | 502 | Échec de l'initialisation du paiement. Réessayez. | FedaPay sandbox, ticket #82 |
| `PAYMENT_METHOD_UNAVAILABLE` | 422 | Ce moyen de paiement n'est pas disponible. | Moyen inconnu à la création ; une commande cash répond aussi ce code avec « Cette commande se règle en espèces au retrait ou à la livraison. » |
| `PAYMENT_LINK_INVALID` | 403 | Lien de paiement invalide ou expiré. | Signature absente ou altérée sur une URL de démarrage, de statut ou de nouvelle tentative |
| `PAYMENT_NOT_FOUND` | 404 | Paiement introuvable. | URL signée de statut ou de nouvelle tentative |
| `PAYMENT_ALREADY_SUCCEEDED` | 409 | Cette commande est déjà payée. | Aucune seconde tentative après succès |
| `PAYMENT_ORDER_CANCELLED` | 409 | Cette commande est annulée. | Aucun paiement ne démarre sur une commande annulée |
| `PAYMENT_ORDER_NOT_PAYABLE` | 409 | Cette commande ne peut plus être payée. | Commande déjà terminée |
| `PAYMENT_INVALID_AMOUNT` | 422 | Montant invalide. | Montant ou devise du webhook différent du paiement et de la commande ; total non divisible par 100 pour FedaPay ; jamais appliqué |
| `PAYMENT_GATEWAY_NOT_CONFIGURED` | 422 | Ce restaurant n'a pas configuré sa passerelle de paiement. | Réservé : la configuration FedaPay est globale à l'environnement (ADR-032) |
| `PAYMENT_GATEWAY_INVALID_MODE` | 422 | Mode de passerelle invalide. | sandbox/live, réservé |
| `PAYMENT_WEBHOOK_SIGNATURE_INVALID` | 401 | Signature du webhook invalide. | Signature absente, invalide ou timestamp hors tolérance (300 s) |
| `PAYMENT_WEBHOOK_PAYLOAD_INVALID` | 400 | Le contenu du webhook est invalide. | Signature valide mais JSON illisible |
| `PAYMENT_WEBHOOK_ALREADY_PROCESSED` | 409 | Cette notification a déjà été traitée. | Réservé : un rejeu répond `200` pour arrêter les tentatives, sans retraitement |
| `PAYMENT_STATUS_FETCH_FAILED` | 502 | Échec de récupération du statut. Réessayez. | Une relance ou un démarrage ne peut pas vérifier l'ancienne tentative et refuse d'en ouvrir une nouvelle (fail-closed) ; le retour navigateur de statut garde le dernier statut connu et répond 200 |
| `PAYMENT_REFUND_FORBIDDEN` | 403 | Cette commande ne peut pas être remboursée. | Réservé au remboursement admin (lot ultérieur) |

---

## REFUND_* et SETTLEMENT_* - Remboursements et reversements (#84)

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `PAYMENT_NOT_REFUNDABLE` | 409 | Ce paiement ne peut pas être remboursé. | Paiement non approuvé, déjà remboursé ou remboursement impossible |
| `PAYMENT_ALREADY_SETTLED` | 409 | Ce paiement a déjà été reversé au restaurant. | Un reversement déjà enregistré empêche le remboursement |
| `REFUND_AMOUNT_EXCEEDS_PAYMENT` | 422 | Le remboursement dépasse le montant encore remboursable. | `details.remaining` en centimes ; cumul des demandes non échouées |
| `REFUND_IDEMPOTENCY_CONFLICT` | 409 | Cette clé d'idempotence appartient à une autre demande. | Même clé, autre paiement, autre montant ou autre motif |
| `REFUND_NOT_FOUND` | 404 | Remboursement introuvable. | Clôture admin |
| `REFUND_INVALID_TRANSITION` | 409 | Ce remboursement est déjà terminé. | Seuls `processing` et `manual` peuvent être clos |
| `RESTAURANT_NOT_FOUND` | 404 | Restaurant introuvable. | Reversement admin |
| `SETTLEMENT_EMPTY` | 422 | Aucun paiement approuvé à reverser sur cette période. | Tous les paiements sont déjà reversés ou aucun n'est éligible |

Un échec de prestataire ne produit pas un code HTTP dédié : la demande passe
en `manual`, son `failure_reason` vaut `REFUND_PROVIDER_FAILED` et l'admin
décide de la clôture. Le montant reste réservé jusqu'à cette décision, pour
qu'un timeout ne puisse pas provoquer un second payout.

---

## GEO_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `GEO_PERMISSION_DENIED` | 403 | Autorisation de géolocalisation refusée. | cf. ADR-002 §2.1 |
| `GEO_POSITION_UNAVAILABLE` | 503 | Position indisponible. | |
| `GEO_TIMEOUT` | 504 | La récupération de la position a expiré. | |
| `GEO_INVALID_COORDINATES` | 422 | Coordonnées GPS invalides. | lat ∈ [-90, 90], lng ∈ [-180, 180] |
| `GEO_RADIUS_INVALID` | 422 | Rayon de recherche invalide. | 1..50000 m |

---

## UPLOAD_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `UPLOAD_FILE_TOO_LARGE` | 413 | Fichier trop volumineux. | 5 Mo pour un plat, 25 Mo pour la couverture et le logo |
| `UPLOAD_INVALID_MIME` | 415 | Type de fichier non supporté. | Type MIME réel jpg, png, webp ou avif ; SVG et GIF refusés |
| `UPLOAD_FAILED` | 502 | Échec de l'upload. Réessayez. | Disque média privé indisponible (ticket #63) |

Un nom de fichier à double extension dangereuse, une image de plus de 20
mégapixels, une résolution source invalide ou un quota de stockage de
restaurant atteint répondent 422 `VALIDATION_FAILED` avec `details.photo`.
Les images acceptées sont réencodées en WebP et servies par une URL signée ;
aucun chemin public ne donne accès au fichier d'origine.

---

## PLAN_* et abonnement (#85, ADR-033)

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `PLAN_NOT_FOUND` | 422 | Ce plan n'existe pas. | Code inconnu à l'assignation admin |
| `PLAN_NOT_PAYABLE` | 422 | Ce plan est gratuit. | Souscription démo d'un plan à prix nul (ADR-035) |
| `SUBSCRIPTION_PAYMENT_UNAVAILABLE` | 409 | La souscription en ligne n'est pas disponible. | Souscription demandée hors mode démo (ADR-035) |

L'ancien code `SUBSCRIPTION_PLAN_INVALID` et les valeurs `essentiel`, `pro`,
`elite` ne sont plus lus par le domaine. Une fiche sans abonnement reçoit le
plan `free` par défaut, sans erreur.

---

## ADMIN_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `ADMIN_ALREADY_VERIFIED` | 409 | Ce restaurant est déjà vérifié. | |
| `ADMIN_NOT_VERIFIED` | 409 | Ce restaurant n'est pas vérifié. | |
| `ADMIN_BAN_REASON_REQUIRED` | 422 | La raison du bannissement est requise. | |

---

## ONBOARDING_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `ONBOARDING_ALREADY_SUBMITTED` | 409 | Une fiche restaurant existe déjà pour ce compte. | Un compte, une fiche au lot 3 (ADR-027) |
| `ONBOARDING_ALREADY_APPROVED` | 409 | Ce restaurant est déjà approuvé. | Décision admin idempotente refusée |
| `ONBOARDING_INVALID_TRANSITION` | 409 | Cette transition d'onboarding n'est pas autorisée. | Refus ou suspension hors état autorisé (ADR-027) |

---

## RATE_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `RATE_LIMITED` | 429 | Trop de requêtes. Réessayez plus tard. | `Retry-After` header |
| `RATE_LIMITED_LOGIN` | 429 | Trop de tentatives de connexion. | |

---

## VALIDATION_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `VALIDATION_FAILED` | 422 | Données de requête invalides. | `details.<champ>` : messages par champ |
| `VALIDATION_FIELD_REQUIRED` | 422 | Champ requis manquant. | |
| `VALIDATION_FIELD_TYPE` | 422 | Type de champ invalide. | |
| `VALIDATION_FIELD_VALUE` | 422 | Valeur de champ hors plage. | |

---

## SYSTEM_*

| Code | HTTP | Message | Notes |
|---|---|---|---|
| `INTERNAL_ERROR` | 500 | Erreur interne. Réessayez. | **Masqué dans tous les environnements** ; erreur non gérée journalisée dans `error_events` (ADR-021) |
| `SERVICE_UNAVAILABLE` | 503 | Service temporairement indisponible. | |
| `MAINTENANCE_MODE` | 503 | Maintenance en cours. | |
| `ROUTE_NOT_FOUND` | 404 | Ressource introuvable. | |
| `RESOURCE_NOT_FOUND` | 404 | Ressource introuvable. | Fallback générique quand aucun code de domaine ne s'applique |
| `METHOD_NOT_ALLOWED` | 405 | Méthode non autorisée. | |
| `HTTP_ERROR` | 4xx/5xx | Erreur HTTP. | Fallback générique des statuts non catalogués |

---

## Notes d'implémentation

- **i18n** : la table `message` ci-dessus est la valeur par défaut FR. Le champ `details.locale` indique la langue de la réponse (`fr` par défaut, `en` si header `Accept-Language: en`).
- **Tests** : un test Feature par code d'erreur doit exister (`tests/Feature/Errors/*.php`).
- **Validation d'authentification** : les formulaires d'inscription, de connexion
  et de réinitialisation renvoient `VALIDATION_FAILED` avec `details.<champ>`
  pour toutes les erreurs de champ. Les codes `AUTH_PASSWORD_TOO_WEAK` et
  `AUTH_PASSWORD_MISMATCH` restent catalogués pour un usage explicite futur ;
  aucun endpoint ne les renvoie aujourd'hui.
- **Journal d'erreurs** : toute exception non gérée (`5xx`) écrit un événement expurgé dans `error_events` (ADR-021) et la réponse reste générique ; `4xx`, validation et authentification ne sont pas journalisés.
- **Évolution** : un nouveau code = ajout à cette annexe + commit avec le code en clair. Pas de code « non documenté ».
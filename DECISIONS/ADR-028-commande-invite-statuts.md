```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-27
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : ticket #72, ADR-017, ADR-019, ADR-021
```

# ADR-028 - Commande invité, panier local et statuts de commande

## Titre
**Un visiteur crée une commande invité en cash, sans compte, avec un panier local mono-restaurant et des montants recalculés côté serveur.**

## Contexte
Les lots 1 à 3 ont livré la découverte, la fraîcheur du menu et le
back-office restaurateur. Le schéma `orders` historique de l'ADR-004 impose
un `client_id` et une `delivery_address`, et son ENUM `order_status`
(`pending`, `confirmed`, `preparing`, `ready`, `delivered`, `cancelled`) ne
connaît pas encore les statuts du MVP transactionnel (ADR-017 et ADR-019).

Le ticket #72 ouvre le panier et la commande sans compte. Le client remplit
un panier local, choisit le retrait ou la livraison restaurant, saisit son
nom et son téléphone, et commande en cash. Le paiement en ligne arrive avec
le lot 5. Sans décision écrite, le schéma, les montants, les statuts et
l'idempotence risqueraient de diverger entre le web, l'API et le futur
paiement.

## Décision

### 1. Panier local mono-restaurant
Le panier vit dans le navigateur (`localStorage`), jamais en base. Il porte
l'identifiant, le nom et le slug du restaurant, ainsi que les lignes
`dish_id`, nom, prix et quantité. Un panier ne contient des plats que d'un
seul restaurant. Ajouter un plat d'un autre restaurant demande une
confirmation explicite qui vide l'ancien panier avant l'ajout. Le panier
survit au rechargement et se vide après une commande créée.

Le prix affiché dans le panier est un repère d'interface, jamais une
autorité. Le serveur relit `dishes.price` et `restaurants.delivery_fee` à la
création.

### 2. Commande invité
`orders.client_id` devient nullable. Une commande invitée porte
obligatoirement `customer_name` (2 à 120 caractères) et un téléphone de
contact normalisé au format international (`+229...`). Le téléphone de
contact continue d'utiliser la colonne `delivery_phone`, dont le nom
historique est conservé pour ne pas casser le schéma appliqué ; il sert au
retrait comme à la livraison. `delivery_address` devient nullable et reste
obligatoire pour `restaurant_delivery` uniquement.

Un compte client authentifié pourra plus tard créer une commande avec
`client_id` renseigné et le même contrat. Le compte reste optionnel au lot
4 ; la commande invité n'est pas une commande dégradée.

### 3. Type de commande
Une colonne `fulfillment_type` décrit le mode choisi :
`pickup` (retrait sur place) ou `restaurant_delivery` (livraison organisée
par le restaurant). Toute autre valeur est refusée en base par une
contrainte CHECK. `delivery_fee` vaut 0 en retrait, et
`restaurants.delivery_fee` en livraison.

`restaurants.delivery_fee` est un montant en centimes XOF, entier positif
ou nul, configurable par le restaurateur. Il est exposé dans le contrat
public et dans la fiche privée. Nùdutin ne prend aucune commission et ne
fixe pas la livraison.

### 4. Montants et instantané des lignes
Le serveur recalcule toujours `subtotal`, `delivery_fee` et `total` :
- `subtotal` = somme de `dishes.price * quantity` ;
- `delivery_fee` = frais du restaurant ou 0 en retrait ;
- `total` = `subtotal + delivery_fee`.

Le client peut envoyer `items[].unit_price` comme prix attendu. Le serveur
le compare au prix courant et refuse en `409 ORDER_DISH_PRICE_CHANGED` en
cas d'écart, sans jamais utiliser cette valeur pour le calcul. `total`,
`subtotal`, `delivery_fee`, `currency`, `status`, `payment_status`,
`payment_id`, `reference` et `client_id` sont interdits dans la charge utile
et refusés en `422 VALIDATION_FAILED`.

Chaque ligne `order_items` conserve un instantané :
`dish_name`, `unit_price`, `quantity` et `total_price`. Une modification
ultérieure du plat ne change jamais une commande passée.

### 5. Idempotence
Le client génère une clé d'idempotence opaque (UUID) par tentative de
commande. Le serveur stocke uniquement son empreinte SHA-256 dans
`orders.idempotency_key`, avec un index unique partiel. Une seconde
soumission de la même clé :
- renvoie la commande existante en `200` (la première création répond
  `201`) si le téléphone et le restaurant correspondent ;
- répond `409 ORDER_IDEMPOTENCY_CONFLICT` sinon, sans exposer la commande
  existante.

Un index unique sur `orders.reference` et une reprise sur collision
protègent aussi la référence publique. Une transaction unique crée la
commande et ses lignes.

### 6. Statuts et mapping
L'ENUM PostgreSQL historique est conservé ; aucune valeur n'est supprimée.
Le mapping v1 est le suivant :

| Statut fonctionnel (ADR-017/019) | Valeur en base v1 | Sens au lot 4 |
|---|---|---|
| `pending_payment` | `pending` | commande cash créée, en attente d'acceptation restaurant ; le paiement en ligne ajoutera `pending_payment` |
| `paid` | `pending` | paiement en ligne du lot 5 ; `payment_status` porte le succès |
| `accepted` | `confirmed` | restaurant a accepté (lot 4-2) |
| `preparing` | `preparing` | préparation (lot 4-2) |
| `ready` | `ready` | prête (lot 4-2) |
| `completed` | `delivered` | remise ou livraison terminée |
| `cancelled` | `cancelled` | annulation client, admin ou système |
| `rejected` | `cancelled` | refus restaurant, tracé par l'audit et un futur motif |
| `refunded` | `cancelled` + `payment_status = refunded` | remboursement du lot 5 |

Une commande cash démarre donc en `pending` avec `payment_status =
pending` et `payment_method = cash`. Le statut `pending` signifie
« en attente d'acceptation restaurant » dans le flux cash ; il ne signifie
pas « paiement en attente ». Le lot paiement introduira les valeurs
fonctionnelles manquantes par une migration additive, sans renommer les
valeurs existantes.

### 7. Paiement cash uniquement au lot 4
Seul `payment_method = cash` est accepté. Tout autre moyen répond
`422 PAYMENT_METHOD_UNAVAILABLE` avec un message qui renvoie au paiement à
la remise ou à la livraison. Le web affiche ce message au checkout et
n'affiche aucun bouton de paiement en ligne.

Aucune donnée carte, aucun token de prestataire et aucun secret de paiement
n'entre dans cette commande. Le lot 5 branchera FedaPay et les statuts de
paiement.

### 8. API publique et autorisation
Deux routes stateless, sans session ni cookie, avec corps JSON obligatoire :
- `POST /api/v1/orders` : création invitée ;
- `POST /api/v1/orders/track` : lecture par référence et téléphone.

La lecture exige la référence exacte et le téléphone de contact normalisé ;
une référence inconnue ou un téléphone différent répondent le même
`404 ORDER_NOT_FOUND`, sans révéler l'existence de la commande. Le
téléphone n'est jamais placé en query string, pour ne pas entrer dans les
journaux d'accès des proxies. La réponse de suivi masque le téléphone.

La création n'a pas de Policy car elle est publique par conception (comme
le clic public). Elle est protégée par la validation stricte, le recalcul
serveur, la clé d'idempotence et un limiteur dédié. Aucun identifiant de
commande interne n'est exposé : la référence publique suffit.

### 9. Quotas
Deux limiteurs nommés :
- `order-create` : 10 requêtes par minute et par IP ;
- `order-track` : 30 requêtes par minute et par IP.

Les deux routes répondent `429 RATE_LIMITED` avec `Retry-After` au-delà du
budget. Les limites sont documentées dans
`docs/annexes/rate-limits-v1.md`.

### 10. Audit et analyse
Les observateurs existants restent la seule source des événements :
`order_created` et `order_status_changed` pour l'audit, `order_created`
pour l'analyse. Aucun nouvel événement n'est créé par ce ticket.

Les payloads ne contiennent jamais le nom, le téléphone, l'adresse, les
notes, la clé d'idempotence ni la référence de paiement. `order_created`
garde le statut, le total et la devise. Le journal d'analyse garde le total
et la devise. L'audit de la création est donc présent sans PII.

### 11. Validations et erreurs
La création vérifie, dans cet ordre :
1. restaurant approuvé, actif et vérifié (`404 RESTAURANT_NOT_FOUND`,
   `403 RESTAURANT_INACTIVE`, `403 RESTAURANT_UNVERIFIED`) ;
2. plats existants et du même restaurant (`404 DISH_NOT_FOUND`,
   `422 ORDER_RESTAURANT_MISMATCH`) ;
3. plats disponibles (`409 DISH_UNAVAILABLE`) ;
4. prix attendu identique au prix courant, si fourni
   (`409 ORDER_DISH_PRICE_CHANGED`) ;
5. quantités entières entre 1 et 20, 1 à 50 lignes, aucun doublon de plat,
   total dans la borne des entiers PostgreSQL (`422 VALIDATION_FAILED`).

Les erreurs suivent `docs/annexes/error-codes.md` et l'enveloppe uniforme
d'ADR-005. Aucun message ne révèle une requête SQL, un chemin serveur ou
une donnée d'un autre client.

### 12. Confirmation et suivi web
Après création, le web conserve la réponse dans `sessionStorage` et ouvre
une page de confirmation qui affiche la référence, le récapitulatif, le
mode de remise et le total. Un rechargement de l'onglet garde la
confirmation ; un nouvel onglet utilise le formulaire de suivi
référence + téléphone. Le suivi affiche le statut courant, les lignes, les
montants et le restaurant.

### 13. Rétention des données personnelles
Une commande invitée porte un nom, un téléphone, une adresse et une note.
Ces données restent attachées à la commande le temps de la rétention
`orders.guest_pii_retention_days` (365 jours par défaut,
`ORDERS_GUEST_PII_RETENTION_DAYS`). La commande `orders:anonymize`,
planifiée chaque jour à 04 h 30, efface ces quatre champs au-delà du délai
avec `saveQuietly` : la référence, le restaurant, les lignes, les montants
et le statut restent la pièce comptable, mais aucune PII ancienne ne
subsiste. Les commandes liées à un compte client suivent la politique du
compte et ne sont pas touchées par cette purge.

Le téléphone de contact devient nullable en base pour permettre cette
anonymisation (migration additive). Une commande anonymisée n'est plus
retrouvable par le suivi référence + téléphone ; c'est le comportement
attendu après la rétention.

## Conséquences
- **Positives** : parcours complet sans compte, montants toujours serveur,
  panier réutilisable, idempotence prouvée, aucune PII dans les journaux,
  aucun changement destructif du schéma appliqué.
- **Négatives** : le panier local n'est pas partagé entre appareils ;
  le statut `pending` mélange temporairement « à accepter » et « paiement
  en attente » tant que le lot 5 n'a pas ajouté les valeurs fonctionnelles ;
  `delivery_phone` reste un nom historique pour le téléphone de contact.
- **Permanentes** : ajouter un mode de remise, un moyen de paiement, une
  valeur de statut ou une règle de commission exige un nouvel ADR. Aucune
  migration appliquée n'est modifiée : les évolutions sont additives.

## Alternatives rejetées
- *Panier serveur anonyme* : rejeté, il crée des données personnelles et des
  sessions avant la commande, sans besoin démontré.
- *Commande sans téléphone* : rejeté, le restaurant doit pouvoir joindre le
  client et le suivi repose sur référence + téléphone.
- *Prix client comme autorité* : rejeté, il permet une fraude directe.
- *Clé d'idempotence en clair* : rejeté, une fuite de la table livrerait un
  identifiant exploitable ; seule l'empreinte SHA-256 est stockée.
- *Nouvel ENUM de statuts immédiat* : rejeté au lot 4, il obligerait à
  réécrire les valeurs historiques et les observateurs avant que le lot
  paiement ne soit livré. Le mapping documenté garde la compatibilité.
- *Paiement en ligne partiel au lot 4* : rejeté, le KYC et les webhooks
  arrivent au lot 5 ; le cash est le repli annoncé par ADR-019.

## Notes
- Le contrat est décrit dans `docs/annexes/endpoints-v1.md`, les codes dans
  `docs/annexes/error-codes.md` et les quotas dans
  `docs/annexes/rate-limits-v1.md`.
- Les migrations sont additives :
  `2026_11_27_000001_add_delivery_fee_to_restaurants_table`,
  `2026_11_27_000002_add_guest_fields_to_orders_table` et
  `2026_11_27_000003_add_dish_name_to_order_items_table`.
- Le panier ne produit aucun événement d'analyse au lot 4-1 : aucun appel
  réseau n'est fait à l'ajout, pour ne pas transformer un geste local en
  trace de visiteur. Le type `cart_item_added` reste réservé ; s'il doit être
  alimenté, ce sera par un ticket d'analyse dédié avec un endpoint et un
  budget de quota, pas par une écriture implicite à la commande.
- `order_status_events` et les transitions (acceptation, préparation, refus,
  annulation) sont livrés avec le ticket #73 (L4-2). Le lot 4-1 ne crée que
  l'état initial `pending`, l'audit `order_created` et les lignes.
- Le lot 4-2 réutilisera les mêmes lignes et le même mapping pour
  l'acceptation, la préparation et la clôture par le restaurant.

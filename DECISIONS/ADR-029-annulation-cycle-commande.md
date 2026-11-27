```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-27
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : ticket #73, ADR-017, ADR-019, ADR-021, ADR-022, ADR-028
Amende       : ADR-028 §8 (troisième route publique) et §10 (métadonnée d'action)
```

# ADR-029 - Annulation invitée et cycle de commande restaurant

## Titre
**Un client invité annule avant acceptation par référence et téléphone, et le
restaurateur fait avancer la commande selon une machine à états stricte.**

## Contexte
ADR-028 a livré la création et le suivi d'une commande invitée. Le ticket #73
ajoute le cycle restaurant (acceptation, refus, préparation, prête, terminée)
et l'annulation client avant acceptation. ADR-028 §8 limitait le contrat public
à deux routes stateless, création et suivi, et réservait la Policy aux routes
authentifiées. L'annulation invitée est donc une décision nouvelle : elle doit
être écrite, protégée et limitée avant d'entrer dans le code.

Le client invité n'a ni compte ni email (ADR-028). L'expiration à 10 minutes
et les transitions sont déjà annoncées par la spec du MVP transactionnel.

## Décision

### 0. Articulation avec ADR-028
ADR-028 reste la référence pour le panier, la création invitée, le mapping des
statuts, les montants et la rétention. Cet ADR amende seulement :
- son §8, qui limitait le contrat public à deux routes stateless, pour
  autoriser l'annulation invitée prévue par le ticket #73 ;
- son §10, pour ajouter la métadonnée `action` aux événements existants
  `order_status_changed` de l'analyse, sans créer de nouvel événement.

Toutes les autres clauses d'ADR-028 restent en vigueur.

### 1. Route publique d'annulation
Une troisième route stateless est autorisée :
`POST /api/v1/orders/cancel`, corps JSON `{ reference, phone, reason? }`.
La preuve d'accès est le couple référence + téléphone, identique au suivi. Une
référence inconnue et un téléphone différent répondent le même
`404 ORDER_NOT_FOUND`. L'annulation n'est possible que depuis `pending` ;
après acceptation, la réponse est `409 ORDER_CANCEL_TOO_LATE` et le client doit
contacter le restaurant. Une commande déjà annulée ou terminée répond
`409 ORDER_INVALID_TRANSITION`.

Cette route est publique par conception, comme la création et le suivi. Elle
n'a donc pas de Policy ; l'exception est bornée par la preuve référence +
téléphone, la validation stricte, le corps JSON obligatoire et un limiteur
dédié `order-cancel` (10 requêtes par minute et par IP, et 10 par référence et
IP). Aucun compte, cookie ou session n'est créé.

### 2. Machine à états
Les statuts stockés restent ceux de l'ENUM historique, selon le mapping
ADR-028 :

```
pending -> confirmed -> preparing -> ready -> delivered
pending -> cancelled (refus restaurant, annulation client, expiration)
confirmed|preparing|ready -> cancelled (annulation restaurant)
```

L'acceptation (`pending` vers `confirmed`), le refus (`pending` vers
`cancelled`, motif obligatoire), l'avancement strict (`confirmed` vers
`preparing`, `preparing` vers `ready`, `ready` vers `delivered`) et
l'annulation restaurant (motif obligatoire) passent par `OrderLifecycle`.
L'acceptation revérifie le délai dans la transaction : même si `orders:expire`
n'a pas encore tourné, une commande hors délai n'est pas acceptée.
Toute autre transition répond `409 ORDER_INVALID_TRANSITION`. Le service
verrouille la ligne (`SELECT ... FOR UPDATE`) et relit le statut dans la même
transaction : une acceptation et une expiration concurrentes ne peuvent pas
produire deux transitions.

`confirmed_at` porte l'acceptation, `prepared_at` la disponibilité, `delivered_at`
la clôture et `cancelled_at` le refus ou l'annulation. Les dates exactes de
chaque étape restent dans `order_status_events`.

### 3. Expiration
Une commande encore `pending` depuis `orders.acceptance_timeout_minutes`
(10 minutes par défaut, `ORDERS_ACCEPTANCE_TIMEOUT_MINUTES`) est annulée par
`orders:expire`, planifiée chaque minute. L'acteur est `system`, l'action
`expired`, le motif « Délai d'acceptation dépassé. ». Si une acceptation gagne
le verrou, l'expiration ignore la commande.

### 4. Historique et motif
La table `order_status_events` conserve pour chaque transition l'action
métier, les statuts avant et après, l'acteur (`client`, `restaurant`,
`system`), l'identifiant d'acteur facultatif et le motif. `orders.cancellation_reason`
porte le motif courant affiché au client.

Les observateurs existants restent la seule source d'audit et d'analyse :
`order_created`, `order_status_changed`, sans PII. L'audit reçoit aussi
l'action (`accepted`, `rejected`, `cancelled`, `expired`) pour distinguer un
refus d'une expiration, mais ne copie jamais le texte du motif, seulement sa
présence et sa longueur.

### 5. Rétention
Le motif de refus ou d'annulation peut contenir une donnée personnelle.
`orders:anonymize` efface donc aussi `orders.cancellation_reason` et les
motifs de `order_status_events` pour les commandes invitées au-delà de la
rétention ADR-028. Les statuts, actions, acteurs et montants restent
l'historique comptable. Les commandes liées à un compte suivent la politique
du compte.

### 6. Emails
Le restaurant reçoit un email à chaque nouvelle commande et à chaque
annulation. Le client lié à un compte reçoit un email à chaque changement de
statut. Une commande invitée n'a pas d'adresse email : son suivi reste la
référence et le téléphone, sans ajouter de PII au schéma.

### 7. Suivi par compte
Le suivi public continue de refuser les commandes `client_id` non nul. Le
suivi et l'historique authentifiés sont livrés par le ticket #74, sans rouvrir
la route publique.

## Conséquences
- **Positives** : annulation client sans compte, transitions vérifiées et
  sérialisées, historique complet dans `order_status_events`, aucune PII dans
  l'audit, expiration automatique, emails aux acteurs concernés.
- **Négatives** : une troisième route publique écrit dans les commandes ;
  elle doit rester limitée par la preuve et les quotas. Une commande invitée
  ne reçoit pas d'email. Les commandes d'un compte n'ont pas encore leur
  parcours de suivi avant #74.
- **Permanentes** : ajouter un statut fonctionnel, un acteur ou une règle
  d'annulation exige une évolution additive et, si le contrat public change,
  un nouvel ADR. Aucune migration appliquée n'est modifiée.

## Alternatives rejetées
- *Annulation réservée aux comptes* : rejetée, elle priverait le client
  invité du droit annoncé par la spec avant acceptation.
- *Annulation sans preuve, sur la seule référence* : rejetée, la référence
  seule ne prouve pas la possession du téléphone et ouvrirait une énumération.
- *Policy sur la route publique* : rejetée, il n'y a pas d'utilisateur
  authentifié à autoriser ; la preuve et les quotas jouent ce rôle.
- *Transitions libres côté client* : rejetées, l'UI ne doit jamais décider du
  statut ; le serveur relit et verrouille.
- *Statuts fonctionnels renommés au lot 4* : rejetés, ADR-028 garde le mapping
  et les observateurs existants.
- *Email obligatoire pour le client invité* : rejeté, il ajouterait une PII et
  changerait le contrat ADR-028 sans besoin démontré.

## Notes
- Contrat : `docs/annexes/endpoints-v1.md`, codes :
  `docs/annexes/error-codes.md`, quotas :
  `docs/annexes/rate-limits-v1.md`.
- Migrations additives :
  `2026_11_27_000005_create_order_status_events_table` et
  `2026_11_27_000006_add_cancellation_reason_to_orders_table`.
- Tests : `apps/api/tests/Feature/OrderLifecycleTest.php`,
  `apps/api/tests/Feature/OrderAnonymizeTest.php` et
  `apps/web/e2e/order-lifecycle.spec.ts`.

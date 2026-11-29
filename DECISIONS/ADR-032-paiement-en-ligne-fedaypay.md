```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-29
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : ticket #82, ADR-017, ADR-019, ADR-021, ADR-022, ADR-028, ADR-029
```

# ADR-032 - Paiement en ligne FedaPay sandbox

## Titre
**Un client paie une commande en Mobile Money via FedaPay sandbox, la commande
n'entre chez le restaurant qu'après un paiement confirmé, et un webhook signé
et idempotent reste la seule autorité du succès.**

## Contexte
Le lot 4 a livré la commande invitée en espèces et le cycle restaurant
(ADR-028, ADR-029). Le ticket #82 ouvre le paiement en ligne promis par
ADR-017 et ADR-019. FedaPay couvre MTN, Moov et Celtiis avec une API, une
sandbox et des webhooks signés. Sans décision écrite, le statut de paiement,
la visibilité restaurant, le retour navigateur, l'idempotence et les
remboursements risqueraient de diverger entre l'API, le web et le prestataire.

Le compte FedaPay live reste bloqué par le KYC. Le code doit donc fonctionner
en sandbox sans jamais dépendre de clés présentes dans le dépôt ou en base.

## Décision

### 1. Abstraction `PaymentProvider`
Un contrat unique isole le prestataire :
- `initiate(PaymentIntent)` crée une intention chez le prestataire et renvoie
  une référence, une URL de paiement et une échéance ;
- `fetch($providerReference)` relit le statut faisant autorité ;
- `parseWebhook($payload, $signature)` vérifie la signature, applique la
  tolérance de timestamp et normalise l'événement.

Deux implémentations existent :
- `FedaPayPaymentProvider` pour la sandbox et, après KYC, le live ;
- `FakePaymentProvider` pour les tests et le développement local.

Le choix vient de `PAYMENT_PROVIDER` (`fedapay` par défaut, `fake` en test ou
en local). Le faux provider signe aussi ses webhooks avec le même algorithme
HMAC que FedaPay et garde ses états dans le cache applicatif : aucun test ne
sort sur le réseau.

### 2. Modèle de paiement
Deux tables additives :
- `payments` : une tentative de paiement par ligne, avec `order_id`,
  `provider`, `merchant_reference` unique, `provider_reference`,
  `status`, `amount`, `currency`, `checkout_url`, `expires_at`, `paid_at`,
  `refunded_at` et `refund_required_at` ;
- `payment_events` : journal append-only des webhooks reçus, avec
  `provider_event_id` unique par prestataire, le type, les références, le
  statut normalisé, le montant, la devise et un payload expurgé.

Une commande peut avoir plusieurs tentatives (échec, expiration, nouvelle
tentative), mais un index partiel n'autorise qu'une tentative active
(`pending` ou `approved`) par commande. Chaque tentative porte une
`merchant_reference` unique, transmise à FedaPay et contrainte en base.

Le montant et la devise viennent toujours de `orders.total` et
`orders.currency`, relus par le serveur. Aucun montant client n'est accepté à
l'initiation ni au webhook.

Le domaine garde des centimes XOF, tandis que FedaPay attend des unités XOF
entières. La conversion (`1 unité = 100 centimes`) est faite à la frontière de
l'adaptateur : l'initiation divise par 100 et les webhooks ou statuts relus
multiplient par 100 avant comparaison. Un total non divisible par 100 est
refusé en `PAYMENT_INVALID_AMOUNT` plutôt que tronqué ou arrondi.

### 3. Statuts de paiement et mapping
`payments.status` porte le statut normalisé, distinct de ceux de la commande :

| Prestataire | `payments.status` | `orders.payment_status` | Sens |
|---|---|---|---|
| pending / created | `pending` | `pending` | intention créée |
| approved / transferred | `approved` | `captured` | fonds reçus |
| declined | `declined` | `failed` | refus opérateur |
| canceled | `cancelled` | `failed` | abandon du client |
| expiré localement | `expired` | `failed` | échéance dépassée |
| refunded | `refunded` | `refunded` | remboursement enregistré |

Le mapping `orders.payment_status` réutilise l'ENUM historique
(`pending`, `captured`, `failed`, `refunded`) : aucune valeur n'est ajoutée ni
renommée. `orders.paid_at` date le premier succès et sert de point de départ
au délai d'acceptation d'une commande en ligne. Le contrat public expose le
statut normalisé dans un objet `payment` sans identifiant de prestataire.

### 4. Cycle de la commande en ligne
1. Le checkout crée une commande `payment_method = mobile_money` avec
   `pending` et `payment_status = pending`, comme une commande cash.
2. La réponse de création (et le suivi invité) porte une URL signée de
   démarrage de paiement, valable deux heures. Aucun téléphone ne voyage dans
   l'URL.
3. L'initiation crée une tentative `pending`, appelle le prestataire et
   renvoie l'URL de paiement, une URL signée de statut et une URL signée de
   nouvelle tentative.
4. Le client est redirigé vers FedaPay. Le retour navigateur ne fait jamais
   autorité : le serveur relit le statut auprès du prestataire.
5. Un webhook `approved` met le paiement à `approved`, `orders.paid_at` à
   l'heure du succès et `orders.payment_status` à `captured`.
6. La commande en ligne n'est visible du restaurant qu'à partir de ce succès.
   Le délai d'acceptation court à partir de `paid_at`, pas de la création.
7. Le restaurant accepte, prépare, marque prête et termine selon ADR-029.

### 5. Visibilité restaurant
La liste et le détail du restaurant appliquent un filtre serveur : une
commande cash est visible immédiatement ; une commande en ligne ne l'est que
si `paid_at` est renseigné ou si `payment_status` est un succès historique.
Avant paiement, la commande répond `404 ORDER_NOT_FOUND` au restaurant, jamais
`403`, pour ne pas révéler son existence. L'admin garde la vue complète pour
le support et le client garde la sienne.

L'email de nouvelle commande au restaurant est différé pour une commande en
ligne : il part après le premier succès de paiement, jamais à la création.
Le client lié à un compte reçoit les changements de statut comme en cash.

### 6. Expiration et annulation
- Une tentative `pending` dont `expires_at` est dépassé est marquée `expired`
  et la commande encore `pending` et non payée est annulée par
  `orders:expire`, avec le motif « Délai de paiement dépassé. ».
- Une commande en ligne payée mais non acceptée dans le délai d'acceptation
  est annulée et le paiement passe en `refund_required_at`.
- Une commande annulée avant l'arrivée du webhook `approved` n'est jamais
  créditée ni rendue visible. Le paiement est enregistré `approved` puis
  marqué `refund_required_at` pour un remboursement manuel.
- Une annulation restaurant après paiement marque aussi le remboursement à
  faire. Une commande en ligne annulée, avant ou après paiement, reste hors
  de la liste restaurant : le client et l'admin la voient, pas la cuisine.
  Aucun remboursement automatique n'est promis au lot 5 : ADR-019 réserve
  l'automatique à MTN et impose un admin pour les autres moyens.

### 7. Webhooks
`POST /api/v1/webhooks/fedapay` reçoit le corps brut, sans session ni CSRF.
Le traitement suit cet ordre :
1. signature `X-FEDAPAY-SIGNATURE` vérifiée avec le secret d'environnement,
   timestamp dans la tolérance de 300 secondes ;
2. JSON décodé et événement normalisé ;
3. paiement retrouvé par `merchant_reference`, puis par référence
   prestataire ;
4. insertion de `payment_events` avec contrainte unique
   `(provider, provider_event_id)` : c'est la réservation d'idempotence. Un
   rejeu d'une ligne terminée répond `200` sans retraitement ; une ligne
   laissée non traitée par un crash est reprise ;
5. montant et devise comparés au paiement et à la commande, refus
   `422 PAYMENT_INVALID_AMOUNT` sinon. FedaPay peut exposer la devise par son
   ISO ou par `currency_id` dans le webhook ; la plateforme étant mono-devise
   XOF, un identifiant présent mais non recopié à la création reste accepté,
   tandis qu'un montant absent est refusé ;
6. mise à jour verrouillée du paiement et de la commande, puis audit.

La réponse est rapide et sans détail interne. Un événement inconnu est
acquitté `200` et journalisé, pour ne pas faire boucler un webhook d'un autre
environnement. Le payload stocké est expurgé par liste blanche : identifiants,
montant, devise, statut et références seulement. Le nom, le téléphone,
l'email, l'adresse et toute donnée carte ne sont jamais conservés.

### 8. Retour navigateur et nouvelle tentative
La page `/{locale}/paiement/retour` lit l'URL signée de statut reçue à
l'initiation, interroge l'API et affiche le statut. Elle peut attendre,
actualiser et réessayer. Le paramètre `status` renvoyé par FedaPay dans l'URL
de retour n'est jamais utilisé comme preuve.

Une nouvelle tentative n'est possible que si la tentative courante est
terminale (échec, annulation, expiration) ou si aucune tentative active
n'existe. Une commande déjà payée répond `409 PAYMENT_ALREADY_SUCCEEDED`.
Un paiement cash ne peut pas être démarré en ligne
(`422 PAYMENT_METHOD_UNAVAILABLE`).

### 9. Sécurité et configuration
- Les clés FedaPay (`FEDAPAY_SECRET_KEY`, `FEDAPAY_WEBHOOK_SECRET`) et le
  mode (`FEDAPAY_ENV`) vivent uniquement dans l'environnement. Rien dans
  `payment_gateways`, rien dans le code, rien dans les réponses.
- L'API refuse de démarrer en production avec le provider FedaPay et une clé
  secrète vide.
- Aucune donnée carte n'est reçue, stockée ni journalisée : la saisie reste
  chez FedaPay.
- Les URLs de démarrage, de statut et de nouvelle tentative sont signées et
  temporaires. Une signature absente ou invalide répond `403`.
- Les écritures sont limitées par des compteurs nommés : initiation 10/min
  par IP, statut 60/min, nouvelle tentative 10/min, webhook 120/min.
- L'audit trace l'initiation, le succès, l'échec, le remboursement à faire et
  chaque webhook, avec références, montant et devise, jamais de PII.

### 10. Observabilité
Les observateurs existants restent la source unique : `payment_succeeded`,
`payment_refunded` et `payment_status_changed` alimentent l'analyse et
l'audit. L'audit ajoute `payment_initiated`, `payment_failed`,
`payment_refund_required` et `payment_webhook_received`. Les types d'analyse
existants ne changent pas ; un paiement réussi reste `payment_succeeded`.

## Conséquences
- **Positives** : parcours en ligne complet en sandbox, montants serveur,
  webhooks signés et idempotents, visibilité restaurant prouvée, aucune PII
  dans les payloads stockés, provider remplaçable.
- **Négatives** : une page de retour supplémentaire, deux URLs signées à
  conserver côté navigateur, remboursement manuel hors MTN, dépendance au
  réseau FedaPay à l'initiation et au retour.
- **Permanentes** : changer de prestataire, ajouter un moyen de paiement,
  modifier le mapping des statuts, automatiser les remboursements ou toucher
  au modèle Marketplace exige un nouvel ADR. Aucune migration appliquée n'est
  modifiée : les évolutions restent additives.

## Alternatives rejetées
- *Statut du retour navigateur comme preuve* : rejeté, un client peut modifier
  l'URL ; seul le webhook signé et la relecture API font autorité.
- *Commande en ligne visible dès la création* : rejeté, le restaurant
  préparerait des commandes non payées.
- *Montant envoyé par le client* : rejeté, fraude directe.
- *Secret FedaPay en base par restaurant* : rejeté par ADR-019 et ADR-022,
  Nùdutin encaisse via un compte Marketplace unique.
- *Stockage du payload brut* : rejeté, il contient des données personnelles
  et parfois des détails de moyen de paiement.
- *409 sur un webhook rejoué* : rejeté, il provoquerait des tentatives sans
  fin ; le rejeu est acquitté `200` et ne retraite rien.
- *Remboursement automatique de tous les moyens au lot 5* : rejeté, FedaPay ne
  le garantit que pour MTN et le reste exige une validation admin.

## Notes
- Contrat : `docs/annexes/endpoints-v1.md`, codes :
  `docs/annexes/error-codes.md`, quotas :
  `docs/annexes/rate-limits-v1.md`, audit :
  `docs/annexes/audit-events.md`.
- Migrations additives :
  `2026_11_29_000001_create_payments_table`,
  `2026_11_29_000002_create_payment_events_table` et
  `2026_11_29_000003_add_paid_at_to_orders_table`.
- Tests : `apps/api/tests/Feature/OnlinePaymentTest.php` et
  `apps/web/e2e/online-payment.spec.ts`.
- Le smoke FedaPay sandbox avec de vraies clés reste manuel : aucune clé
  n'est committée et le test e2e s'ignore quand le provider n'est pas `fake`.
- `payment_events` ne contient aucune PII : son payload est expurgé et les
  champs de preuve sont append-only. Il reste conservé avec la pièce
  comptable de la commande et du paiement ; une purge comptable sera décidée
  avec le back-office admin, pas avec la rétention des commandes invitées.
- La table historique `payment_gateways` n'est pas lue par le paiement #82 :
  elle ne contient que des clés de démonstration `demo_*` pour le jeu de
  données et aucun secret réel. La configuration active vient de
  `config/payments.php` et de l'environnement.

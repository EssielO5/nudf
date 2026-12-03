```
Version      : 1.0
Auteur       : Agent (intégration), à valider par le propriétaire
Date         : 2026-12-03
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : demande du propriétaire (MVP testable sans payer), ADR-032, ADR-033, ADR-022
```

# ADR-035 - Mode démo : paiement simulé validé automatiquement

## Titre
**`PAYMENT_PROVIDER=demo` valide tout paiement (commande ou offre payante)
côté serveur dès son initiation, sans réseau ni page de checkout, il est refusé
en staging et production, et le web l'apprend par `GET /api/v1/config`.**

## Contexte
Le propriétaire veut un MVP local qu'un collègue teste de bout en bout sans
payer. Le faux provider (`fake`) imite FedaPay mais renvoie vers une page de
checkout inexistante, utile aux tests automatisés, pas à un testeur humain.
FedaPay live exige le KYC (non obtenu). Quand FedaPay sera branché, un seul
réglage d'environnement doit suffire à repasser en réel.

## Décision

### 1. Provider `demo`
`DemoPaymentProvider` implémente `PaymentProvider` et le marqueur
`ImmediatelyApprovingProvider`. `PaymentService::createAttempt` crée la
tentative, appelle `initiate`, puis relit aussitôt le statut par le chemin
normal (`refreshStatus`) : verrous, `paid_at`, `payment_status = captured`,
audit `payment_initiated` et `payment_succeeded`, idempotence et refus d'un
second paiement (409 `PAYMENT_ALREADY_SUCCEEDED`) sont ceux d'un vrai paiement.
`checkout_url` vaut la page de retour serveur et n'est jamais renvoyée au
client (statut `approved`) : le web va directement à `/paiement/retour`.
Méthode de paiement `demo` (migration additive qui élargit les contraintes de
`payments.method` et `refunds.method`), frais 0, jamais de remboursement
automatique. Aucun appel réseau, aucune donnée carte. Un webhook reçu en mode
démo est refusé (401 `PAYMENT_WEBHOOK_SIGNATURE_INVALID`).

### 2. Garde-fou
`DeploymentGuards::assertPaymentConfiguration` refuse `demo` en staging et en
production, comme `fake` : le démarrage échoue. Le mode se désactive par le
seul réglage `PAYMENT_PROVIDER` (`fedapay`).

### 3. Souscription d'une offre payante
Le restaurateur n'avait aucun moyen de souscrire (ADR-033 : lecture seule,
assignation admin). Le mode démo ajoute `POST /api/v1/restaurant/subscription/checkout`
(corps : `plan_code` seul, prix interdit) et `GET /api/v1/restaurant/plans`.
La souscription n'existe qu'en mode démo : hors démo, 409
`SUBSCRIPTION_PAYMENT_UNAVAILABLE` et l'activation reste une action admin.
Le prix est relu sur le plan en base. Un paiement est enregistré dans la table
`subscription_payments` (migration additive : montant en centimes XOF, méthode
`demo`, `paid_at`), le plan est activé par `SubscriptionService::assign`, et
l'audit trace `subscription_payment_initiated`, `subscription_payment_succeeded`
et `subscription_changed` (acteur : le restaurateur). Rejouer la même
souscription renvoie le paiement existant (200, aucun second paiement). Les
paiements d'abonnement n'ont pas de `payment_events` : ils n'ont ni webhook ni
prestataire ; l'audit en tient lieu.
Cette décision est un ajout à ADR-033 §6 : l'écriture n'est autorisée que sous
le mode démo, jamais en production réelle.

### 4. Prix provisoires
`PaidPlanSeeder` charge `config/plans.demo_paid` (Essentiel, Pro, Premium) avec
`limits.provisional_price = true`. Ces prix NE SONT PAS décidés par le
propriétaire (ticket #70 reste ouvert). Seeder idempotent, local et testing
uniquement, le plan `free` n'est jamais touché.

### 5. Information du web
`GET /api/v1/config` (public, limiteur `public-config`, 60 req/min/IP) renvoie
uniquement `{ "payment": { "demo_mode": bool } }`. Le web affiche le bandeau
« Mode démo : paiement simulé, aucun argent n'est prélevé » sur le checkout, la
page de retour et l'espace restaurateur. Aucune variable `NEXT_PUBLIC_` ni nom
de prestataire.

## Conséquences
- Passer en FedaPay : `PAYMENT_PROVIDER=fedapay` (et ses clés). Le bandeau et la
  souscription démo disparaissent, rien d'autre à changer.
- La souscription payée réelle (FedaPay) reste à construire : nouvel ADR.
- Une commande payée en démo est remboursée manuellement, comme tout paiement
  non MTN.
- Risque assumé : un environnement local exposé sur Internet avec le mode démo
  actif validerait des commandes sans paiement. Le garde-fou ne couvre que
  `APP_ENV` staging et production : ne jamais exposer un `APP_ENV=local`.
- La garde ne couvre que les environnements nommés exactement `production` et
  `staging` : tout autre nom (`prod`, `preprod`, `recette`) échappe au
  garde-fou et accepterait `demo` (comme `fake`).

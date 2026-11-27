```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-27
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : ticket #74, ADR-018, ADR-026, ADR-028, ADR-029
```

# ADR-030 - Compte client, historique et préférences

## Titre
**Un client crée un compte optionnel avec email ou téléphone, retrouve ses
commandes et ses préférences, sans jamais voir celles d'un autre compte ni
rouvrir le suivi invité.**

## Contexte
ADR-028 a livré la commande invitée et ADR-029 le cycle restaurant. Le suivi
public refuse volontairement toute commande liée à un compte
(`client_id` non nul) et annonce que le suivi authentifié arrive avec le
ticket #74. Le schéma `users` historique impose un email non nul et ne porte
pas la locale promise par ADR-018. Un client peut n'avoir qu'un téléphone.

Le compte doit rester optionnel : la commande invitée ne change pas, et une
commande invitée ne s'attache jamais automatiquement à un compte.

## Décision

### 1. Inscription client
L'inscription publique existante accepte `role: client` (ou `restaurant` par
défaut). Aucune inscription `admin` n'est possible. Un client fournit au moins
un email ou un téléphone, et un mot de passe. `users.email` devient nullable
par migration additive ; l'index unique existant continue d'interdire deux
emails identiques et PostgreSQL autorise plusieurs NULL. `users.locale` est
ajoutée, valeur par défaut `fr`, valeurs acceptées `fr` et `en`.

L'email d'un client n'a pas à être vérifié pour commander (ADR-018). S'il est
fourni, un lien de vérification peut être envoyé et demandé à nouveau.

### 2. Connexion et session
La connexion existante accepte l'email ou le téléphone avec le même mot de
passe. La session Sanctum, la régénération de session, la déconnexion et la
réinitialisation par email restent celles d'ADR-026. Un client sans email ne
peut pas utiliser la réinitialisation par email tant qu'il n'ajoute pas une
adresse : l'OTP SMS reste différé (ADR-018).

### 3. Profil et préférences
- `GET /api/v1/client/profile` lit le compte de la session.
- `PUT /api/v1/client/profile` modifie `name`, `email`, `phone` et `locale`.
- Changer l'email ou le téléphone exige `current_password` : une session
  volée ne suffit pas à détourner les identifiants de connexion.
- Un compte garde au moins un email ou un téléphone.
- Un email ou téléphone déjà pris répond 409, avec le même code que
  l'inscription.
- Changer l'email remet `email_verified_at` à null.
- Les écritures sont protégées par `UserPolicy` et auditées sous
  `client_profile_updated`, avec les noms des champs seulement.

### 4. Commandes du compte
- `POST /api/v1/client/orders` reprend exactement le contrat d'ADR-028 : le
  serveur recalcule les montants, refuse les champs serveur et conserve
  l'instantané des lignes. Le `client_id` vient de la session, jamais du
  corps.
- `GET /api/v1/client/orders` liste uniquement les commandes du compte,
  paginées et triées des plus récentes aux plus anciennes.
- `GET /api/v1/client/orders/{reference}` lit le détail par référence
  publique, jamais par identifiant interne.
- `POST /api/v1/client/orders/{reference}/cancel` annule avant acceptation,
  avec un motif facultatif. Après acceptation, la réponse est
  `409 ORDER_CANCEL_TOO_LATE`.
- Une commande d'un autre client ou une commande invitée répond
  `404 ORDER_NOT_FOUND`. Le suivi public refuse toujours les commandes de
  compte.
- Le rejeu d'une clé d'idempotence ne franchit jamais la frontière du compte :
  un invité ou un autre client qui présente la même clé reçoit
  `409 ORDER_IDEMPOTENCY_CONFLICT`, même avec le bon téléphone.

### 5. Rôles et isolation
Les routes vivent sous `/api/v1/client`, avec `auth:sanctum`, `role:client` et
la session stateful. Un restaurateur ou un admin reçoit 403 sur ces routes ;
un visiteur reçoit 401. `OrderPolicy` autorise un client sur sa seule
commande et réserve les transitions de statut au restaurant. Aucune route
client ne porte d'identifiant utilisateur ou de restaurant.

### 6. Quotas et audit
- `client-orders` : 30 lectures par minute et par compte.
- `client-order-create` : 10 créations par minute et par compte.
- `client-order-cancel` : 10 annulations par minute et par compte.
- `client-profile` : 10 mises à jour par minute et par compte, car la
  vérification du mot de passe actuel est coûteuse et sensible au
  brute-force.
- Les connexions, déconnexions, inscriptions, changements de profil et refus
  de mot de passe actuel sont audités sans email, téléphone, nom ni adresse.
  L'historique n'est pas journalisé ligne par ligne : la Policy et le quota
  bornent l'accès.
- Aucune réponse de commande ne porte d'identifiant interne, de clé
  d'idempotence ni de téléphone en clair. Le profil expose les données du
  compte connecté (identifiant, email et téléphone) car elles servent à les
  modifier.

### 7. Cycle de vie des commandes de compte
Les commandes liées à un compte suivent la politique de rétention du compte ;
la purge `orders:anonymize` des commandes invitées ne les touche pas
(ADR-028 §13). L'annulation d'une commande de compte est livrée par #74 avant
acceptation. Les favoris, la messagerie, les avis, les notifications et la
suppression de compte restent des extensions ultérieures.

### 8. Google OAuth
Google OAuth reste **différé**. Aucun bouton, aucune route, aucun secret
n'est ajouté tant que les credentials OAuth ne sont pas fournis par le
propriétaire. La connexion email ou téléphone couvre le lancement.

## Conséquences
- **Positives** : compte optionnel, historique isolé, commande invitée
  intacte, préférences persistées, aucune PII ajoutée aux journaux.
- **Négatives** : un client sans email ne peut pas réinitialiser son mot de
  passe par email avant d'ajouter une adresse ; l'annulation côté compte
  reste à livrer.
- **Permanentes** : ajouter un moyen de connexion (Google, OTP), un rôle ou
  une route de compte passe par un nouvel ADR. Aucune migration appliquée
  n'est modifiée.

## Alternatives rejetées
- *Compte obligatoire pour commander* : rejeté, ADR-018 garde la commande
  invitée sans friction.
- *Rattachement automatique d'une commande invitée au compte qui partage le
  téléphone* : rejeté, il devinerait une identité sans preuve et changerait
  l'historique du client.
- *Identifiant interne dans l'URL du détail* : rejeté, la référence publique
  suffit et évite une énumération d'identifiants.
- *Changement d'email sans mot de passe* : rejeté, une session volée
  détournerait la réinitialisation.
- *Google OAuth partiel sans credentials* : rejeté, il ne peut pas être testé
  ni prouvé au lancement.

## Notes
- Contrat : `docs/annexes/endpoints-v1.md`, quotas :
  `docs/annexes/rate-limits-v1.md`.
- Migration additive :
  `2026_11_27_000007_add_client_profile_to_users_table`.
- Tests : `apps/api/tests/Feature/ClientAccountTest.php`,
  `apps/web/src/lib/auth-contract.test.ts`,
  `apps/web/src/lib/order-contract.test.ts` et
  `apps/web/e2e/client-account.spec.ts`.

```
Version      : 1.0
Auteur       : Agent (intégration), à valider par le propriétaire pour la partie RGPD
Date         : 2026-12-03
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : ticket #58, ADR-021 §4, ADR-022, ticket #56
```

# ADR-034 - Écran admin du journal d'erreurs, minimisation et anonymisation

## Titre
**L'admin lit le journal d'erreurs en lecture seule, `request` et `trace` ne
sortent que par une révélation auditée, le corps des routes sensibles n'est
jamais conservé, le lien utilisateur d'une erreur se détache par une commande
console, et une `HttpResponseException` 5xx n'est pas journalisée.**

## Contexte
#56 a livré `error_events` (expurgée, bornée, purgée à 90 jours) sans lecture.
#58 ajoute l'écran admin et ferme les points de sécurité laissés ouverts :
XSS stocké, champs libres des commandes et paiements, suppression RGPD ciblée
et comportement des réponses 5xx construites.

## Décision

### 1. Lecture admin, en lecture seule
Trois routes sous `/api/v1/admin/errors` : liste, détail, révélation. Elles
suivent le modèle des commandes admin (#75) : `role:admin`, `ErrorEventPolicy`,
limiteurs nommés `admin-errors` (30/min) et `admin-error-reveals` (10/min). Il
n'existe aucune route d'écriture : l'application ne modifie ni ne supprime une
erreur, `ErrorEvent` garde ses garde-fous Eloquent.

### 2. Masquage par défaut et révélation journalisée
La liste et le détail ne renvoient ni `request` ni `trace` (la liste ne les
charge même pas, elle reçoit deux booléens). `POST .../reveal` les rend, et
l'audit `admin_error_event_revealed` est écrit de façon synchrone avant la
réponse : si l'audit échoue, rien n'est révélé. Chaque liste et chaque détail
sont aussi audités ; le journal garde les noms des filtres, jamais leurs
valeurs (une recherche peut contenir un nom ou un email).

### 3. Texte non fiable
`message`, `url`, `request` et `trace` peuvent contenir ce qu'un attaquant a
envoyé. L'API les renvoie comme chaînes JSON ; le web les rend comme enfants
texte React, sans `dangerouslySetInnerHTML` ni lien construit depuis une URL
stockée. Un test de rendu et un E2E avec payload XSS le verrouillent. La CSP
stricte existante (#53) reste la défense en profondeur.

### 4. Minimisation du contexte
Le corps de requête des routes dont le nom contient `orders`, `payments`,
`webhooks`, `refunds` ou `settlements` est remplacé par `{"_omitted": true}` :
aucune liste de clés ne couvre à coup sûr un champ libre (notes, instructions
de livraison, adresse). Le chemin, le nom de route et la query restent. Pour
toutes les routes, les clés `notes`, `instruction`, `comment`, `reason`,
`city`, `street`, `district`, `quartier` et `q` sont expurgées en plus des
clés déjà couvertes. Ce choix est une liste d'exclusion de routes plus des
clés connues, pas une liste blanche : une nouvelle route de commande ou de
paiement doit porter un nom contenant l'un de ces segments.

### 5. Suppression ciblée RGPD : anonymisation par commande console
`php artisan errors:anonymize-user {user}` met `user_id` à `null` sur les
lignes du compte, conserve le reste (déjà expurgé) et écrit un audit
`error_events_anonymized` avec le seul nombre de lignes. Elle est idempotente
et vaut pour un compte déjà supprimé (aucune clé étrangère). Aucune route HTTP
ne la déclenche : le journal reste en lecture seule pour l'application, la
table n'étant pas append-only (contrairement à `audit_events`). L'URL, le
message et le contexte ne contiennent pas de PII par construction (ADR-021) ;
la rétention de 90 jours reste le filet.

**À décider par le propriétaire** : quand cette commande est exécutée (demande
d'effacement, suppression de compte) et le délai légal de traitement. Cet ADR
ne tranche pas la procédure juridique, seulement le mécanisme technique.

### 6. `HttpResponseException` 5xx
Le routeur rend la réponse d'une `HttpResponseException` avant le handler :
elle n'est pas une exception non gérée et n'est pas journalisée, même en 5xx.
Choix assumé : un 5xx voulu par le code est une réponse maîtrisée. Un incident
à suivre doit passer par `abort(500)` ou une vraie exception. Le test
`test_custom_http_500_keeps_its_response_without_journaling_it` le verrouille.

## Conséquences
- Un admin peut diagnostiquer sans voir le contexte brut, et chaque révélation
  laisse une preuve nominative.
- Les erreurs des routes de commande et de paiement perdent leur corps : le
  diagnostic repose sur le chemin, la route, la trace et le `request_id`.
- La procédure RGPD reste à formaliser par le propriétaire.

## Alternatives rejetées
- **Liste blanche de clés par route** : fragile, chaque évolution du contrat
  demanderait de la maintenir et un oubli fuirait.
- **Suppression des lignes d'un utilisateur** : détruit le signal de diagnostic
  alors que le lien utilisateur est la seule donnée personnelle.
- **Route HTTP d'anonymisation** : ouvre une écriture sur le journal et un
  vecteur d'abus sans besoin du pilote.

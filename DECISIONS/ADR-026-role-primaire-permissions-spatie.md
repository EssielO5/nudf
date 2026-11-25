```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-25
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : ticket #59, ADR-018
```

# ADR-026 - Rôle primaire et permissions fines

## Titre
**`users.role` reste la source de vérité du rôle primaire ; Spatie Permission en est le miroir pour les permissions fines.**

## Contexte
ADR-018 a retenu trois rôles (`client`, `restaurant`, `admin`) et Spatie
Permission. Le schéma initial porte déjà `users.role` en ENUM PostgreSQL. Le
lot 3 ouvre les comptes et l'onboarding : sans règle unique, deux sources de
vérité (la colonne et les tables Spatie) peuvent diverger, laisser un compte
sans rôle effectif ou autoriser une élévation par une écriture directe.

## Décision
1. **Rôle primaire** : `users.role` vaut `client`, `restaurant` ou `admin`.
   Il est écrit uniquement côté serveur, jamais depuis un champ de formulaire.
   Le rôle d'une inscription publique est toujours `restaurant` au lot 3.
2. **Miroir Spatie** : chaque compte reçoit un rôle Spatie de même nom
   (`model_has_roles`), synchronisé par le modèle `User` à chaque changement
   de `users.role`. Les tables Spatie ne sont jamais éditées directement.
3. **Autorisation** : le middleware `role:*` et les Policies s'appuient sur ce
   miroir. Toute écriture reste protégée par une Policy ; aucune comparaison
   de rôle improvisée dans un contrôleur.
4. **Inscription** : `restaurant` au lot 3, `client` au lot 4, **aucune**
   inscription `admin`. Un admin est créé par seeder ou commande CLI.
5. **Identifiants** : email obligatoire et téléphone unique (index partiel
   quand il n'est pas nul). La connexion accepte l'un ou l'autre avec le même
   mot de passe. Le téléphone n'est pas encore vérifié par OTP (ADR-018).
6. **Évolution** : un nouveau rôle, un nouveau moyen de connexion ou une
   permission fine structurante passe par un nouvel ADR.
7. **Écritures d'authentification publiques** : l'inscription, la demande de
   réinitialisation, la réinitialisation par jeton et la vérification d'email
   signée ne visent aucune ressource d'un acteur authentifié. Elles sont
   protégées par la validation, le quota, le jeton à usage unique et la
   signature, et ne portent donc pas de Policy. Toute écriture sur une
   ressource (restaurant, commande, profil) reste protégée par une Policy.

## Relation avec ADR-018
ADR-026 complète ADR-018 et tranche trois points restés ambigus, sans changer
les rôles ni la stratégie d'authentification :
1. Le libellé canonique du rôle restaurateur est `restaurant` (valeur déjà
   présente dans l'ENUM `user_role` et dans le code), et non `restaurateur`.
2. L'inscription publique crée d'abord le **compte** (nom, email, téléphone,
   mot de passe, rôle `restaurant`). La fiche restaurant (nom, adresse,
   cuisine, RCCM/IFU) est créée après vérification de l'email, au ticket #60.
   L'ensemble forme l'inscription libre prévue par ADR-018.
3. Au lancement, l'email est obligatoire pour un compte restaurateur et sert
   d'identifiant avec le téléphone. Le cas d'un compte client sans email sera
   tranché au lot client, avec le fournisseur SMS.

L'inscription publique signale explicitement un email ou un téléphone déjà
pris (409) : l'utilisateur doit savoir quel identifiant corriger. Le critère
d'absence d'énumération s'applique aux messages de connexion, de mot de passe
oublié et de réinitialisation, qui restent génériques.

## Conséquences
- **Positives** : une seule vérité métier lisible en base, des permissions
  fines disponibles sans dupliquer la logique, des tests d'accès simples.
- **Négatives** : une synchronisation à maintenir ; une écriture manuelle dans
  les tables Spatie peut désaligner le miroir et doit être refusée en revue.
- **Permanentes** : `users.role` reste la clé de routage grossier ; Spatie ne
  devient jamais la source du rôle primaire.

## Alternatives rejetées
- *Spatie seul, suppression de `users.role`* : migration lourde du schéma
  existant, et le rôle primaire doit rester lisible sans jointure.
- *`users.role` seul* : pas de permissions fines, et les Policies devraient
  recoder chaque capacité.
- *Rôle porté par le token Sanctum* : un rôle modifié resterait valide jusqu'à
  l'expiration du token ; la base doit trancher à chaque requête.

## Notes
- `RoleSeeder` crée les trois rôles et aligne les comptes existants ; le
  modèle crée le rôle à la demande pour qu'aucun compte ne reste sans miroir.
- En déploiement, `php artisan roles:sync` aligne une base antérieure à #59
  sur le pivot Spatie ; la commande est idempotente et peut tourner à chaque
  release.
- `/api/v1/auth/me` expose le rôle primaire et l'état de vérification de
  l'email, jamais un hash ni un jeton.
- La vérification de l'email utilise une URL signée temporaire. La
  réinitialisation utilise un jeton Laravel aléatoire, haché en base, à usage
  unique et expirant : le lien email est bien un secret signé, sans URL HMAC
  supplémentaire.
- Les tokens Sanctum des futurs clients mobiles expirent après 30 jours
  (`SANCTUM_EXPIRATION`) et restent révocables à la déconnexion.
- Les cookies de session sont `Secure` par défaut hors local/testing ; le
  boot de l'API refuse une désactivation explicite en staging/production.
- La vérification du téléphone et l'OTP SMS restent différés (ADR-018).

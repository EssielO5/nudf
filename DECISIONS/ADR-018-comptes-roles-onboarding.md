```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-22
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : grilling 2026-11-20/22, décisions propriétaire
```

# ADR-018 - Comptes, rôles et onboarding

## Titre
**Un client peut commander sans compte, un restaurateur s'inscrit puis est validé par un admin, et le lien magique reste l'outil quotidien du restaurant.**

## Contexte
Le MVP local n'avait ni compte client ni compte restaurateur. Le passage à la
commande et au back-office exige des identités, des rôles et un onboarding
simple. Le propriétaire veut éviter les inscriptions lourdes et les
frictions : beaucoup de clients n'ont pas d'email, et beaucoup de
restaurateurs ne sont pas techniques.

## Décision
1. **Rôles** : `client`, `restaurateur`, `admin`. Les rôles sont gérés par
   Spatie Permission, avec une Policy sur chaque écriture.
2. **Client** :
   - navigation sans compte ;
   - commande invité avec nom et téléphone ;
   - compte optionnel pour l'historique et les préférences ;
   - connexion par email ou téléphone plus mot de passe, et Google OAuth ;
   - Apple et l'OTP SMS sont différés : Apple exige un compte développeur payant,
     l'OTP SMS a un coût par envoi ;
   - le téléphone reste obligatoire pour toute commande.
3. **Restaurateur** :
   - inscription libre avec nom du restaurant, responsable, téléphone, email,
     adresse et cuisine ;
   - validation admin avant publication ;
   - RCCM et IFU optionnels pendant le pilote, obligatoires avant paiement live ;
   - compte email ou téléphone plus mot de passe, Google accepté ;
   - le lien magique signé reste l'outil quotidien de vérification du menu et
     de disponibilité des plats.
4. **Admin** :
   - pas d'inscription publique ;
   - compte créé par seeder ou commande CLI ;
   - valide les restaurants, traite les remboursements et consulte les logs ;
   - aucune donnée de paiement sensible dans l'interface admin.
5. **Authentification** :
   - Laravel Sanctum, session pour le web, tokens révocables pour les futurs
     clients mobiles ;
   - mots de passe argon2id ;
   - vérification email obligatoire pour les restaurateurs, pas pour les
     clients au lancement ;
   - vérification du téléphone différée ;
   - rate limit sur les routes d'authentification ;
   - régénération de session à la connexion et déconnexion explicite.
6. **Données de compte** : nom, email nullable, téléphone, locale, consentement
   marketing, timestamps. Suppression ou anonymisation à prévoir avant
   l'ouverture publique.

## Conséquences
- **Positives** : aucune barrière à l'exploration, onboarding restaurateur
  autonome, back-office possible sans conciergerie.
- **Négatives** : la vérification du téléphone manque au lancement, donc un
  risque de faux comptes et de commandes fantômes. Mitigation : validation
  admin des restaurants, rate limits, suivi des commandes et journal d'audit.
- **Permanentes** : toute ouverture d'un nouveau rôle ou d'un nouveau moyen de
  connexion passe par un ADR.

## Alternatives rejetées
- *Compte obligatoire pour commander* : rejeté, trop de friction pour le
  marché visé.
- *Lien magique uniquement pour les restaurateurs* : rejeté, il ne permet pas
  de gérer une fiche, des photos et des plats.
- *OTP SMS au lancement* : rejeté pour le coût et la dépendance à un
  opérateur, réévaluable après le pilote.
- *Apple Sign In au lancement* : rejeté, le compte développeur payant n'est pas
  justifié tant que l'app native n'existe pas.

## Notes
- Le fournisseur OAuth et le fournisseur SMS éventuel seront choisis dans un
  ticket dédié, avec revue sécurité.
- La politique de suppression de compte et d'export des données sera écrite
  avant l'ouverture publique.

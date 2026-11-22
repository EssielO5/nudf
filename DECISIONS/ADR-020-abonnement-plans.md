```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-22
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : grilling 2026-11-20/22, décisions propriétaire
```

# ADR-020 - Abonnement, plans et pilote gratuit

## Titre
**Les offres restaurateur vivent dans une table `plans`, le pilote est gratuit, et la facturation automatique arrive après le paiement live.**

## Contexte
ADR-011 fixait un revenu par abonnement avec un enum `essentiel`, `pro`,
`elite` et conditionnait l'accès restaurateur à un abonnement actif. Le
propriétaire n'a pas encore choisi les noms ni les prix, et veut un pilote
gratuit pour amorcer. Un enum figé rendrait chaque changement de nom ou de
prix coûteux.

## Décision
1. **Modèle** : table `plans` avec code, nom, prix en centimes, devise,
   période, limites et état actif. Aucun enum de plans dans le code.
2. **Plan gratuit** : un plan `free` est créé pour le pilote. Toutes les
   fonctionnalités sont disponibles pendant le pilote, sans blocage.
3. **Plans payants** : les noms, prix et limites seront décidés plus tard et
   saisis en base. Aucun prix n'est inventé dans le code.
4. **Statuts d'abonnement** : `trialing`, `active`, `past_due`, `cancelled`,
   `expired`. Au pilote, l'activation et la désactivation sont manuelles par
   un admin.
5. **Facturation** : aucune facturation automatique tant que FedaPay live
   n'est pas actif. La facturation, les relances d'impayé et les reçus seront
   ajoutés dans un ticket dédié.
6. **Zéro commission** : la plateforme ne prend rien sur les commandes.
   L'abonnement est le seul revenu. Les frais FedaPay restent des frais de
   prestataire, pas une commission.
7. **Accès** : pendant le pilote, aucun accès n'est conditionné à un
   abonnement payant. Après le pilote, la décision de bloquer tout ou partie
   des fonctionnalités passera par un nouvel ADR.

## Conséquences
- **Positives** : noms et prix modifiables sans migration, pilote sans
  friction, modèle compatible avec plusieurs offres futures.
- **Négatives** : pas de revenu pendant le pilote, et la table `plans` doit
  être maintenue avec des règles de limites claires.
- **Permanentes** : introduire une commission ou conditionner l'accès à un
  abonnement payant exige un nouvel ADR.

## Alternatives rejetées
- *Enum `essentiel`, `pro`, `elite`* : rejeté, trop rigide avant d'avoir les
  prix et les noms.
- *Abonnement payant dès le pilote* : rejeté, aucun revenu immédiat et
  friction d'onboarding.
- *Freemium avec limitations cachées* : rejeté, le propriétaire veut un
  pilote réellement gratuit et transparent.

## Notes
- ADR-011 reste valide sur le principe de l'abonnement et du zéro commission.
  Son enum et sa condition d'accès sont supersédés par le présent ADR.
- Les prix et les noms seront ajoutés dans la configuration commerciale, pas
  dans une migration.

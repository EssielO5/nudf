```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-22
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : grilling 2026-11-20/22, décisions propriétaire
```

# ADR-017 - MVP transactionnel et périmètre de commande

## Titre
**Nùdutin ajoute la commande, le panier et le paiement, sans flotte de livraison, et supersède ADR-012 sur les points concernés.**

## Contexte
Le MVP local de découverte et de fraîcheur est livré et tagué `v0.4.0-mvp-local`.
Le propriétaire veut maintenant un parcours complet : le client choisit un
restaurant, remplit un panier, commande et paie. La plateforme ne veut pas
gérer de flotte de livraison. Les restaurateurs doivent gérer eux-mêmes leur
fiche et leur menu, et les clients doivent pouvoir commander sans friction.

ADR-012 gelait la commande, le paiement et le back-office hors de la v1. Ces
décisions changent : elles exigent un nouvel ADR, pas une extension silencieuse.

## Décision
1. **Périmètre** : le MVP transactionnel ajoute les comptes, le back-office
   restaurateur, le panier, la commande, le paiement et le modèle
   d'abonnement. Il ne déploie toujours pas de flotte, de dispatch ni de suivi
   livreur.
2. **Commande** : commande en retrait sur place ou livraison gérée par le
   restaurant. La plateforme ne fixe pas de livraison et ne prend pas de
   commission sur la commande.
3. **Panier** : un seul restaurant par panier. Pas de panier multi-restaurants
   en v1. Le panier reste local ; la commande est créée au checkout.
4. **Client** : navigation sans compte. Commande invité autorisée avec nom et
   téléphone. Compte optionnel pour l'historique et les préférences.
5. **Restaurateur** : compte, inscription libre, validation admin avant
   publication, back-office complet. Le lien magique reste l'outil quotidien
   de vérification du menu.
6. **Paiement** : FedaPay en principal, mode cash au retrait ou à la livraison
   pendant le pilote. Le paiement en ligne reste en sandbox tant que le KYC
   FedaPay n'est pas terminé.
7. **Cycle de commande** : paiement d'abord, acceptation par le restaurant sous
   10 minutes, sinon annulation automatique et remboursement. Statuts détaillés
   dans ADR-019.
8. **Abonnement** : modèle de plans configurable, plan gratuit pendant le
   pilote, facturation plus tard. Zéro commission maintenue.
9. **Sécurité** : chaque ticket du chantier passe par ADR-022 et
   `docs/security-checklist.md`. Les paiements, webhooks, uploads et données
   personnelles ont des contrôles dédiés.

### Ce qui reste hors scope
- Flotte de livraison, dispatch et suivi livreur.
- Commission sur les commandes.
- Application native, bot WhatsApp et multi-villes.
- Anglais dans l'interface.
- Back-office complet de la plateforme au-delà de l'administration minimale
  nécessaire à la validation des restaurants, aux remboursements et aux logs.

ADR-012 reste valide pour la livraison, l'i18n `en`, le natif et les
programmes futurs. Ses points 2 (paiement client) et 3 (back-office) sont
supersédés par le présent ADR.

## Conséquences
- **Positives** : parcours complet, valeur restaurateur réelle, plus de
  conciergerie obligatoire pour les menus.
- **Négatives** : surface d'attaque, charge d'exploitation et complexité
  comptable plus élevées. Le KYC FedaPay et la sécurité deviennent des
  prérequis, pas des options.
- **Permanentes** : toute commission ou toute livraison gérée par la
  plateforme exige un nouvel ADR. Le périmètre transactionnel ne peut pas être
  élargi sans ADR.

## Alternatives rejetées
- *Rester sur la découverte seule* : rejeté, le propriétaire veut un parcours
  complet.
- *Livraison gérée par la plateforme* : rejeté, elle double le périmètre
  (flotte, dispatch, litiges) et n'est pas le métier visé.
- *Panier multi-restaurants* : rejeté, il complique les frais, les statuts et
  la logistique sans gain pour le pilote.

## Notes
- Aucun déploiement n'est engagé par cet ADR.
- Le tag `v0.4.0-mvp-local` reste la référence du dernier état livré.

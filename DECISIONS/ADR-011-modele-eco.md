```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (intégration)
Date         : 2026-10-03
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : décision propriétaire 2026-09-30 (plan_test.md), plan Phase 2
```

# ADR-011 — Modèle économique v1 : abonnement, zéro commission

## Titre
**Nùdutin v1 se rémunère par abonnement restaurateur, sans aucune commission
sur les commandes.**

## Contexte
La livraison est déjà servie au Bénin par des acteurs commissionnés ; notre
angle est découverte + fraîcheur (`analyse_russ_v1.md` §4). Une commission
exigerait de traiter les paiements en prod dès la v1 (FedaPay live, webhooks,
litiges, comptabilité) — incompatible avec la priorité produit et le périmètre
Phase 1/2. Le schéma prévoit déjà `subscriptions` + `payment_gateways`
(ADR-004) et l'annexe des endpoints d'abonnement (endpoints-v1.md §5).

## Décision
1. **Revenu unique v1 : abonnement mensuel/annuel du restaurateur.**
   Tiers = ENUM existant `subscription_plan` (`essentiel`, `pro`, `elite`).
   Montants exacts en FCFA : **hors ADR** (à fixer avant commercialisation).
2. **Zéro commission** : aucune prise sur les commandes, présente ou future
   sans nouvel ADR. La commande reste une mise en relation (le paiement client
   transite, s'il y en a un jour, hors plateforme en v1).
3. L'accès restaurateur (fiche, menu, lien magique, relances) est conditionné à
   un abonnement actif (`subscriptions.is_active`) ; le paiement d'abonnement
   passe par FedaPay **sandbox** en dev/staging, **live uniquement en prod**
   (endpoints `POST /api/v1/restaurant/subscription` déjà au contrat).
4. Données : `subscriptions` (+ `payment_gateways`) = source unique ; aucun
   doublon de plan ailleurs (cf. suppression `restaurants.subscription_plan`,
   lot 0-C).

## Conséquences
- **Positives** : alignement restaurateur/plateforme (on vend de la visibilité,
  pas une taxe) ; pas de PCI/webhooks critiques en v1 ; message commercial
  simple face aux commissionnés.
- **Négatives** : revenu découplé du volume (onboarding concierge indispensable
  pour amorcer) ; impayés/renouvellements à gérer (relances existantes J+7/J+14
  ciblent la fraîcheur, pas le paiement — à prévoir).
- **Permanentes** : introduire une commission = nouvel ADR (revirement).

## Alternatives rejetées
- *Commission au %* — complexité paiement/litiges immédiate, contraire à la
  priorité découverte ; réévaluable si le volume le justifie (nouvel ADR).
- *Freemium / gratuit v1* — aucun signal prix, aucune ressource pour le
  support ; l'abonnement dès v1 qualifie les restaurateurs motivés.

## Notes
- Ne modifie aucun ADR existant (immuables, cf. ADR-000c).
- Montants, périodes d'essai et CGV : documents commerciaux, hors ADR.

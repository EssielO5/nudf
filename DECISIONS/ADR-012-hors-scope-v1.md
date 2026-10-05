```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (intégration)
Date         : 2026-10-03
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : plan_test.md Phase 2 (« ADR à écrire »)
```

# ADR-012 — Hors-scope v1 (périmètre gelé)

## Titre
**Ce que Nùdutin v1 ne fait PAS — pour protéger la priorité
découverte + fraîcheur.**

## Contexte
Tout ajout dilue l'angle défendable et retarde la preuve de valeur
(`analyse_russ_v1.md` §3 : le point dur est l'onboarding, pas le code).
Le plan Phase 2 exige de figer les exclusions **par écrit** plutôt que par
non-dit.

## Décision
Sont **explicitement hors-scope de la v1** (ni endpoint, ni UI, ni modèle
dédié — sauf mention) :
1. **Livraison** : pas de flotte, pas de dispatch, pas de suivi livreur
   (ni propre ni tiers). La commande v1 = mise en relation + retrait/sur place.
   Revoyure : seulement si un partenaire logistique est signé (nouvel ADR).
2. **Paiement client en prod** : FedaPay reste **sandbox** (dev/staging) ;
   `live` interdit hors prod ultérieure + ADR. Aucun flux monétaire client en v1.
3. **Admin complet** : pas de back-office (modération manuelle en base si besoin).
4. **i18n `en`** : UI 100 % francophone ; l'infra `next-intl` reste (coût nul),
   l'anglais est différé.
5. **App native** : PWA d'abord (ADR-003) ; Expo/stores seulement si
   indispensables (nouvel ADR).
6. **Programme de fidélité, multi-villes, bot WhatsApp** : étapes suivantes,
   pas la v1 (Cotonou d'abord).

## Conséquences
- **Positives** : périmètre attaquable par une petite équipe ; chaque demande
  « et si on ajoutait… » a une réponse écrite.
- **Négatives** : frustrations utilisateurs possibles (livraison demandée) —
  assumées : l'angle n'est pas la livraison.
- **Permanentes** : sortir un item de cette liste = nouvel ADR (revirement),
  jamais d'extension silencieuse.

## Alternatives rejetées
- *Liste implicite / orale* — déjà tenté dans l'industrie : dérive garantie
  dès la première démo client.
- *Tout geler sauf livraison* — la livraison seule double le périmètre
  (flotte, temps réel, litiges) pour un angle déjà occupé.

## Notes
- Ne modifie aucun ADR existant (immuables, cf. ADR-000c).
- Les endpoints annexes non implémentés (commandes, paiement, admin) restent au
  contrat comme roadmap, pas comme engagement v1.

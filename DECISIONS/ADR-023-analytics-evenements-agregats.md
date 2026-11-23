```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (intégration)
Date         : 2026-11-22
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : spec #45 (MVP transactionnel), ticket #48, ADR-013 (refonte assumée)
```

# ADR-023 - Événements d'analyse et agrégats quotidiens

## Titre
**Nùdutin remplace les seuls compteurs de mini-stats par un journal
d'événements append-only et des agrégats quotidiens par restaurant, sans
données personnelles.**

## Contexte
ADR-013 avait retenu deux compteurs dénormalisés (`views_count`,
`clicks_count`) et refusé une table d'événements, en indiquant qu'un besoin
d'analyse plus riche exigerait un nouvel ADR. La spec #45 et le ticket #48
demandent désormais de mesurer le parcours (vue, clic contact, panier,
commande, paiement, statut) et de fournir au restaurateur des statistiques
réelles (vues, clics, commandes, chiffre d'affaires), sans service payant et
sans PII.

## Décision
1. **Journal** : table `analytics_events` append-only, rattachée à un
   restaurant, avec type, date et métadonnées utiles. Aucun nom, téléphone,
   email, adresse IP, user agent ni token.
2. **Agrégats** : table `restaurant_daily_stats` (une ligne par restaurant et
   par jour) pour les vues, les clics, les commandes et le chiffre d'affaires
   en centimes. Elle est recalculable depuis le journal.
3. **Commande** : `analytics:aggregate`, idempotente (`upsert` sur
   restaurant et date), planifiée toutes les heures. Une annulation ou un
   remboursement tardif corrige la journée d'origine.
4. **Lecture** : `GET /api/v1/restaurant/dashboard/stats`, réservé au rôle
   `restaurant`, limité à ses restaurants. Un client, un visiteur et un admin
   (pour l'instant) sont refusés.
5. **Compteurs publics** : `views_count` et `clicks_count` restent exposés
   (ADR-013) et sont mis à jour dans la même requête que l'événement, pour ne
   pas dégrader le budget de requêtes de la fiche.
6. **Pas d'analytics tiers** : aucun cookie ni traceur externe. Les événements
   restent en base et ne contiennent aucune donnée personnelle.
7. **Pas d'audit métier ici** : les événements de commande et de paiement
   iront aussi dans `audit_events` au lot 2 (ADR-021).

## Conséquences
- **Positives** : mesure du parcours et statistiques restaurateur réelles,
  sans dépendance payante, avec une source recalculable et sans PII.
- **Négatives** : volume de stockage supplémentaire, agrégation à surveiller,
  et risque de sur-collecte si les métadonnées ne restent pas bornées.
- **Permanentes** : toute donnée personnelle ajoutée au journal exige un
  nouvel ADR et une revue `docs/security-checklist.md`. Les compteurs publics
  d'ADR-013 restent valides ; seul son refus d'une table d'événements est
  supersédé.

## Alternatives rejetées
- *Rester sur deux compteurs* : ne répond ni aux statistiques de commandes et
  de revenus, ni à la mesure du parcours.
- *Analytics tiers (GA, Plausible)* : dépendance et cookies non nécessaires.
- *Calculer les statistiques à chaque lecture* : coût par requête et pas de
  source journalière stable.
- *Journal avec IP ou identifiant visiteur* : contraire à ADR-002 et au
  principe de minimisation.

## Notes
- Les événements sont documentés dans `docs/annexes/analytics-events.md`.
- La rétention et une éventuelle purge seront fixées avec le journal d'audit
  (ADR-021, lot 2).

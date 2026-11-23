```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (intégration)
Date         : 2026-11-22
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : ticket #48, revue sécurité du 2026-11-22, complète ADR-023
```

# ADR-024 - Rétention des événements d'analyse

## Titre
**Les événements bruts d'analyse sont conservés 90 jours ; les agrégats
quotidiens restent la source historique et ne sont pas purgés.**

## Contexte
ADR-023 a introduit le journal `analytics_events` et les agrégats
`restaurant_daily_stats`, en renvoyant la rétention et la purge au lot 2.
La revue sécurité du ticket #48 a montré que les routes publiques de vue et
de clic alimentent ce journal sans limite de volume : au-delà du risque de
fausse mesure, la table peut croître jusqu'à saturer le disque et alourdir
l'agrégation. Le propriétaire accepte de traiter cette rétention dans #48,
sans nouveau ticket.

## Décision
1. **Rétention par défaut** : les événements de `analytics_events` dont
   `occurred_at` est antérieur à 90 jours sont supprimés. La durée est
   configurable par `ANALYTICS_RETENTION_DAYS` (défaut `90`).
2. **Commande** : `php artisan analytics:prune` effectue la purge. Elle est
   planifiée quotidiennement à 03:15, avec `withoutOverlapping`.
3. **Agrégats conservés** : `restaurant_daily_stats` n'est jamais purgé par
   cette commande. Au-delà de la rétention, les agrégats sont la référence
   historique.
4. **Append-only** : la purge est la seule exception documentée au journal
   append-only. Elle est réservée à la commande et n'est exposée par aucune
   route.
5. **Conséquence assumée** : au-delà de 90 jours, une journée n'est plus
   recalculable depuis le journal. Une annulation ou un remboursement tardif
   n'est plus répercuté sur une journée déjà purgée. Les agrégats de cette
   journée restent la valeur de référence.

## Conséquences
- **Positives** : croissance du journal bornée, agrégation et sauvegardes
  prévisibles, historique métier conservé dans les agrégats.
- **Négatives** : perte de la source brute au-delà de 90 jours et
  impossibilité de corriger une journée purgée par un événement tardif.
- **Permanentes** : toute modification de la durée ou de la portée de la
  purge exige un nouvel ADR.

## Alternatives rejetées
- *Conserver indéfiniment les événements bruts* : croissance non bornée et
  risque de saturation disque, déjà identifié en revue.
- *Purger aussi les agrégats* : perte de l'historique métier et des
  statistiques restaurateur.
- *Purger uniquement les vues et les clics* : les événements de commande et
  de paiement restent volumineux et suffisent à faire croître la table.

## Notes
- La règle de revenu (paiements réussis moins remboursements, même pour une
  commande annulée) est documentée dans `docs/annexes/analytics-events.md`.
- ADR-023 n'est pas modifié : cet ADR complète sa note de rétention.

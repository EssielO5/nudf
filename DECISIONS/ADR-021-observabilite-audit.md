```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-22
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : grilling 2026-11-20/22, décisions propriétaire
```

# ADR-021 - Observabilité et journal d'audit

## Titre
**Nùdutin journalise les événements métier et les erreurs en base, les expose dans un back-office admin, et n'achète aucun service payant au lancement.**

## Contexte
Le propriétaire veut voir l'historique des événements importants et les
erreurs, sans payer Sentry ou Better Stack. Il craint aussi que la
journalisation ralentisse le site. Le MVP local n'a ni Sentry ni journal
d'audit exploitable.

## Décision
1. **Journal d'audit métier** : table `audit_events` append-only. Chaque
   événement contient acteur, type, sujet, avant/après, identifiant de
   requête, adresse IP, user agent et horodatage.
2. **Journal d'erreurs** : table `error_events` avec niveau, message,
   exception, fichier, ligne, trace, identifiant de requête, utilisateur et
   URL. Les traces sont tronquées et les données personnelles masquées.
3. **Écriture asynchrone** : les événements passent par la queue et des
   insertions groupées. Aucun log par requête HTTP. Seuls les événements
   métier et les erreurs sont conservés.
4. **Back-office** : pages admin pour consulter, filtrer et rechercher les
   événements et les erreurs. Accès réservé au rôle `admin`.
5. **Rétention** : 12 mois pour l'audit métier, 90 jours pour les erreurs.
   Une commande planifiée purge les données expirées.
6. **Uptime** : sonde `/up` et supervision gratuite UptimeRobot. Aucun
   service payant au lancement.
7. **Pas de Sentry au lancement** : Sentry pourra être ajouté plus tard si les
   erreurs sont difficiles à diagnostiquer. Il ne remplacera jamais le journal
   métier.
8. **Données sensibles** : jamais de mot de passe, token, secret, numéro de
   carte ni contenu de webhook brut non expurgé dans les journaux.
9. **Performance** : index sur la date, le type, le sujet et l'acteur ;
   purge régulière ; taille des payloads limitée ; échantillonnage des erreurs
   répétées.

## Conséquences
- **Positives** : historique exploitable pour le support et la comptabilité,
  aucune dépendance payante, contrôle total des données.
- **Négatives** : charge de maintenance et de stockage à surveiller, pas
  d'alerting avancé au lancement, et risque de journaliser trop de données si
  la discipline n'est pas respectée.
- **Permanentes** : ajouter un service externe ou changer la rétention passe
  par un nouvel ADR.

## Alternatives rejetées
- *Sentry payant au lancement* : rejeté pour le coût, mais réévaluable.
- *Logs fichiers uniquement* : rejeté, pas d'interface de recherche ni de
  vision métier.
- *Log de chaque requête* : rejeté, coût et bruit inutiles.
- *Tout garder indéfiniment* : rejeté, coût et risque de données personnelles.

## Notes
- La page admin devra être protégée par rôle, CSRF et rate limit.
- Les événements de paiement et de remboursement sont prioritaires dans
  l'audit.

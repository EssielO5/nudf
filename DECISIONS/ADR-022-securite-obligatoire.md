```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-22
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : décisions propriétaire 2026-11-22, analyse sécurité
```

# ADR-022 - Sécurité obligatoire par ticket

## Titre
**Aucun ticket ne passe en revue sans section sécurité, tests négatifs et revue dédiée.**

## Contexte
La sécurité est présente dans AGENTS.md, ADR-007, ADR-007a, ADR-007b et
l'annexe OWASP, mais elle n'est pas un gate explicite par ticket. Le passage
aux comptes, paiements, uploads et back-office augmente fortement la surface
d'attaque. Le propriétaire exige que la sécurité soit naturelle et obligatoire,
pas un rappel occasionnel.

## Décision
1. **Section sécurité obligatoire** : chaque spec et chaque ticket contient
   les données touchées, qui peut y accéder, le risque principal, les tests
   négatifs prévus et les événements d'audit.
2. **Checklist unique** : `docs/security-checklist.md` est la référence
   opposable. Elle est lue avant le code et remplie avant la revue.
3. **Revue sécurité dédiée** : une revue distincte de la revue standards et
   de la revue spec. Elle lit le diff, la checklist et les tests. Elle bloque
   la fusion en cas de risque non traité.
4. **Tests négatifs obligatoires** : au minimum 401, 403, 404, 422 et 429
   quand le cas s'applique, plus l'isolation entre restaurants, la signature
   de webhook invalide, le rejeu d'événement, la falsification de montant, le
   lien magique expiré, l'upload de type interdit et le payload XSS.
5. **Contrôles locaux bloquants** : `pnpm check:security` exécute l'audit des
   dépendances et le scan de secrets. `pnpm check:ci` exécute le gate complet
   en local. Aucun déclenchement automatique sur GitHub n'est activé, pour ne
   pas notifier le propriétaire du dépôt.
6. **Règles de code** : validation systématique, sortie échappée, pas de
   `dangerouslySetInnerHTML` non justifié, pas de mass assignment, Policies
   sur chaque écriture, rate limit sur les routes sensibles, secrets hors du
   code et des logs.
7. **Paiements** : signature du webhook, idempotence, contrôle du rejeu,
   montant et devise recalculés côté serveur, statut final vérifié auprès du
   prestataire, réconciliation, remboursement journalisé, aucune donnée carte.
8. **Uploads** : type MIME et taille contrôlés, stockage hors dossier public,
   URL signée, réencodage des images, nom de fichier nettoyé, SVG interdit.
9. **Données personnelles** : minimisation, pas de PII dans les logs,
   rétention définie, accès admin limité, export et suppression prévus.
10. **Incident** : révocation des tokens, rotation des secrets, journal
    d'audit, notification au propriétaire et ticket de suite.

## Conséquences
- **Positives** : la sécurité devient un contrôle de processus, pas une
  bonne intention. Les erreurs mécaniques sont détectées localement.
- **Négatives** : chaque ticket coûte un peu plus de temps, et certains
  tickets seront bloqués tant que la checklist n'est pas remplie.
- **Permanentes** : retirer un contrôle ou rendre la revue sécurité
  optionnelle exige un nouvel ADR.

## Alternatives rejetées
- *Revue sécurité optionnelle* : rejeté, elle serait oubliée dès les tickets
  urgents.
- *Tout reposer sur la CI en ligne* : rejeté, la CI automatique est désactivée
  pour ne pas notifier le propriétaire du dépôt.
- *Outils SAST payants au lancement* : rejeté pour le coût. Les audits de
  dépendances, le scan de secrets et les tests négatifs couvrent le socle.
  Semgrep ou Trivy pourront être ajoutés plus tard.

## Notes
- Le template de ticket contient la section sécurité.
- La skill projet `security-review` décrit la revue.
- Cette décision s'applique à tous les lots, y compris les tickets de
  documentation qui touchent aux secrets, aux données ou aux accès.

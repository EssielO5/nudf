---
name: Ticket Nùdutin
about: Ticket de lot avec critères d'acceptation, tests TDD et section sécurité
title: "[Lot] "
labels: ""
assignees: ""
---

## Contexte

Quel problème utilisateur ou technique ce ticket résout. Liens vers la spec,
l'ADR et les tickets bloquants.

## Périmètre

Ce que le ticket fait.

## Hors périmètre

Ce qu'il ne fait pas, avec la raison.

## Critères d'acceptation

- [ ] ...
- [ ] ...
- [ ] ...

## Tests (TDD, écrits avant le code)

- [ ] Test rouge initial décrit.
- [ ] Tests unitaires.
- [ ] Tests Feature ou API.
- [ ] Tests E2E si le parcours est visible.
- [ ] Tests négatifs de sécurité.

## Sécurité

Référence obligatoire : `docs/security-checklist.md`.

- **Données touchées** :
- **Qui peut y accéder** :
- **Risque principal** :
- **Frontières de confiance** :
- **Tests négatifs prévus** : 401, 403, 404, 422, 429, isolation,
  webhook, upload, XSS selon le cas.
- **Audit log** : quels événements, quels acteurs.
- **Secrets** : aucun secret dans le code, les logs ou les messages.
- **Rate limit** : routes concernées.
- **Revue sécurité** : requise avant fusion.

## Données et API

- **Tables ou migrations** :
- **Endpoints** :
- **Contrat API modifié** : oui ou non, avec ADR si oui.
- **Index et performance** :

## Observabilité

- **Événements d'audit** :
- **Erreurs attendues** :
- **Mesure avant/après** si performance.

## Documentation

- [ ] `README.md` si le parcours change.
- [ ] `ARCHITECTURE.md` si la structure change.
- [ ] `CHANGELOG.md`.
- [ ] ADR si changement structurel.

## Definition of Done

- [ ] Tests écrits avant le code, verts en local.
- [ ] `pnpm check:ci` vert.
- [ ] `pnpm check:security` vert.
- [ ] Revue standards et spec.
- [ ] Revue sécurité dédiée, bloquante.
- [ ] Aucun secret ni PII dans le diff.
- [ ] Arbre de travail propre et commit atomique.

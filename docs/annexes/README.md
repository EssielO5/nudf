# Annexes techniques

> Contenu **hors limite de taille** (cf. ADR-000c §2), référencé par les ADR sans en gonfler le volume.
> Contrat opposable au code : toute déviation appelle un ADR. Modifications tracées dans le `CHANGELOG.md`.

| Annexe | Fichier | ADR parent | Objet |
|---|---|---|---|
| 1 | [endpoints-v1.md](./endpoints-v1.md) | ADR-005 | Catalogue exhaustif des endpoints REST v1 |
| 2 | [error-codes.md](./error-codes.md) | ADR-005 | Codes d'erreur applicatifs (snake_case stable) |
| 3 | [owasp-mitigations-v1.md](./owasp-mitigations-v1.md) | ADR-007 | Matrice OWASP Top 10 × mitigations Nùdutin |
| 4 | [analytics-events.md](./analytics-events.md) | Ticket #48, spec #45 | Evenements d'analyse, agregats quotidiens et statistiques restaurateur |
| 5 | [audit-events.md](./audit-events.md) | Ticket #55, spec #45 | Journal d'audit métier append-only, hooks et rétention |
| 6 | [security-headers.md](./security-headers.md) | ADR-007a, ticket #53 | En-têtes de sécurité web et API, CSP nonce, HSTS, exceptions |
| 7 | [error-events.md](./error-events.md) | Ticket #56, ADR-021 | Journal d'erreurs expurgé, échantillonnage et rétention de 90 jours |

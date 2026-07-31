```
Version      : 0.1
Auteur       : Claude (miniMax-M3)
Date         : 2026-07-28
Compatibilité: AICP 1.x · APC 1.x
Statut       : Phase 1 BROUILLON — Annexes ADR
```

# Annexes des ADR

> Contenu **hors limite de taille** (cf. ADR-000c §2), référencé par les ADR sans en gonfler le volume.

| Annexe | Fichier | ADR parent | Objet |
|---|---|---|---|
| 1 | [schema-v1.sql](./schema-v1.sql) | ADR-004 | Schéma SQL 12 tables + PostGIS + indexes + ENUM |
| 2 | [endpoints-v1.md](./endpoints-v1.md) | ADR-005 | Catalogue exhaustif des endpoints REST v1 |
| 3 | [error-codes.md](./error-codes.md) | ADR-005 | Codes d'erreur applicatifs (snake_case stable) |
| 4 | [owasp-mitigations-v1.md](./owasp-mitigations-v1.md) | ADR-007 | Matrice OWASP Top 10 × mitigations Nùdutin |

**Convention** : ces annexes sont **versionnées en parallèle** de leurs ADR parents. Toute modification d'une annexe est tracée dans le `CHANGELOG.md` à la release suivante.

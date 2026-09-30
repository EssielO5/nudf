# Annexes techniques

> Contenu **hors limite de taille** (cf. ADR-000c §2), référencé par les ADR sans en gonfler le volume.
> Contrat opposable au code : toute déviation appelle un ADR. Modifications tracées dans le `CHANGELOG.md`.

| Annexe | Fichier | ADR parent | Objet |
|---|---|---|---|
| 1 | [endpoints-v1.md](./endpoints-v1.md) | ADR-005 | Catalogue exhaustif des endpoints REST v1 |
| 2 | [error-codes.md](./error-codes.md) | ADR-005 | Codes d'erreur applicatifs (snake_case stable) |
| 3 | [owasp-mitigations-v1.md](./owasp-mitigations-v1.md) | ADR-007 | Matrice OWASP Top 10 × mitigations Nùdutin |

Fichiers en sursis (suppression programmée, ne pas en dépendre) :
- `schema-v1.sql` — archive de référence ADR-004 ; les **migrations Laravel sont la
  source de vérité** (supprimé après validation DB, lot 0-C).
- `adr-divergences-locales.md` — divergences résolues ou arbitrées (lots 0-C/0-D).

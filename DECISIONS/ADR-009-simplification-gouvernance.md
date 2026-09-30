```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (intégration)
Date         : 2026-09-30
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : Décisions propriétaire 2026-09-30 (analyse_russ_v1.md §2) + lot 0-A (plan_test.md §0.2–0.5)
```

# ADR-009 — Simplification documentaire & suivi GitHub Issues

## Titre
**Réduire la documentation suivie (~20 → ~8 documents), faire d'`AGENTS.md` le point d'entrée unique des agents, et de GitHub Issues/Projects la source unique des tâches.**

## Contexte
L'audit du 2026-09-30 (`analyse_russ_v1.md` §1, points 9-11, 17) a établi :
- redondances : `PROJECT_CONTEXT.md` vs ADR-001, `PROJECT_STATUS.md` vs réalité du code, `TASKS.md` vs historique git ;
- statuts faux (T-018 dupliqué, T-022..T-024 committés mais BACKLOG, « aucun code » alors que les apps existent) ;
- références mortes vers `.ai/` (retiré du dépôt, commit `4d89e12`) dans `CONTRIBUTING.md` et `README.md` ;
- cérémonial AICP/APC local (versionnement par document, handovers obligatoires) disproportionné pour une exécution par lots.

## Décision
1. **Suppressions / fusions (lot 0-A, sans perte d'information — reports effectués avant suppression)** :
   - `PROJECT_CONTEXT.md` → supprimé ; vision reportée dans `README.md`, ADR-001 fait foi.
   - `PROJECT_STATUS.md` → supprimé ; remplacé par GitHub Projects (lot 0.9).
   - `CONTRIBUTING.md` → fusionné dans `AGENTS.md` (branches, commits, revues, cycle), supprimé.
   - `CODE_OF_CONDUCT.md` → supprimé (projet privé, pas de contributeurs externes).
   - `docs/README.md` → supprimé (index inutile après réduction).
   - `docs/standards/software-engineering-principles.md` → principes fusionnés dans `AGENTS.md`, supprimé.
   - `packages/eslint-config/` → supprimé (vide, inutilisé ; la mention d'ADR-006 §1 est périmée sur ce point).
   - Conservés jusqu'aux lots indiqués : `TASKS.md` (supprimé après import Issues, lot 0.9), `docs/annexes/schema-v1.sql` (lot 0.7), `docs/annexes/adr-divergences-locales.md` (lots 0.7/0.8).
2. **`AGENTS.md` devient le point d'entrée unique des agents** (carte du repo, commandes exactes, conventions, Definition of Done, pièges connus).
3. **GitHub Issues/Projects devient la source unique des tâches** (labels `P0..P3`, `api`, `web`, `infra`, `docs`, `data` ; milestones `P0`, `P1`, `P2`) — import depuis `TASKS.md` au lot 0.9.
4. **Cérémonial allégé** : AICP/APC ne s'appliquent plus comme procédure locale obligatoire. La rigueur est conservée sous forme minimale : **ADR immuables + CHANGELOG (changements, plus de statuts de tâches) + CI verte par lot**.

## Conséquences
- **Positives** : ~8 documents suivis au lieu de 20+ ; un seul point d'entrée agent ; statuts fiables via Issues.
- **Négatives** : les ADR figés et le CHANGELOG historique contiennent des références vers des fichiers supprimés — assumé (on ne réécrit pas l'histoire).
- **Permanentes** : tout changement de gouvernance crée un nouvel ADR.

## Alternatives rejetées
- *Garder `TASKS.md` + `PROJECT_STATUS.md` en parallèle des Issues* — double suivi = dérive garantie (cf. audit §1.9–10).
- *Conserver AICP/APC en version allégée locale* — coût sans bénéfice ; ADR + CHANGELOG + CI suffisent.

## Notes
- Cet ADR ne modifie aucun ADR existant (immuables, cf. ADR-000c).
- `.ai/` reste gitignoré et n'est pas recréé.

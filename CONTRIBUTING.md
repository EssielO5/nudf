```
Version      : 0.1.0
Auteur       : Claude (miniMax-M3)
Date         : 2026-07-26
Compatibilité: AICP 1.x · APC 1.x
Statut       : Bootstrap
```

# CONTRIBUTING

> Guide de contribution au projet `nudf`.
> Ce guide s'applique à **tous** les contributeurs, humains et agents IA.

---

## 1. Règle d'or

**Toute modification — code, configuration, dépendance, document — modifie la connaissance du projet et doit donc être tracée.**

Avant de contribuer, lire :
1. `README.md`
2. `PROJECT_CONTEXT.md`
3. `PROJECT_STATUS.md`
4. `TASKS.md`
5. `ARCHITECTURE.md`
6. `DECISIONS/` (ADR pertinents)
7. `.ai/AGENT_RULES.md`

---

## 2. Cycle obligatoire d'une contribution

```
READ → UNDERSTAND → VALIDATE → PLAN → EXECUTE → VERIFY → DOCUMENT → HANDOVER
```

Détail dans `.ai/AGENT_RULES.md`.

---

## 3. Branches et commits

*À COMPLÉTER après T-005 (initialisation Git).*

Convention de nommage de branche suggérée :
- `feat/<id-tache>-<slug>` — nouvelle fonctionnalité
- `fix/<id-tache>-<slug>` — correction
- `docs/<id-tache>-<slug>` — documentation uniquement
- `chore/<id-tache>-<slug>` — maintenance
- `refactor/<id-tache>-<slug>` — refactorisation sans changement fonctionnel

Format de message de commit recommandé (Conventional Commits) :
```
<type>(<scope>): <sujet>

<body>

<footer>
```

---

## 4. Revues

- Toute PR nécessite **au moins une revue**.
- Les modifications architecturales nécessitent un **ADR** préalable ou concomitant.
- Les modifications documentaires suivent le même processus que le code.

---

## 5. Tests

*À COMPLÉTER après T-002.*

---

## 6. Documentation

Une PR qui modifie du comportement sans mettre à jour la documentation associée est **incomplète** et doit être complétée avant fusion.

---

## 7. Pour les agents IA

Voir [`.ai/AGENT_RULES.md`](./.ai/AGENT_RULES.md) — règles détaillées.

**Résumé non négociable :**
- Lire la documentation existante **avant** toute action.
- Ne jamais inventer de contexte.
- Documenter chaque intervention.
- Produire un handover en fin de session.

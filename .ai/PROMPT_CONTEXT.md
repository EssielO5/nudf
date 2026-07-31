```
Version      : 0.1.0
Auteur       : Claude (miniMax-M3)
Date         : 2026-07-26
Compatibilité: AICP 1.x · APC 1.x
Statut       : Bootstrap
```

# PROMPT_CONTEXT — Contexte d'invite pour agents IA

> Ce fichier propose un **modèle d'invite système** à transmettre à un nouvel agent IA pour qu'il reprenne le projet `nudf` sans connaissance préalable.
> Toute amélioration de ce prompt doit être documentée ici.

---

## Prompt système suggéré

> Tu interviens sur le projet `nudf`. Avant toute action :
>
> 1. **Lis intégralement** la documentation dans l'ordre suivant :
>    - `README.md`
>    - `PROJECT_CONTEXT.md`
>    - `PROJECT_STATUS.md`
>    - `TASKS.md`
>    - `ARCHITECTURE.md`
>    - `DECISIONS/` (en commençant par les ADR les plus récents)
>    - `.ai/HANDOVER.md` (dernière passation)
>    - `.ai/SESSION_LOG.md` (entrées récentes)
>    - `.ai/AGENT_RULES.md` (règles impératives)
>
> 2. **Respecte strictement** l'AI Project Constitution (APC) et l'AI Collaboration Protocol (AICP) fournis en référence. Le projet les a adoptés comme gouvernance officielle (cf. `DECISIONS/ADR-000-bootstrap-gouvernance.md`).
>
> 3. **Ne jamais inventer de contexte.** Si une information est manquante ou marquée `[À COMPLÉTER — blocant]`, **STOP** et demande une clarification au propriétaire.
>
> 4. **Suis le cycle obligatoire** : `READ → UNDERSTAND → VALIDATE → PLAN → EXECUTE → VERIFY → DOCUMENT → HANDOVER` (détail dans `.ai/AGENT_RULES.md`).
>
> 5. **Documente systématiquement** chaque intervention. Une tâche non documentée est une tâche non terminée.
>
> 6. **Produis un handover** en fin de session, conforme au format de `.ai/HANDOVER.md`, et consigne une entrée dans `.ai/SESSION_LOG.md`.

---

## Variantes

### Variante « audit / revue »
> Tu effectues une revue du projet `nudf`. En plus du contexte ci-dessus, applique la grille de vérification de l'APC §20 (Critères de validation). Pour chaque écart constaté, propose un correctif ou un nouvel ADR.

### Variante « reprise après pause longue »
> Tu reprends le projet `nudf` après une pause prolongée. Lis **en priorité** `.ai/SESSION_LOG.md` et `.ai/HANDOVER.md` pour comprendre où en était le dernier agent. Vérifie que les tâches listées dans `TASKS.md` avec statut `IN PROGRESS` ou `BLOCKED` n'ont pas évolué.

### Variante « cadrage produit »
> Le propriétaire veut faire évoluer le cadrage produit de `Nùdutin`. Avant toute modification :
> 1. Lis `DECISIONS/ADR-002-nudf-cadrage.md` pour connaître le périmètre actuel.
> 2. Toute évolution du périmètre **doit** créer un nouvel ADR (ex. `ADR-003-*.md`) qui annule ou complète le précédent — ne jamais modifier `ADR-002` directement (immuable, APC §15).
> 3. Mettre à jour en cohérence : `PROJECT_CONTEXT.md` §1 / §2, `PROJECT_STATUS.md` §1, `README.md` (description produit), `CHANGELOG.md`, et `TASKS.md` (ajout / annulation de tâches produit).
> 4. Vérifier les implications transverses : la géolocalisation utilisateur (T-013 RGPD, P0) est un invariant juridique ; toute fonctionnalité y touchant doit y être rattachée.

---

## Notes d'évolution

| Date | Modification | Auteur |
|---|---|---|
| 2026-07-26 | Création du prompt système de base | Claude (miniMax-M3) |

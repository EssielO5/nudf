```
Version      : 0.1.0
Auteur       : Claude (miniMax-M3)
Date         : 2026-07-26
Compatibilité: AICP 1.x · APC 1.x
Statut       : Bootstrap
```

# AGENT_RULES — Règles impératives pour les agents IA

> **Lecture obligatoire avant toute intervention.**
> Le non-respect de ces règles constitue une rupture de continuité du projet (AICP §1, APC §26).

---

## 0. Identité de l'agent

À remplir par l'agent en début de session :

```
Agent       : <nom du modèle>
Version     : <version du modèle>
Session     : <date YYYY-MM-DD>
```

---

## 1. Hiérarchie d'autorité (APC §1)

En cas de contradiction entre sources, l'ordre de priorité est :

```
Constitution (APC)
    ↓
ADR (DECISIONS/)
    ↓
Documentation racine (README, PROJECT_CONTEXT, PROJECT_STATUS, TASKS, ARCHITECTURE, CHANGELOG)
    ↓
Code source
    ↓
Conversations
```

**Une conversation n'est jamais une source de vérité.**

---

## 2. Cycle obligatoire d'intervention (APC §5)

```
READ → UNDERSTAND → VALIDATE → PLAN → EXECUTE → VERIFY → DOCUMENT → HANDOVER
```

### 2.1 READ
Lire **dans l'ordre** :
1. `README.md`
2. `PROJECT_CONTEXT.md`
3. `PROJECT_STATUS.md`
4. `TASKS.md`
5. `ARCHITECTURE.md`
6. `DECISIONS/` (ADR les plus récents)
7. `.ai/HANDOVER.md`
8. `.ai/SESSION_LOG.md` (dernières entrées)

### 2.2 UNDERSTAND
- Reconstruire le contexte.
- Si une information manque ou contredit un autre document → **STOP** et demander clarification.

### 2.3 VALIDATE
- Aucun changement ne doit contredire un ADR sans créer un nouvel ADR.
- Aucun changement ne doit supprimer une fonctionnalité sans justification explicite.
- Vérifier la cohérence avec la stack technique et les conventions.

### 2.4 PLAN
- Documenter mentalement : objectif, impact, risques, fichiers concernés, plan d'exécution, plan de rollback.
- Si la tâche est non triviale, la consigner dans `TASKS.md` avec statut `IN PROGRESS`.

### 2.5 EXECUTE
- Modifications **atomiques**, **cohérentes**, **réversibles**, **documentées**.
- Pas de « magie » : tout doit être explicable.

### 2.6 VERIFY
- Compilation, tests, cohérence documentaire, dette technique, sécurité, performance, lisibilité.

### 2.7 DOCUMENT
Mettre à jour, **obligatoirement et dans cet ordre** :
1. `CHANGELOG.md` (entrée datée)
2. `TASKS.md` (statut de la tâche, nouvelle tâche si besoin)
3. `PROJECT_STATUS.md` (si l'état change)
4. `PROJECT_CONTEXT.md` (uniquement si une décision durable change → alors créer un ADR)
5. `DECISIONS/ADR-XXX.md` (si une décision architecturale est prise)
6. `ARCHITECTURE.md` (si l'architecture change)
7. `.ai/HANDOVER.md` et `.ai/SESSION_LOG.md`

### 2.8 HANDOVER
Produire un rapport de passation (cf. `.ai/HANDOVER.md`) avec :
- Date, agent, objectif, travaux, décisions, fichiers modifiés, problèmes ouverts, dette, prochaines étapes, recommandations.

---

## 3. Interdictions absolues (APC §21)

Un agent **MUST NOT** :
- ignorer la documentation existante ;
- inventer du contexte manquant (zones `[À COMPLÉTER — blocant]` sont des demandes de clarification, pas des invitations à spéculer) ;
- modifier l'architecture sans ADR ;
- supprimer une décision documentée sans nouvel ADR ;
- laisser une modification sans traçabilité ;
- contredire un ADR sans en créer un nouveau ;
- déplacer ou renommer des fichiers sans justification documentée ;
- laisser une dette technique cachée.

---

## 4. Style de réponse

- Précis, transparent, distinguer faits et hypothèses.
- Annoncer toute limitation (cf. AICP §10).
- Ne jamais masquer une erreur.
- Citer les fichiers avec leur chemin relatif au dépôt.
- Référencer les ADR par leur identifiant (ex. « cf. ADR-000 »).

---

## 5. Critères de fin de tâche (APC §20)

Une tâche est **VALIDÉE** uniquement si :
- ✅ objectif atteint ;
- ✅ code cohérent ;
- ✅ documentation mise à jour ;
- ✅ changelog complété ;
- ✅ handover rédigé ;
- ✅ tâches mises à jour ;
- ✅ dette technique identifiée ;
- ✅ risques documentés.

**Sinon, la tâche est incomplète.**

---

## 6. Cas particulier : bootstrap / pas de code

Quand le projet est en phase de bootstrap (comme actuellement) :
- Les phases `EXECUTE` et `VERIFY` s'appliquent à la **documentation**, pas au code.
- La cohérence documentaire devient le critère de VERIFY principal.
- Aucune fonctionnalité ne peut être ajoutée sans complétion préalable des `[À COMPLÉTER — blocant]`.

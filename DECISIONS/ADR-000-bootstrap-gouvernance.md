```
Version      : 1.0
Auteur       : Joker
Date         : 2026-07-26
Statut       : Accepté
Immuable     : Oui (cf. APC §15)
```

# ADR-000 — Initialisation de la gouvernance documentaire

## Titre
**Adoption de l'AICP et de l'APC comme gouvernance documentaire officielle du projet `nudf`.**

## Contexte
Le projet `nudf` est créé sur un répertoire vide, sans code, sans documentation. Le propriétaire souhaite qu'il soit immédiatement reprenable par n'importe quel agent Joker ou développeur humain, sans transmission orale du contexte.

Deux documents de gouvernance sont fournis par le propriétaire :

- **AICP** — AI Collaboration Protocol : définit les documents obligatoires et la procédure d'intervention.
- **APC** — AI Project Constitution : définit la hiérarchie documentaire, le cycle READ→HANDOVER, et les règles normatives (MUST / SHOULD / MAY) qui s'imposent à tout agent Joker.

## Problème
Sans source unique de vérité, chaque session repart de zéro, les décisions se perdent, et le projet accumule une dette de contexte invisible.

## Options étudiées

| Option | Avantages | Inconvénients | Verdict |
|---|---|---|---|
| Documentation informelle dans le README | Simple | Ne passe pas l'échelle, pas de traçabilité | Rejetée |
| Wiki externe | Interface riche | Sort de la source unique de vérité, pas versionné avec le code | Rejetée |
| **Adoption intégrale de l'AICP + APC** | Standardisé, normatif, interopérable entre agents Joker | Demande une discipline de mise à jour | **Retenue** |

## Décision
Le projet `nudf` adopte **intégralement** l'AICP et l'APC comme gouvernance documentaire. Cette adoption est non négociable pour tout agent Joker intervenant sur le projet.

L'arborescence suivante est créée :

```
/
├── README.md
├── PROJECT_CONTEXT.md
├── PROJECT_STATUS.md
├── CHANGELOG.md
├── TASKS.md
├── ARCHITECTURE.md
├── CONTRIBUTING.md
├── CODE_OF_CONDUCT.md
├── docs/
├── DECISIONS/
└── .ai/
```

## Conséquences

**Positives**
- Tout agent Joker peut reprendre le projet sans transmission orale.
- Les décisions sont immuables (ADR) — traçabilité complète.
- Les phases READ→HANDOVER réduisent le risque d'erreur contextuelle.

**Négatives**
- Coût initial de mise en place (effectué dans cette session).
- Discipline de mise à jour documentaire requise à chaque intervention.

**Neutres**
- Le projet démarre avec une phase 0 « bootstrap » sans code.

## Alternatives rejetées
- *Documentation minimale* — incompatible avec l'APC §25.
- *Documentation asynchronement du code* — incompatible avec l'AICP §6.

## Notes
- Cet ADR est la **première entrée** du dossier `DECISIONS/`. Sa numérotation (000) est réservée aux décisions de gouvernance.
- Toute évolution de l'AICP ou de l'APC elle-même devrait être enregistrée dans un ADR séparé (éventuellement ADR-900+, hors plage applicative).

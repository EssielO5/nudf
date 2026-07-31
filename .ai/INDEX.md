```
Version      : 0.1.0
Auteur       : Claude (miniMax-M3)
Date         : 2026-07-26
Compatibilité: AICP 1.x · APC 1.x
Statut       : Bootstrap
```

# .ai/INDEX — Espace de travail des agents IA

Ce dossier est **réservé aux agents IA**. Il contient les artefacts opérationnels qui soutiennent l'application quotidienne de l'AICP et de l'APC.

---

## Fichiers

| Fichier | Rôle | Lecture | Écriture |
|---|---|---|---|
| [`INDEX.md`](./INDEX.md) | Ce fichier — point d'entrée | Tout agent | Maintenu à jour à chaque session |
| [`AGENT_RULES.md`](./AGENT_RULES.md) | Règles impératives pour les agents IA | **Obligatoire avant intervention** | Toute modification crée un ADR |
| [`HANDOVER.md`](./HANDOVER.md) | Dernière passation | **Obligatoire avant intervention** | Mis à jour en fin de session |
| [`SESSION_LOG.md`](./SESSION_LOG.md) | Journal chronologique des sessions | Lecture recommandée | Append-only |
| [`PROMPT_CONTEXT.md`](./PROMPT_CONTEXT.md) | Contexte d'invite type pour nouvel agent | Lecture recommandée | Mis à jour quand un nouveau prompt est validé |

---

## Quand utiliser quoi ?

| Situation | Fichier à consulter / mettre à jour |
|---|---|
| Je démarre une nouvelle session | `AGENT_RULES.md` + `HANDOVER.md` + `SESSION_LOG.md` (dernières entrées) |
| Je dois comprendre le contexte métier | Racine du projet (`README.md`, `PROJECT_CONTEXT.md`, etc.) |
| Je m'apprête à prendre une décision | `DECISIONS/` — vérifier qu'aucun ADR existant ne couvre déjà le sujet |
| Je termine ma session | `HANDOVER.md` + `SESSION_LOG.md` + documents racine modifiés |
| Je veux proposer un nouveau prompt système | `PROMPT_CONTEXT.md` |

---

## Convention de nommage (à venir)

- Aucun fichier de ce dossier ne doit être renommé sans mise à jour de ce `INDEX.md`.
- Les nouveaux artefacts (par exemple `CHECKLISTS.md`, `PROMPTS_LOG.md`) doivent être ajoutés à ce tableau avant création.

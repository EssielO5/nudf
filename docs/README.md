```
Version      : 0.1.0
Auteur       : Joker
Date         : 2026-07-26
Compatibilité: AICP 1.x · APC 1.x
Statut       : Bootstrap
```

# Documentation détaillée — `docs/`

Ce dossier accueille la documentation **non couverte** par les fichiers racine du projet.

---

## Arborescence cible

```
docs/
├── README.md                                ← ce fichier
├── standards/
│   └── software-engineering-principles.md   ← doctrine d'ingénierie (✓ créé 2026-07-30, brouillon)
├── getting-started.md                       ← guide de démarrage (à créer)
├── usage.md                                 ← manuel utilisateur (à créer)
├── api.md                                   ← référence API (à créer, si applicable)
├── operations.md                            ← exploitation, déploiement, monitoring (à créer)
└── adr/                                     ← copie miroir des ADR pour le site statique (optionnel)
```

---

## Documents existants

| ID | Document | Statut | Date |
|---|---|---|---|
| D-000 | `standards/software-engineering-principles.md` | **En vigueur** | 2026-07-30 |

---

## Documents à créer

| ID | Document | Déclencheur | Priorité |
|---|---|---|---|
| D-001 | `getting-started.md` | Après T-002 | P1 |
| D-002 | `usage.md` | Première fonctionnalité livrée | P2 |
| D-003 | `api.md` | Première API définie | P2 |
| D-004 | `operations.md` | Premier déploiement | P3 |

---

## Conventions pour les documents de `docs/`

- Markdown pur, compatible GitHub.
- Diagrammes en **Mermaid** lorsque possible (rendu natif GitHub, pas d'outil propriétaire).
- Chaque document porte en en-tête le bloc de versionnement standard (cf. `README.md`).
- Les exemples de code sont exécutables et testés.

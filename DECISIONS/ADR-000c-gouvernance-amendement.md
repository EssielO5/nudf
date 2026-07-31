```
Version      : 1.0
Auteur       : Propriétaire (décision), Claude (miniMax-M3) (intégration)
Date         : 2026-07-28
Statut       : Accepté
Immuable     : Oui (cf. APC §15)
Source       : Décision propriétaire — Phase 0.3
```

# ADR-000c — Amendement de la gouvernance documentaire

## Titre
**Adoption d'un cycle de vie en trois états pour les ADR et d'une règle de taille maximale.**

## Contexte
ADR-000 a posé la gouvernance AICP + APC mais n'a pas explicité :
1. Le cycle de vie entre création et acceptation (seul `BROUILLON → ACCEPTÉ` était implicite).
2. La taille maximale d'un ADR — un facteur de maintenabilité à long terme.

Le 2026-07-28, le propriétaire a constaté que la rédaction simultanée de cinq ADR (003 à 007) montrait déjà une dérive en taille, et demandé un encadrement explicite.

## Décision

### 1. Cycle de vie d'un ADR
Trois états, exploitation stricte :

| État | Éditable ? | Traçabilité |
|---|---|---|
| **BROUILLON** | Oui, par l'auteur ou le propriétaire | Fichier `*.md` modifiable librement |
| **REVIEW** | Non — gelé pendant la revue | Demande de revue explicite ; toute correction le fait retomber en `BROUILLON` |
| **ACCEPTÉ** | Non — immuable (APC §15) | Toute correction ultérieure crée un nouvel ADR `*-supersede-*.md` |

Le passage `BROUILLON → REVIEW → ACCEPTÉ` est une décision du **propriétaire**.

### 2. Règle de taille
- **Maximum 3 pages A4** par ADR (≈ 700 mots, hors annexes).
- Au-delà, l'ADR est **refusé en REVIEW** et doit être découpé en ADR liés par un ADR-parent (ex. `ADR-007-Architecture-securite` parent de `ADR-007a-Auth`, `ADR-007b-Chiffrement`).
- Un ADR peut référencer des **annexes** dans `docs/annexes/` ; celles-ci ne comptent pas dans la limite.

### 3. Application
- La règle s'applique à tous les ADR rédigés à partir du 2026-07-28, **y compris ADR-003 à ADR-007 rédigés ce jour**.
- Tout dépassement sera corrigé par découpage **avant** passage en `REVIEW`.

## Conséquences
- **Positives** : maintenabilité ; revue plus rapide ; empêche les ADR « monolithe » ingérables.
- **Négatives** : oblige à découper les sujets transverses (sécurité, observabilité) — plus de fichiers à suivre.
- **Permanentes** : cet amendement est lui-même un ADR `ACCEPTÉ` et immuable.

## Alternatives rejetées
- *Pas de limite de taille* — facteur constaté d'inflation (ADR de 25 pages évoqué par le propriétaire).
- *Limite 5-6 pages* — trop souple pour forcer la concision.
- *Cycle 2 états (`BROUILLON` / `ACCEPTÉ`)* — pas de gel pendant la revue, source de corrections silencieuses.

## Notes
- Ne modifie pas ADR-000 (bootstrap gouvernance) — il reste applicable **en complément**.
- Le statut `REVIEW` renforce APC §15 (immuabilité) sans ajouter d'obligation de revue formelle : la promotion reste à la main du propriétaire.

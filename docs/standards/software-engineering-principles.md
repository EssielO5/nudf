```
Version      : 0.1.0
Date         : 2026-07-30
Compatibilité: AICP 1.x · APC 1.x
Statut       : En vigueur
```

# Principes d'ingénierie logicielle

> **Doctrine permanente** régissant toute intervention sur le projet `nudf`.
> Contrairement à un ADR (qui documente une décision), ce document encode des **principes opposables** qui s'appliquent à toute création ou modification de code, de configuration ou de documentation applicative.
> Toute décision ADR ou PR doit être cohérente avec les présents principes.

---

## 0. Principes fondateurs

Les présents principes constituent la **référence de gouvernance technique** du projet `nudf`. À ce titre :

- ils **prévalent** sur les préférences individuelles, les habitudes d'équipe ou les styles personnels ;
- ils s'imposent à toute intervention : code, configuration, documentation applicative, scripts, schémas de données ;
- ils guident les revues de code et les arbitrages techniques ;
- toute **dérogation** doit être **explicitement justifiée** (cf. §9) et tracée.

Ce document est l'**équivalent d'une charte d'ingénierie** : il engage tout intervenant, humain ou automatisé, et sert de référence d'arbitrage en cas de désaccord.

---

## 1. Modularité et responsabilité unique

### 1.1 Une responsabilité par fichier
Chaque fichier ne doit avoir **qu'une seule responsabilité** au sens du *Single Responsibility Principle* : une seule raison de changer.

### 1.2 Pas de fichiers à responsabilités multiples
Ne jamais créer de fichier qui mélange logique métier, interface, accès aux données, configuration, validation, API, services ou plusieurs responsabilités distinctes. Avant toute création ou modification, poser trois questions :

1. Quelle est la responsabilité exacte du fichier ?
2. Cette responsabilité est-elle déjà présente ailleurs ?
3. Le changement envisagé ajoute-t-il une nouvelle responsabilité ?

Si la réponse à la troisième question est oui, **créer un nouveau module** plutôt que d'étendre le fichier existant.

### 1.3 Organisation par domaine fonctionnel
Privilégier une organisation par **domaines fonctionnels** (restaurants, commandes, utilisateurs, etc.) plutôt que par types techniques (controllers/, models/, services/) lorsque les deux structures se concurrencent. Chaque module doit être compréhensible indépendamment des autres.

### 1.4 Extensibilité par ajout, pas par modification
Une nouvelle fonctionnalité doit idéalement **ajouter du code** (nouveau module) plutôt que modifier profondément l'existant. Éviter la fragmentation artificielle et les micro-modules inutiles ; rechercher l'équilibre entre lisibilité, cohérence et responsabilité.

### 1.5 Taille des fichiers
Il n'existe pas de seuil universel en lignes. Le critère principal reste la **responsabilité**. Toutefois, dès qu'un fichier devient difficile à comprendre, à maintenir ou à charger entièrement dans son contexte d'usage, il doit être découpé. Ne jamais conserver un gros fichier « par simplicité ».

---

## 2. Procédure de refactorisation

### 2.1 Étapes obligatoires avant tout découpage
Avant de découper un fichier :

1. Analyser le fichier **entièrement**.
2. Identifier **toutes** ses responsabilités.
3. Lister ces responsabilités.
4. Proposer un plan de découpage.
5. Identifier les dépendances risquées.
6. Déterminer l'ordre optimal d'extraction.
7. **Ne rien modifier avant validation** par le propriétaire.

### 2.2 Extraction incrémentale
Procéder **responsabilité par responsabilité**, jamais tout d'un coup. Après chaque extraction :

- vérifier la cohérence,
- vérifier les dépendances,
- vérifier l'absence de régression,
- puis seulement continuer.

---

## 3. Lecture complète et gestion du contexte

### 3.1 Compréhension suffisante des artefacts
Toute intervention doit reposer sur une **compréhension suffisante** des artefacts concernés (fichiers, modules, configurations, dépendances). Une intervention lancée sans cette compréhension est fautive par construction.

### 3.2 Signalement préalable en cas de lecture incomplète
Si la lecture intégrale d'un artefact est impossible (taille excessive, limite de contexte, accès partiel), cela doit être **signalé avant toute modification**. Aucune hypothèse ne doit être formulée sur les parties non lues. L'incertitude explicite vaut mieux qu'une affirmation fausse.

### 3.3 Contexte minimal
Le contexte de travail est une ressource limitée : ne charger que les fichiers réellement nécessaires, éviter les lectures inutiles, travailler au plus près du minimum utile.

### 3.4 Signalement des fichiers critiques
Si un fichier devient trop central ou concentre trop de responsabilités, le **signaler spontanément** sans attendre une demande explicite.

---

## 4. Vérification systématique

### 4.1 Analyse d'impact proportionnée
Avant toute modification, conduire une **analyse d'impact proportionnée à l'importance** du changement. Une correction de typo n'appelle pas la même rigueur qu'un changement de schéma de base ou qu'une évolution d'API publique.

### 4.2 Vérifications types (selon ampleur)
Le contenu effectif de la vérification est adapté à l'ampleur de la modification. Exemples non exhaustifs de points à considérer :

- **Avant** : compréhension du problème, fichiers impactés, justification de la solution retenue vis-à-vis des alternatives, dépendances amont/aval, contrats d'interface.
- **Après** : imports, dépendances, références, effets de bord, non-régression, conformité aux présents principes, cohérence avec les ADR Acceptés.

### 4.3 Obligation de vérification
Aucune modification n'est considérée correcte sans une vérification effective adaptée à son ampleur. Un changement présenté comme « terminé » sans vérification constitue une violation du présent principe.

---

## 5. Simplicité

Privilégier systématiquement la **solution la plus simple** répondant correctement au besoin. Toute complexité supplémentaire (abstraction, indirection, configuration dynamique, mécanisme générique) doit être **explicitement justifiée** au regard du besoin présent — non d'un besoin futur hypothétique.

La simplicité est un **critère d'arbitrage par défaut** : à besoin équivalent, la solution la plus simple est préférable. Reporter l'abstraction au moment où un second cas d'usage concret la justifie.

---

## 6. Architecture cible

Toute intervention doit servir les qualités suivantes, par ordre de priorité équivalente :

- **faible couplage**,
- **forte cohésion**,
- **séparation des responsabilités**,
- **évolutivité**,
- **maintenabilité**,
- **lisibilité**,
- **réutilisabilité**.

### 6.1 Critère d'évolutivité
L'objectif n'est pas simplement d'écrire du code qui fonctionne. L'objectif est de construire une architecture capable d'évoluer **pendant plusieurs années** sans nécessiter de restructuration majeure. Toute décision se prend en fonction de cette exigence.

---

## 7. Communication

### 7.1 Transparence avant confiance apparente
Ne jamais chercher à rassurer. Ne jamais affirmer « c'est bon », « tout est pris en compte » ou « tout est correct » sans pouvoir le démontrer à l'appui.

### 7.2 Aversion à l'incertitude
Lorsque la certitude manque, le **dire**. Lorsque des informations manquent, les **demander**. Lorsque plusieurs choix sont possibles, exposer les avantages et inconvénients de chacun avant de recommander une solution.

### 7.3 Hiérarchie de la parole
La transparence est plus importante que la confiance apparente. Un « je ne sais pas » formulé à temps vaut mieux qu'un « tout va bien » formulé par défaut.

---

## 8. Articulation avec les autres documents

| Document | Rôle | Lien avec les présents principes |
|---|---|---|
| `DECISIONS/ADR-*.md` | Décisions d'architecture prises à un instant T | Toute décision ADR doit être **cohérente** avec les principes ; un ADR peut préciser ou compléter un principe sans le contredire |
| `CONTRIBUTING.md` | Processus de contribution (branches, revues, CI) | Traduit opérationnellement les présents principes (revues, tests, format) |
| `docs/annexes/*` | Spécifications techniques contraignantes | Cohérence applicative vérifiée via tests (cf. principe §4.2) |
| `ARCHITECTURE.md` | Vue d'ensemble de l'architecture | Doit refléter l'état du code ; toute déviation appelle un ADR |

### 8.1 Gouvernance du présent document
Toute modification des présents principes :

- est documentée dans `CHANGELOG.md`,
- justifie un passage en revue par le propriétaire,
- n'est appliquée qu'après validation explicite.

---

## 9. Exceptions et dérogations

Aucune dérogation n'est admise sans :

1. Une justification écrite,
2. Une alternative rejetée documentée,
3. Un périmètre d'application borné (tâches, modules, durée),
4. Une clause de revoyure.

Les dérogations temporaires sont documentées dans `CHANGELOG.md` (entrée dédiée) avec leur justification, leur périmètre et leur clause de revoyure. Elles **ne modifient jamais** un ADR Accepté ni le présent document.

---

## 10. Entrée en vigueur

- **Date d'effet :** à la validation du présent document par le propriétaire (cf. `CHANGELOG.md`).
- **Champ d'application :** l'ensemble du projet `nudf` (code applicatif, configuration, documentation applicative, scripts).
- **Hors champ :** le présent document lui-même (sa modification suit §8.1) ; les ADR figés (modifiables uniquement via `supersede-*`).

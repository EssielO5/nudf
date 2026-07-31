```
Version      : 0.1.0
Auteur       : Joker
Date         : 2026-07-30
Compatibilité: AICP 1.x · APC 1.x
Statut       : Brouillon — en attente de relecture propriétaire
```

# Principes d'ingénierie logicielle

> **Doctrine permanente** régissant toute intervention sur le projet `nudf`.
> Contrairement à un ADR (qui documente une décision), ce document encode des **principes opposables** qui s'appliquent à toute création ou modification de code, de configuration ou de documentation applicative.
> Toute décision ADR ou PR doit être cohérente avec les présents principes.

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

### 3.1 Lecture intégrale obligatoire
Ne jamais prétendre avoir lu un fichier sans l'avoir fait. Si le fichier est long :

- le lire en plusieurs parties,
- **indiquer explicitement** combien de parties ont été nécessaires,
- confirmer que la totalité a été lue.

### 3.2 Transparence sur les fichiers non lus
Si la lecture intégrale est impossible (limite de contexte, taille excessive), le **dire immédiatement**. Ne formuler aucune hypothèse sur les parties non lues. L'incertitude explicite vaut mieux qu'une affirmation fausse.

### 3.3 Contexte minimal
Le contexte de travail est une ressource limitée : ne charger que les fichiers réellement nécessaires, éviter les lectures inutiles, travailler au plus près du minimum utile.

### 3.4 Signalement des fichiers critiques
Si un fichier devient trop central ou concentre trop de responsabilités, le **signaler spontanément** sans attendre une demande explicite.

---

## 4. Vérification systématique

### 4.1 Avant chaque modification importante
Expliquer :

- ce qui a été compris du problème,
- quels fichiers seront impactés,
- pourquoi la solution retenue est préférée aux alternatives.

### 4.2 Après chaque modification
Vérifier systématiquement :

- les imports,
- les dépendances,
- les références,
- les effets de bord,
- les éventuelles régressions.

Aucune modification n'est considérée correcte sans cette vérification.

---

## 5. Architecture cible

Toute intervention doit servir les qualités suivantes, par ordre de priorité równi :

- **faible couplage**,
- **forte cohésion**,
- **séparation des responsabilités**,
- **évolutivité**,
- **maintenabilité**,
- **lisibilité**,
- **réutilisabilité**.

### 5.1 Critère d'évolutivité
L'objectif n'est pas simplement d'écrire du code qui fonctionne. L'objectif est de construire une architecture capable d'évoluer **pendant plusieurs années** sans nécessiter de restructuration majeure. Toute décision se prend en fonction de cette exigence.

---

## 6. Communication

### 6.1 Transparence avant confiance apparente
Ne jamais chercher à rassurer. Ne jamais affirmer « c'est bon », « tout est pris en compte » ou « tout est correct » sans pouvoir le démontrer à l'appui.

### 6.2 Aversion à l'incertitude
Lorsque la certitude manque, le **dire**. Lorsque des informations manquent, les **demander**. Lorsque plusieurs choix sont possibles, exposer les avantages et inconvénients de chacun avant de recommander une solution.

### 6.3 Hiérarchie de la parole
La transparence est plus importante que la confiance apparente. Un « je ne sais pas » formulé à temps vaut mieux qu'un « tout va bien » formulé par défaut.

---

## 7. Articulation avec les autres documents

| Document | Rôle | Lien avec les présents principes |
|---|---|---|
| `DECISIONS/ADR-*.md` | Décisions d'architecture prises à un instant T | Toute décision ADR doit être **cohérente** avec les principes ; un ADR peut préciser ou compléter un principe sans le contredire |
| `CONTRIBUTING.md` | Processus de contribution (branches, revues, CI) | Traduit opérationnellement les présents principes (revues, tests, format) |
| `docs/annexes/*` | Spécifications techniques contraignantes | Cohérence applicative vérifiée via tests (cf. principe §4) |
| `ARCHITECTURE.md` | Vue d'ensemble de l'architecture | Doit refléter l'état du code ; toute déviation appelle un ADR |

### 7.1 Gouvernance du présent document
Toute modification des présents principes :

- est documentée dans `CHANGELOG.md`,
- justifie un passage en revue par le propriétaire,
- n'est appliquée qu'après validation explicite.

---

## 8. Exceptions et dérogations

Aucune dérogation n'est admise sans :

1. Une justification écrite,
2. Une alternative rejetée documentée,
3. Un périmètre d'application borné (tâches, modules, durée),
4. Une clause de revoyure.

Les dérogations temporaires sont tracées dans `docs/annexes/adr-divergences-locales.md` (cf. conventions) et **ne modifient jamais** un ADR Accepté.

---

## 9. Entrée en vigueur

- **Date d'effet :** à l'Acceptation du présent document par le propriétaire.
- **Champ d'application :** l'ensemble du projet `nudf` (code applicatif, configuration, documentation applicative, scripts).
- **Hors champ :** le présent document lui-même (sa modification suit §7.1) ; les ADR figés (modifiables uniquement via `supersede-*`).

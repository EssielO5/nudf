# CODING_STANDARDS.md - Garde-fous de revue

> Lu en revue, pas en implémentation. Le contrat d'implémentation reste
> `CLAUDE.md` ; ce fichier liste ce que la revue doit refuser ou signaler.
> La skill `code-review` le trouve comme source de standards du dépôt.

## Règles bloquantes

### 1. Aucun critère d'acceptation déplacé

Un diff qui modifie un seuil, un budget, un timeout d'assertion ou un critère
de test doit citer une décision propriétaire datée dans le plan ou un ADR,
sous la forme d'une ligne de commit :

```text
Owner-decision: AAAA-MM-JJ plan §... | ADR-...
```

Sans cette ligne, ou si la source ne contient ni `plan` ni `ADR-`, la revue
bloque. Un test rendu vert en augmentant son seuil est une violation, même si
la suite est verte. Le ticket se déclare bloqué et un ticket de suite est
proposé.

Le hook `commit-msg` vérifie la présence et la forme de la ligne. La revue
vérifie que la décision citée existe réellement et qu'elle couvre le seuil.

### 2. Chaque chiffre du CHANGELOG est traçable

Les nombres (tests `X/Y`, millisecondes, octets) viennent d'une commande
exécutée sur le commit revu, pas d'un run antérieur. La revue rejoue la
commande ou vérifie l'artefact. Un `40/40` annoncé alors que le run réel
donne 39 passés et 1 ignoré est bloquant. Une mesure « à chaud » qui n'a pas
de protocole (serveur neuf, cache, nombre de runs) est un jugement à signaler.

### 3. Une promesse d'extraction est vérifiée

Si le commit annonce « une seule implémentation » ou « helper partagé »,
`grep` doit le prouver : aucune copie de `repoRoot`, `cache:clear` ou de
l'URL API hors du helper. Sinon la promesse est corrigée ou l'extraction est
terminée.

### 4. Configuration, pas de valeur locale en dur

Les tests e2e lisent l'URL API via `process.env.NEXT_PUBLIC_API_URL` (ou un
helper unique). Pas de `http://localhost:8000` dans une spec.

### 5. Le typecheck couvre ce qui est livré

`pnpm --filter web typecheck` couvre `src` et `e2e` (`tsconfig.e2e.json`).
Si un fichier livré n'est pas couvert, la revue le signale comme bloquant.

### 6. Performance et navigation

Toute nouvelle page publique, tout nouveau lien interne ou toute modification
d'un layout partagé respecte `ARCHITECTURE.md` §6 et fournit une mesure
avant/après quand le parcours est mesurable. La revue bloque si :

- un fetch lourd est ajouté dans un layout, un header ou un composant global
  sans mesure ;
- un lien interne n'utilise pas `next/link` sans bug Next documenté ;
- un prefetch complet est ajouté sur `?fresh=1` ou sur une route
  `force-dynamic` sans décision ;
- une nouvelle dépendance client lourde ou une image non optimisée est
  ajoutée sans justification ;
- un budget existant est dégradé sans ticket et sans mesure.

### 7. Sécurité obligatoire (ADR-022)

Chaque ticket contient une section sécurité et respecte
`docs/security-checklist.md`. La revue sécurité est distincte et bloquante.
Sont bloquants :

- un endpoint ou une action sans Policy, sans contrôle de rôle ou sans
  isolation entre restaurants ;
- un test négatif manquant sur 401, 403, 404, 422, 429, isolation, webhook,
  upload ou XSS quand le cas s'applique ;
- un secret, un token, un mot de passe ou une donnée carte dans le code, les
  logs, les messages d'erreur ou un fixture ;
- un webhook sans vérification de signature, sans idempotence, sans contrôle
  de rejeu ou sans montant recalculé côté serveur ;
- une entrée non validée, un mass assignment non maîtrisé, une sortie non
  échappée ou un `dangerouslySetInnerHTML` non justifié ;
- une route sensible sans rate limit ;
- une action admin ou un paiement sans journal d'audit ;
- un upload sans contrôle MIME, taille, stockage et nom de fichier ;
- `pnpm check:security` ou `pnpm check:ci` en échec.

La preuve attendue est dans le ticket : checklist remplie, tests négatifs
verts, commandes exécutées et revue sécurité faite. Un ticket qui touche à
l'authentification, aux paiements, aux uploads, aux données personnelles ou
au back-office sans ces preuves est refusé.

## Jugements (à signaler, pas bloquants)

- Le seuil est-il justifié par la spec, et non par le run qui vient d'échouer ?
- La mesure est-elle représentative (serveur neuf, chaud, variance, nombre de
  runs) ?
- Une augmentation de timeout masque-t-elle un flake plutôt qu'un vrai délai ?
- La prose française est-elle correcte (apostrophes, accents) ?
- La base de revue est-elle le HEAD après corrections, pas le commit initial ?
- Le prefetch ajouté est-il justifié par un coût mesuré, et pas seulement par
  un gain local ?
- Le fetch est-il au bon niveau, sans doubler un appel déjà fait par le
  parent ?

## Checks mécaniques

| Check | Commande | Couvre |
|---|---|---|
| Tirets | `pnpm check:dashes` | cadratins, demi-cadratins, entités |
| Types | `pnpm --filter web typecheck` | `src` + `e2e` |
| Garde-fous e2e | `pnpm check:guardrails` | helper unique, URL API |
| Seuils au commit | hook `commit-msg` | `Owner-decision` si seuil ou timeout modifié |
| Tests des hooks | `pnpm test:hooks` | scripts de garde, dont le scan de secrets |
| Secrets | `pnpm check:secrets` | fichiers `.env`, clés et tokens |
| Dépendances | `pnpm check:security` | `composer audit`, `pnpm audit`, secrets |
| Gate local | `pnpm check:ci` | lint, types, tests, garde-fous, sécurité |

`pnpm check:guardrails` est vert depuis `217f1a2` : les six specs e2e sont
migrées vers `api-bootstrap.ts` et `config.ts`. La CI GitHub est volontairement
manuelle depuis le 2026-11-22 (ADR-022, décision propriétaire) : aucun
déclenchement automatique, pour ne pas notifier le propriétaire du dépôt. Le
gate obligatoire est local, avec `pnpm check:ci` et `pnpm check:ci:full` quand
Docker et les serveurs sont disponibles.

## Ce qui reste du jugement

Aucun script ne peut prouver qu'une décision propriétaire est authentique,
qu'une mesure est représentative ou qu'un délai est légitime. Ces points
restent dans la revue, avec la citation de la source et la trace de la
commande. Les règles ci-dessus rendent l'écart visible ; elles ne remplacent
pas l'arbitrage.

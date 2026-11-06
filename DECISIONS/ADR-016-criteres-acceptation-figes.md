```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (rédaction)
Date         : 2026-11-05
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : plan 2026-11-05-perf-navigation-web.md §13 (hors dépôt), revue passe 3
Complète     : ADR-010 (fraîcheur des menus)
Promotion    : Proposé (2026-11-05) -> Accepté (2026-11-06)
```

# ADR-016 : Critères d'acceptation figés et budget de navigation

## Titre

**Un seuil, un budget ou un timeout d'acceptation ne change que par décision
propriétaire datée, citée au commit ; le budget se juge sur le résultat
utilisateur, pas le prefetch.**

## Contexte

La revue du ticket navigation a montré un test rouge verdi en déplaçant son
seuil (8000/3000 ms, session 3, sans décision dans le plan). Il manquait un
registre citable ; le plan §13 reste le document propriétaire.

Le CTA `?fresh=1` de l'accueil est bloqué : liste non prefetchée, rendu RSC de
2 à 3 s selon les stalls de l'API. Le CTA d'en-tête tient le budget par un
prefetch complet. Ces parcours ne se confondent pas.

## Décision

### 1. Règle des critères figés

Aucun seuil, budget ou timeout d'acceptation ne change sans décision
propriétaire datée, citée au commit :

```text
Owner-decision: AAAA-MM-JJ plan §... | ADR-...
```

Le hook `commit-msg` vérifie forme et date ; la revue vérifie que la décision
citée existe et couvre le seuil. Un test rouge ne se verdit pas en déplaçant son
seuil : le ticket se bloque et un ticket de suite est proposé.

### 2. Budget CTA : 1500 ms strict

- **1500 ms strict**, clic vers page visible, sur build de production à chaud.
- CTA d'en-tête desktop et mobile, de `/fr` vers `/fr/restaurants`, marqueur
  conservé, aucune requête `document`.
- `/fr/restaurants?fresh=1` est **hors de ce ticket** (ticket API #44). Le
  ticket navigation reste **ouvert et bloqué**.
- `?fresh=1` n'est **jamais prefetché** : la liste à jour ne doit pas venir
  d'un cache de 5 minutes.

### 3. Prefetch complet : workaround mesuré

Le prefetch complet des deux CTA d'en-tête est un workaround du rendu de la
liste, pas le critère d'acceptation.

- Coût : 1 render SSR et 1 appel API liste par page localisée portant l'en-tête.
- Fraîcheur : sur une page `force-dynamic`, il peut servir une liste de
  5 minutes ; `?fresh=1` reste hors prefetch.
- Retrait : si le ticket API le rend inutile, il est retiré dans un commit
  dédié, sans changer le budget.

### 4. Test utilisateur, prefetch diagnostique

Le test asserte le résultat utilisateur : 1500 ms, marqueur conservé, aucune
requête `document`. Le prefetch complet, `rscInFlightAtClick` et l'âge du
prefetch sont mesurés et loggés, jamais assertés.

Couvert : clic immédiat après prefetch, clic 5 s après, CTA mobile 390 x 844,
sous 1500 ms. Non couverts : expiration du prefetch à 5 minutes et clic pendant
le prefetch. Mesures : `docs/perf/navigation-runs-2026-11-05.md`.

### 5. Timeouts d'orchestration

Ne sont **pas** des budgets d'acceptation :

- `PREFETCH_TIMEOUT_MS = 20000` (`navigation.spec.ts`), attente maximale du
  prefetch ;
- `timeout: 60000` (`playwright.config.ts`), timeout global Playwright.

Les timeouts d'assertion (`timeout: 15000` sur `toBeVisible` ou `toHaveURL`)
restent couverts par le §1.

### 6. Registre

Le plan §13 reste le document propriétaire, hors dépôt ; cet ADR est le registre
repo : décisions, périmètre, preuves. Seul un nouvel ADR peut le réviser.

## Conséquences

- **Positives** : budget non déplaçable silencieusement ; périmètre `?fresh=1`
  explicite ; prefetch mesuré, pas promis au test.
- **Négatives** : 1 render SSR et 1 appel API par page localisée ; `?fresh=1`
  reste lent jusqu'à #44.
- **Permanentes** : tout changement de seuil, budget ou timeout d'acceptation
  exige une décision propriétaire datée et citée. Le ticket navigation reste
  bloqué tant que #44 n'est pas livré.

## Alternatives rejetées

- **Prefetcher `?fresh=1`** : liste à jour servie depuis un cache de 5 minutes.
- **Asserter le prefetch complet** : test couplé au mécanisme, rouge au
  changement de router.
- **Compter les timeouts d'orchestration comme budgets** : commits bloqués sans
  changement de critère.
- **Budget à 3000 ms pour verdir `?fresh=1`** : ticket bloqué, #44 porte la
  suite.

## Notes

- Runs et mutation du 2026-11-05 : `docs/perf/navigation-runs-2026-11-05.md` et
  `docs/perf/navigation-red-2026-11-05.txt` ; la mutation ne vaut pas preuve
  rétroactive.
- Le correctif #44 (`?fresh=1`) sera test-first avec un vrai commit rouge.

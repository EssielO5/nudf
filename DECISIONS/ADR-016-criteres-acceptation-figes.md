```
Version      : 0.1
Auteur       : Propriétaire (décision), agent (rédaction)
Date         : 2026-11-05
Statut       : Proposé
Immuable     : Non (en attente d'acceptation propriétaire)
Source       : plan 2026-11-05-perf-navigation-web.md §13 (hors dépôt), revue passe 3
Complète     : ADR-010 (fraîcheur des menus), ADR-013 (pages force-dynamic)
```

# ADR-016 : Critères d'acceptation figés et budget de navigation

## Titre

**Un seuil, un budget ou un timeout d'acceptation ne change que par décision
propriétaire datée, citée au commit ; le budget de navigation se juge sur le
résultat utilisateur, pas sur le mécanisme de prefetch.**

## Contexte

La revue du ticket navigation a montré qu'un test rouge pouvait être verdi en
déplaçant son seuil (8000/3000 ms en session 3, sans décision dans le plan).
Les garde-fous ajoutés depuis (`AGENTS.md`, `CODING_STANDARDS.md`, hooks) rendent
l'écart visible, mais il manquait un registre repo des décisions et du périmètre
du budget. Le plan §13 reste le document propriétaire hors dépôt ; le dépôt a
besoin d'une source lisible et citable.

Le ticket navigation est bloqué sur le CTA de l'accueil `?fresh=1` : la liste
n'est pas prefetchée et paie un rendu RSC de 2 à 3 s, dépendant des stalls de
l'API locale. Le CTA d'en-tête, lui, tient le budget grâce à un prefetch complet.
Ces deux parcours ne doivent pas être confondus.

## Décision

### 1. Règle des critères figés

Aucun seuil, budget ou timeout d'acceptation ne change sans une décision
propriétaire datée, citée dans le commit sous la forme :

```text
Owner-decision: AAAA-MM-JJ plan §... | ADR-...
```

Le hook `commit-msg` vérifie la forme et la date ; la revue vérifie que la
décision citée existe et couvre le seuil. Un test rouge ne se verdit pas en
déplaçant son seuil : le ticket se déclare bloqué et un ticket de suite est
proposé.

### 2. Budget CTA : 1500 ms strict

- Le budget est **1500 ms strict**, clic vers page visible, sur build de
  production à chaud.
- Il couvre le CTA d'en-tête desktop et mobile, de `/fr` vers
  `/fr/restaurants`, avec marqueur conservé et aucune requête `document`.
- Le CTA `/fr/restaurants?fresh=1` est **hors de ce ticket** : il part dans le
  ticket API #44. Le ticket navigation reste **ouvert et bloqué** sur ce point.
- `?fresh=1` n'est **jamais prefetché** : la liste des menus à jour ne doit pas
  être servie depuis un cache de 5 minutes.

### 3. Prefetch complet : workaround mesuré

Le prefetch complet des deux CTA d'en-tête est conservé comme workaround du
temps de rendu de la liste. Il ne devient pas le critère d'acceptation.

- Coût : 1 render SSR et 1 appel API liste par page localisée où l'en-tête est
  rendu. Prefetch observé de 715 à 3605 ms selon les stalls API, jusqu'à 6172 ms
  en diagnostic.
- Fraîcheur : le prefetch complet d'une page `force-dynamic` peut servir une
  liste de 5 minutes. Le CTA `?fresh=1` n'est pas prefetché et reste dans le
  ticket API.
- Retrait : si le ticket API rend le prefetch inutile, il est retiré dans un
  commit dédié, sans changer le budget.

### 4. Test utilisateur, prefetch diagnostique

Le test asserte le résultat utilisateur : budget de 1500 ms, marqueur conservé,
aucune requête `document`. Le prefetch complet, `rscInFlightAtClick` et l'âge du
prefetch restent mesurés et loggés, jamais assertés.

La couverture actuelle est :

- clic immédiat après prefetch terminé ;
- clic 5 secondes après prefetch terminé, encore sous 1500 ms ;
- CTA mobile, viewport 390 x 844, sous 1500 ms.

Ne sont **pas couverts** : l'expiration du prefetch à 5 minutes et le clic
pendant le prefetch (1,2 à 12,9 s). Ces cas sont documentés, pas assertés.

### 5. Timeouts d'orchestration

Deux timeouts ne sont **pas** des budgets d'acceptation :

- `PREFETCH_TIMEOUT_MS = 20000` dans `navigation.spec.ts` : attente maximale du
  prefetch, pour qu'un prefetch absent échoue au lieu de bloquer le run ;
- `timeout: 60000` dans `playwright.config.ts` : timeout global Playwright.

Ils sont listés ici. Le hook de seuils ne les traite pas comme des critères ;
les timeouts d'assertion (`timeout: 15000` sur `toBeVisible` ou `toHaveURL`)
restent, eux, couverts par la règle du §1.

### 6. Registre

Le plan §13 est le document propriétaire, hors dépôt. Le présent ADR est le
registre repo : il cite les décisions, le périmètre et les preuves. Il est
**Proposé** ; le propriétaire seul le passe en **Accepté**.

## Conséquences

- **Positives** : le budget ne peut plus être déplacé silencieusement ; le
  périmètre `?fresh=1` est explicite ; le prefetch reste une optimisation
  mesurée, pas une promesse de test.
- **Négatives** : le workaround ajoute un render SSR et un appel API par page
  localisée ; le CTA `?fresh=1` reste lent jusqu'au ticket API #44.
- **Permanentes** : toute modification de seuil, budget ou timeout d'acceptation
  exige une décision propriétaire datée et citée. Le ticket navigation reste
  bloqué tant que #44 n'est pas livré.

## Alternatives rejetées

- **Prefetcher `?fresh=1`** : rejeté, la liste des menus à jour serait servie
  depuis un cache de 5 minutes.
- **Asserter le prefetch complet** : rejeté, le test deviendrait couplé au
  mécanisme et échouerait sur un changement de router sans régression
  utilisateur.
- **Traiter les timeouts d'orchestration comme des budgets** : rejeté, cela
  bloquerait des commits sans changement de critère d'acceptation.
- **Déplacer le budget à 3000 ms pour verdir le CTA `?fresh=1`** : rejeté, le
  ticket se déclare bloqué et le ticket API #44 porte la suite.

## Notes

- Les runs de la session 5 et le rejeu de la revue sont dans
  `docs/perf/navigation-runs-2026-11-05.md`.
- La preuve rouge historique n'existe pas. La mutation documentée du 2026-11-05
  (prefetch retiré temporairement des deux CTA, puis restauré) est dans
  `docs/perf/navigation-red-2026-11-05.txt` ; elle ne vaut pas preuve
  rétroactive du rouge de la session 1.
- Le prochain correctif, le ticket API #44 et le CTA `?fresh=1`, sera test-first
  avec un vrai commit rouge.

# Navigation web : runs et protocole du 2026-11-05

- Ticket : navigation interne lente, budget CTA 1500 ms strict.
- Branche : `russ_playground`.
- Build : production (`next build` + `next start`), API locale sur `:8000`.
- Décisions propriétaire : plan `2026-11-05-perf-navigation-web.md` §13
  (hors dépôt) et ADR-016 (registre repo).

## Protocole

1. Tuer tout occupant de `:3000` (serveur zombie interdit).
2. Depuis la racine : `pnpm --filter web build`.
3. Depuis `apps/web` : `pnpm --filter web start`.
4. Attendre le port `:3000`, puis lancer le fichier isolé :
   `PERF_BUDGET=1 pnpm exec playwright test e2e/navigation.spec.ts`.
5. Entre deux runs du budget : tuer le serveur, en démarrer un neuf, relancer.
   Le build n'est pas refait entre les trois runs.
6. API allumée (`docker compose up -d`). La purge `cache:clear` est faite une
   seule fois en `beforeAll`, avant le préchauffage, jamais entre le
   préchauffage et la mesure.
7. Suite complète, hors budget : `pnpm exec playwright test` depuis
   `apps/web`, serveur de production allumé.

Commandes utiles :

```powershell
# Build et serveur
pnpm --filter web build
pnpm --filter web start

# Budget, depuis apps/web, serveur neuf avant chaque run
$env:PERF_BUDGET="1"
pnpm exec playwright test e2e/navigation.spec.ts

# Suite complète
pnpm exec playwright test
```

## Session 5 : trois runs de référence

| Run | CTA `/fr` -> `/fr/restaurants` | Fiche carte -> fiche |
|---|---|---|
| 1 | 47 ms | 157 ms |
| 2 | 42 ms | 162 ms |
| 3 | 47 ms | 169 ms |

- CTA : prefetch exact 2 (dont l'auto-prefetch du lien « Tables »), âge 563 à
  578 ms, aucune requête RSC au clic, 0 octet JS, marqueur conservé, aucune
  requête document.
- Fiche : RSC 114 à 131 ms, 3 337 octets JS.
- Prefetch observé : 715 à 3 605 ms ; le diagnostic a vu 6 172 ms.
- Suite complète : 39 passés et 1 ignoré, 2,8 à 3,5 min ; navigation dans la
  suite : CTA 40 ms, fiche 293 ms.

## Rejeu de la revue passe 3

Même protocole, serveur neuf avant chaque run.

| Run | CTA | Fiche |
|---|---|---|
| 1 | 69 ms | 924 ms |
| 2 | 59 ms | 334 ms |
| 3 | 49 ms | 203 ms |

Sur les six runs de référence (session 5 et rejeu) : CTA 42 à 69 ms, fiche 157
à 924 ms, 3/3 sous 1500 ms pour chaque série. Les 52/46/48 ms du diagnostic ne
sont pas des runs finaux et ne sont pas cités comme tels.

## Passe 3 : tests différé et mobile ajoutés

Trois runs après ajout du clic différé de 5 s, du CTA mobile 390 x 844 et du
`test.fixme` `?fresh=1`. Même build, serveur neuf avant chaque run.

| Run | CTA immédiat | CTA différé 5 s | CTA mobile 390 x 844 | Fiche |
|---|---|---|---|---|
| 1 | 49 ms | 63 ms | 60 ms | 217 ms |
| 2 | 36 ms | 70 ms | 53 ms | 155 ms |
| 3 | 46 ms | 38 ms | 50 ms | 176 ms |

- Tous les clics sont sous 1500 ms.
- Prefetch exact : 2 sur le CTA desktop (CTA et lien « Tables »), 1 sur le CTA
  mobile (le lien « Tables » est masqué).
- Prefetch terminé entre 717 et 9 016 ms selon les stalls API ; le run 1 a
  observé 9 016 ms. Le clic mesuré reste indépendant de cette variance tant
  qu'il a lieu moins de 5 minutes après un prefetch complet terminé.
- Suite complète après ajout : 41 passés et 2 ignorés, 2,8 à 2,9 min. Les deux
  ignorés sont la pagination fraîcheur et le `test.fixme` `?fresh=1`
  (ticket API #44). État de ce run : `?fresh=1` est actif depuis #44.

## Limites de la mesure

- Le prefetch complet est mesuré et loggé, pas asserté. Le budget porte sur le
  résultat utilisateur : marqueur conservé, aucune requête document, clic vers
  visible sous 1500 ms.
- Ne sont pas couverts : l'expiration du prefetch à 5 minutes et le clic
  pendant le prefetch (1,2 à 12,9 s). Le ticket API #44 porte la suite.
- Le CTA `/fr/restaurants?fresh=1` n'est pas prefetché et n'était budgété
  qu'après #44. Depuis #44, livré, le test est actif (plus de `test.fixme`)
  et tient le budget : 343, 339, 343 ms sur 3 runs, 3/3 sous 1500 ms
  (`docs/perf/api-bench-2026-11-06.md`).
- La preuve rouge historique n'existe pas. La mutation documentée (prefetch
  retiré temporairement des deux CTA, puis restauré) est dans
  `docs/perf/navigation-red-2026-11-05.txt` ; elle ne vaut pas preuve
  rétroactive du rouge de la session 1.

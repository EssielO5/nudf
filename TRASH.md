# TRASH - registre des résidus du dépôt et de la machine

> Dernière mise à jour : **2026-11-22**
> But : garder une trace des installations hors code, des fichiers générés ou laissés de côté, et des nettoyages du dépôt, avec la commande de suppression ou la justification. Cocher / supprimer la ligne quand c'est fait.

## Sommaire

- **Dépôt** : nettoyage #51, inventaire, caches locaux.
- **Machine** : installations Impeccable, caches npm, fichiers temporaires, services.
- **Décisions** : éléments non installés, photos et crédits.

## Légende

- 🟢 **À garder** : utile au projet, mais à savoir où il est.
- 🟠 **À décider** : garder pour la session en cours, supprimer ensuite.
- 🔴 **Supprimable** : plus utilisé, peut partir sans casser le projet.

## Nettoyage du dépôt (#51, 2026-11-22)

| Élément | État | Justification |
|---|---|---|
| `apps/api/public/favicon.ico` | Supprimé | Fichier vide (0 octet) du squelette Laravel, aucune référence, API pure JSON sans HTML. |
| `apps/api/tests/Unit/ExampleTest.php` | Supprimé | Test factice `assertTrue(true)`, sans contrat ni valeur. Le dossier `tests/Unit` reste suivi par un `.gitkeep` et la suite `Unit` reste branchée dans `phpunit.xml`. |
| `apps/web/src/stores/use-ui-store.ts` | Supprimé | Store Zustand jamais importé : ni sidebar ni thème dans l'interface. La dépendance reste prévue par ADR-003. |
| `apps/api/tests/Feature/ExampleTest.php` | Renommé | Devenu `RootEndpointTest.php` : la sonde `/` est conservée avec un nom et des assertions explicites. |
| `apps/api/.gitattributes` | Nettoyé | Références `export-ignore` vers des fichiers absents retirées. |
| `.gitignore` | Nettoyé | Doublons retirés ; les motifs des artefacts générés restent couverts. |
| `.github/workflows/ci.yml` | Corrigé | Commentaire aligné sur le déclenchement manuel `workflow_dispatch`. |
| `apps/api/README.md`, `apps/web/README.md`, `packages/README.md` | Corrigés | Affirmations obsolètes retirées (12 modèles, Policies, `schema-v1.sql`, icônes PWA manquantes, génération des types). |
| `analyse_russ_v1.md`, `plan_test.md` | Reclassés | Statut historique explicite ; le §1 de l'audit est soldé. |

### Inventaire vérifié

- 309 fichiers suivis au 2026-11-22 (297 au terme du seul nettoyage #51,
  296 avant le `.gitkeep` de `tests/Unit`). Les lots suivants ajoutent leurs
  propres fichiers.
- 27 ADR, 22 migrations, 11 fichiers `docs/`, 3 hooks Git.
- 13 photos de démonstration + `CREDITS.md`, 2 icônes PWA et `src/app/icon.svg`
  (convention Next.js) : aucune image orpheline.
- 13 fichiers dans `scripts/` (8 outils, 4 tests, 1 lib) tous appelés par
  `package.json`, `check-ci.mjs`, les hooks ou les tests : aucun script mort.
- Doublons : `.gitignore` uniquement (nettoyé). Les deux `.php-version` (racine
  et `apps/api`) ont des portées distinctes documentées et sont conservés.
- Dépendance `zustand` : conservée par ADR-003 alors que son store a été
  supprimé. Aucun consommateur actuel ; à rebrancher ou retirer par ADR lors
  du state global du back-office.

Conservé en plus : les preuves `docs/perf/`, les recherches `docs/research/`,
`apps/api/public/robots.txt` (ressource publiquement servie) et les factories
des tables dormantes (cohérence avec les migrations de roadmap).

## Caches locaux du dépôt (régénérés, ignorés)

| État | Élément | Chemin | Taille | Note |
|---|---|---|---|---|
| 🟢 | Cache Turbo | `.turbo/` | ~13 Mo | Régénéré par Turbo ; supprimable sans risque. |
| 🟢 | Trace Playwright | `test-results/` | ~45 o | `.last-run.json`, régénéré à chaque run. |
| 🟢 | Service worker PWA | `apps/web/public/sw.js`, `workbox-*.js` | ~33 Ko | Générés par le build ; ignorés par `apps/web/.gitignore`. |
| 🟢 | Vues compilées | `apps/api/storage/framework/views/*.php` | variable | Purge : `php artisan view:clear`. |

## Politique de résidus (souhait du propriétaire, 2026-10-31)

- **Utilisé souvent** (Impeccable, Playwright/E2E) → **on garde l'installation**, pas de réinstallation à chaque session.
- **Utilisé une fois, lourd, ou rare** → on allège au fur et à mesure ; supprimer est toujours retéléchargeable en quelques secondes.
- Suppression immédiate d'un truc en cours d'usage : jamais. Le registre ci-dessous dit ce qui est quoi.

## Installations liées à Impeccable

| État | Élément | Chemin | Taille | Pourquoi / suppression |
|---|---|---|---|---|
| 🟢 | Skill Impeccable (projet) | `.opencode/skills/impeccable/` | ~21,6 Mo | Outil de design local. **Gitignoré.** Supprimer : `Remove-Item -Recurse -Force .opencode/skills/impeccable`. Réinstaller : `npx impeccable install --providers=opencode --scope=project --no-hooks -y`. |
| 🟢 | Commande Impeccable | `.opencode/commands/impeccable.md` | ~quelques Ko | Point d'entrée `/impeccable`. Peut rester versionné. |
| 🟢 | Contexte produit | `apps/web/PRODUCT.md` | ~4 Ko | Brief durable du front. À garder et à corriger, pas à supprimer. |
| 🟠 | État Impeccable | `.impeccable/` (à créer par `init`) | variable | Certains fichiers sont utiles (`config.json`, `design.json`, `surfaces/`, `critique/`), le reste est du cache. À trier après `init`. |
| 🔴 | Binaire global Impeccable | `~/.impeccable/bin/` | - | **Absent** sur cette machine : l'installeur a posé le binaire dans `.opencode/`. Si un jour il apparaît, supprimer le dossier. |

## Caches npm / npx (globaux, réutilisables)

État après allègement du 2026-10-31 : **~298 Mo libérés** (cache AI-SDK 290 Mo, 2 caches du ticket `skills` supprimés - tout cela était retéléchargeable en secondes).

| État | Élément | Chemin | Taille | Pourquoi on garde / suppression |
|---|---|---|---|---|
| 🟢 | Cache npx Playwright (`9a46e323c0326ddf`) | `C:\Users\Russell\AppData\Local\npm-cache\_npx\9a46e323c0326ddf` | ~17,7 Mo | **Utilisé à chaque run E2E.** Les tests l'appellent via `NODE_PATH=C:\Users\Russell\AppData\Local\npm-cache\_npx\9a46e323c0326ddf\node_modules`. Ne pas supprimer. |
| 🟢 | Cache npx Impeccable (`1a4eb60c8f6b0f89`) | `...\_npx\1a4eb60c8f6b0f89` | ~19,6 Mo | Sert à `impeccable detect / update / check`. Gardé tant que le design évolue. |
| 🟠 | Cache npx non identifié (`1722e863ebfd623b`, @formatjs / @opentelemetry…) | `...\_npx\1722e863ebfd623b` | ~134,6 Mo | Probablement un CLI tenté dans une session passée. **À tester** : supprimer, et si rien ne casse dans la semaine, on assumera. |

## Fichiers temporaires de travail

| État | Élément | Chemin | Taille | Note |
|---|---|---|---|---|
| 🔴 | Preuves Lighthouse | `C:\Users\Russell\AppData\Local\Temp\opencode\lh-maquis-home2.json`, `lh-maquis-detail3.json` | - | **Absentes le 2026-11-22** (fichiers temporaires nettoyés) ; les scores restent consignés dans le `CHANGELOG.md` et ADR-014. |
| 🟢 | Preuves du site MAQUIS | `C:\Users\Russell\AppData\Local\Temp\opencode\maquis-shots\*.png` + script `maquis-shots.js` | ~3 Mo | Captures avant/après possibles ; le script est réutilisable pour la prochaine passe design. |
| 🟠 | « Avant » MAQUIS | `...\opencode\nud-*.png` | ~1 Mo | État du site avant le lot MAQUIS. Utile pour la comparaison, supprimables ensuite. |
| 🟠 | Prototypes des 3 directions | `...\opencode\design-lab\` | ~12 Mo | ZEM / FRAÎCHEUR / MAQUIS. Gardées tant que le design peut évoluer. |
| 🔴 | Impeccable JSON obsolètes | `...\opencode\impeccable-*.json` | - | **Supprimés le 31/10/2026.** |

## Services locaux

| État | Élément | Commande | Note |
|---|---|---|---|
| 🟢 | Conteneurs Docker (Postgres, Redis, Mailhog, API) | `docker compose down` | Arrêt sans perte de données. |
| 🔴 | Volumes Docker | `docker compose down -v` | **Détruit la base** (12 restos, données de test). À ne faire que pour repartir à zéro. |
| 🟢 | Serveur Next.js | process `next start` sur `:3000` | Arrêt : tuer le processus qui écoute sur `:3000`. |

## Non installé (décision : ne pas installer pour l'instant)

- **Chrome DevTools MCP** : zappé (tu n'as que Edge ; l'outil est officiellement Chrome-only).
- **Figma MCP** : zappé (pas de maquette Figma).
- **`frontend-design`**, **`ui-ux-pro-max`**, **`web-design-guidelines`** : non installés ; Impeccable couvre le besoin.
- **AccessLint** : plus tard, quand le site sera stable.

## Photos / crédits

| État | Élément | Chemin | Poids | Note |
|---|---|---|---|---|
| 🟠 | Photos de démonstration (13 fichiers) | `apps/web/public/images/` | ~3,4 Mo | Unsplash, licence libre. **À remplacer par les vraies photos** avant production. Crédits : `apps/web/public/images/CREDITS.md`. |
| 🟢 | Héros Maquis | `apps/web/public/images/maquis-hero.jpg` | ~483 Ko | Photo d'ambiance du hero. |

Aucune photo réelle de restaurateur pour l'instant. Les images sont dans le
front (`apps/web/public/`), jamais dans l'API, et ne changent pas le contrat.

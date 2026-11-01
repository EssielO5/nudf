# TRASH - résidus et outils installés sur la machine

> Dernière mise à jour : **2026-10-31**
> But : garder une trace de tout ce qui a été installé ou laissé hors du code applicatif, avec la commande de suppression. Cocher / supprimer la ligne quand c'est fait.

## Légende

- 🟢 **À garder** : utile au projet, mais à savoir où il est.
- 🟠 **À décider** : garder pour la session en cours, supprimer ensuite.
- 🔴 **Supprimable** : plus utilisé, peut partir sans casser le projet.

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
| 🟢 | Preuves Lighthouse | `C:\Users\Russell\AppData\Local\Temp\opencode\lh-maquis-home2.json`, `lh-maquis-detail3.json` | ~1,2 Mo | Preuves des scores du lot MAQUIS. Supprimables une fois scrappées pour grill-with-docs. |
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

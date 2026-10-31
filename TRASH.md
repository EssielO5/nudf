# TRASH — résidus et outils installés sur la machine

> Dernière mise à jour : **2026-10-31**
> But : garder une trace de tout ce qui a été installé ou laissé hors du code applicatif, avec la commande de suppression. Cocher / supprimer la ligne quand c'est fait.

## Légende

- 🟢 **À garder** : utile au projet, mais à savoir où il est.
- 🟠 **À décider** : garder pour la session en cours, supprimer ensuite.
- 🔴 **Supprimable** : plus utilisé, peut partir sans casser le projet.

## Installations liées à Impeccable

| État | Élément | Chemin | Taille | Pourquoi / suppression |
|---|---|---|---|---|
| 🟢 | Skill Impeccable (projet) | `.opencode/skills/impeccable/` | ~21,6 Mo | Outil de design local. **Gitignoré.** Supprimer : `Remove-Item -Recurse -Force .opencode/skills/impeccable`. Réinstaller : `npx impeccable install --providers=opencode --scope=project --no-hooks -y`. |
| 🟢 | Commande Impeccable | `.opencode/commands/impeccable.md` | ~quelques Ko | Point d'entrée `/impeccable`. Peut rester versionné. |
| 🟢 | Contexte produit | `apps/web/PRODUCT.md` | ~4 Ko | Brief durable du front. À garder et à corriger, pas à supprimer. |
| 🟠 | État Impeccable | `.impeccable/` (à créer par `init`) | variable | Certains fichiers sont utiles (`config.json`, `design.json`, `surfaces/`, `critique/`), le reste est du cache. À trier après `init`. |
| 🔴 | Binaire global Impeccable | `~/.impeccable/bin/` | — | **Absent** sur cette machine : l'installeur a posé le binaire dans `.opencode/`. Si un jour il apparaît, supprimer le dossier. |

## Caches npm / npx (globaux, réutilisables)

Ces dossiers ne sont pas des dépendances du projet : ce sont des caches `npx`. Les supprimer ne casse rien, ils seront retéléchargés au prochain usage.

| État | Élément | Chemin | Taille | Suppression |
|---|---|---|---|---|
| 🔴 | Cache npx `148524a34044d269` | `C:\Users\Russell\AppData\Local\npm-cache\_npx\148524a34044d269` | ~290 Mo | `Remove-Item -Recurse -Force "..."` |
| 🔴 | Cache npx `1a4eb60c8f6b0f89` | `...\_npx\1a4eb60c8f6b0f89` | ~19,6 Mo | idem |
| 🔴 | Cache npx `5606f1555d02ef53` | `...\_npx\5606f1555d02ef53` | ~4,1 Mo | idem |
| 🔴 | Cache npx `9a46e323c0326ddf` (Playwright) | `...\_npx\9a46e323c0326ddf` | ~17,7 Mo | idem ; sera retéléchargé pour les E2E |
| 🔴 | Cache npx `ac0ed6aa23b37c1e` | `...\_npx\ac0ed6aa23b37c1e` | ~4,1 Mo | idem |

Pour tout nettoyer d'un coup : `npm cache clean --force` (supprime **tous** les caches npm, pas seulement ces dossiers).

## Fichiers temporaires de travail

| État | Élément | Chemin | Taille | Note |
|---|---|---|---|---|
| 🟠 | Captures du site | `C:\Users\Russell\AppData\Local\Temp\opencode\nud-*.png` | ~1 Mo | Utiles pour comparer les variantes ; supprimables ensuite. |
| 🟠 | Script de captures | `C:\Users\Russell\AppData\Local\Temp\opencode\shots.js` | ~2 Ko | Jetable. |
| 🔴 | Anciens smokes / audits | `C:\Users\Russell\AppData\Local\Temp\opencode\` (`lh_*.json`, `pnpm_audit*`, `smoke.json`, etc.) | — | À supprimer s'ils existent encore. |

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

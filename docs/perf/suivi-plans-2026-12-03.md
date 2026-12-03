# Suivi #87 : E2E plans et Lighthouse mobile

Le ticket #87 ne modifie aucun code web (trigger SQL et tests API). Mesures
rejouées sur le build de production servi sur `:3000`, API Docker sur `:8000`.

## E2E

`pnpm exec playwright test e2e/plans.spec.ts` : 1 test vert. Un premier passage
a échoué à la connexion (état de quota ou de cache), puis est passé après
`php artisan cache:clear`.

## Lighthouse mobile

Lighthouse 13.5.0, profil mobile par défaut, locale `fr-FR`, fiche
`le-palais-beninois`. Edge headless n'a pas démarré sur ce poste (port de debug
introuvable) : mesure faite avec Chrome headless, donc non strictement
comparable aux mesures Edge précédentes.

| Run | Performance | LCP |
|---|---|---|
| 1 | 89 | 3,5 s |
| 2 | 90 | 3,4 s |
| 3 | 89 | 3,5 s |

Accessibilité 100, bonnes pratiques 100, SEO 100, CLS 0, TBT 30 ms (run 1).

Le score performance oscille à 89-90 pour un seuil de 90 (ADR-014). Le seuil
n'est pas modifié. Comme aucun code web n'a changé, l'écart tient
vraisemblablement au navigateur de mesure : à confirmer avec Edge par le
propriétaire avant d'en conclure quoi que ce soit.

## Rejeu sous Edge (2026-12-03)

Edge 158 lancé à la main avec `--remote-debugging-port=9333`, puis Lighthouse
13.5.0 avec `--port=9333` (le lancement automatique de Lighthouse échoue sur ce
poste). Même fiche, build de production, profil mobile : performance 97, 98 et
97, LCP 2,4 s, TBT 20 à 50 ms. Le seuil de 90 est tenu ; l'écart 89-90 venait du
navigateur de mesure (Chrome), pas du code.

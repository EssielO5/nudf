# apps/web - Frontend Nùdutin

Frontend Next.js 15.5 (App Router) de la plateforme **Nùdutin** (découverte géolocalisée de restaurants, consultation de menus, commande en ligne, vitrine restaurateur, analytics).

> **Source de vérité :** [ADR-015](../../DECISIONS/ADR-015-supersede-003-next-15.md) (supersède ADR-003 §Frontend) - Next.js 15.5 + React 19 + TypeScript strict + Tailwind + shadcn/ui + TanStack Query + Zustand + Zod 4 + next-intl 4 + next-pwa.

---

## Pré-requis

| Outil | Version | Vérification |
|---|---|---|
| Node | 20 LTS (imposé par ADR-006 §7, conservé au lot 0-D ; écart local 24.18.0 accepté) | `node -v` |
| pnpm | 9+ | `pnpm -v` |
| Docker / Compose | dernière | `docker compose version` |

L'environnement local (PostGIS, Redis, mailhog) est fourni par le `docker-compose.yml` à la racine du monorepo.

---

## Stack

- **Next.js 15.5** (App Router, RSC)
- **React 19**
- **TypeScript** strict + `noUncheckedIndexedAccess`
- **Tailwind CSS 3.4** + **shadcn/ui** (composants Radix + cva)
- **TanStack Query 5** (fetching / cache serveur)
- **Zustand 5** (state global léger)
- **Zod 4** (validation runtime, schémas partagés avec `@nudf/shared-types`)
- **next-intl 4** (i18n - français par défaut, anglais)
- **next-pwa** (PWA installable - `@ducanh2912/next-pwa`)

---

## Démarrage rapide

```bash
# 1. Depuis la racine du monorepo : installer toutes les dépendances
pnpm install

# 2. Variables d'environnement
cp apps/web/.env.example apps/web/.env.local

# 3. Démarrer le serveur de dev (http://localhost:3000)
pnpm --filter web dev
```

L'application est servie avec routing i18n :
- `http://localhost:3000/` → redirection vers la locale par défaut (`/fr`)
- `http://localhost:3000/fr` → français
- `http://localhost:3000/en` → anglais

---

## Scripts

| Script | Effet |
|---|---|
| `pnpm --filter web dev` | Démarre le serveur de développement Next.js (port 3000) |
| `pnpm --filter web build` | Build de production (`.next/`) |
| `pnpm --filter web start` | Sert le build de production |
| `pnpm --filter web lint` | ESLint (config `next/core-web-vitals` + `next/typescript`) |
| `pnpm --filter web typecheck` | `tsc --noEmit` |

Via Turborepo depuis la racine (`turbo` installé au lot 0-B) :
```bash
pnpm build --filter=web
```

---

## Arborescence

```
apps/web/
├── src/
│   ├── app/
│   │   └── [locale]/           # routing next-intl (locale segment)
│   │       ├── layout.tsx      # layout racine (html lang, providers, metadata)
│   │       └── page.tsx        # home
│   ├── components/
│   │   ├── ui/
│   │   │   └── button.tsx      # premier composant shadcn/ui
│   │   └── providers.tsx       # wrapper client (TanStack Query)
│   ├── i18n/
│   │   └── request.ts          # config next-intl (locales fr/en, default fr)
│   ├── lib/
│   │   ├── utils.ts            # cn() - clsx + tailwind-merge
│   │   └── query-client.ts     # instance TanStack Query partagée
│   └── middleware.ts           # middleware next-intl (détection locale)
├── messages/
│   ├── fr.json                 # traductions françaises
│   └── en.json                 # traductions anglaises
├── public/
│   ├── icon-192.png            # icône PWA
│   ├── icon-512.png            # icône PWA
│   └── images/                 # photos de démonstration + crédits
├── components.json             # config shadcn/ui CLI
├── next.config.mjs             # PWA + i18n wiring
├── tailwind.config.ts          # palette shadcn/ui (CSS vars HSL)
├── postcss.config.mjs
├── tsconfig.json
└── .env.example
```

---

## PWA

La PWA est gérée par `@ducanh2912/next-pwa` (wrapper App Router du projet original). En build de production :
- `public/sw.js` est généré automatiquement (ignoré par `.gitignore`)
- `manifest.webmanifest` est servi depuis `src/app/manifest.ts`
- **Icônes fournies :** `icon-192.png` et `icon-512.png` sont présentes dans `public/` et référencées par le manifest.

---

## Accueil (direction carnet de quartier)

L'accueil de `src/app/[locale]/page.tsx` porte la promesse de fraîcheur. Il est
rendu à la demande (`force-dynamic`) et lit l'API à chaque visite, sans appel
pendant `next build`.

- **Hero MAQUIS** : photo `maquis-hero.jpg`, recherche par ville et
  géolocalisation, compteur de menus vérifiés.
- **Carte « À la une »** : papier crème, photo de démonstration, ticket de menu
  à filets pointillés et tampon de vérification circulaire
  (`data-testid="featured-stamp"`). Le tampon est la preuve de vérification
  indépendante d'ADR-010 (badge « Établissement vérifié ») : il affiche l'âge
  réel du menu sans borne haute, alors que la pastille de fraîcheur de la liste
  garde les seuils 7/30 jours. La vedette vient de `fresh=1` et son menu
  de l'endpoint existant ; aucun plat indisponible n'est affiché.
- **Preuve en 3 temps** : composition asymétrique, grande photo de
  démonstration légendée, numéros 01/02/03 et accent mangue. Les preuves
  reprennent la vedette quand elle existe ; sans API, la copie reste générique
  et honnête.

Mouvement et accessibilité :

- révélation CSS à l'entrée dans le viewport (`[data-reveal]`), sans
  JavaScript, via `animation-timeline: view()` ; sans support, le contenu
  reste visible ;
- `prefers-reduced-motion: reduce` supprime la révélation et le défilement
  doux ; `@media print` force le contenu visible ;
- cibles tactiles de 44 px minimum, focus visible, textes alternatifs
  honnêtes (les photos de démo sont annoncées comme telles) ;
- aucun débordement horizontal à 360 px.

Les photos restent des démos Unsplash, créditées dans
`public/images/CREDITS.md`. Aucune nouvelle palette, aucune nouvelle
typographie, aucun carrousel, aucune vidéo.

Vérification locale (API et web démarrés) :

```bash
cd apps/web
pnpm exec playwright test           # E2E sur l'application et l'API réelles
pnpm exec vitest run                # unités hors navigateur
pnpm exec tsc --noEmit && pnpm exec next lint
# Lighthouse mobile, seuil 90 sur les 4 catégories (Edge via CHROME_PATH)
npx -y lighthouse@13.5.0 http://localhost:3000/fr --locale=fr-FR --output=json --quiet --chrome-flags="--headless=new --no-sandbox"
# Mêmes seuils sur la liste et la fiche ; écran restaurateur : voir ADR-014
npx -y lighthouse@13.5.0 http://localhost:3000/fr/restaurants --locale=fr-FR --output=json --quiet --chrome-flags="--headless=new --no-sandbox"
```

---

## Liste et fiches : variantes (#50)

Chaque restaurant de démonstration porte deux champs lus depuis l'API :
`card_variant` (`standard`, `featured`, `compact`) et `menu_variant`
(`sections`, `columns`, `accordion`). Le seeder les assigne de façon
déterministe ; aucun choix n'est exposé au visiteur ni au restaurateur.

- **Cartes** : `src/components/restaurant-cards/` mappe la variante vers un
  composant serveur. `standard` reprend la carte historique, `featured` occupe
  deux colonnes et met la description réelle en avant, `compact` propose une
  ligne dense avec vignette. La page de liste importe le dispatcher
  `RestaurantCard` depuis ce module.
- **Menus** : `src/components/menu/` mappe la variante vers un rendu. Les
  sections et les deux colonnes partagent l'accès rapide aux catégories ;
  l'accordéon utilise des `<details>` natifs, donc clavier et état sans
  JavaScript client.
- **Performance** : aucune variante n'ajoute de requête, d'image ou de poids
  client. `priority` reste réservé aux trois premières cartes, y compris quand
  une carte mise en avant occupe deux colonnes.
- **Sécurité** : les noms, descriptions et ingrédients sont rendus comme du
  texte par React. Les photos viennent du mapping local
  `restaurant-images.ts`, jamais d'une URL fournie par l'API.
- **Tests** : `e2e/restaurant-variants.spec.ts` couvre chaque variante, le
  clavier, le mobile à 360 px, une balise HTML échappée et un contenu long.

---

## Écran restaurateur

`src/app/[locale]/r/[slug]/page.tsx` ouvre l'espace du Restaurateur depuis le
lien magique signé (`restaurant:link` produit
`/fr/r/{slug}?expires=...&signature=...`). La page transmet la signature à
`GET /api/v1/r/{slug}` : cette lecture ne touche jamais `views_count`, puis
affiche les deux compteurs, la fraîcheur, les catégories et les plats réels.
Les écritures utilisent uniquement les URLs signées renvoyées par la lecture :

- confirmation du menu : `POST` de `verify_url` ;
- disponibilité : `PATCH` du `toggle_url` de chaque plat ;
- lien invalide ou expiré : état d'erreur sans donnée du restaurant ;
- aucun cache de route, `noindex` et `no-referrer`.

E2E : `e2e/restaurateur.spec.ts` (7 scénarios) génère un vrai lien via
`docker compose exec -T api php artisan restaurant:link`, puis couvre l'écran,
la confirmation, le toggle, l'échec de toggle, le lien expiré, le lien invalide
et le mobile 360 px (aucun débordement horizontal, cibles de 44 px minimum,
focus visible).

Lighthouse mobile de l'écran (lien signé réel) : performance 96,
accessibilité 100, bonnes pratiques 100. SEO 60, uniquement parce que la page
est `noindex` par exigence (espace privé non indexé) : seul l'audit
`is-crawlable` échoue, ce qui est le comportement voulu (ADR-014).

---

## Conventions

- **TypeScript strict** : `noUncheckedIndexedAccess` activé - accès à un index d'array retourne `T | undefined` et doit être narrowé.
- **Composants** : préfixer les composants shadcn/ui par `ui/` (`@/components/ui/button`), les composants applicatifs directement dans `@/components/`.
- **i18n** : tout texte visible **doit** passer par `useTranslations` / `getTranslations`. Aucune string en dur dans le JSX.
- **State global** : Zustand pour le state transverse (UI, session). TanStack Query pour le state serveur (cache, fetching). Ne pas dupliquer.
- **Validation** : Zod pour les payloads API et les formulaires. Schémas exportés depuis `@/lib/schemas/`.

---

## Liens utiles

- [ARCHITECTURE.md](../../ARCHITECTURE.md) - Vue d'ensemble
- [ADR-003 - Stack technique](../../DECISIONS/ADR-003-stack-technique.md)
- [ADR-006 - Monorepo & CI/CD](../../DECISIONS/ADR-006-monorepo-cicd.md)
- [Next.js App Router](https://nextjs.org/docs/app)
- [next-intl docs](https://next-intl-docs.vercel.app/)
- [shadcn/ui](https://ui.shadcn.com/)
# ARCHITECTURE

> Vue technique du projet `nudf`. Ce document **vit en miroir** des ADR Acceptés.
> En cas de divergence, **l'ADR prime**. Modifié au fil des lots (entrée CHANGELOG à chaque fois).
>
> **État au 2026-11-22** : le MVP local est tagué `v0.4.0-mvp-local`. Le
> chantier **MVP transactionnel** (ADR-017 à ADR-022) ajoute les comptes, le
> back-office, le panier, la commande, le paiement et l'observabilité. Aucun
> déploiement n'est engagé. Les sections ci-dessous décrivent la cible, pas
> encore l'état livré.

---

## 1. Vue d'ensemble (cible)

```
Utilisateur (mobile/PWA)               Restaurateur (mobile/PWA)               Admin (web)
        │                                       │                              │
        ▼                                       ▼                              ▼
┌────────────────────────────────────────────────────────────────────────────────────┐
│                             Vercel - apps/web (Next.js 15.5)                       │
│   App Router · TanStack Query · Zustand · Zod · next-intl · next-pwa · shadcn/ui   │
└────────────────────────────────────────────────────────────────────────────────────┘
        │                       │                                │
        │ HTTPS / Bearer        │ HTTPS / Bearer + rôle          │
        ▼                       ▼                                ▼
┌────────────────────────────────────────────────────────────────────────────────────┐
│                         Render - apps/api (Laravel 12)                             │
│   Sanctum · Spatie Permission · Spatie QueryBuilder · Pusher · FedaPay · Sentry    │
└────────────────────────────────────────────────────────────────────────────────────┘
        │                       │                                │
        ▼                       ▼                                ▼
┌─────────────────┐   ┌─────────────────────────┐   ┌────────────────────────────────┐
│  PostgreSQL 16  │   │  Redis (cache/session/  │   │  Pusher Channels (messagerie   │
│  + PostGIS      │   │  queues)                │   │  temps réel, notifications)    │
│  Render managé  │   │  Render managé          │   │  Cluster `eu`                  │
└─────────────────┘   └─────────────────────────┘   └────────────────────────────────┘
                                 │
                                 ▼
                     ┌─────────────────────────┐
                     │  Cloudinary (images     │
                     │  plats, logos, photos)  │
                     └─────────────────────────┘
```

Dev local : `docker-compose.yml` (postgres+PostGIS, redis, mailhog) - cf. `README.md`.

Photos restaurant et plats (ticket #63) : le MVP local stocke les fichiers sur le
disque privé `media` (`storage/app/private/media`, configurable par
`MEDIA_DISK`), jamais sous `public/`, et les sert par une URL signée
`/api/v1/media/{uuid}/{fichier}`. Cloudinary reste la cible de déploiement
(ADR-003), à brancher au lot de mise en service ; les URLs signées ne changent
pas de contrat.

**Sources de vérité :** ADR-003 (stack) · ADR-015 (frontend Next 15.5, React 19, next-intl 4) · ADR-004 (données) · ADR-005 (API) · ADR-006 (monorepo+CI/CD) · ADR-007/007a/007b (sécurité) · ADR-008 (PHP 8.4) · ADR-017 à ADR-022 (chantier transactionnel, paiements, abonnement, observabilité, sécurité).

Le chantier transactionnel ajoute des commandes, des paiements FedaPay et un
back-office restaurateur. Il ne déploie **aucune flotte de livraison** : le
retrait et la livraison gérée par le restaurant sont les deux modes. La
plateforme reste sans commission sur les commandes (ADR-011, ADR-019).

---

## 2. Contraintes non négociables

- **Documentation** : toute PR qui change un comportement met à jour la doc associée
  (`README.md` / `ARCHITECTURE.md` / annexes) + entrée `CHANGELOG.md`.
- **Traçabilité** : toute décision d'architecture (langage, framework, BDD, protocole,
  déploiement, sécu, perf) crée un **ADR** dans `DECISIONS/` - immuables, revirement =
  nouvel ADR `*-supersede-*`.
- **Interopérabilité** : Markdown brut, diagrammes en texte, formats ouverts - aucune
  dépendance à un outil d'agent particulier.
- **Reproductibilité** : reconstruction complète depuis un clone via `README.md` (validée lot 0-C).
- **Sécurité** : aucun secret commité ; dépendances épinglées ; vulnérabilités suivies
  en Issues GitHub (lot 0-E).

---

## 3. Architecture cible

- **3.1 Données** - ADR-004 (12 tables métier, PostGIS, JSONB) ; source unique : §5.
- **3.2 API** - ADR-005 (REST, Sanctum, `/api/v1/…`, pagination, erreurs) ; contrat : `docs/annexes/`.
- **3.3 Sécurité** - ADR-007 (parent) · ADR-007a (auth, mots de passe argon2id, sessions, CSP, HSTS) · ADR-007b (chiffrement, secrets, audit, backups).
- **3.4 Déploiement** - ADR-006 (Vercel + Render + Postgres/Redis managés + Cloudinary + Pusher). **Aucun déploiement au 2026-11-22** : le développement reste local, le choix d'hébergement est reporté au lot de mise en service. Cible de coût pour un pilote : Vercel Hobby + Render Hobby, environ 13 $ par mois. Voir `docs/research/2026-11-20-paiements-hebergement-monitoring.md`.

---

## 4. Données et évolution

**Source unique de vérité : `apps/api/database/migrations/`** (jamais `migrate:fresh`,
jamais de pré-remplissage de `migrations` - lot 0-C). `docs/annexes/schema-v1.sql`
a été supprimé au lot 0-C après validation : les migrations sont la seule vérité.

| Tables | Statut | Lots |
|---|---|---|
| `users`, `restaurants`, `categories`, `dishes` (+ infra auth : tokens, permissions, media, activity) | **Actives** - MVP local livré et tagué `v0.4.0-mvp-local` | Phase 1 et 2 |
| `orders`, `order_items`, `payments`, `payment_events`, `refunds`, `settlements`, `plans`, `subscriptions`, `audit_events`, `error_events`, `order_status_events` | **Actives du chantier transactionnel** - migrations additives, modèles et Policies à écrire | ADR-017 à ADR-022 |
| `analytics_events`, `restaurant_daily_stats` | **Actives** - journal d'analyse append-only et agrégats quotidiens par restaurant (ticket #48) | Lot 1, socle |
| `reviews`, `favorites`, `conversations`, `messages`, `payment_gateways` | **Dormantes** - migrations conservées comme contrat de roadmap | Après le pilote |

Règles d'évolution (rappel `CLAUDE.md`) : migrations **additives uniquement** ·
index sur chaque FK · `timestamps` + soft delete partout · montants en centimes ·
géoloc utilisateur jamais persistée (ADR-002) · tout changement structurel = nouvel ADR.
Types et schémas Zod de `packages/shared-types` synchronisés manuellement avec
le contrat API v1 ; génération automatique prévue (une seule vérité de contrat).

Règles commandes et paiements : prix et total recalculés côté serveur ·
instantané du nom et du prix dans `order_items` · référence marchande unique ·
webhooks signés, idempotents et dédupliqués · aucune donnée carte stockée ·
journaux `audit_events` en append-only pour les commandes, paiements,
remboursements et actions admin.

Règles analyse (ticket #48) : `analytics_events` est append-only et ne contient
aucun nom, téléphone, email, adresse IP ni token · `restaurant_daily_stats` est
recalculable depuis le journal · la commande `analytics:aggregate` est
idempotente et planifiée toutes les heures · les événements bruts sont purgés
après 90 jours par `analytics:prune`, les agrégats sont conservés (ADR-024) ·
le restaurateur ne lit que ses propres agrégats via
`GET /api/v1/restaurant/dashboard/stats`.

---

## 5. Décisions liées

- [ADR-000 - Bootstrap gouvernance](./DECISIONS/ADR-000-bootstrap-gouvernance.md)
- [ADR-000b - Renumérotation](./DECISIONS/ADR-000b-renumerotation-adr.md)
- [ADR-000c - Cycle 3 états + limite 3 pages](./DECISIONS/ADR-000c-gouvernance-amendement.md)
- [ADR-001 - Cadrage produit](./DECISIONS/ADR-001-nudf-cadrage.md) *(Accepté)*
- [ADR-002 - Géoloc / RGPD](./DECISIONS/ADR-002-rgpd-geolocalisation.md) *(Accepté)*
- [ADR-003 - Stack technique](./DECISIONS/ADR-003-stack-technique.md) · [ADR-008 - PHP 8.4 (supersède 003)](./DECISIONS/ADR-008-supersede-003.md)
- [ADR-004 - Données](./DECISIONS/ADR-004-architecture-donnees.md)
- [ADR-005 - API](./DECISIONS/ADR-005-strategie-api.md)
- [ADR-006 - Monorepo & CI/CD](./DECISIONS/ADR-006-monorepo-cicd.md)
- [ADR-007 - Sécurité](./DECISIONS/ADR-007-architecture-securite.md) · [ADR-007a - Auth](./DECISIONS/ADR-007a-authentification-autorisation.md) · [ADR-007b - Secrets](./DECISIONS/ADR-007b-chiffrement-secrets-audit-backups.md)
- [ADR-009 - Simplification gouvernance](./DECISIONS/ADR-009-simplification-gouvernance.md) *(Accepté)*
- [ADR-010 - Fraîcheur des menus](./DECISIONS/ADR-010-fraicheur-menus.md) *(Accepté)*
- [ADR-011 - Modèle éco (abonnement, zéro commission)](./DECISIONS/ADR-011-modele-eco.md) *(Accepté)*
- [ADR-012 - Hors-scope v1](./DECISIONS/ADR-012-hors-scope-v1.md) *(Accepté)*
- [ADR-013 - Mini-stats (compteurs)](./DECISIONS/ADR-013-mini-stats.md) *(Accepté)*
- [ADR-014 - Écrans à lien porteur, SEO Lighthouse non applicable](./DECISIONS/ADR-014-lighthouse-ecrans-porteurs.md) *(Accepté)*
- [ADR-015 - Frontend Next 15.5, React 19, next-intl 4 (supersède 003 §Frontend)](./DECISIONS/ADR-015-supersede-003-next-15.md) *(Accepté)*
- [ADR-016 - Critères d'acceptation figés et budget de navigation](./DECISIONS/ADR-016-criteres-acceptation-figes.md) *(Accepté)*
- [ADR-017 - MVP transactionnel et périmètre de commande](./DECISIONS/ADR-017-mvp-transactionnel.md) *(Accepté)*
- [ADR-018 - Comptes, rôles et onboarding](./DECISIONS/ADR-018-comptes-roles-onboarding.md) *(Accepté)*
- [ADR-019 - Paiements FedaPay, frais et remboursements](./DECISIONS/ADR-019-paiements-fedaypay.md) *(Accepté)*
- [ADR-020 - Abonnement, plans et pilote gratuit](./DECISIONS/ADR-020-abonnement-plans.md) *(Accepté)*
- [ADR-021 - Observabilité et journal d'audit](./DECISIONS/ADR-021-observabilite-audit.md) *(Accepté)*
- [ADR-022 - Sécurité obligatoire par ticket](./DECISIONS/ADR-022-securite-obligatoire.md) *(Accepté)*
- [ADR-023 - Événements d'analyse et agrégats quotidiens](./DECISIONS/ADR-023-analytics-evenements-agregats.md) *(Accepté)*
- [ADR-024 - Rétention des événements d'analyse](./DECISIONS/ADR-024-retention-analytics.md) *(Accepté)*
- [ADR-025 - Variantes visuelles du catalogue](./DECISIONS/ADR-025-supersede-004-variantes-visuelles.md) *(Accepté)*
- [ADR-026 - Rôle primaire et permissions Spatie](./DECISIONS/ADR-026-role-primaire-permissions-spatie.md) *(Accepté)*

---

## 6. Performance et navigation

Checklist opposable pour toute nouvelle page publique ou modification d'un
layout partagé. Elle rend explicites les décisions déjà prises (ADR-010,
ADR-013, ADR-016) sans créer de nouveau seuil.

### 6.1 Navigation

- Les liens internes utilisent `next/link`, sauf bug Next documenté (cas de la
  pagination native, vercel/next.js#83386).
- `prefetch={true}` est réservé aux routes dont le payload complet est utile
  et dont le coût est mesuré.
- Une route `?fresh=1` n'est jamais prefetchée en complet. Une route
  `force-dynamic` ne reçoit un prefetch complet que par décision explicite.
- Le prefetch du CTA d'en-tête est documenté avec son coût (1 render SSR et
  1 appel API liste par page localisée) et sa fenêtre de fraîcheur de
  5 minutes.

### 6.2 Données et rendu

- Pas de fetch lourd dans un layout partagé, un header ou un composant global.
- Une page publique ne duplique pas un appel API déjà fait par son parent.
  Mesurer le nombre d'appels et le temps de rendu.
- `use client` reste limité au strict nécessaire. Un composant serveur est
  préféré quand l'interactivité n'est pas requise.
- Ne pas retirer `force-dynamic` d'une page dont la fraîcheur l'exige sans
  ADR.
- Toutes les pages publiques sont rendues à la demande : la fraîcheur l'exige
  pour l'accueil, la liste et les fiches, et la CSP à nonce (#53, ADR-007a §4)
  interdit de resservir un HTML prérendu dont les scripts inline porteraient
  une nonce périmée. Les pages légales suivent ce choix ; mesure et écart
  Lighthouse dans `docs/perf/security-headers-2026-11-23.md`.

### 6.3 Images et bundle

- Images via `next/image`, `sizes` explicite, lazy par défaut. `priority` est
  réservé à l'image LCP.
- Pas de nouvelle dépendance client lourde sans mesure du bundle et
  justification en revue.
- Pas d'import de code serveur dans un composant client.
- Les variantes de fiche et de menu (#50) sont des composants serveur : aucun
  JavaScript client, aucune image ni requête supplémentaires. `priority` reste
  limité aux trois premières cartes, même quand la carte mise en avant occupe
  deux colonnes.
- Exception ticket #63 : la vignette de plat est une image `next/image`
  64 x 64, `loading="lazy"`, `sizes="64px"`, dans un conteneur à taille fixe.
  La mesure `docs/perf/photos-2026-11-27.md` (Lighthouse 95-96, CLS 0) couvre
  cette exception. Aucune autre image de menu n'est ajoutée sans mesure.

### 6.4 Preuve

- Toute nouvelle page publique ou modification d'un parcours de navigation
  fournit une mesure avant/après et une entrée `CHANGELOG.md`.
- Les budgets existants restent la référence : navigation à chaud sous
  1500 ms, API p95 sous 300 ms sur 20 appels.
- La revue bloque si la checklist n'est pas respectée ou si la mesure manque.

### 6.5 Indexation et métadonnées

- `NEXT_PUBLIC_SITE_URL` fixe l'origine publique des canonical, Open Graph,
  sitemap et robots. Repli local : `http://localhost:3000`.
- `/sitemap.xml` liste l'accueil, la liste non filtrée, les quatre pages
  légales et les fiches actives. Les pages `?fresh=1`, les liens magiques `/r/`
  et l'admin n'y entrent jamais. Le chargement des fiches est borné et mis en
  cache 5 minutes.
- Les pages légales `/[locale]/legal/*` sont indexables, liées en pied de page
  et datées de leur révision. Elles sont publiées en français uniquement en v1 :
  les routes `/en/legal/*` renvoient 404 et le pied de page pointe vers la
  version française depuis toutes les locales. Leurs textes restent des
  brouillons non validés juridiquement, avec des champs « À compléter ».
- Audit cookies du 2026-11-23 : aucun cookie déposé, aucun traceur tiers,
  aucune bannière nécessaire. La page Cookies est la source de vérité ; la
  mesure d'audience reste côté serveur, sans cookie ni identifiant de visiteur.
  Tout cookie non essentiel futur exigera un consentement préalable et une mise
  à jour de cette page. Mesure : `docs/perf/pages-legales-2026-11-23.md`.
- Les routes publiques de l'API (`/api/v1/restaurants/*`, `/api/v1/r/*`) sont
  stateless : ni session ni cookie de session, même avec l'en-tête `Origin` du
  site. Le middleware stateful Sanctum est appliqué uniquement aux routes
  authentifiées (`/api/v1/restaurant/*` et futures routes de compte) ; un
  `NEXT_LOCALE` hérité est supprimé par le middleware web.
- `/robots.txt` autorise le public et interdit `/admin`, `/*/admin` et `/api`.
  Le lien magique `/r/` n'est pas interdit : Google doit pouvoir le crawler
  pour lire son `noindex` (ADR-014, décision propriétaire 2026-11-22). La page
  reste `noindex`, `nofollow`, `no-referrer` et `no-store` par en-tête et
  métadonnée.
- Chaque page publique porte un canonical absolu, une description et un
  `og:url` absolu. La liste expose `rel=prev`/`rel=next` et un canonical de
  page stable (paramètres triés, page 1 sans `page=`). Une page au-delà de la
  dernière est vide, donc `noindex`.
- Les métadonnées sont rendues dans `<head>` pour tous les clients
  (`htmlLimitedBots`) : par défaut, Next 15.5 streame celles des pages
  dynamiques en fin de `<body>`, où Lighthouse et plusieurs crawlers ne
  lisent ni description ni canonical. Le coût est borné par le cache API
  partagé entre `generateMetadata` et la page.
- Le JSON-LD décrit le restaurant et son menu. Aucun `aggregateRating` n'est
  publié tant que les avis ne sont pas réels.
- Le tri de la liste est stable (note, nom puis id) : deux requêtes identiques
  rendent le même ordre, condition d'une pagination indexable.

---

## 7. Sécurité

La sécurité est un gate par ticket (ADR-022), pas une revue finale. Chaque
spec et chaque ticket remplit `docs/security-checklist.md` avant le code, et
la revue sécurité est bloquante avant fusion.

- **Authentification** : Sanctum, argon2id, rate limit, vérification email
  pour les restaurateurs, OTP SMS différé.
- **Autorisation** : Policy sur chaque écriture, isolation entre restaurants,
  aucun IDOR, tests 401, 403 et 404.
- **Paiements** : signature de webhook, idempotence, rejeu, montant et devise
  recalculés côté serveur, statut final vérifié chez FedaPay, aucune donnée
  carte.
- **Uploads** : MIME et taille contrôlés, stockage hors public, URL signée,
  réencodage, SVG interdit.
- **Données personnelles** : minimisation, pas de PII dans les logs, rétention,
  accès admin limité, export et suppression prévus.
- **Journal d'audit métier** : table `audit_events` append-only, écrite par le
  service unique `App\Audit\AuditRecorder`. Chaque événement porte l'acteur
  (`actor_type`, `actor_id`), le type, le sujet, l'avant, l'après,
  `request_id`, l'adresse IP, le user agent et `occurred_at`. Les payloads sont
  expurgés des mots de passe, tokens, secrets, cookies, signatures, données
  carte, téléphones, emails et adresses, puis bornés à
  `audit.max_payload_bytes` ; le job `WriteAuditEvent` réapplique cette
  expurgation au stockage. Les actions HTTP écrivent l'action puis mettent
  l'événement en file après le commit (`WriteAuditEvent`) ; le worker
  `queue:work` du service compose `worker` insère les lots. Un rollback ne
  laisse donc pas d'événement orphelin et la requête ne paie pas l'insertion.
  Un trigger PostgreSQL refuse `UPDATE`, `DELETE` et `TRUNCATE` bruts hors
  purge ; `audit:prune` est la seule exception documentée. Rétention de 12
  mois, purge `audit:prune` planifiée chaque jour à 03:30 sans chevauchement ;
  les jobs `WriteAuditEvent` en échec sont purgés après 48 h par
  `audit:prune-failed`, sans toucher aux autres échecs. Le service compose
  `scheduler` exécute `schedule:work`. L'IP et le user agent ne sont
  enregistrés qu'en contexte HTTP ; `TRUSTED_PROXIES` doit lister les proxies
  de confiance en production. Aucune route n'expose le journal ; les pages
  admin arrivent avec l'authentification admin. Détail :
  `docs/annexes/audit-events.md`.
- **Écran admin du journal d'erreurs (#58)** : lecture seule sous
  `/api/v1/admin/errors` (`role:admin`, `ErrorEventPolicy`, limiteurs
  `admin-errors` et `admin-error-reveals`). La liste et le détail masquent
  `request` et `trace` ; la révélation est une action explicite dont l'audit
  est écrit avant la réponse. Le web rend message, URL, contexte et trace
  comme du texte (aucun `dangerouslySetInnerHTML`). Le corps des routes
  commande, paiement, webhook, remboursement et reversement n'est jamais
  conservé. Détail : `docs/annexes/error-events.md` §7 et ADR-034.
- **Journal d'erreurs** : table `error_events` écrite par le service unique
  `App\Observability\ErrorRecorder`, branché sur le handler d'exceptions.
  Seules les exceptions non gérées sont conservées (pas les 4xx, la validation
  ni l'authentification). Chaque événement porte le niveau, le type et la
  classe de l'exception, le message, le fichier, la ligne, la trace tronquée,
  le contexte de requête, l'utilisateur, l'URL, le `request_id`, une empreinte
  de regroupement et `occurred_at`. Les clés sensibles et les motifs de secret
  dans le texte (mots de passe, tokens, PIN, cartes validées par Luhn, emails,
  téléphones, noms, adresses, `lat`/`lng`/`location`) sont remplacés par
  `[REDACTED]` ; les coordonnées ne sont jamais persistées (ADR-002, ADR-007
  §4). Les messages `QueryException` sont reconstruits sans leurs bindings, la
  trace est reconstruite sans arguments d'appel, le corps de requête est
  plafonné par `errors.max_context_bytes` et le parcours du contexte par un
  budget global de nœuds. La copie fichier passe par le canal `errors` dédié,
  en rotation quotidienne et plafonné à 90 jours comme la table. Le job
  `WriteErrorEvent` réapplique l'expurgation et accepte un lot de lignes
  inséré en une requête. L'écriture passe par la queue, une même empreinte
  n'est écrite qu'une fois par fenêtre de 60 s (`errors.sample_seconds`), et
  tout échec du journal est absorbé sans toucher la réponse. Une exception non
  gérée renvoie `INTERNAL_ERROR` (500, message générique) même avec
  `APP_DEBUG=true` : aucune trace ne sort vers le client. Rétention de
  90 jours, purge `errors:prune` planifiée chaque jour à 04:00 sans
  chevauchement. Aucune route n'expose le journal ; la lecture admin, le test
  XSS stocké et la minimisation du contexte commande/paiement sont suivis dans
  l'issue #58. Détail : `docs/annexes/error-events.md`.
- **En-têtes** : CSP à nonce par requête, sans `unsafe-inline` sur les
  scripts ; HSTS sur HTTPS ; `X-Content-Type-Options`, `X-Frame-Options`,
  `Referrer-Policy` et `Permissions-Policy` posés par le middleware web et par
  celui de l'API, y compris sur les erreurs. Le lien magique garde
  `no-store` et `no-referrer`. Détail, exceptions et vérification :
  `docs/annexes/security-headers.md` (#53).
- **Débit et cache** : chaque route API déclare son limiteur nommé
  (`public-reads` 300/min/IP, `public-clicks` 60, `magic-link-writes` 60 par
  restaurant signé, `sanctum-csrf` 10, `auth` 10, `api` 60 par utilisateur
  authentifié), et une route sans limiteur, ou avec un limiteur inexistant,
  échoue au test dédié. Les lectures SSR portent une clé de service en lecture
  seule, jamais exposée au navigateur, qui ne contourne pas les écritures et
  applique 300/min par IP visiteuse plus un plafond global de 6000 req/min ;
  la source de la clé peut être restreinte par `SSR_ALLOWED_IPS`. Les clics
  exigent un corps JSON et les écritures du lien magique sont limitées après
  validation de la signature. Seules la liste et le menu publics sont
  cacheables (`max-age=60`, `Vary: Cookie, Authorization`), hors
  géolocalisation et `fresh=1` ; fiche, lien magique, statistiques et écritures
  sortent en `no-store, private`. Un 429 porte `Retry-After` et
  `X-RateLimit-*`, et les 429 sont comptés sans IP. `/sanctum/csrf-cookie` est
  limité avant l'ouverture de session, sur un budget séparé du login. En
  production, `TRUSTED_PROXIES` est obligatoire (ou `direct`). Détail :
  `docs/annexes/rate-limits-v1.md` (#54).
- **Contrôles locaux** : `pnpm check:security` et `pnpm check:ci` sont
  bloquants. Aucun déclenchement GitHub automatique.

## 8. Évolution de ce document

- Toute modification d'architecture **doit** être précédée d'un nouvel ADR.
- Le sommaire de ce fichier **doit** rester à jour.

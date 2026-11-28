# En-têtes de sécurité HTTP

> Annexe 6. Source : ADR-007a §3 et §4, ticket #53.
> Contrat opposable au code : toute déviation appelle un ADR.
> Vérification : `apps/api/tests/Feature/SecurityHeadersTest.php`,
> `apps/web/src/lib/security-headers.test.ts` et
> `apps/web/e2e/security-headers.spec.ts`.

## 1. Portée

| Surface | Implémentation |
|---|---|
| Web Next.js | `apps/web/src/middleware.ts`, politique dans `apps/web/src/lib/security-headers.ts` |
| API Laravel | `apps/api/app/Http/Middleware/SecurityHeaders.php`, réappliqué aux erreurs par `bootstrap/app.php` |

Les deux surfaces posent `X-Content-Type-Options: nosniff`,
`X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy` et
`Content-Security-Policy`. `Strict-Transport-Security` est posé sur HTTPS et
forcé dans un build ou un environnement de production.

Périmètre : les pages HTML naviguées et les routes API. Les pages localisées
sont couvertes même avec un segment à extension (`/fr/foo.php`) : la route
attrape-tout rend une 404 HTML avec les en-têtes. Les chemins racine à
extension non statique (`/wp-login.php`) passent aussi par le middleware et
rendent la 404 applicative localisée, avec nonce et en-têtes. Les assets
statiques (extensions d'images, `js`, `css`, `txt`, `xml`, `webmanifest`,
`md`, etc.) restent hors middleware : ils ne rendent pas de document, et un
CSP de worker casserait `importScripts`. Un chemin racine déguisé en asset
statique (`/foo.js`) reste le 404 brut de Next ; ce n'est pas une page.

## 2. Web

### 2.1 CSP

Politique de production, une nonce par requête :

```
default-src 'self';
script-src 'self' 'nonce-<nonce>' 'strict-dynamic';
style-src 'self' 'unsafe-inline';
img-src 'self' blob: data:;
font-src 'self';
connect-src 'self' <origine API>;
object-src 'none';
base-uri 'self';
form-action 'self';
frame-ancestors 'none';
manifest-src 'self';
worker-src 'self';
media-src 'self';
upgrade-insecure-requests;
```

- `script-src` n'accorde ni `unsafe-inline` ni `unsafe-eval`. Next lit la nonce
  dans l'en-tête de requête `Content-Security-Policy` et la pose sur ses
  scripts inline ; `strict-dynamic` autorise les chunks chargés par ces
  scripts. Un nouveau script inline sans nonce ni hash est donc bloqué.
- `connect-src` contient `'self'` et l'origine de `NEXT_PUBLIC_API_URL`
  (`apps/web/src/lib/api-url.ts`, source unique avec le client HTTP et le
  tracking de clic).
- `worker-src 'self'` laisse le service worker PWA (`/sw.js`) s'enregistrer,
  vérifié par Playwright.
- `upgrade-insecure-requests` n'est ajouté que sur une réponse HTTPS, pour ne
  pas casser un build local en HTTP.

La nonce impose un rendu à la demande : une page prérendue servirait des
scripts avec une nonce périmée. Le layout `[locale]` et les pages légales sont
donc `force-dynamic` (#53).

### 2.2 HSTS

`Strict-Transport-Security: max-age=31536000; includeSubDomains; preload`.

Il est posé sur une réponse HTTPS, et forcé dans un build de production même
si le proxy omet `X-Forwarded-Proto` : un navigateur ignore HSTS reçu hors TLS
(RFC 6797 §8.1), donc un déploiement HTTPS le reçoit toujours. En développement
(`next dev`), il est absent. `upgrade-insecure-requests`, lui, reste strictement
lié à une réponse HTTPS pour ne pas casser un build local servi en HTTP.

### 2.3 Permissions

Géolocalisation seule autorisée, pour « Autour de moi » (ADR-002). Caméra,
micro, paiement, USB, lecture du presse-papiers, notifications et le reste sont
refusés. L'écriture du presse-papiers est autorisée pour l'origine, sur geste
utilisateur, pour la copie de la référence de commande (ADR-031, ticket #76).
Aucune lecture n'est possible et le texte copié est fourni par la page.

```
geolocation=(self), camera=(), microphone=(), payment=(), usb=(),
serial=(), midi=(), notifications=(), display-capture=(),
xr-spatial-tracking=(), accelerometer=(), gyroscope=(), magnetometer=(),
clipboard-read=(), clipboard-write=(self), encrypted-media=(),
fullscreen=(), picture-in-picture=(), autoplay=(),
publickey-credentials-get=()
```

La copie utilise l'API asynchrone en priorité, avec repli zone texte et
`document.execCommand` pour les navigateurs qui la refusent. Elle ne lit jamais
le presse-papiers et ne transmet que la référence. Tests :
`apps/web/src/lib/security-headers.test.ts` et
`apps/web/e2e/order-motion.spec.ts`.

### 2.4 Lien magique

`/fr/r/{slug}` et `/en/r/{slug}` conservent `Cache-Control: no-store`,
`Referrer-Policy: no-referrer` et `X-Robots-Tag: noindex, nofollow` (#34,
ADR-010). Le referrer est choisi dans le middleware par le motif de chemin ;
le cache et l'indexation restent dans `next.config.mjs`.

Une variante à barre oblique finale (`/fr/r/<slug>/`) est normalisée par un
rewrite du middleware, pas par un 308 : le routeur Next réécrit la destination
d'une redirection de middleware sur ces chemins. La réponse rendue reste
`no-store`, `no-referrer` et `noindex`, et le navigateur garde son URL.

## 3. API

Politique minimale, sans nonce car aucune page n'est rendue :

```
Content-Security-Policy: default-src 'none'; frame-ancestors 'none'
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: geolocation=(), camera=(), microphone=(), ...
```

Le referrer suit la valeur d'ADR-007a §4 : aucune réponse API n'est un document
qui suit un lien, une valeur plus stricte n'apporterait rien et créerait une
déviation inutile.

Les erreurs (404, 422, 429) sont rendues hors du pipeline de middlewares :
`$exceptions->respond()` réapplique la politique pour qu'un scan de sécurité ne
trouve pas de réponse sans en-têtes. Le middleware est en tête de pile
(`prepend`) pour envelopper aussi la réponse 204 des préflights CORS, générée
par `HandleCors` avant les middlewares ajoutés. `X-Powered-By` est retiré :
`expose_php=Off` côté PHP et `poweredByHeader: false` côté Next.

HSTS suit `$request->isSecure()`, et il est forcé quand `APP_ENV=production`
même si le proxy ne transmet pas le schéma. Derrière un proxy TLS,
`TRUSTED_PROXIES` doit lister ce proxy (déjà requis pour l'IP d'audit, ticket
#55).

## 4. Exceptions documentées

1. **`style-src 'unsafe-inline'`** : Next et React posent des attributs `style`
   en ligne (par exemple `next/image`). Un style ne peut pas exécuter de
   script ; les scripts restent couverts par la nonce. Aucune source de style
   tierce n'est autorisée.
2. **JSON-LD sans nonce** : le bloc `<script type="application/ld+json">` est
   une donnée non exécutée. CSP ne s'applique pas à un bloc de données, et il
   ne peut pas être transformé en script par injection : le contenu est
   sérialisé et échappé (`apps/web/src/lib/restaurant-json-ld.ts`).
3. **Développement seulement** : `'unsafe-eval'` et `ws:`/`wss:` sont ajoutés
   pour le HMR. La politique de production ne les contient pas, ce que le test
   Vitest verrouille.
4. **404 globale Next** : pour un chemin inconnu sous une locale
   (`/fr/inconnu`, `/fr/foo.php` inclus), la route attrape-tout
   `[locale]/[...rest]` rend la 404 applicative, dynamique, dont les scripts
   portent la nonce de la requête et les en-têtes de sécurité. La 404 globale
   prérendue `/_not-found` ne reste servie que pour les chemins racine exclus
   du middleware (assets statiques, `_next`, `api`) ou déguisés en asset
   (`/foo.js`) ; aucun n'est une page utilisateur.
5. **Zod en mode `jitless`** : `@nudf/shared-types` configure Zod avec
   `jitless: true` avant la création des schémas. Sans cela, Zod 4 sonde
   `Function("")` pour activer son parseur compilé, et la CSP signale une
   violation `script-src eval` même quand l'exception est rattrapée. Le
   parseur interprété suffit au contrat public.
6. **Pas de report CSP en production** : la politique n'envoie ni
   `report-uri` ni `report-to` ; la détection reste les parcours Playwright.
   Un endpoint de report, avec sa rétention et son expurgation d'URL, est un
   ticket de suite. Il ne doit jamais journaliser l'URL complète du lien
   magique.

## 5. Vérification

- Vitest : directives exactes, absence d'`unsafe-inline` sur `script-src`,
  variante développement, HSTS conditionnel, motif du lien magique piloté par
  les locales.
- Playwright : en-têtes sur accueil, liste et fiche ; nonce sur tous les
  scripts exécutables ; 404 applicative avec nonce ; aucune violation pendant
  le parcours public, le parcours restaurateur et l'enregistrement PWA ; lien
  magique non cacheable, y compris la variante à barre oblique finale
  normalisée par rewrite ; chemin racine à extension (`/wp-login.php`) avec
  nonce et en-têtes ; assets racine non redirigés ; `X-Powered-By` absent ;
  iframe refusée ; caméra et micro refusés par
  `document.featurePolicy.allowsFeature` et par `getUserMedia`.
- PHPUnit : en-têtes sur succès, 404, 422, 429 et préflight CORS ; HSTS sur
  HTTPS, y compris sur une erreur, et forcé en production.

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
`Content-Security-Policy`. `Strict-Transport-Security` n'est envoyé que sur une
requête HTTPS.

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

Il n'est posé que si la requête est HTTPS, détecté par `x-forwarded-proto` ou
par l'URL. En production, le reverse proxy doit transmettre
`X-Forwarded-Proto: https` ; en local HTTP, aucun HSTS n'est envoyé.

### 2.3 Permissions

Géolocalisation seule autorisée, pour « Autour de moi » (ADR-002). Caméra,
micro, paiement, USB, presse-papiers, notifications et le reste sont refusés :

```
geolocation=(self), camera=(), microphone=(), payment=(), usb=(),
serial=(), midi=(), display-capture=(), xr-spatial-tracking=(),
accelerometer=(), gyroscope=(), magnetometer=(),
clipboard-read=(), clipboard-write=(), encrypted-media=(),
fullscreen=(), picture-in-picture=(), autoplay=(),
publickey-credentials-get=()
```

### 2.4 Lien magique

`/fr/r/{slug}` et `/en/r/{slug}` conservent `Cache-Control: no-store`,
`Referrer-Policy: no-referrer` et `X-Robots-Tag: noindex, nofollow` (#34,
ADR-010). Le referrer est choisi dans le middleware par le motif de chemin ;
le cache et l'indexation restent dans `next.config.mjs`.

## 3. API

Politique minimale, sans nonce car aucune page n'est rendue :

```
Content-Security-Policy: default-src 'none'; frame-ancestors 'none'
Referrer-Policy: no-referrer
Permissions-Policy: geolocation=(), camera=(), microphone=(), ...
```

Les erreurs (404, 422, 429) sont rendues hors du pipeline de middlewares :
`$exceptions->respond()` réapplique la politique pour qu'un scan de sécurité ne
trouve pas de réponse sans en-têtes.

HSTS suit `$request->isSecure()`. Derrière un proxy TLS, `TRUSTED_PROXIES` doit
lister ce proxy (déjà requis pour l'IP d'audit, ticket #55).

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
4. **404 global Next** : pour un chemin qui ne correspond à aucune route et
   hors du routeur de locale (`/fr/inconnu` inclus), Next sert sa page 404
   prérendue `/_not-found`, dont les scripts inline ne portent pas la nonce de
   la requête. Le navigateur bloque ces scripts d'hydratation, sans impact
   fonctionnel : la page est statique, sans action. Les 404 applicatifs rendus
   par `notFound()` sous `[locale]` sont dynamiques et sans violation. Corriger
   ce cas demanderait un layout racine et une route attrape-tout, hors
   périmètre de #53 ; à rouvrir si un écran 404 interactif est ajouté.

## 5. Vérification

- Vitest : directives exactes, absence d'`unsafe-inline` sur `script-src`,
  variante développement, HSTS conditionnel, motif du lien magique.
- Playwright : en-têtes sur accueil, liste et fiche ; nonce sur tous les
  scripts exécutables ; aucune violation pendant le parcours public et
  l'enregistrement PWA ; lien magique non cacheable ; iframe refusée ; caméra
  et micro refusés.
- PHPUnit : en-têtes sur succès et erreur, HSTS seulement en HTTPS.

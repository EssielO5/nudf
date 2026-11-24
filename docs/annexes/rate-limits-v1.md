```
Version      : 0.1
Date         : 2026-11-24
Statut       : Lot 2, ticket #54
Parent       : DECISIONS/ADR-005-strategie-api.md · ADR-007a
```

# Annexe - Quotas API et appels SSR (v1)

> Référencé par **ADR-007a §1** (rate limiting) et le ticket **#54**.
> Les valeurs sont des budgets de disponibilité : elles ne remplacent pas un
> WAF ni une protection DDoS.

---

## 1. Budgets

| Limiteur | Budget | Portée | Routes |
|---|---|---|---|
| `public-reads` | 300 req/min par IP | lectures publiques | `GET /api/v1/restaurants`, `GET /api/v1/restaurants/{slug}`, `GET /api/v1/restaurants/{slug}/menu`, `GET /api/v1/r/{restaurant}` |
| `public-writes` | 60 req/min par IP | écritures publiques et lien magique | `POST /api/v1/restaurants/{slug}/click`, `POST /api/v1/r/verify/{restaurant}`, `PATCH /api/v1/r/verify/{restaurant}/dishes/{dish}` |
| `auth` | 10 req/min par IP | authentification future et session CSRF | `/api/v1/auth/*` (lot 3), `GET /sanctum/csrf-cookie` |
| `api` | 60 req/min par utilisateur authentifié | lecture privée | `GET /api/v1/restaurant/dashboard/stats` |
| `public-reads` avec clé SSR | 6000 req/min (plafond global) | lectures SSR de confiance | mêmes lectures publiques, sans consommer le quota de 300 |

Le compteur est partagé par toutes les routes d'un même limiteur : 300
lectures par minute au total, pas 300 par route. Le limiteur `auth` reste
branché sur les futures routes de compte ; une route API sans `throttle:` est
refusée par `ApiRoutesThrottleTest`. Le plafond SSR est un garde-fou anti-abus
(`services.ssr.per_minute`), pas un budget produit : une clé fuie ne doit pas
ouvrir un débit illimité.

Le plafond par utilisateur connecté, distinct de l'IP, viendra avec les
comptes (lot 3). Le quota du limiteur `api` retombe aujourd'hui sur l'IP quand
aucun utilisateur n'est résolu.

## 2. En-têtes de réponse

Une requête admise porte :

```
X-RateLimit-Limit: 300
X-RateLimit-Remaining: 299
```

Une requête refusée renvoie `429` avec `error.code = RATE_LIMITED`, et les
en-têtes :

```
X-RateLimit-Limit: 300
X-RateLimit-Remaining: 0
X-RateLimit-Reset: 1795480920
Retry-After: 14
Cache-Control: no-store, private
```

`Retry-After` est en secondes et `X-RateLimit-Reset` est l'horodatage Unix de
la fin de la fenêtre. Le format d'erreur reste celui d'ADR-005
(`docs/annexes/error-codes.md`). Quand les routes `/auth/*` seront livrées,
elles pourront renvoyer `AUTH_LOGIN_RATE_LIMITED` au lieu du code générique,
comme déjà prévu par l'annexe des codes d'erreur.

Les en-têtes ne sont pas exposés aux scripts navigateur (`exposed_headers`
CORS vide) : aucun composant client ne les utilise aujourd'hui.

## 3. Clé de service SSR

Le serveur Next rend les pages côté serveur : toutes les visites partagent son
IP. Sans clé, 300 lectures par minute plafonneraient le trafic global, pas un
visiteur. Le client HTTP serveur (`apps/web/src/lib/api-client.ts`) joint donc
une clé sur les lectures de confiance.

| Élément | Valeur |
|---|---|
| En-tête | `X-NuDF-SSR-Key` |
| Côté API | `SSR_SERVICE_KEY` (`config/services.php`, `services.ssr.key`) |
| Côté web | `API_SERVICE_KEY`, jamais préfixée `NEXT_PUBLIC_` |
| Longueur minimale | 32 caractères ; vide ou plus courte = bypass désactivé |
| Comparaison | `hash_equals`, à temps constant |

Règles :

- La clé ne contourne que `public-reads`. Une clé valide sur une écriture
  reste soumise à `public-writes` (60 req/min).
- Une clé absente, invalide ou trop courte ne contourne rien : le quota
  public s'applique.
- Une requête avec clé valide ne consomme pas le budget public ; elle dispose
  d'un plafond séparé de 6000 req/min et de ses propres en-têtes
  `X-RateLimit-*`.
- La clé n'est jamais dans le bundle navigateur : la variable n'est pas
  publique, `apiGet` refuse de l'envoyer si `window` existe, et le tracking de
  clic (`contact-links.tsx`) fait un `fetch` séparé sans en-tête. Le parcours
  E2E vérifie l'absence de l'en-tête sur la requête navigateur.
- En production, la clé voyage sur HTTPS uniquement. Les proxies et journaux
  d'accès ne doivent pas journaliser les en-têtes. La rotation change les deux
  variables d'environnement et redémarre les deux services ; sans clé, le
  quota public de 300 suffit encore au trafic local.
- `NEXT_PUBLIC_API_URL` reste une configuration d'opérateur : une valeur
  malveillante enverrait la clé à un autre hôte. L'origine API se vérifie au
  déploiement, comme la CSP `connect-src`.
- Aucune valeur n'est commitée : `.env.example` reste vide.

## 4. Cache des GET publics

| Route | `Cache-Control` | Raison |
|---|---|---|
| `GET /api/v1/restaurants` | `max-age=60, public` | liste publique, sans donnée personnelle |
| `GET /api/v1/restaurants?lat=…&lng=…&radius=…` | `no-store, private` | coordonnées propres au visiteur, jamais persistées (ADR-002) |
| `GET /api/v1/restaurants?fresh=1` | `no-store, private` | promesse de fraîcheur (ADR-016) |
| `GET /api/v1/restaurants/{slug}/menu` | idem que la liste | menu public, sans donnée personnelle |
| `GET /api/v1/restaurants/{slug}` | `no-store, private` | incrémente `views_count` : effet de bord |
| `GET /api/v1/r/{restaurant}` | `no-store, private` | lien porteur signé, URLs d'action secrètes |
| `GET /api/v1/restaurant/dashboard/stats` | `no-store, private` | statistiques privées |
| écritures et erreurs | `no-store, private` | aucune réponse d'action n'est stockable |

Une réponse n'est marquée publique que si la route est dans la liste, que la
requête est un GET ou HEAD, que la réponse est un 2xx, qu'aucun utilisateur
n'est authentifié, qu'aucun cookie n'est posé et qu'aucun paramètre de
géolocalisation ou de fraîcheur n'est présent. La règle est appliquée par
`ApiCacheControl`, y compris depuis le handler d'exceptions.

Le rendu Next (`fetch` serveur de Next 15) ne consulte pas ce cache HTTP et
reste frais par défaut. Le cache public sert aux navigateurs, à un futur CDN et
aux proxies : un restaurateur qui confirme son menu voit le changement dans le
rendu SSR immédiatement. Une donnée personnelle ou un compteur ne doit jamais
entrer dans un cache partagé, même avec un en-tête public côté route.

## 5. Observabilité

Chaque 429 incrémente un compteur de cache, sans adresse IP ni identité :

```
metrics:rate-limit:429:<limiteur>:<AAAAMMJJHH>
```

Rétention de 48 heures. Lecture ponctuelle :

```powershell
docker compose exec -T api php artisan tinker --execute="echo Cache::get('metrics:rate-limit:429:public-reads:'.now()->format('YmdH'), 0);"
```

Les 429 ne sont pas journalisés un par un, pour éviter qu'un pic de trafic ne
remplisse les journaux. Seuil d'alerte proposé pour le monitoring du lot 6 :
plus de 1 % de 429 `public-reads` sur 15 minutes, ou un 429 `public-reads`
alors qu'une clé SSR est configurée (signe d'une clé absente ou invalide côté
web). Le branchement de l'alerte reste au lot 6 ; le compteur est déjà en
place.

## 6. Limites connues

- Les budgets sont par IP, pas par visiteur : un réseau partagé (bureau, NAT
  d'opérateur) consomme un seul quota. Le plafond par compte viendra avec les
  comptes (lot 3), et un WAF/DDoS reste hors périmètre (#54).
- Le compteur de vues d'une fiche est incrémenté à chaque GET réussi, dans la
  limite de 300 par minute et par IP. La déduplication par visiteur n'est pas
  au périmètre : le chiffre reste une mesure d'intérêt, pas une preuve.
- Le cache public de 60 s s'applique aux réponses anonymes, hors géolocalisation
  et hors `fresh=1`. Le rendu Next ne consulte pas le cache HTTP : il reste
  frais. Un futur CDN devra respecter `no-store` sur la fiche, le lien magique
  et les statistiques.
- Les coordonnées restent dans l'URL de la requête API. Les journaux d'accès
  d'un proxy doivent être configurés pour ne pas conserver les query strings
  des requêtes de liste, ou pour les expurger (ADR-002).
- `TRUSTED_PROXIES` doit lister le proxy de déploiement. Sinon tous les
  visiteurs partagent l'IP du proxy : les 60 écritures/min et les 10
  tentatives d'authentification deviennent des plafonds globaux.
- `/sanctum/csrf-cookie` est limité par `auth` (10/min/IP) avant
  `StartSession`, dans le groupe `web` après `TrustProxies` : l'IP client est
  résolue et un 429 ne crée aucune session. Le SPA n'utilise pas encore cette
  route.

## 7. Vérification

- PHPUnit : 300 lectures puis 429 sur toutes les lectures publiques ; 60
  écritures puis 429 ; 10 tentatives d'authentification puis 429 ; clé valide
  après épuisement ; clé absente, invalide ou courte refusée ; plafond SSR
  séparé ; clé sans effet sur les écritures ; en-têtes de quota et
  `Retry-After` ; cache public de la liste et du menu ; `no-store` sur la
  fiche, le lien magique, les statistiques, la géolocalisation et `fresh=1` ;
  utilisateur ou cookie jamais public ; compteur agrégé entre deux IP ; route
  CSRF Sanctum limitée avant session ; toute route API déclare un limiteur.
- Vitest : la clé n'est envoyée que côté serveur et n'est jamais publique.
- Playwright : les en-têtes annoncés (`300`, `60`), le cache public des
  lectures et l'absence de `X-NuDF-SSR-Key` sur la requête de clic du
  navigateur. Aucun test E2E n'épuise un quota, car la suite partage une IP.

Mesure avant et après : `docs/perf/throttle-2026-11-24.md`.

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
| `public-media` | 900 req/min par IP | photos signées, budget séparé | `GET /api/v1/media/{uuid}/{fichier}` |
| `public-clicks` | 60 req/min par IP | clic public, corps JSON obligatoire | `POST /api/v1/restaurants/{slug}/click` |
| `public-config` | 60 req/min par IP | configuration publique, drapeau du mode démo (ADR-035) | `GET /api/v1/config` |
| `subscription-checkout` | 10 req/min par utilisateur | souscription d'une offre en mode démo (ADR-035) | `POST /api/v1/restaurant/subscription/checkout` |
| `order-create` | 10 req/min par IP | création d'une commande invitée, corps JSON obligatoire | `POST /api/v1/orders` |
| `order-track` | 30 req/min par IP et 10 req/min par référence et IP | suivi par référence et téléphone, corps JSON obligatoire | `POST /api/v1/orders/track` |
| `order-cancel` | 10 req/min par IP et 10 req/min par référence et IP | annulation invitée, corps JSON obligatoire | `POST /api/v1/orders/cancel` |
| `payment-initiate` | 10 req/min par IP | démarrage ou reprise d'un paiement signé | `POST /api/v1/payments/start/{order}` |
| `payment-link-probe` | 120 req/min par IP | avant vérification de signature : borne les URLs de paiement invalides | `POST /api/v1/payments/start/{order}`, `GET /api/v1/payments/{payment}/status`, `POST /api/v1/payments/{payment}/retry` |
| `payment-status` | 60 req/min par IP | lecture du statut de paiement par URL signée | `GET /api/v1/payments/{payment}/status` |
| `payment-retry` | 10 req/min par IP | nouvelle tentative de paiement par URL signée | `POST /api/v1/payments/{payment}/retry` |
| `payment-webhook` | 120 req/min par IP | webhook signé du prestataire, dédupliqué ensuite | `POST /api/v1/webhooks/fedapay` |
| `restaurant-orders` | 60 req/min par utilisateur authentifié | liste et détail des commandes du restaurant | `GET /api/v1/restaurant/orders`, `GET /api/v1/restaurant/orders/{id}` |
| `order-actions` | 30 req/min par utilisateur authentifié | acceptation, refus, avancement et annulation | `POST /api/v1/restaurant/orders/{id}/accept`, `/reject`, `/transition`, `/cancel` |
| `admin-orders` | 30 req/min par admin authentifié | liste, options de filtre et détail des commandes pour le support | `GET /api/v1/admin/orders`, `GET /api/v1/admin/orders/restaurants`, `GET /api/v1/admin/orders/{id}` |
| `admin-order-reveals` | 10 req/min par admin authentifié | révélation explicite des coordonnées client | `POST /api/v1/admin/orders/{id}/reveal` |
| `admin-errors` | 30 req/min par admin authentifié | liste et détail masqué du journal d'erreurs | `GET /api/v1/admin/errors`, `GET /api/v1/admin/errors/{id}` |
| `admin-error-reveals` | 10 req/min par admin authentifié | révélation explicite du contexte de requête et de la trace | `POST /api/v1/admin/errors/{id}/reveal` |
| `admin-refunds` | 10 req/min par admin authentifié | demande et clôture d'un remboursement | `POST /api/v1/admin/payments/{id}/refunds`, `PATCH /api/v1/admin/refunds/{id}` |
| `admin-settlements` | 10 req/min par admin authentifié | liste et enregistrement des reversements | `GET` et `POST /api/v1/admin/settlements` |
| `admin-plans` | 10 req/min par admin authentifié | catalogue des plans et assignation d'un plan | `GET /api/v1/admin/plans`, `POST /api/v1/admin/restaurants/{id}/plan` |
| `client-orders` | 30 req/min par compte client | historique et détail des commandes du compte | `GET /api/v1/client/orders`, `GET /api/v1/client/orders/{reference}` |
| `client-order-create` | 10 req/min par compte client | création d'une commande liée au compte | `POST /api/v1/client/orders` |
| `client-order-cancel` | 10 req/min par compte client | annulation avant acceptation | `POST /api/v1/client/orders/{reference}/cancel` |
| `client-profile` | 10 req/min par compte client | mise à jour du profil et vérification du mot de passe actuel | `PUT /api/v1/client/profile` |
| `magic-link-writes` | 60 req/min par restaurant signé | écritures du lien magique, après validation de signature | `POST /api/v1/r/verify/{restaurant}`, `PATCH /api/v1/r/verify/{restaurant}/dishes/{dish}` |
| `sanctum-csrf` | 10 req/min par IP | session CSRF, séparée du login | `GET /sanctum/csrf-cookie` |
| `auth` | 10 req/min par IP | inscription, connexion, mot de passe oublié, réinitialisation, vérification email et renvoi | `/api/v1/auth/*` (lot 3), sauf `me` et `logout` |
| `api` | 60 req/min par utilisateur authentifié | lecture et écriture privées | `GET /api/v1/restaurant/dashboard/stats`, `GET /api/v1/restaurant/subscription`, `/api/v1/restaurant/onboarding`, `/api/v1/admin/restaurants` et les décisions admin |
| `uploads` | 10 req/min par utilisateur et 30 req/min par IP | uploads et suppressions de photos | `POST`/`DELETE /api/v1/restaurant/profile/cover`, `/logo`, `POST`/`DELETE /api/v1/restaurant/dishes/{id}/image` |
| `public-reads` avec clé SSR | 300 req/min par visiteur (IP transmise par Next) + 6000 req/min global | lectures SSR de confiance | mêmes lectures publiques, sans consommer le quota public de 300 |

Le compteur est partagé par toutes les routes d'un même limiteur : 300
lectures par minute au total, pas 300 par route. Les clics et les écritures
signées ont des budgets séparés : épuiser le clic public ne bloque pas une
vérification de menu. Une route API sans `throttle:` ou sans limiteur nommé
équivalent est refusée par `ApiRoutesThrottleTest`, qui vérifie aussi que le
limiteur existe. Le plafond SSR global (`services.ssr.per_minute`) est un
garde-fou anti-abus, pas un budget produit ; la limite par visiteur
(`services.ssr.per_client_per_minute`) empêche un seul client de l'épuiser
pour tous les autres.

La commande invitée (#72, ADR-028) a deux budgets distincts : 10 créations
par minute et par IP (`order-create`) et 30 lectures de suivi par minute et
par IP (`order-track`). Le suivi ajoute un budget de 10 req/min par référence
et IP (revue sécurité #72) : il freine les essais répétés sur une même
référence, sans remplacer le plafond IP. La création engage une commande
réelle et ses écritures ; le suivi est une lecture par couple référence +
téléphone. Les deux routes sont stateless et exigent un corps JSON.

L'annulation invitée (#73) réutilise la même preuve que le suivi, mais c'est
une écriture : `order-cancel` accorde 10 req/min par IP et 10 req/min par
référence et IP. Le cycle restaurant (#73) sépare les lectures (60 req/min
par utilisateur, `restaurant-orders`) des actions qui changent l'état réel
(30 req/min par utilisateur, `order-actions`). Le limiteur `api` de 60 req/min
reste appliqué en plus, comme seconde borne par compte.

Le paiement en ligne (#82, ADR-032) a cinq budgets : `payment-link-probe`
(120 req/min par IP) s'exécute avant `signed` pour borner les URLs invalides
sans consommer le budget métier ; `payment-initiate` et `payment-retry`
ouvrent une intention chez le prestataire, donc restent à 10 req/min par IP ;
`payment-status` accompagne une attente active et le retour navigateur à
60 req/min ; `payment-webhook` accepte 120 reprises par minute et par IP, la
déduplication par identifiant d'événement évitant tout double crédit. Les
trois URLs de navigation sont signées et temporaires : une signature invalide
répond 403 sans consommer le budget métier, mais elle est bornée par
`payment-link-probe`. Laravel trie les middlewares par classe et placerait tout
`throttle:` avant `signed` : le limiteur métier de ces trois routes est donc
l'alias `throttle.after-signature` (`ThrottleAfterSignature`, qui délègue à
`ThrottleRequests` sans en hériter), pour qu'une signature invalide ne consomme
jamais `payment-initiate`, `payment-status` ni `payment-retry` (budgets par IP,
partagés derrière un NAT mobile). Tests : `OnlinePaymentTest`.

Le back-office des commandes (#75) sépare la lecture de support
(`admin-orders`, 30 req/min par admin, liste, options de filtre et détail
partagent le compteur) de la révélation des coordonnées
(`admin-order-reveals`, 10 req/min par admin). La révélation ne change pas la
commande, mais expose des PII : son budget est volontairement plus strict. Les
deux routes restent soumises au limiteur `api` de 60 req/min.

Les remboursements et reversements (#84) ont chacun leur budget admin de
10 req/min : une demande engage de l'argent réel et peut ouvrir un payout chez
le prestataire ; un reversement fige des paiements. La clôture manuelle partage
le budget `admin-refunds` avec la demande. Le client lit le statut de ses
remboursements via `client-orders` (30 req/min par compte), sans budget
supplémentaire.

Le compte client (#74) a ses propres budgets par compte, jamais par IP :
`client-orders` accorde 30 lectures par minute pour l'historique et le
détail, un budget inférieur à `api` pour que le quota dédié soit réellement
mesurable ; `client-order-create` accorde 10 créations par minute ;
`client-order-cancel` accorde 10 annulations par minute ;
`client-profile` accorde 10 mises à jour par minute, car la vérification du
mot de passe actuel est coûteuse et sensible au brute-force. Le limiteur
`api` de 60 req/min reste appliqué en plus. Un client ne peut donc pas
consommer le quota d'un autre client derrière la même IP.

Les photos (ticket #63) ont désormais leur propre budget de 900 req/min par IP.
L'optimiseur Next charge les images depuis l'IP du serveur web : partager le
budget de 300 avec les lectures JSON exposait une page publique à un 429 dès
quelques chargements à froid. 900 req/min couvre environ 15 chargements à froid
d'un menu de 60 photos, puis le cache prend le relais. Le budget reste à
remesurer avant la mise en service ; un CDN ou une purge explicite reste la
cible si le trafic l'exige (`config/media.php`, `MEDIA_PUBLIC_PER_MINUTE`).

Les uploads et suppressions de photos ont un limiteur dédié : 10 req/min par
utilisateur et 30 req/min par IP. Le décodage et le réencodage d'image sont
coûteux ; le limiteur `api` de 60 req/min ne bornait pas suffisamment cette
surface. Un quota de stockage par restaurant (300 Mo par défaut,
`MEDIA_MAX_BYTES_PER_RESTAURANT`) complète la limite par fichier.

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
(`docs/annexes/error-codes.md`). Les cinq écritures d'identifiants
(inscription, connexion, mot de passe oublié, réinitialisation,
vérification/renvoi) portent `auth` (10/min). `GET /auth/me` et
`POST /auth/logout` sont des routes de session, pas des tentatives
d'authentification : elles restent sous `api` (60/min) pour que le rendu SSR
et la navigation ne se bloquent pas après dix pages. Les routes `/auth/*`
renvoient le code générique `RATE_LIMITED` (429), partagé par tous les
limiteurs. `AUTH_LOGIN_RATE_LIMITED` reste catalogué pour un futur message
spécifique à la connexion ; aucun endpoint ne doit rester sans plafond.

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
| En-tête IP visiteur | `X-NuDF-Client-IP`, posé par Next, validé par l'API |
| Côté API | `SSR_SERVICE_KEY`, `SSR_ALLOWED_IPS` (`config/services.php`, `services.ssr`) |
| Côté web | `API_SERVICE_KEY`, jamais préfixée `NEXT_PUBLIC_` |
| Longueur minimale | 32 caractères ; vide ou plus courte = bypass désactivé |
| Comparaison | `hash_equals`, à temps constant |
| Source | `SSR_ALLOWED_IPS` (IP ou CIDR du serveur Next), vide en local |

Règles :

- La clé ne contourne que `public-reads`. Une clé valide sur une écriture
  reste soumise à `public-clicks` (60 req/min) ou à `magic-link-writes`
  (60 req/min par restaurant signé).
- Une clé absente, invalide, trop courte ou présentée depuis une IP hors de
  `SSR_ALLOWED_IPS` ne contourne rien : le quota public s'applique.
- Une requête avec clé valide ne consomme pas le budget public. Elle dispose
  de 300 req/min par IP visiteuse (`X-NuDF-Client-IP`) et d'un plafond global
  de 6000 req/min. Sans IP visiteur valide, seul le plafond global s'applique.
  Les en-têtes `X-RateLimit-*` reflètent la limite par visiteur quand elle est
  active.
- La clé n'est jamais dans le bundle navigateur : la variable n'est pas
  publique, `apiGet` refuse de l'envoyer si `window` existe, et le tracking de
  clic (`contact-links.tsx`) fait un `fetch` séparé sans en-tête. Le parcours
  E2E vérifie l'absence des en-têtes de service et d'IP visiteur sur la
  requête navigateur.
- `API_SERVICE_KEY` est normalisée (`trim`) côté web ; l'API trime aussi la
  valeur attendue. Une clé avec un saut de ligne de gestionnaire de secrets ne
  doit pas désactiver silencieusement le contournement.
- En production, la clé voyage sur HTTPS uniquement. Les proxies et journaux
  d'accès ne doivent pas journaliser les en-têtes. La rotation change les deux
  variables d'environnement et redémarre les deux services ; sans clé, le
  quota public de 300 suffit encore au trafic local.
- `NEXT_PUBLIC_API_URL` reste une configuration d'opérateur : une valeur
  malveillante enverrait la clé à un autre hôte. L'origine API se vérifie au
  déploiement, comme la CSP `connect-src`.
- Le proxy web doit écraser `X-Forwarded-For` et `X-Real-IP` entrants : sinon
  un client peut falsifier son IP visiteuse et contourner la limite par
  visiteur. Le plafond global reste la borne.
- Aucune valeur n'est commitée : `.env.example` reste vide.

## 4. Cache des GET publics

| Route | `Cache-Control` | Raison |
|---|---|---|
| `GET /api/v1/restaurants` | `max-age=60, public` | liste publique, sans donnée personnelle |
| `GET /api/v1/restaurants?lat=…&lng=…&radius=…` | `no-store, private` | coordonnées propres au visiteur, jamais persistées (ADR-002) |
| `GET /api/v1/restaurants?fresh=1` | `no-store, private` | promesse de fraîcheur (ADR-016) |
| `GET /api/v1/restaurants/{slug}/menu` | idem que la liste | menu public, sans donnée personnelle |
| `GET /api/v1/restaurants/{slug}` | `no-store, private` | incrémente `views_count` : effet de bord |
| `GET /api/v1/media/{uuid}/{fichier}` | `max-age=3600, must-revalidate, public` | photo signée ; le TTL d'une heure rend une suppression opposable aux caches |
| `GET /api/v1/r/{restaurant}` | `no-store, private` | lien porteur signé, URLs d'action secrètes |
| `GET /api/v1/restaurant/dashboard/stats` | `no-store, private` | statistiques privées |
| écritures et erreurs | `no-store, private` | aucune réponse d'action n'est stockable |

Une réponse n'est marquée publique que si la route est dans la liste, que la
requête est un GET ou HEAD, que la réponse est un 2xx, qu'aucun utilisateur
n'est authentifié, qu'aucun cookie n'est posé et qu'aucun paramètre de
géolocalisation ou de fraîcheur n'est présent. La règle est appliquée par
`ApiCacheControl`, y compris depuis le handler d'exceptions.

Les réponses publiques portent `Vary: Origin, Cookie, Authorization`. Sans
`Cookie` et `Authorization`, un cache partagé pourrait resservir une réponse
anonyme à une requête authentifiée sans rappeler l'API, et contourner la
décision d'origine. Le contrat public de la liste et du menu ne doit jamais
être personnalisé ; toute personnalisation future exigera une route ou une
politique de cache distincte.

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
remplisse les journaux. Les noms de limiteurs sont ceux de la table :
`public-reads`, `public-clicks`, `public-config`, `subscription-checkout`, `magic-link-writes`, `sanctum-csrf`, `auth`,
`api`, `order-create`, `order-track`, `order-cancel`, `payment-link-probe`,
`payment-initiate`, `payment-status`, `payment-retry`, `payment-webhook`,
`restaurant-orders`, `order-actions`, `admin-orders`, `admin-order-reveals`,
`admin-errors`, `admin-error-reveals`, `admin-refunds`, `admin-settlements`, `admin-plans`, `client-orders`,
`client-order-create`, `client-order-cancel` et `client-profile`. Seuil d'alerte proposé pour le monitoring du lot 6 : plus de 1 % de 429
`public-reads` sur 15 minutes, un 429 `public-reads` alors qu'une clé SSR est
configurée (signe d'une clé absente ou invalide côté web), ou un pic de
`sanctum-csrf` / `magic-link-writes` (tentative d'épuisement de session ou de
lien). Le branchement de l'alerte reste au lot 6.

## 6. Limites connues

- Les lectures publiques et les clics sont limités par IP, pas par visiteur :
  un réseau partagé (bureau, NAT d'opérateur) consomme un seul quota. Le
  plafond par compte viendra avec les comptes (lot 3), et un WAF/DDoS reste
  hors périmètre (#54). Les écritures du lien magique sont limitées par
  restaurant signé ; l'API privée par utilisateur.
- Le compteur de vues d'une fiche est incrémenté à chaque GET réussi, dans la
  limite de 300 par minute et par IP. La déduplication par visiteur n'est pas
  au périmètre : le chiffre reste une mesure d'intérêt, pas une preuve.
- Le cache public de 60 s s'applique aux réponses anonymes, hors géolocalisation
  et hors `fresh=1`. Le rendu Next ne consulte pas le cache HTTP : il reste
  frais. Un futur CDN devra respecter `no-store` sur la fiche, le lien magique
  et les statistiques, et `Vary: Cookie, Authorization` sur la liste et le
  menu. Avant ce CDN, activer `TrustHosts` ou rendre les URLs de pagination
  relatives : `meta.prev` / `meta.next` sont construites depuis le `Host`.
- Les coordonnées restent dans l'URL de la requête API. Les journaux d'accès
  d'un proxy doivent être configurés pour ne pas conserver les query strings
  des requêtes de liste, ou pour les expurger (ADR-002).
- `TRUSTED_PROXIES` doit lister le proxy de déploiement, ou valoir `direct`
  si l'API est exposée sans proxy. En production, une valeur vide fait échouer
  le bootstrap ; les CIDR `/0` sont refusés. Sans cette configuration, tous les
  visiteurs partagent l'IP du proxy et les quotas par IP deviennent globaux.
- Le SSR conserve un plafond global de 6000 req/min, volontairement épuisable
  par un attaquant qui contrôle beaucoup d'IP visiteuses ou qui obtient la clé
  depuis une IP autorisée. La limite par visiteur empêche un seul client
  d'épuiser le budget des autres. Le proxy web doit écraser `X-Forwarded-For`
  et `X-Real-IP` ; sinon l'IP visiteuse est falsifiable.
- `SSR_ALLOWED_IPS` restreint la source de la clé ; le reverse proxy doit en
  plus refuser `X-NuDF-SSR-Key` hors du réseau du serveur Next. Une clé volée
  reste bornée par le plafond global, mais sa rotation est manuelle.
- `/sanctum/csrf-cookie` est limité par `sanctum-csrf` (10/min/IP), séparé de
  `auth`, avant `StartSession`, dans le groupe `web` après `TrustProxies` :
  l'IP client est résolue, un 429 ne crée aucune session et une rafale CSRF ne
  verrouille pas la connexion. Le SPA n'utilise pas encore cette route.

## 6 bis. Suivi après revue

Les durcissements d'exploitation restants sont suivis dans l'issue GitHub
https://github.com/EssielO5/nudf/issues/57 (`Suivi sécurité #54`) :
restriction de la clé au proxy, `TrustHosts` avant CDN, rotation de
`SSR_SERVICE_KEY`, alertes du lot 6 et vérification de `TRUSTED_PROXIES` /
`SSR_ALLOWED_IPS` au déploiement.

## 7. Vérification

- PHPUnit : 300 lectures puis 429 sur toutes les lectures publiques ; budget
  média épuisé puis 429, sans consommer les 300 lectures JSON ;
  60 clics puis 429 ; 10 tentatives d'authentification puis 429 ; clé valide
  après épuisement ; clé absente, invalide, courte ou hors `SSR_ALLOWED_IPS`
  refusée ; plafond SSR global et isolation par IP visiteuse ; clé sans effet
  sur les écritures ; clic formulaire refusé en 415 ; clic épuisé sans bloquer
  le lien magique ; signature invalide du lien magique sans consommer son
  quota ; 10 créations de commande invitée puis 429 ; 30 suivis avec des
  références distinctes puis 429 ; 10 suivis sur la même référence puis 429 ;
  30 lectures admin de commandes puis 429, détail compris ; 10 révélations
  admin puis 429 ; en-têtes de quota et `Retry-After` ; cache public de la
  liste et du menu avec `Vary` ; `no-store` sur la fiche, le lien magique, les
  statistiques, la géolocalisation et `fresh=1` ; utilisateur ou cookie jamais
  public ; compteur agrégé entre deux IP ; route CSRF comptée `sanctum-csrf`
  et séparée de `auth` ; toute route API déclare un limiteur existant ;
  30 lectures d'historique client puis 429, 10 créations de commande client
  puis 429, 10 annulations client puis 429, 10 mises à jour de profil client
  puis 429, sans partager le quota d'un autre compte.
- Vitest : la clé n'est envoyée que côté serveur, normalisée, et l'IP visiteuse
  n'est jointe qu'aux appels serveur ; le contrat de commande refuse un total
  client, un statut inconnu et une adresse manquante en livraison.
- Playwright : les en-têtes annoncés (`300`, `60`), le cache public des
  lectures et l'absence de `X-NuDF-SSR-Key` et `X-NuDF-Client-IP` sur la
  requête de clic du navigateur. Aucun test E2E n'épuise un quota, car la
  suite partage une IP.

Mesure avant et après : `docs/perf/throttle-2026-11-24.md`. État après la
revue : PHPUnit 209, Vitest 121, Playwright 93/93 sur build de production,
`pnpm check:ci:full` vert.

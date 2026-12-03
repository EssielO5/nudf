# Annexe 7 - Journal d'erreurs

> Référence : ticket #56, ADR-021 et `docs/security-checklist.md`.
> Ticket de suite (livré) : #58 (écran admin, XSS stocké, minimisation du contexte
> commande/paiement, suppression RGPD ciblée).
> Source de vérité du code : `error_events` (migration
> `2026_11_25_000001_create_error_events_table.php`), le service
> `App\Observability\ErrorRecorder`, le job `WriteErrorEvent` et la commande
> `errors:prune`.

## 1. Principes

- Le journal `error_events` conserve les exceptions **non gérées**. Les erreurs
  attendues (validation 422, authentification 401, autorisation 403, 4xx HTTP,
  404, 429) ne sont pas journalisées : elles ne sont pas des incidents. Un 500
  explicite (`abort(500)`) l'est. Une `HttpResponseException` est une réponse
  déjà construite, rendue par le routeur avant le handler : elle n'est pas
  journalisée.
- Le handler d'exceptions appelle `ErrorRecorder`. Le contexte est préparé,
  plafonné et expurgé dans la requête, puis `WriteErrorEvent` est mis en file.
  La réponse ne paie pas l'insertion en base ; le corps au-delà de
  `errors.max_context_bytes` est remplacé par un marqueur et le parcours du
  contexte a un budget global de nœuds.
- Une exception non gérée renvoie toujours le format d'erreur uniforme
  `INTERNAL_ERROR` (HTTP 500, message générique), même avec `APP_DEBUG=true`.
  Aucun message, fichier, ligne ni trace de l'exception ne sort vers le client.
- Aucune route publique n'expose le journal et aucune route n'écrit ni ne
  supprime une erreur. Seul l'écran admin en lecture seule (§7, ticket #58) la
  lit, sous le rôle `admin`.
- Le job réapplique l'expurgation et la borne au stockage : un dispatch direct
  ne peut pas contourner l'invariant « aucun secret ». Il accepte un lot de
  lignes et l'insère en une requête ; les producteurs actuels envoient une
  ligne par exception.
- Le logger fichier par défaut, qui écrirait le message et la trace bruts, est
  remplacé pour les exceptions journalisées par le canal dédié `errors` : le
  fichier `errors-*.log` reçoit une entrée `errors.unhandled` expurgée (type,
  message, fichier, ligne, trace expurgée, `request_id`), conservée 90 jours.
  Une exception que le journal ignore ne produit pas de log brut.
- La géolocalisation (`lat`, `lng`, `location`, coordonnées) n'est jamais
  stockée : `ErrorSanitizer` l'expurge comme ADR-002 et ADR-007 §4 l'exigent,
  dans la query, le corps, l'URL et le texte libre.
- Si la file ou la base est indisponible, `ErrorRecorder` et le job absorbent
  l'échec et la réponse n'est pas modifiée ; une entrée `errors.*` expurgée
  reste dans le canal `errors`. Une erreur SQL sur `error_events` elle-même est
  absorbée sans logger la `QueryException` brute et ses bindings. Le journal ne
  provoque jamais de boucle de rapports.

## 2. Schéma

| Colonne | Sens |
|---|---|
| `level` | `warning`, `error` ou `critical` ; `Error` et les erreurs fatales sont `critical` |
| `type` | nom court de la classe d'exception, indexé |
| `exception` | classe complète de l'exception |
| `message` | message expurgé et tronqué à `errors.max_message_chars` |
| `file` / `line` | premier cadre de l'exception, chemin applicatif relativisé |
| `trace` | trace construite sans arguments d'appel, expurgée, relativisée et tronquée à `errors.max_trace_bytes` |
| `request` | contexte JSON borné : méthode, chemin, route, query et corps expurgés ; corps au-delà de `errors.max_context_bytes` remplacé par un marqueur |
| `user_id` | identifiant du compte authentifié, sans clé étrangère |
| `url` | URL complète expurgée ; les paramètres sensibles sont masqués |
| `request_id` | identifiant de corrélation, repris de `X-Request-Id` s'il est sûr, sinon ULID |
| `fingerprint` | empreinte de regroupement (`type`, fichier, ligne) |
| `occurred_at` | horodatage UTC, indexé |

Les index couvrent `occurred_at`, `level`, `type` et le couple
`fingerprint`/`occurred_at`. L'identification de l'utilisateur n'a pas de clé
étrangère : une erreur doit survivre à l'anonymisation ou à la suppression du
compte.

Le contexte de requête n'est lu que lorsqu'un `request_id` a été posé par
`AssignRequestId`, c'est-à-dire pour une vraie requête HTTP. Une exception
journalisée depuis la console ou un worker n'hérite donc pas d'une fausse URL
ou d'un faux utilisateur. L'adresse IP et le user agent ne sont pas stockés
dans `error_events` : l'identifiant de requête suffit à recouper l'audit et le
fichier de log sans ajouter de PII.

## 3. Expurgation et bornes

`ErrorSanitizer` remplace les clés sensibles (mot de passe, token, secret, clé
d'API, autorisation, cookie, session, carte, CVV, IBAN, signature, téléphone,
email, adresse, nom, OTP, PIN, PAN, code de sécurité, coordonnées et
géolocalisation : `lat`, `lng`, `latitude`, `longitude`, `location`, `geo`,
`position`, `coordinates`) par `[REDACTED]`, récursivement. Les clés courtes
(`lat`, `lng`, `pin`, `pan`, `tel`) sont reconnues avec des frontières : une
sous-chaîne expurgerait `template`, `shipping` ou `company`.

La trace n'est pas reprise de `getTraceAsString()` : quand
`zend.exception_ignore_args` est désactivé, ce format peut contenir les
arguments d'un appel, donc un mot de passe ou un jeton. `exceptionTrace()`
reconstruit les cadres (fichier, ligne, fonction) sans aucun argument.

Le texte libre (message, trace, URL) est en plus nettoyé par motifs :

- numéros de carte de 13 à 19 chiffres validés par Luhn, avec espaces ou
  tirets ;
- paires de coordonnées GPS nues, par exemple `6.3654,2.4183` ;
- `Bearer` et `Basic` suivis d'un jeton ;
- libellés `password=`, `token=`, `secret=`, `signature=`, `address=`,
  `name=`, `firstname=`, `phone=`, `mobile=`, `location=`, `lat=`, `lng=`,
  etc. La valeur est capturée jusqu'à un délimiteur dur ou la fin de la ligne,
  pour couvrir `name=Jane Doe`, `address=1 rue privee` et un mot de passe
  contenant des espaces. Une ligne qui enchaîne plusieurs libellés est
  sur-expurgée : le motif reste linéaire et ne peut pas être ralenti par une
  trace longue ;
- identifiants dans une URL (`https://user:secret@…`) ;
- adresses email, numéros internationaux et numéros locaux béninois à
  10 chiffres (`0[1-9]`).

Laravel interpole les valeurs liées dans le message d'une `QueryException`.
Pour ne pas journaliser un nom, un email ou un téléphone de requête, le
message est reconstruit avec le SQLSTATE et le SQL à marqueurs `?`, jamais
avec les bindings ni le détail du driver.

Un message, une trace, un contexte ou une URL trop longs sont tronqués, avec
un marqueur `[truncated]` pour le texte et
`{"_truncated": true, "_bytes": …}` pour le JSON. Le marqueur est compté dans
la limite : une URL de 1000 caractères reste dans sa colonne, une erreur
tronquée n'est jamais perdue à l'insertion. Aucune ligne géante n'est écrite
en base.

Le contexte est borné deux fois : `errors.max_context_bytes` remplace un corps
trop gros par un marqueur, et `PayloadBudget` plafonne le nombre de nœuds
parcourus tous niveaux confondus. La requête paie cette sanitisation bornée,
une écriture fichier compacte et le push de la queue ; l'insertion en base est
faite par le worker. `dispatchAfterResponse` n'est pas utilisé : sur un job
`ShouldQueue`, Laravel l'exécuterait sur la connexion `sync`, pas sur le
worker.

Un nom isolé dans un message d'exception libre n'est pas détectable de façon
fiable. Les champs libres de requête sont traités à deux niveaux (#58, §7) :
le corps des routes commande, paiement, webhook, remboursement et reversement
n'est jamais conservé (`{"_omitted": true}`), et les clés `q`, `city`, `notes`,
`instruction`, `comment`, `reason`, `street`, `district` et `quartier` sont
expurgées partout. La minimisation repose aussi sur l'expurgation des clés et
des motifs connus, l'accès admin réservé, la rétention de 90 jours et la
reconstruction des messages SQL sans bindings.

## 4. Échantillonnage

L'empreinte est `sha256(type | fichier | ligne)`. Dans le job, une même
empreinte n'est écrite qu'une fois par fenêtre de
`errors.sample_seconds` (60 s par défaut), via `Cache::add`. Les répétitions
suivantes sont ignorées : le worker ne paie pas une insertion par boucle. Si
le cache est indisponible, l'erreur est enregistrée plutôt que perdue. Mettre
la fenêtre à zéro désactive l'échantillonnage.

L'empreinte et `occurred_at` permettront à l'écran admin de regrouper les
occurrences et de compter les erreurs par type, niveau et période.

## 5. Rétention et purge

`php artisan errors:prune` supprime par lots les erreurs dont `occurred_at` est
strictement antérieur à 90 jours. La durée vient de `config/errors.php` et
n'est pas surchargeable en ligne de commande : un opérateur ne peut pas
effacer une erreur récente. La commande est idempotente, journalise
`errors.prune` dans le canal `errors` et est planifiée chaque jour à 04:00 avec
`withoutOverlapping`.

La copie fichier du journal utilise le canal `errors`, en rotation quotidienne
`errors-*.log`, avec `LOG_ERROR_DAYS` plafonné à 90 jours par la configuration.
La purge `error_events` et la rotation du fichier suivent donc la même
rétention ; le canal global `single` ne reçoit plus ces traces.

Le service compose `scheduler` exécute `php artisan schedule:work` : sans lui,
la purge ne tourne pas. En production, le scheduler doit être lancé par le
cron de la plateforme.

La purge est un `DELETE` physique assumé : la rétention l'exige et la table
n'a pas de `deleted_at`. C'est la même exception que le journal d'audit, qui
ne conserve que la fenêtre de rétention.

**Ne jamais rollback la migration `2026_11_25_000001_create_error_events_table`** :
son `down()` supprime la table, donc tout le journal. Une évolution de schéma
passe par une migration additive, jamais par un rollback destructif.

## 6. Vérification

```powershell
# Depuis apps/api, avec la base de test accessible :
vendor/bin/phpunit --filter "ErrorJournalTest|ErrorSanitizerTest"

# Purge manuelle (respecte la rétention configurée) :
php artisan errors:prune

# Planification :
php artisan schedule:list
```

`ErrorJournalTest` couvre l'écriture, la réponse générique, l'absence de trace
côté client, l'expurgation des secrets, des arguments de trace et des bindings
SQL, la barrière du job, l'insertion groupée, l'échantillonnage, la rétention,
les index, la planification, l'absence de route publique, le dispatch sans
requête vers `error_events`, la troncature d'une URL longue, le log fichier
expurgé, la réponse conservée en cas de panne de file, les 401/403/404/422/429
non journalisés, la géolocalisation absente, les PII en texte libre, le corps
plafonné, les champs courts assainis et les canaux de secours.

`ErrorSanitizerTest` couvre les clés de géolocalisation, les alias de secrets
(`pin`, `pan`, `security_code`, `account_number`), les faux positifs des clés
courtes (`template`, `latest`, `company`), les libellés multi-mots, les
coordonnées nues, le budget de nœuds et le plafond du corps.

## 7. Écran admin, minimisation et anonymisation (ticket #58, ADR-034)

### Lecture admin

| Route | Rôle | Limiteur | Audit |
|---|---|---|---|
| `GET /api/v1/admin/errors` | liste filtrée et paginée, sans `request` ni `trace` | `admin-errors` (30/min) | `admin_error_events_listed` (noms des filtres) |
| `GET /api/v1/admin/errors/{id}` | détail masqué (`revealed: false`) | `admin-errors` | `admin_error_event_viewed` |
| `POST /api/v1/admin/errors/{id}/reveal` | rend `request` et `trace` | `admin-error-reveals` (10/min) | `admin_error_event_revealed`, écrit avant la réponse |

Filtres : `level`, `type` (égalité), `q` (message, type, URL), `request_id`,
`from`, `to`, `page`, `per_page` (max 100). L'accès exige le rôle `admin`
(`role:admin`) et `ErrorEventPolicy` : un client ou un restaurateur reçoit 403,
un anonyme 401. Aucune route d'écriture : `DELETE`, `PATCH` et `POST` sur la
collection répondent 405.

Le contrat Zod est `packages/shared-types/src/admin-errors.ts` : un détail non
révélé qui porterait `request` ou `trace` est refusé par le web.

### Texte non fiable

`message`, `url`, `request` et `trace` sont des données pilotables par un
attaquant. Le web les rend comme texte React (`ErrorEventFields`), sans
`dangerouslySetInnerHTML` ni lien construit depuis l'URL stockée. Verrouillé par
`error-event-fields.test.ts` (rendu échappé) et `e2e/admin-errors.spec.ts`
(payload XSS dans les quatre champs, rien ne s'exécute).

### Minimisation du contexte

- Corps omis (`{"_omitted": true}`) quand le nom de route contient `orders`,
  `payments`, `webhooks`, `refunds` ou `settlements` ; chemin, route et query
  conservés. Une nouvelle route de commande ou de paiement doit porter un de ces
  segments dans son nom.
- Clés expurgées partout : `notes`, `instruction`, `comment`, `reason`, `city`,
  `street`, `district`, `quartier`, `q`.
- Tests : `ErrorSanitizerTest` (clés, routes sensibles, route neutre).

### Suppression RGPD ciblée

`php artisan errors:anonymize-user {user}` met `user_id` à `null` sur les lignes
du compte, garde le reste et écrit `error_events_anonymized` (nombre de lignes,
acteur `system`). Idempotente, valable pour un compte déjà supprimé, jamais
exposée en HTTP. Le moment de son exécution et le délai légal sont à décider
par le propriétaire (ADR-034 §5).

### `HttpResponseException` 5xx

Non journalisée : réponse construite, rendue par le routeur avant le handler.
Un incident à suivre doit passer par `abort(500)` ou une vraie exception.

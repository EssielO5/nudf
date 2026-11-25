# Annexe 7 - Journal d'erreurs

> Référence : ticket #56, ADR-021 et `docs/security-checklist.md`.
> Source de vérité du code : `error_events` (migration
> `2026_11_25_000001_create_error_events_table.php`), le service
> `App\Observability\ErrorRecorder`, le job `WriteErrorEvent` et la commande
> `errors:prune`.

## 1. Principes

- Le journal `error_events` conserve les exceptions **non gérées**. Les erreurs
  attendues (validation, authentification, autorisation, 4xx HTTP, 404, 429)
  ne sont pas journalisées : elles ne sont pas des incidents.
- Le handler d'exceptions appelle `ErrorRecorder`. Le contexte est préparé et
  expurgé dans la requête, puis `WriteErrorEvent` est mis en file : la réponse
  ne paie ni l'insertion ni la sérialisation d'un gros payload.
- Une exception non gérée renvoie toujours le format d'erreur uniforme
  `INTERNAL_ERROR` (HTTP 500, message générique), même avec `APP_DEBUG=true`.
  Aucun message, fichier, ligne ni trace de l'exception ne sort vers le client.
- Aucune route n'expose le journal en lecture ni en écriture. Un écran admin
  lira la table dans un ticket ultérieur, une fois l'authentification admin
  disponible.
- Le job réapplique l'expurgation et la borne au stockage : un dispatch direct
  ne peut pas contourner l'invariant « aucun secret ». Il accepte un lot de
  lignes et l'insère en une requête ; les producteurs actuels envoient une
  ligne par exception.
- Le logger fichier par défaut, qui écrirait le message et la trace bruts, est
  remplacé pour les exceptions journalisées : le fichier reçoit une entrée
  `errors.unhandled` expurgée (type, message, fichier, ligne, trace expurgée,
  `request_id`), et la trace du journal reste dans `error_events`. Une
  exception que le journal ignore rend la main au logger Laravel.
- Si la file ou la base est indisponible, `ErrorRecorder` et le job absorbent
  l'échec et la réponse n'est pas modifiée ; une entrée `errors.*` expurgée
  reste dans le fichier de log. Le journal ne provoque jamais de boucle de
  rapports.

## 2. Schéma

| Colonne | Sens |
|---|---|
| `level` | `warning`, `error` ou `critical` ; `Error` et les erreurs fatales sont `critical` |
| `type` | nom court de la classe d'exception, indexé |
| `exception` | classe complète de l'exception |
| `message` | message expurgé et tronqué à `errors.max_message_chars` |
| `file` / `line` | premier cadre de l'exception, chemin applicatif relativisé |
| `trace` | trace construite sans arguments d'appel, expurgée, relativisée et tronquée à `errors.max_trace_bytes` |
| `request` | contexte JSON borné : méthode, chemin, route, query et corps expurgés |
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
email, adresse, nom, OTP) par `[REDACTED]`, récursivement.

La trace n'est pas reprise de `getTraceAsString()` : quand
`zend.exception_ignore_args` est désactivé, ce format peut contenir les
arguments d'un appel, donc un mot de passe ou un jeton. `exceptionTrace()`
reconstruit les cadres (fichier, ligne, fonction) sans aucun argument.

Le texte libre (message, trace, URL) est en plus nettoyé par motifs :

- numéros de carte de 13 à 19 chiffres validés par Luhn, avec espaces ou
  tirets ;
- `Bearer` et `Basic` suivis d'un jeton ;
- `password=`, `token=`, `secret=`, `signature=`, etc. ;
- identifiants dans une URL (`https://user:secret@…`) ;
- adresses email et numéros internationaux.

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

Un nom isolé dans un message d'exception libre n'est pas détectable de façon
fiable. La minimisation repose sur l'expurgation des clés et des motifs
connus, l'accès admin futur, la rétention de 90 jours et la reconstruction des
messages SQL sans bindings.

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
`errors.prune` dans le fichier de log et est planifiée chaque jour à 04:00 avec
`withoutOverlapping`.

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
vendor/bin/phpunit --filter ErrorJournalTest

# Purge manuelle (respecte la rétention configurée) :
php artisan errors:prune

# Planification :
php artisan schedule:list
```

Le test `ErrorJournalTest` couvre l'écriture, la réponse générique, l'absence
de trace côté client, l'expurgation des secrets, des arguments de trace et des
bindings SQL, la barrière du job, l'insertion groupée, l'échantillonnage, la
rétention, les index, la planification, l'absence de route publique, le
dispatch sans requête vers `error_events`, la troncature d'une URL longue, le
log fichier expurgé et la réponse conservée en cas de panne de file.

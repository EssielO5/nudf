# Annexe 5 - Journal d'audit métier

> Référence : ticket #55, ADR-021 et `docs/security-checklist.md`.
> Source de vérité du code : `audit_events` (migration
> `2026_11_23_000001_create_audit_events_table.php`) et le service
> `App\Audit\AuditRecorder`.

## 1. Principes

- Le journal `audit_events` est **append-only** : le modèle `AuditEvent`
  refuse toute mise à jour, suppression et suppression forcée applicative.
  La purge planifiée est la seule exception documentée et passe par le query
  builder, jamais par le modèle.
- Chaque événement porte l'acteur, le type, le sujet, l'avant, l'après,
  l'identifiant de requête, l'adresse IP, le user agent et la date.
- Le service `AuditRecorder` est le point d'écriture unique. Seul le job
  `WriteAuditEvent`, qu'il met en file, insère dans la table ; seule la purge
  `audit:prune` supprime, au-delà de la rétention.
- Aucune route n'expose le journal en lecture ni en écriture directe. Les
  routes signées `/r/` écrivent un événement comme effet de bord de l'action
  métier, jamais le journal lui-même.
- Les événements sont mis en file après le commit de l'action métier
  (`WriteAuditEvent`) puis insérés par le worker `queue:work` du service
  compose `worker`. Le rollback d'une action ne laisse donc pas d'événement
  orphelin. Le job accepte un lot de lignes et les insère en une requête ; les
  producteurs actuels envoient une ligne par action. Sans worker, les
  événements restent dans Redis et le journal n'est pas alimenté. Les jobs
  d'audit en échec sont purgés de `failed_jobs` après 48 h, pour ne pas
  conserver leurs données personnelles indéfiniment.

## 2. Schéma

| Colonne | Sens |
|---|---|
| `actor_type` | `user`, `magic_link` ou `system` |
| `actor_id` | identifiant du compte pour `user`, du restaurant autorisé pour `magic_link`, `NULL` pour `system` |
| `type` | type stable du catalogue, voir section 3 |
| `subject_type` | `restaurant`, `dish`, `order`, `subscription`, etc. |
| `subject_id` | identifiant du sujet, sans clé étrangère |
| `before` / `after` | payloads JSON expurgés et bornés |
| `request_id` | identifiant de corrélation, repris de `X-Request-Id` s'il est sûr, sinon ULID |
| `ip_address` | adresse IP de la requête, `NULL` hors requête |
| `user_agent` | user agent tronqué, `NULL` hors requête |
| `occurred_at` | horodatage métier en UTC |

Aucune clé étrangère : le journal doit survivre à la suppression ou à
l'anonymisation d'un acteur, d'un restaurant ou d'une commande. Les index
couvrent la date, le couple type et date, le sujet et l'acteur.

## 3. Catalogue des événements

| Type | Déclencheur | `subject_type` | Payload |
|---|---|---|---|
| `menu_verified` | Vérification du menu du jour par lien magique | `restaurant` | `menu_updated_at` avant et après |
| `dish_availability_toggled` | Bascule de disponibilité par lien magique | `dish` | `is_available` avant et après |
| `restaurant_updated` | Modification d'un champ métier d'une fiche restaurant | `restaurant` | champs modifiés avant et après |
| `order_created` | Création d'une commande | `order` | `status`, `total`, `currency` |
| `order_status_changed` | Transition de statut de commande | `order` | `status` avant et après |
| `payment_succeeded` | Paiement réussi (`captured`, `approved` ou `paid`) | `order` | `payment_status` avant, puis statut, montant et devise |
| `payment_refunded` | Paiement remboursé | `order` | `payment_status` avant, puis statut, montant et devise |
| `payment_status_changed` | Autre transition de paiement | `order` | `payment_status` avant et après |
| `subscription_changed` | Réservé au lot abonnement | `subscription` | réservé |
| `admin_action` | Action admin explicite | sujet concerné | `action`, avant et après |

Les hooks de commande, paiement et remboursement sont posés au niveau modèle
dans `OrderAuditObserver` : les endpoints des lots suivants n'ont rien à
dupliquer. Les actions admin passeront par `AuditRecorder::adminAction()` avec
le compte admin comme acteur.

L'écriture passe par `WriteAuditEvent`, mis en file après le commit. Le worker
`queue:work` du service compose `worker` exécute l'insertion ; la commande
`php artisan queue:work` suffit hors compose.

## 4. Données sensibles et PII

- Le service expurge les clés contenant un mot de passe, token, secret, clé
  d'API, en-tête d'autorisation, cookie, session, donnée carte, IBAN ou
  signature : la valeur stockée est `[REDACTED]`. `AuditPayload` isole cette
  étape du service d'écriture.
- Un payload dont la sérialisation dépasse `audit.max_payload_bytes` est
  remplacé par `{"_truncated": true, "_bytes": ...}`.
- Les événements de commande ne contiennent jamais le nom, le téléphone,
  l'adresse, les notes de livraison ni la référence de paiement du client.
- L'adresse IP et le user agent sont conservés parce qu'ADR-021 les exige
  pour le support et la sécurité. Ils sont bornés et purgés avec l'événement.

## 5. Rétention et purge

`php artisan audit:prune` supprime par lots les événements dont `occurred_at`
est strictement antérieur à 12 mois. La durée vient de `config/audit.php` et
n'est pas surchargeable en ligne de commande : un opérateur ne peut pas
effacer une preuve récente. La commande est idempotente, journalise
`audit.prune` et est planifiée chaque jour à 03:30 avec `withoutOverlapping`.

Le contexte de requête est posé par le middleware `AssignRequestId`, qui
reprend un identifiant entrant sûr (1 à 64 caractères alphanumériques, `.`,
`_`, `:` ou `-`) ou génère un ULID, puis le renvoie dans `X-Request-Id`.

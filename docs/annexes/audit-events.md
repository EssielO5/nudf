# Annexe 5 - Journal d'audit métier

> Référence : ticket #55, ADR-021 et `docs/security-checklist.md`.
> Source de vérité du code : `audit_events` (migration
> `2026_11_23_000001_create_audit_events_table.php`) et le service
> `App\Audit\AuditRecorder`.

## 1. Principes

- Le journal `audit_events` est **append-only** : le modèle `AuditEvent`
  refuse toute mise à jour, suppression et suppression forcée applicative, et
  le builder refuse les écritures massives. Un trigger PostgreSQL refuse en
  plus `UPDATE`, `DELETE` et `TRUNCATE` bruts : seule la purge `audit:prune`
  peut supprimer, en posant le drapeau de session
  `nudutin.audit_prune = 'on'` pour la durée de son exécution.
- Chaque événement porte l'acteur, le type, le sujet, l'avant, l'après,
  l'identifiant de requête, l'adresse IP, le user agent et la date.
- Le service `AuditRecorder` est le point d'écriture unique. Il met en file
  `WriteAuditEvent`, qui insère le lot ; si la file est indisponible, le
  service insère directement la ligne déjà expurgée. Le job réapplique
  l'expurgation et la borne de payload : un dispatch direct ne peut pas
  contourner l'invariant « aucun secret ».
- Aucune route n'expose le journal en lecture ni en écriture directe. Les
  routes signées `/r/` écrivent un événement comme effet de bord de l'action
  métier, jamais le journal lui-même.
- Les événements sont mis en file après le commit de l'action métier
  (`WriteAuditEvent`) puis insérés par le worker `queue:work` du service
  compose `worker`. Le rollback d'une action ne laisse donc pas d'événement
  orphelin. Le job accepte un lot de lignes et les insère en une requête ; les
  producteurs actuels envoient une ligne par action. Sans worker, les
  événements restent dans Redis et le journal n'est pas alimenté.
- Les jobs `WriteAuditEvent` en échec sont purgés de `failed_jobs` après 48 h
  par `audit:prune-failed`, sans toucher aux autres jobs en échec (paiement,
  remboursement, webhook), qui peuvent être nécessaires à la réconciliation.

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
| `ip_address` | adresse IP de la requête HTTP, `NULL` en console, worker ou commande |
| `user_agent` | user agent tronqué, `NULL` en console, worker ou commande |
| `occurred_at` | horodatage métier en UTC |

L'IP et le user agent ne sont lus que lorsqu'un `request_id` a été posé par
`AssignRequestId`, c'est-à-dire pour une vraie requête HTTP. Derrière un proxy,
`TRUSTED_PROXIES` doit lister les plages de confiance (jamais `*`) pour que
l'IP enregistrée soit celle du client et non celle du proxy.

Aucune clé étrangère : le journal doit survivre à la suppression ou à
l'anonymisation d'un acteur, d'un restaurant ou d'une commande. Les index
couvrent la date, le couple type et date, le sujet et l'acteur.

## 3. Catalogue des événements

| Type | Déclencheur | `subject_type` | Payload |
|---|---|---|---|
| `menu_verified` | Vérification du menu du jour, par lien magique ou par le restaurateur connecté (#62) | `restaurant` | `menu_updated_at` avant et après |
| `dish_availability_toggled` | Bascule de disponibilité, par lien magique ou par le restaurateur connecté (#62) | `dish` | `is_available` avant et après |
| `category_created` | Création d'une catégorie par le restaurateur connecté (#62) | `category` | nom, description et ordre d'affichage |
| `category_updated` | Renommage ou modification d'une catégorie (#62) | `category` | champs modifiés avant et après |
| `category_deleted` | Suppression logique d'une catégorie vide (#62) | `category` | nom, description et ordre d'affichage avant suppression |
| `categories_reordered` | Réordonnancement complet des catégories (#62) | `restaurant` | liste des identifiants avant et après |
| `dish_created` | Création d'un plat par le restaurateur connecté (#62) | `dish` | catégorie, nom, description, prix, `image_present`, ingrédients, allergènes, disponibilité, mise en avant et temps de préparation |
| `dish_updated` | Modification d'un plat (#62) | `dish` | champs modifiés avant et après ; la photo est résumée par `image_present` |
| `dish_deleted` | Suppression logique d'un plat (#62) | `dish` | champs métier du plat avant suppression |
| `restaurant_cover_uploaded` | Upload ou remplacement de la couverture (#63) | `restaurant` | `collection`, `media_uuid`, `mime_type`, `size` ; jamais le nom d'origine ni l'URL signée |
| `restaurant_cover_deleted` | Suppression de la couverture (#63) | `restaurant` | métadonnées du média supprimé |
| `restaurant_logo_uploaded` | Upload ou remplacement du logo (#63) | `restaurant` | `collection`, `media_uuid`, `mime_type`, `size` |
| `restaurant_logo_deleted` | Suppression du logo (#63) | `restaurant` | métadonnées du média supprimé |
| `dish_photo_uploaded` | Upload ou remplacement de la photo d'un plat (#63) | `dish` | `collection`, `media_uuid`, `mime_type`, `size` |
| `dish_photo_deleted` | Suppression de la photo d'un plat (#63) | `dish` | métadonnées du média supprimé |
| `restaurant_updated` | Modification d'un champ métier d'une fiche restaurant, dont la fiche et les horaires (#61) | `restaurant` | champs modifiés avant et après ; horaires en tableau, téléphone, email et adresse expurgés |
| `restaurant_onboarding_submitted` | Soumission d'une fiche par son restaurateur (#60) | `restaurant` | `onboarding_status` (`pending`), nom, ville et cuisine ; contact expurgé |
| `restaurant_onboarding_approved` | Approbation admin (#60) | `restaurant` | `onboarding_status` avant et après |
| `restaurant_onboarding_rejected` | Refus admin avec motif (#60) | `restaurant` | `onboarding_status` avant et après, `reason_present`, `reason_length` ; le texte du motif reste sur la fiche |
| `restaurant_onboarding_suspended` | Suspension admin avec motif (#60) | `restaurant` | `onboarding_status` avant et après, `reason_present`, `reason_length` ; le texte du motif reste sur la fiche |
| `order_created` | Création d'une commande, invitée comprise (#72) | `order` | `status`, `total`, `currency` |
| `order_status_changed` | Transition de statut de commande | `order` | `status` avant et après |
| `admin_restaurants_listed` | Consultation de la liste admin des restaurants, qui expose le contact du responsable des fiches non publiées (#66) | aucun | `filters` (noms des filtres appliqués), jamais leurs valeurs ; écrite avant la réponse |
| `admin_order_viewed` | Lecture du détail d'une commande par un admin, révélation comprise (#75) | `order` | `status`, `fulfillment_type` ; aucune PII ni référence publique |
| `admin_order_personal_data_revealed` | Révélation explicite des coordonnées client par un admin (#75) | `order` | `fields` (noms des champs révélés), jamais leurs valeurs |
| `admin_error_events_listed` | Consultation de la liste du journal d'erreurs par un admin (#58) | aucun | `filters` (noms des filtres appliqués), jamais leurs valeurs |
| `admin_error_event_viewed` | Lecture du détail masqué d'une erreur par un admin (#58) | `error_event` | `level`, `type` |
| `admin_error_event_revealed` | Révélation explicite du contexte de requête et de la trace (#58) | `error_event` | `fields` (`request`, `trace`), jamais leur contenu ; écrite avant la réponse |
| `error_events_anonymized` | Détachement des erreurs d'un compte par `errors:anonymize-user` (#58) | `user` | `count` ; acteur `system` |
| `payment_initiated` | Intention de paiement créée chez le prestataire (#82) | `order` | `payment_reference`, `provider`, `payment_status`, `amount`, `currency` ; jamais de téléphone |
| `payment_succeeded` | Paiement réussi (`captured`, `approved` ou `paid`) | `order` | `payment_status` avant, puis statut, montant, devise et `provider_reference` |
| `payment_failed` | Échec d'initiation, refus, annulation ou expiration d'une tentative (#82, #83) | `order` | `payment_reference`, `provider`, `payment_status`, `reason` (`PAYMENT_EXPIRED`, `PAYMENT_DECLINED`, `PAYMENT_CANCELLED` ou `PAYMENT_INIT_FAILED`) ; aucune donnée carte |
| `payment_refunded` | Paiement remboursé | `order` | `payment_status` avant, puis statut, montant remboursé, devise et `provider_reference` |
| `payment_refund_required` | Paiement reçu après annulation, commande annulée après paiement, seconde tentative approuvée ou approbation non vérifiable (#82, #83) | `order` | `payment_reference`, `payment_status`, `amount`, `currency`, `reason` (`PAYMENT_CANCELLED_ORDER`, `PAYMENT_MULTIPLE_APPROVED` ou `PAYMENT_UNVERIFIED_APPROVAL`) |
| `payment_webhook_received` | Webhook signé traité (#82) | `order` | `event_type`, `payment_status`, `outcome` (`applied`, `ignored`, `refund_required`, `rejected`, `replayed`), `amount`, `currency` ; payload expurgé, jamais de PII |
| `payment_status_changed` | Autre transition de paiement | `order` | `payment_status` avant et après |
| `refund_requested` | Demande de remboursement par un admin (#84) | `refund` | `payment_reference`, `payment_status`, `refund_status`, `channel`, `method`, `amount`, `currency`, `reason_present`, `reason_length` ; jamais le motif libre ni une donnée carte |
| `refund_approved` | Approbation de la demande par l'admin qui l'enregistre (#84) | `refund` | `payment_reference`, `refund_status`, `channel`, `method`, `amount`, `currency` |
| `refund_processed` | Remboursement terminé, manuel ou automatique (#84) | `refund` | `refund_status` avant (`processing` ou `manual`) puis statut, `payment_reference`, `method`, `amount`, `currency`, `provider_reference` |
| `refund_failed` | Remboursement refusé par le prestataire, passé en manuel ou marqué échoué (#84) | `refund` | `refund_status` avant puis statut, `payment_reference`, `method`, `amount`, `currency`, `reason` |
| `settlement_recorded` | Reversement restaurant enregistré (#84) | `settlement` | `restaurant_id`, `reference`, `gross_amount`, `fee_amount`, `net_amount`, `currency`, `payment_count`, `period_start`, `period_end` ; jamais de coordonnée bancaire |
| `subscription_changed` | Assignation ou changement de plan ou de statut d'abonnement par un admin (#85, ADR-033) | `subscription` | `restaurant_id`, `plan` et `status` avant et après, `is_active` ; toute assignation réussie est journalisée, y compris une réassignation identique (avant = après), et les instantanés sont capturés sous le verrou de la fiche ; jamais de prix fourni par le client, de référence de paiement ni de donnée bancaire |
| `subscription_payment_initiated` | Paiement d'abonnement démarré en mode démo (ADR-035) | `subscription_payment` | `payment_reference`, `provider` (`demo`), `status`, `plan_id`, `amount`, `currency`, `method` ; jamais de donnée carte |
| `subscription_payment_succeeded` | Paiement d'abonnement simulé validé (ADR-035) | `subscription_payment` | statut avant (`pending`) et après (`approved`), `payment_reference`, `plan_id`, `amount`, `currency`, `method` (`demo`) |
| `admin_action` | Action admin explicite | sujet concerné | `action`, avant et après |
| `auth_registered` | Inscription d'un client ou d'un restaurateur (#59, #74) | `user` | `role` |
| `auth_login_succeeded` | Connexion réussie | `user` | `method` (`email` ou `phone`), `role` |
| `auth_login_failed` | Échec de connexion | `user` si connu, sinon aucun | `method` uniquement |
| `auth_logout` | Déconnexion | `user` | aucun |
| `auth_password_reset_requested` | Demande de réinitialisation | `user` | aucun |
| `auth_password_reset` | Mot de passe réinitialisé | `user` | aucun |
| `auth_email_verified` | Email vérifié | `user` | aucun |
| `client_profile_updated` | Mise à jour du profil client (#74) | `user` | `changed_fields`, noms des champs seulement |
| `client_profile_update_rejected` | Mot de passe actuel refusé lors d'un changement d'identifiant (#74) | `user` | `reason` |

Les événements d'authentification ne contiennent jamais l'email, le
téléphone, le mot de passe, le jeton de réinitialisation ni le lien signé. Le
type d'identifiant (`email` ou `phone`) suffit au support ; la valeur reste
hors du journal (PII). Un échec de connexion et une demande de
réinitialisation sont des actions anonymes : ils sont enregistrés avec
l'acteur `system`, le compte connu restant le sujet. Un compte inconnu n'a
aucun sujet.

Les événements de profil client (#74) suivent la même règle : le journal ne
reçoit jamais l'ancienne ni la nouvelle valeur d'un email, d'un téléphone ou
d'un nom. `client_profile_updated` ne porte que la liste `changed_fields` ;
`client_profile_update_rejected` ne porte que le motif `current_password`.
L'alerte envoyée à l'ancienne adresse et la révocation des autres sessions ne
sont pas recopiées dans le journal, qui garde l'identifiant du compte et les
noms des champs.

Les événements d'onboarding (ticket #60) suivent la même règle : le téléphone,
l'email et l'adresse de la fiche sont expurgés par `AuditPayload`, et le texte
libre du motif de refus ou de suspension n'est pas recopié dans le journal. Le
payload garde `reason_present` et `reason_length` ; la valeur reste sur
`restaurants.onboarding_reason`, visible par le restaurateur concerné.

La fiche et les horaires (ticket #61) passent par l'observateur de modèle
`RestaurantAuditObserver` : une sauvegarde produit un seul `restaurant_updated`
avec les champs réellement modifiés. Les valeurs sont castées avant écriture,
donc `opening_hours` apparaît en objet JSON et non en chaîne. Le nom, la ville,
la cuisine, la fourchette de prix et les horaires restent lisibles dans le
journal ; `phone`, `email` et `address` sont remplacés par `[REDACTED]`.

Les événements photo (#63) suivent la même règle de minimisation : ils portent
le type de collection, l'UUID du média, son type MIME et sa taille, jamais le
nom d'origine du fichier ni l'URL signée. Une URL signée est une capacité
d'accès ; la recopier dans le journal l'aurait rendue lisible par tout lecteur
du journal. Le payload d'un plat résume la photo par `image_present`.

Les hooks de commande, paiement et remboursement sont posés au niveau modèle
dans `OrderAuditObserver` : les endpoints des lots suivants n'ont rien à
dupliquer. Les hooks `paymentSucceeded()` et `paymentRefunded()` acceptent en
plus le montant, la devise et la référence du prestataire vérifiés ; sans ces
arguments, ils retombent sur le total et la devise de la commande. Le lot
paiement doit passer le montant réellement capturé ou remboursé, jamais le
seul retour navigateur. Les actions admin qui modifient un sujet passeront par
`AuditRecorder::adminAction()`, qui refuse un acteur dont le rôle n'est pas
`admin` ; les lectures de support #75 ont leurs hooks dédiés pour distinguer
consultation et révélation.

Les remboursements (#84) ont leurs hooks dédiés, tous avec l'acteur admin et
le sujet `refund` : `refund_requested`, `refund_approved`, `refund_processed`
et `refund_failed`. Le motif libre peut contenir des données personnelles : le
journal ne garde que `reason_present` et `reason_length`, la valeur restant sur
`refunds.reason`. Les transitions `refund_processed` et `refund_failed`
portent le statut avant et après, comme `payment_status_changed`. Le moyen
(`mtn_mobile_money`, `moov_money`, `celtiis_cash`, `card` ou `other`) est un
libellé, jamais un numéro de carte. Un timeout de prestataire passe la demande
en `manual` sans libérer le montant : `refund_failed` porte alors le statut
avant `processing` et le statut après `manual`. Un remboursement qui couvre le
paiement produit en plus le `payment_refunded` déjà porté par l'observateur de
commande. `settlement_recorded` garde les montants et le nombre de paiements,
jamais une coordonnée bancaire.

La commande invitée (#72) n'ajoute aucun événement : `order_created` et
`order_status_changed` restent la source. Le payload de création ne contient
ni nom, ni téléphone, ni adresse, ni notes, ni clé d'idempotence, ni référence
publique. Une commande sans `client_id` est donc traçable par son sujet
`order` et son total, sans conserver de PII supplémentaire.

Le support admin (#75) écrit deux événements distincts. `admin_order_viewed`
prouve la consultation du détail (et de la révélation, qui est aussi un accès)
sans recopier de PII ni la référence publique : le sujet `order` et son
identifiant suffisent, comme pour `order_created`. `admin_order_personal_data_revealed` prouve l'action
explicite et ne garde que les noms des champs révélés (`customer_phone`,
`delivery_address`, `delivery_notes`, `cancellation_reason`) ; les valeurs
restent sur la commande. Ces deux écritures sont synchrones, avant la réponse :
une file ou un worker indisponible ne peut pas renvoyer des PII sans preuve.
Une révocation de rôle admin ne supprime pas ces traces, qui restent rattachées
à l'acteur et à la requête.

L'écriture passe par `WriteAuditEvent`, mis en file après le commit. Le worker
`queue:work` du service compose `worker` exécute l'insertion ; la commande
`php artisan queue:work` suffit hors compose.

## 4. Données sensibles et PII

- Le service expurge les clés contenant un mot de passe, token, secret, clé
  d'API, en-tête d'autorisation, cookie, session, donnée carte, IBAN,
  signature, téléphone, email ou adresse : la valeur stockée est
  `[REDACTED]`. `AuditPayload` isole cette étape du service d'écriture, et le
  job `WriteAuditEvent` la réapplique au stockage.
- Une modification de `phone`, `email` ou `address` d'un restaurant reste
  donc traçable par le nom du champ et l'acteur, sans conserver la valeur
  personnelle. Les écrans admin futurs doivent exposer ces champs avec le
  même masquage.
- Un payload dont la sérialisation dépasse `audit.max_payload_bytes`
  (32768 par défaut, assez pour une description de fiche de 2000 caractères
  non ASCII) est remplacé par `{"_truncated": true, "_bytes": ...}`.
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

`php artisan audit:prune-failed` supprime uniquement les jobs
`WriteAuditEvent` en échec depuis plus de 48 h. La rétention est fixe, sans
option `--hours`, pour ne pas raccourcir la conservation d'une preuve. Les
autres jobs en échec gardent leur propre politique : la purge globale
`queue:prune-failed` n'est pas planifiée, afin de ne pas effacer un échec de
paiement ou de remboursement au bout de 48 h.

Le service compose `scheduler` exécute `php artisan schedule:work` : sans lui,
les commandes planifiées ne tournent pas et la rétention n'est pas appliquée.
En production, le scheduler doit être lancé par le cron de la plateforme.

**Ne jamais rollback la migration `2026_11_23_000001_create_audit_events_table`** :
son `down()` supprime la table, donc tout le journal. Une évolution de schéma
passe par une migration additive, jamais par un rollback destructif.

Le contexte de requête est posé par le middleware `AssignRequestId`, qui
reprend un identifiant entrant sûr (1 à 64 caractères alphanumériques, `.`,
`_`, `:` ou `-`) ou génère un ULID, puis le renvoie dans `X-Request-Id`.

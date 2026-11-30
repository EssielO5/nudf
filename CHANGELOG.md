```
Version      : 0.1.2
Auteur       : Joker
Date         : 2026-08-13
Compatibilité: AICP 1.x · APC 1.x
Statut       : Bootstrap
```

# CHANGELOG

> Journal de toutes les modifications du projet.
> Conformément à l'AICP §3 et à l'APC, **toute intervention** y est consignée.

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le versionnement [SemVer](https://semver.org/lang/fr/) (à partir de la version 0.2.0).

---

## [Non publié] : Plans et abonnement gratuit (#85)

### Ajouté
- Table `plans` configurable (code unique, nom, prix en centimes, devise,
  période, limites, état) et plan `free` créé depuis `config/plans.php`, sans
  nom ni prix d'offre payante en dur dans une migration (ADR-033).
- `subscriptions.plan_id` avec backfill vers `free`, `subscriptions.status`
  (`trialing`, `active`, `past_due`, `cancelled`, `expired`), date de fin
  facultative et index unique partiel garantissant un seul abonnement actif
  par restaurant. L'ancien ENUM `plan` reste en base comme trace mais n'est
  plus lu par le domaine.
- Plan gratuit par défaut pour tout restaurant sans abonnement actif, et
  création de l'abonnement gratuit à l'onboarding.
- `GET /api/v1/admin/plans` et
  `POST /api/v1/admin/restaurants/{restaurant}/plan` : l'admin ne fournit qu'un
  code de plan, le prix et la devise sont relus en base, un plan inconnu ou
  inactif est refusé en 422, et toute assignation réussie est auditée en
  `subscription_changed`.
- `GET /api/v1/restaurant/subscription` en lecture seule et plan réel dans
  `GET /api/v1/restaurant/dashboard/stats` ; le tableau de bord affiche le nom,
  le prix, la période et le statut du serveur.
- Quota `admin-plans` (10 req/min par admin) et tests négatifs 401, 403, 422,
  plan inconnu, plan inactif, prix ou devise client refusés, compatibilité avec
  les anciens abonnements et absence de blocage pendant le pilote.

### Corrigé (revue sécurité)
- Audit d'assignation atomique : les instantanés avant et après sont capturés
  dans la même transaction, sous le verrou de la fiche, et toute assignation
  réussie est journalisée, y compris une réassignation identique.
- La relation `Restaurant::activeSubscription` filtre `is_active` dans la
  sous-requête `ofMany` : une ligne inactive plus récente ne masque plus
  l'abonnement actif dans la liste admin.
- La Policy d'assignation est vérifiée avant le chargement de la fiche, pour
  fermer l'oracle 403/404 si le middleware de rôle régressait.
- Tests négatifs complémentaires : client 403 sur l'assignation, plan supprimé
  logiquement, restaurant supprimé logiquement, réassignation identique auditée
  et relation d'abonnement actif avec une ligne inactive plus récente.

### Notes
- Aucune facturation automatique, aucune commission et aucun blocage de
  fonctionnalité : les limites de `plans` restent informatives pendant le
  pilote. Les offres payantes seront saisies en base plus tard.
- Aucune donnée de paiement, aucun secret et aucune coordonnée bancaire dans
  les réponses de plans ou d'abonnement.

---

## [Non publié] : Remboursements et reversements (#84)

### Ajouté
- Demandes de remboursement admin avec motif, montant, clé d'idempotence et
  verrou sur le paiement : un rejeu renvoie la même demande, un cumul ne peut
  pas dépasser le montant payé, et un remboursement terminé couvre le paiement
  sans jamais le dépasser. Un paiement déjà reversé ne peut plus être remboursé.
- Remboursement MTN automatique via FedaPay (payout Mobile Money configurable),
  Moov, Celtiis et carte marqués manuels puis clos par l'admin. Un timeout du
  prestataire passe la demande en manuel sans libérer le montant : l'admin
  vérifie avant de clôturer, pour éviter un second payout.
- Audit `refund_requested`, `refund_approved`, `refund_processed` et
  `refund_failed`, avec le statut avant et après pour les transitions, et
  `settlement_recorded` pour chaque reversement.
- Statut du remboursement visible par le client dans le détail de commande,
  l'historique et le suivi invité, plus
  `GET /api/v1/client/orders/{reference}/refunds`.
- Reversements restaurant : brut calculé depuis les paiements approuvés non
  reversés, frais FedaPay depuis `payments.fees` (1,8 % Mobile Money, 3,6 %
  carte par défaut), net = brut - frais. `payments.settlement_id` empêche un
  double reversement.
- Écrans admin de remboursement dans le détail de commande et de reversement
  dans `/admin/reversements`, et section remboursement dans le suivi client.
- Quotas `admin-refunds` et `admin-settlements` (10 req/min par admin) ; tests
  négatifs 401, 403 et 429, tests Feature MTN automatique, moyens manuels,
  plafond, rejeu, statut client, audit et frais configurables, test E2E
  admin rembourse et client voit le statut.

### Corrigé
- Aucun montant de remboursement ou de reversement n'est accepté du client :
  le serveur relit le paiement et la configuration des frais.
- Aucune donnée carte n'entre dans l'API, la table `refunds` ou le journal ;
  les routes de remboursement refusent explicitement `card_number`, `cvv` et
  les champs voisins.

---

## [Non publié] : Expiration, relance et suivi de paiement (#83)

### Ajouté
- Réconciliation de toutes les tentatives avec le prestataire avant
  l'expiration : un paiement approuvé juste avant l'échéance crédite la
  commande au lieu de l'annuler, y compris sur une ancienne tentative
  terminale. Une tentative `pending` expire aussi après une annulation de la
  commande. La relance d'une commande annulée, payée ou terminée est refusée
  par `409` (`PAYMENT_ORDER_CANCELLED`, `PAYMENT_ALREADY_SUCCEEDED`).
- Notification client dédiée par email à chaque transition de paiement
  (succès, refus, annulation, expiration, remboursement), en complément de
  l'email d'annulation de commande. Une commande en ligne impayée n'envoie
  aucun email au restaurant.
- Libellé client « En attente du paiement » tant que la commande en ligne
  n'est pas réglée, et panneau « Paiement à relancer » après un échec.
- Tests Feature : expiration réconciliée, tentative terminale approuvée en
  retard, audit `PAYMENT_EXPIRED`, notifications succès/échec/expiration,
  invisibilité restaurant, relance interdite, remboursement après annulation.
- Audit `payment_failed` à chaque expiration locale et transition terminale
  relue, et événement d'analyse `payment_status_changed` pour les échecs,
  expirations et relances, sans aucun payload prestataire.
- Test E2E : paiement refusé, relance, succès sur la même commande.

### Corrigé
- Les emails affichent désormais les montants convertis de centimes en XOF
  (5 500 centimes = 55 XOF), via le formateur commun `App\Support\Money`, et
  échappent le montant et la devise.
- La réconciliation est fermée par défaut : une lecture prestataire en échec ou
  incohérente laisse la tentative en attente, n'annule plus la commande et fait
  répondre `502 PAYMENT_STATUS_FETCH_FAILED` à `start` et `retry` au lieu
  d'ouvrir une nouvelle tentative. Un `approved` non vérifiable marque le
  remboursement à traiter (`PAYMENT_UNVERIFIED_APPROVAL`).
- L'audit `payment_failed` n'est plus dupliqué quand une transition terminale
  est rejouée ou gagnée par un webhook concurrent.
- Une expiration pour impayé revérifie `paid_at` et le statut de paiement sous
  le verrou de la commande, pour ne jamais annuler une commande créditée entre
  la lecture et la transition.

### Sécurité
- Chaque expiration locale écrit `payment_failed` avec sa référence marchande,
  sans PII ni payload prestataire.
- Une tentative `pending` ne peut plus être relancée sur une commande annulée.
- Un email d'annulation de commande en ligne impayée n'est jamais envoyé au
  restaurant.
- Les réponses de statut et de relance sont minimales : ni nom, ni téléphone,
  ni adresse, ni notes, ni lignes, ni `payment_start_url` ; le statut ne
  re-signe pas les liens, seule une nouvelle tentative signe les siens.
- Les emails échappent le montant formaté et la devise.

---

## [Non publié] : Paiement en ligne FedaPay (#82)

### Ajouté
- ADR-032 : cycle de paiement en ligne, abstraction `PaymentProvider`, mapping
  des statuts et politique de webhook.
- Tables additives `payments` (soft delete) et `payment_events`, et
  `orders.paid_at`. Chaque tentative porte une `merchant_reference` unique ;
  une seule tentative active par commande. Les événements sont dédupliqués par
  identifiant prestataire, leur payload est expurgé (aucune PII, aucune carte)
  et un trigger PostgreSQL protège les champs de preuve en append-only.
- Adaptateur FedaPay sandbox et faux provider local, choisis par
  `PAYMENT_PROVIDER`. Les clés restent uniquement dans l'environnement. Les
  montants restent en centimes dans le domaine et sont convertis en unités
  XOF entières à la frontière FedaPay (refus si le total n'est pas divisible
  par 100).
- Routes signées `POST /api/v1/payments/start/{order}`,
  `GET /api/v1/payments/{payment}/status` et
  `POST /api/v1/payments/{payment}/retry`, plus le webhook
  `POST /api/v1/webhooks/fedapay` (signature, timestamp, rejeu).
- Checkout cash ou Mobile Money, redirection FedaPay, page de retour
  `/{locale}/paiement/retour` avec attente, actualisation et nouvelle
  tentative, et reprise du paiement depuis la confirmation ou le suivi.
- Une commande en ligne n'est visible du restaurant qu'après un paiement
  réussi ; une commande annulée reste invisible même si un paiement tardif
  arrive. L'email de nouvelle commande part au succès. Le délai d'acceptation
  court à partir de `paid_at`.
- Un paiement reçu après annulation, ou une commande annulée après paiement,
  marque un remboursement à traiter (`payment_refund_required`). Aucun
  remboursement automatique n'est promis au lot 5.
- Audit `payment_initiated`, `payment_failed`, `payment_refund_required` et
  `payment_webhook_received` ; quotas `payment-initiate`, `payment-status`,
  `payment-retry` et `payment-webhook`.

### Corrigé
- `orders:expire` distingue les commandes cash, les commandes en ligne payées
  et les paiements en ligne expirés, sans faire vieillir une commande non
  payée depuis sa création.

## [Non publié] : Revue sécurité #82

### Corrigé
- Double débit : `start` et `retry` relisent le prestataire avant de remplacer
  une tentative expirée ; une charge approuvée qui ne peut pas être créditée
  (seconde tentative déjà approuvée) est marquée `refund_required_at` et
  auditée, au lieu d'être ignorée.
- Garde-fous de déploiement : `PAYMENT_PROVIDER=fake` est refusé en staging et
  en production, `FEDAPAY_SECRET_KEY` et `FEDAPAY_WEBHOOK_SECRET` sont
  obligatoires, un sandbox en production exige `PAYMENTS_ALLOW_SANDBOX=true`,
  et `PAYMENTS_RETURN_URL` doit être HTTPS. Un `PAYMENT_PROVIDER` inconnu
  refuse le boot.
- Signature de webhook malformée : le SDK ne peut plus provoquer un 500, le
  refus reste `401 PAYMENT_WEBHOOK_SIGNATURE_INVALID` ; la tolérance de
  timestamp ne peut plus être désactivée par une valeur 0.
- Audit : les webhooks ignorés sont tracés `ignored`, les charges non capturées
  `refund_required`, et un échec tardif ne produit plus un faux
  `payment_failed`.
- Statut relu : un `approved` sans montant ni devise est refusé, comme pour le
  webhook.
- Expiration : une commande `mobile_money` sans tentative de paiement est
  annulée après la fenêtre de checkout, avec le motif de paiement.
- Probes : `payment-link-probe` borne les URLs signées invalides avant
  `signed` ; les signatures invalides sont journalisées sans payload ni PII.

### Ajouté
- Tests négatifs : double débit, signature malformée, payload invalide,
  paiement inconnu, 404 paiement, URL expirée, 429 statut et webhook,
  append-only DELETE/TRUNCATE, garde-fous de déploiement et expiration sans
  tentative.
- Limiteur `payment-link-probe` et variable `PAYMENTS_ALLOW_SANDBOX`.
- Ticket #86 pour les suites : minimisation de la réponse de statut, smoke
  FedaPay sandbox réel, réconciliation #83, back-office #84 et isolation de la
  base de test.

## [Non publié] : Revue sécurité #74

### Corrigé
- Service worker : les réponses d'API et les écrans privés (`/compte`,
  checkout, commandes, back-office) passent en `NetworkOnly` ; les pages
  correspondantes reçoivent `Cache-Control: no-store` et
  `X-Robots-Tag: noindex`. Le cache HTTP `no-store` seul ne suffit pas à
  Workbox.
- Connexion et déconnexion : les caches Workbox `pages`, `pages-rsc`,
  `pages-rsc-prefetch`, `apis` et `cross-origin` sont supprimés, puis la page
  de connexion est rechargée complètement pour vider aussi le cache routeur de
  Next.
- Changement d'email ou de téléphone : l'ancienne adresse email est alertée
  quand elle existe, et les autres sessions et tokens du compte sont révoqués.
  La session ou le token qui effectue la modification reste valide.
- Tests négatifs ajoutés : CSRF stateful des écritures client, champs serveur
  interdits sur le profil (rôle, mot de passe, vérification), nom conservé
  comme texte, limite 429 de l'annulation et motifs PWA hors cache.
- Catalogue `docs/annexes/audit-events.md` complété avec
  `client_profile_updated` et `client_profile_update_rejected` ; la
  description de `auth_registered` couvre désormais les clients.

## [Non publié] : Compte client et historique (#74)

### Ajouté
- Inscription client optionnelle via `POST /api/v1/auth/register` avec
  `role: client`, un email ou un téléphone et un mot de passe. Un client peut
  n'avoir qu'un identifiant ; `users.email` devient nullable et `users.locale`
  conserve la langue du compte.
- Profil client : `GET` et `PUT /api/v1/client/profile` pour le nom, l'email,
  le téléphone et la locale. Changer un identifiant de connexion exige le mot
  de passe actuel, alerte l'ancienne adresse et révoque les autres sessions et
  tokens.
- Historique et détail : `GET /api/v1/client/orders` et
  `GET /api/v1/client/orders/{reference}`. Une commande d'un autre client ou
  une commande invitée répond 404.
- Commande liée : `POST /api/v1/client/orders` reprend le contrat de #72 et
  pose `client_id` depuis la session. La commande invitée reste inchangée et
  ne s'attache jamais automatiquement.
- Annulation d'une commande de compte avant acceptation :
  `POST /api/v1/client/orders/{reference}/cancel`.
- Écrans web `/{locale}/compte` et `/{locale}/compte/inscription`, détail
  `/{locale}/compte/commandes/{reference}`, formulaire de préférences et
  redirection de connexion selon le rôle.
- Checkout connecté : une commande passée avec un compte apparaît dans
  l'historique ; la confirmation renvoie vers le compte.

### Sécurité
- `role:client` sur toutes les routes client, `UserPolicy` et `OrderPolicy`.
- Rejeu d'idempotence borné au compte : une clé de commande de compte ne
  rend jamais la commande à un invité ou à un autre client.
- Le suivi public refuse toujours les commandes `client_id` non nul.
- Quotas `client-orders` (30 lectures/min), `client-order-create`
  (10 créations/min), `client-order-cancel` (10 annulations/min) et
  `client-profile` (10 mises à jour/min) par compte ; `auth` reste à
  10/min par IP.
- Audit `client_profile_updated` avec les noms des champs seulement et
  `client_profile_update_rejected` pour un mot de passe actuel refusé ; aucune
  PII dans l'audit, les logs ou les réponses de commande (téléphone masqué).
- Tests négatifs 401, 403, 404, IDOR et isolation entre clients, CSRF stateful,
  accessibilité clavier des formulaires.

### Documentation
- ADR-030 : compte client, historique et préférences.
- Contrat `docs/annexes/endpoints-v1.md` et quotas
  `docs/annexes/rate-limits-v1.md`.
- Google OAuth documenté comme différé et bloqué tant que les credentials ne
  sont pas fournis.

### Reste
- La réinitialisation d'un compte client sans email reste bloquée par
  l'absence de fournisseur SMS (ADR-018). Le compte peut ajouter un email
  depuis son profil pour utiliser le lien de réinitialisation existant.
- La validation Playwright complète sur build de production, avec service
  worker actif et contrôle du Cache Storage, reste suivie dans #79.
- Les favoris, la messagerie, les avis, les notifications et la suppression de
  compte restent des extensions ultérieures.

## [Non publié] : Animations et finition du parcours (#76)

### Ajouté
- Retour d'ajout au panier non bloquant : pastille « Ajouté au panier »
  pendant 1,8 s, compteur d'en-tête animé et annonce live conservée.
- Grammaire de mouvement partagée dans `globals.css` : page qui se pose,
  étapes qui apparaissent, confirmation d'ajout et rail de statut. Tout passe
  par `transform` et `opacity`, et `prefers-reduced-motion` coupe le mouvement.
- Panier et checkout : squelettes stables, le panier réservant une toile de
  42 rem sur mobile (18 rem sur desktop) et le checkout celle du formulaire.
  Le compteur d'en-tête réserve sa largeur pour ne pas décaler l'icône. Le
  checkout numérote ses quatre étapes et anime l'adresse de livraison quand
  elle apparaît.
- Confirmation : référence mise en avant, copie accessible au clavier et au
  lecteur d'écran, statut coloré. Le suivi gagne un rail de progression
  (attente, acceptée, préparation, prête, terminée) qui bat une fois au
  changement de statut ; la notice du suivi, seule région live, annonce le
  nouveau statut.
- Les boutons de rafraîchissement, d'annulation et de confirmation gardent le
  focus avec `aria-disabled` au lieu de `disabled`.
- Tests : Vitest sur `orderProgressFor`, `copyText` (asynchrone et repli) et la
  couverture des statuts du contrat, Playwright ajout, panier, checkout,
  confirmation, suivi, mouvement réduit, contenus longs et HTML dans le nom,
  l'adresse, la note et le motif d'annulation, copie au clavier (asynchrone et
  repli).
- Mesure : `docs/perf/animations-2026-11-27.md` (Lighthouse mobile 90/90/90 sur
  la fiche publique, 95/95/95 sur le panier vide, CLS 0 sur le panier, le
  checkout et la confirmation).

### Sécurité
- Aucun HTML utilisateur injecté : les animations ne reçoivent que des classes
  fixes et la référence serveur.
- Aucune dépendance ajoutée ; le First Load JS partagé reste à 105 kB.
- La Permissions-Policy autorise `clipboard-write=(self)` pour la copie de la
  référence sur geste utilisateur et refuse `clipboard-read`. Décision
  ADR-031, renumérotée depuis ADR-030 pour éviter la collision avec le compte
  client ; l'annexe `docs/annexes/security-headers.md` est mise à jour.
- Aucune commande, aucun téléphone et aucune adresse dans une animation ou un
  journal ; la copie ne transmet que la référence, par l'API asynchrone avec
  repli zone texte, jamais par une lecture du presse-papiers.
- Tests négatifs : contenu long et HTML dans le nom, l'adresse, la note et le
  motif d'annulation restent du texte, aucune exécution ;
  `prefers-reduced-motion` supprime le mouvement, le clavier et les régions
  live restent intacts.

### Reste
- La suite E2E complète reste à 118/120 : l'échec `admin-orders.spec.ts`
  relève de #75, et le comptage de la liste Béninoise dépend des fixtures
  parallèles (8/8 lorsqu'il tourne seul). Les 12 parcours du ticket passent.

## [Non publié] : Admin commandes en lecture (#75)

### Ajouté
- API admin en lecture seule : `GET /api/v1/admin/orders` (filtres statut,
  restaurant et période, pagination bornée), `GET /api/v1/admin/orders/{id}` et
  `GET /api/v1/admin/orders/restaurants` (options du filtre, réduites à `id` et
  `name`). Aucune route ne change le statut d'une commande ; la liste n'expose
  ni nom du client ni coordonnée.
- `POST /api/v1/admin/orders/{id}/reveal` : révélation explicite du téléphone,
  de l'adresse, de la note et du motif d'annulation du client. La réponse
  masque par défaut et `personal_data.masked_fields` nomme les champs cachés.
- Back-office `/{locale}/admin/commandes` : table accessible, filtres, page de
  détail, états vide, chargement et erreur, navigation admin commune.
- Audit `admin_order_viewed` à chaque détail (la révélation compte aussi comme
  un accès) et `admin_order_personal_data_revealed` à chaque révélation. Les
  deux écritures sont synchrones avant la réponse : une panne de worker ne peut
  pas renvoyer des PII sans preuve. Les payloads ne contiennent que le statut,
  le mode et les noms de champs, jamais les valeurs personnelles ni la
  référence publique.
- Quotas dédiés `admin-orders` (30 req/min par admin) et
  `admin-order-reveals` (10 req/min par admin).
- Index partiel `idx_orders_created_at` pour une période admin seule ; les
  filtres statut et restaurant restent couverts par les index existants
  `(status, created_at)` et `(restaurant_id, created_at)`.
- Tests Feature (listes, pagination, filtres, détail, 401/403, révélation
  auditée, absence de mutation, quotas, CSRF), contrat Vitest et E2E admin
  (filtres, accessibilité, révélation, XSS).

### Corrigé (revue sécurité)
- Écrans admin exclus du cache du service worker (`NetworkOnly`) et servis en
  `no-store` ; les caches privés sont purgés à la connexion et à la déconnexion
  (`pwa-caches.ts`). Le détail masqué ne survit plus à la session.
- `OrderPolicy::view` refuse un restaurant supprimé logiquement : la relation
  `withTrashed` reste pour l'historique admin et le suivi public, mais l'ancien
  propriétaire ne retrouve pas l'accès à ses commandes.
- Audit `admin_order_viewed` sans la référence publique, aligné sur la
  minimisation de `order_created` ; le sujet `order` suffit.
- Options du filtre restaurant bornées (`q`, `limit` 1..500, défaut 100) ; la
  recherche UI pour les annuaires de plus de 500 fiches est suivie dans #80.
- Test négatif : une commande supprimée logiquement est absente de la liste et
  répond 404 au détail et à la révélation.

### Sécurité
- Lecture seule, rôle `admin` et Policy en seconde barrière ; un client ou un
  restaurateur reçoit 403 sur la liste, le détail et la révélation.
- PII masquées par défaut, aucune PII dans les payloads d'audit, les accès au
  détail et les révélations sont tracés séparément. La liste ne porte aucun nom
  ni coordonnée ; le détail est la seule surface qui expose le client.
- Aucune nouvelle table ni modification de colonne : l'index partiel
  `idx_orders_created_at` est ajouté par migration additive, à côté des index
  existants de statut et de restaurant.

### Suites
- #80 : recherche restaurant au-delà de 500 fiches, décision sur le nom du
  client, portée de `withTrashed`, vérification PWA en build de production et
  note #76 obsolète.

## [Non publié] : Revue sécurité #73

### Corrigé
- Les emails du cycle de commande sont mis en file après le commit
  (`ShouldQueue` non requis, `Mail::queue`) : un SMTP lent ne bloque plus la
  requête ni `orders:expire`. Les échecs d'envoi passent par `failed_jobs` et
  par `failed()` des mailables ; les journaux ne contiennent aucune PII.
- Purge `mail:prune-failed` des emails en file en échec après 48 heures : le
  payload contient l'adresse du destinataire, sans toucher aux échecs de
  paiement ou de remboursement.
- Le motif d'annulation ou de refus est couvert par des tests XSS : HTML de
  `OrderStatusUpdate`, écran client et écran restaurant. Les textes restent
  échappés par `e()` et rendus comme du texte par React.
- `PlaceOrderRequest` interdit `cancellation_reason`, champ serveur ajouté par
  #73.
- L'audit des transitions porte l'acteur métier (`client`, `restaurant` ou
  `system`) dans le contexte, en plus de l'acteur authentifié.
- Les champs libres des commandes rejettent les caractères de contrôle et un
  encodage invalide (règle `NoControlCharacters`) : plus de 500 PostgreSQL sur
  un octet nul.
- Le test d'expiration vérifie qu'une commande ancienne déjà acceptée ou en
  préparation n'est jamais annulée.
- Le récapitulatif client affiche un libellé de repli quand le nom a été
  anonymisé.
- E2E : le motif d'annulation malveillant reste du texte dans le suivi client
  et dans le back-office restaurant.

### Reste
- L'anti-spam de la commande invitée (CAPTCHA, OTP SMS, quota par restaurant
  ou par numéro, déduplication) reste une décision produit suivie par #77.
  `Mail::queue` protège la disponibilité, pas la boîte du restaurant.

## [Non publié] : Cycle de commande restaurant et suivi client (#73)

### Ajouté
- Écran restaurant `/{locale}/restaurateur/commandes` : liste filtrée par
  statut, détail client, téléphone, plats, mode et total, avec les actions
  accepter, refuser, préparer, prête et terminée.
- API restaurant : `GET /api/v1/restaurant/orders`,
  `GET /api/v1/restaurant/orders/{id}`, `POST .../accept`, `.../reject`,
  `.../transition` et `.../cancel`. Le périmètre est la fiche du compte, et
  une commande d'un autre restaurant répond 404.
- API publique : `POST /api/v1/orders/cancel` pour annuler avant acceptation,
  avec la même preuve référence + téléphone que le suivi.
- Table `order_status_events` : action, statut avant et après, acteur et motif
  pour chaque transition.
- `orders.cancellation_reason` : motif de refus ou d'annulation affiché au
  client et au restaurant.
- Commande planifiée `orders:expire` : une commande `pending` sans réponse
  depuis 10 minutes (`ORDERS_ACCEPTANCE_TIMEOUT_MINUTES`) est annulée
  automatiquement, avec verrou de ligne pour ne pas courir avec une
  acceptation. L'acceptation revérifie aussi le délai, même si le planificateur
  a du retard.
- Emails : nouvelle commande au restaurant, changements de statut au client
  lié à un compte, annulations au restaurant. Le contenu HTML échappe les
  textes saisis par le client.
- Frise de suivi dans le récapitulatif client : actions `created`, `accepted`,
  `preparing`, `ready`, `completed`, `rejected`, `cancelled`, `expired`, plus
  le motif d'annulation et le rafraîchissement du statut.
- ADR-029 : route publique d'annulation invitée, machine à états, expiration,
  historique `order_status_events`, rétention du motif et emails.

### Sécurité
- Policy `OrderPolicy` sur la lecture et le changement de statut, isolation
  stricte entre restaurants, tests 401, 403, 404 et 422.
- Transitions validées côté serveur dans une transaction verrouillée ;
  `ORDER_INVALID_TRANSITION` et `ORDER_CANCEL_TOO_LATE` couvrent les refus.
- Audit et analyse de chaque transition via les observateurs existants ;
  l'audit ne conserve jamais le texte du motif, seulement sa présence et sa
  longueur. `orders:anonymize` efface aussi le motif d'annulation et les
  motifs de `order_status_events` au-delà de la rétention des commandes
  invitées.
- Rate limits dédiés `order-cancel` (10/min/IP et 10/min par référence),
  `restaurant-orders` (60/min par utilisateur) et `order-actions`
  (30/min par utilisateur).
- Aucune PII dans les journaux d'erreur : l'échec d'un email ne journalise que
  le statut et la classe d'exception.

## [Non publié] : Revue sécurité #72

### Corrigé
- L'empreinte de tentative de commande est hachée (SHA-256, repli
  déterministe sans PII) : `sessionStorage` ne contient plus nom, téléphone,
  adresse ou note en clair.
- Le suivi public `POST /api/v1/orders/track` ne renvoie que les commandes
  invitées ; une commande liée à un compte répond le même `404`.
- La référence publique passe de 6 à 10 caractères aléatoires (environ 51
  bits), avec un quota de 10 suivis/min par référence et IP en plus du
  plafond de 30/min par IP.
- `orders:anonymize` inclut les commandes soft-deleted : les PII anciennes
  disparaissent aussi pour les lignes supprimées logiquement.
- Tests ajoutés : index unique partiel d'idempotence, collision en base,
  absence de clé brute, 415 sur les deux routes, PII absente du stockage
  navigateur et E2E XSS sur le nom et la note.

### Suivi
- #77 : anti-spam de la commande invitée (OTP/CAPTCHA ou acceptation du
  risque), énumération 404/403, plafonds par IP et vérification du rendu
  back-office #73.

## [Non publié] : Panier et commande invité (#72)

### Ajouté
- Panier local mono-restaurant (ADR-028) : ajout, quantité, retrait,
  persistance après rechargement, vidage après commande et confirmation
  explicite lors d'un changement de restaurant.
- Checkout invité sans compte : nom, téléphone, retrait ou livraison
  restaurant, adresse conditionnelle et note. Le paiement en ligne est
  annoncé indisponible ; seul le cash est accepté.
- `POST /api/v1/orders` : création d'une commande invitée en cash, avec
  recalcul serveur du sous-total, des frais de livraison et du total,
  instantané du nom et du prix de chaque plat, et idempotence par clé
  SHA-256.
- `POST /api/v1/orders/track` : suivi par référence et téléphone, sans
  révéler une commande à un couple inconnu.
- Confirmation avec référence et récapitulatif, page de suivi, lien panier
  dans l'en-tête, contrôles d'ajout sur les trois variantes de menu.
- `restaurants.delivery_fee` : frais de livraison du restaurant en centimes
  XOF, exposé dans la fiche publique et la fiche privée.
- ADR-028 : schéma de la commande invitée, types de remise, mapping des
  statuts et règles d'idempotence.
- Contrats Zod partagés des commandes, tests Vitest du panier, tests
  Feature PHPUnit (création, prix, disponibilité, restaurant, idempotence,
  suivi, 422 et 429), E2E panier, checkout, confirmation et clavier.
- Mesure Lighthouse mobile de la fiche publique et du panier dans
  `docs/perf/panier-commande-2026-11-27.md` : fiche à 90 (médiane), panier
  vide à 96 après correction du CLS de chargement.

### Sécurité
- Prix, frais et total toujours recalculés côté serveur ; les totaux envoyés
  par le client sont refusés et un prix attendu différent répond
  `409 ORDER_DISH_PRICE_CHANGED`.
- Validation stricte du restaurant, des plats, des quantités, du téléphone,
  de l'adresse, de la note et de la clé d'idempotence.
- Téléphone de suivi uniquement dans le corps JSON, jamais en query string ;
  réponse avec téléphone masqué et même 404 pour une référence inconnue ou
  un téléphone différent.
- Aucune PII dans les journaux d'audit et d'analyse : `order_created` garde
  le statut, le total et la devise ; aucun nouvel événement n'est ajouté.
- Rate limits dédiés `order-create` (10/min/IP) et `order-track`
  (30/min/IP), avec tests 429.
- Les commandes invitées n'ont pas de Policy car la création est publique
  par conception ; elles restent protégées par la validation, le recalcul
  serveur, l'idempotence et le quota.
- Tests négatifs supplémentaires : les routes de commande restent stateless
  sans cookie de session, le suivi ne renvoie jamais le téléphone complet et
  un nom contenant du HTML reste du texte JSON, rendu par React sans
  `dangerouslySetInnerHTML`.
- La boîte de dialogue de changement de restaurant piège le focus entre ses
  deux actions et se ferme avec Échap.
- Rétention des PII de commande invitée : `orders:anonymize` efface nom,
  téléphone, adresse et note après 365 jours (`ORDERS_GUEST_PII_RETENTION_DAYS`),
  tout en conservant la référence, les lignes, les montants et le statut. La
  rétention est planifiée quotidiennement et testée.

### Corrigé
- Le panier est porté par un store client externe : l'en-tête, les boutons de
  plat et les écrans panier ne re-rendent plus l'arbre serveur pendant
  l'hydratation, ce qui évitait une page dupliquée dans le DOM.
- Après la création d'une fiche, `/restaurateur` recharge l'état serveur pour
  afficher immédiatement le tableau de bord et le statut d'onboarding.
- Le test d'onboarding cible le statut dans son panneau : le tableau de bord
  affiche aussi le libellé « En attente de validation ».

## [Non publié] : Tableau de bord et statistiques (#64)

### Ajouté
- Tableau de bord du restaurateur connecté sur `/restaurateur` : état de la
  fiche et visibilité publique, fraîcheur du menu avec dernier jour de
  vérification, quatre agrégats (vues, clics, commandes, revenus), plan `free`
  du pilote sans facturation et actions rapides (vérifier le menu, modifier la
  fiche, gérer le menu).
- `GET /api/v1/restaurant/dashboard/stats` enrichi avec
  `onboarding_status`, `is_active`, `is_public`, `menu_updated_at`,
  `freshness_days` et `plan { code: "free", is_free: true, price: 0,
  currency: "XOF", billing: "none" }`.
- Vérification du menu depuis le tableau de bord par la session restaurateur,
  sans lien magique ; le lien signé existant reste inchangé.
- États de chargement et d'erreur dédiés, état vide des statistiques, mise en
  page responsive et focus clavier visible.
- Contrats Zod partagés des statistiques enrichies et du plan du pilote.
- Tests Feature : champs de fiche et de fraîcheur, plan gratuit sans
  facturation, PII absente, totaux à zéro, isolation et 401/403 déjà couverts.
- Test E2E : connexion, tableau de bord, état vide, actions rapides,
  vérification du menu, rechargement, clavier et contraste AA.

### Sécurité
- Aucune nouvelle table ni donnée de paiement, de carte ou d'abonnement
  sensible dans la réponse ; le plan est un contrat fermé (`free`, prix 0,
  facturation `none`). Toute offre payante passera par la table `plans`
  (ADR-020), avec un nouveau contrat et une revue paiement (suivi #70).
- Les agrégats restent sans PII et isolés par `RestaurantPolicy::viewStats` ;
  un client, un admin ou un autre restaurateur ne lit rien.
- Aucune lecture de statistiques n'est journalisée dans l'audit : lecture
  privée de ses propres agrégats, sans mutation ni accès admin. Les mutations
  (vérification du menu) restent auditées. Décision à réévaluer si un accès
  admin est ajouté (suivi #70).
- Le nettoyage E2E refuse `nudutin.audit_prune` hors `APP_ENV=local` ou
  `testing` : une spec ne peut plus effacer des traces d'audit réelles.

## [Non publié] : Photos du restaurant et des plats (#63)

### Ajouté
- Téléversement, remplacement et suppression de la photo de couverture et du
  logo (`POST`/`DELETE /api/v1/restaurant/profile/cover` et `/logo`), ainsi
  que de la photo d'un plat (`POST`/`DELETE /api/v1/restaurant/dishes/{id}/image`).
- `GET /api/v1/media/{uuid}/{fichier}` : lecture publique d'une photo par URL
  signée permanente, depuis un disque privé, avec cache d'une heure et
  revalidation.
- Section « Photos » dans l'espace restaurateur (aperçu, remplacement,
  suppression) et contrôle de photo sur chaque ligne de plat du menu.
- Fiche publique : couverture réelle prioritaire sur la photo de démonstration,
  logo dans l'en-tête et vignette de plat dans les trois variantes de menu.
- Contrat partagé : `RestaurantProfileSchema` expose `cover_image` et `logo`.
- Tests Feature : upload, remplacement, suppression, réencodage WebP,
  métadonnées supprimées, orientation EXIF d'un JPEG, contrat public, isolation
  entre restaurants, audit, 413, 415, 422, 502 et 401/403 ; révocation des
  anciennes URLs, image à la borne de 20 Mpx, rejet au-delà, média d'un parent
  supprimé, 429 du budget média et conservation de l'ancienne photo si la
  sauvegarde échoue.
- Test E2E : upload des trois photos, affichage public, suppression et
  disparition côté public de la couverture, du logo et du plat.

### Sécurité
- Type MIME réel lu par `finfo`, taille et dimensions vérifiées, SVG et GIF
  refusés, double extension dangereuse et nom de fichier non sûr rejetés.
- Toute image acceptée est décodée puis réencodée en WebP : EXIF, commentaires
  et charges embarquées disparaissent ; une image de plus de 20 mégapixels est
  refusée avant décodage, pour garder le pic mémoire sous la limite du conteneur.
- Fichiers sur le disque privé `media` (`storage/app/private/media`), jamais
  sous `public/` ; l'URL est signée en HMAC et vérifiée avant lecture. Une
  signature absente, un parent supprimé ou un fichier inconnu répond 404, sans
  révéler le média.
- Le nom publié est généré (`cover-<uuid>.webp`, `logo-<uuid>.webp`,
  `dish-<uuid>.webp`) et ne reprend aucune donnée du nom client.
- Le remplacement prépare le fichier en collection `*_staging` et ne supprime
  l'ancien média qu'après la sauvegarde de la colonne : une panne de
  sauvegarde conserve la photo précédente et son URL.
- La route média a son propre budget `public-media` (900/min/IP), séparé des
  lectures JSON ; un 429 est testé. Les uploads et suppressions passent par
  `throttle:uploads` (10/min/utilisateur, 30/min/IP).
- Policies `updateProfile` et `DishPolicy::update` : un plat d'un autre
  restaurant répond 404 `DISH_NOT_FOUND`.
- Audit de chaque upload, remplacement et suppression avec les métadonnées du
  média, jamais le nom d'origine ni l'URL signée ; les payloads de plat
  portent `image_present`, pas l'URL.
- Le champ `image` reste interdit dans les charges JSON : la photo se gère
  uniquement par les routes multipart.

### Performance
- Réencodage WebP et bornes de taille (2000 px couverture, 512 px logo,
  1600 px plat), `sizes` explicites, `priority` sur la couverture et cache
  `minimumCacheTTL` d'une heure dans Next. Mesure Lighthouse et CLS consignée
  dans `docs/perf/photos-2026-11-27.md` (95-96 performance, CLS 0) ; elle a
  été faite avec l'ancien TTL d'un an et reste à rejouer.

### Revue sécurité #63
- Cache média ramené de un an immuable à une heure avec revalidation, côté API
  et côté optimiseur Next : une photo supprimée redevient indisponible dans la
  fenêtre de cache au lieu d'y rester un an.
- Quota de stockage par restaurant (300 Mo par défaut) vérifié sous verrou de
  la fiche, en plus des limites par fichier. Un dépassement répond 422
  `VALIDATION_FAILED` sans créer de média.
- Limiteur `uploads` (10/min/utilisateur, 30/min/IP) et limiteur média séparé
  `public-media` (900/min/IP). Un menu à cache froid n'affame plus les lectures
  JSON.
- Remplacement et suppression sérialisés par un verrou de la fiche : deux
  uploads concurrents ne peuvent plus supprimer le staging de l'autre.
  `media:prune` purge les brouillons orphelins chaque jour.
- URLs signées dérivées d'APP_KEY par HKDF ; `media:resign` régénère les
  colonnes après une rotation de clé.
- Collections média limitées à `image/webp`, contrôle MIME renforcé dans la
  route de lecture, colonnes photo retirées du mass assignment, champs photo
  `prohibited` dans les formulaires de fiche et d'onboarding.
- Fichier temporaire créé directement en 0600, sans `unlink`/`touch` ; corps
  au-delà de l'enveloppe PHP refusé en 413 `UPLOAD_FILE_TOO_LARGE` ; disque
  local non servi par une route `/storage`.
- Tests ajoutés : quota, payload d'audit sans URL signée, borne de 20 Mpx,
  rotation d'APP_KEY, purge des staging, content-length, champs photo refusés,
  budget média séparé et stockage privé non signé.
- Points laissés au suivi : révocation des photos d'une fiche suspendue ou
  supprimée, test CSRF 419 multipart (le middleware est désactivé en test) et
  remesure Lighthouse/CDN avec le TTL d'une heure. Voir #71.

### Vérification
- `pnpm check:ci:full` vert : Pint, 446 tests PHPUnit, 158 tests Vitest,
  garde-fous, `pnpm check:security` et e2e de contrat.
- E2E photos vert sur build de production : upload, affichage public,
  suppression et disparition des trois photos.
- Lighthouse 13.5.0 mobile sur build de production : performance 95-96,
  accessibilité 100, bonnes pratiques 100, SEO 100, CLS 0.

## [Non publié] : Menu complet du restaurateur (#62)

### Ajouté
- CRUD authentifié des catégories et des plats
  (`/api/v1/restaurant/categories` et `/api/v1/restaurant/dishes`) : création,
  modification, suppression logique, réordonnancement complet des catégories
  et bascule explicite de disponibilité.
- `GET /api/v1/restaurant/menu` : menu privé complet, plats indisponibles et
  sans catégorie inclus, avec `menu_updated_at` et `freshness_days`.
- `POST /api/v1/restaurant/menu/verify` : vérification du menu du jour par le
  restaurateur connecté ; le badge public passe à « Vérifié aujourd'hui ».
- Éditeur web « Gérer votre menu » dans l'espace restaurateur : catégories
  (ajout, renommage, ordre, suppression), plats (ajout, modification, prix en
  FCFA converti en centimes, ingrédients, allergènes, disponibilité, mise en
  avant) et confirmation du menu. Les allergènes sont aussi affichés sur le
  menu public.
- Contrats Zod partagés du menu privé, des charges utiles et des réponses
  d'écriture.
- Tests Feature : catégories, ordre, suppression refusée si des plats restent,
  noms en double même supprimés, plats, prix négatif, allergènes, disponibilité,
  isolation entre restaurants, vérification du menu, audit, CSRF, 401/403/404/
  422/429.
- Test E2E : connexion, création et renommage d'une catégorie, ajout,
  modification, bascule et suppression d'un plat, réordonnancement, suppression
  de la catégorie vide, vérification publique et XSS rendu en texte.

### Sécurité
- Policies `CategoryPolicy` et `DishPolicy` (propriétaire uniquement), plus
  `viewMenu` et `verifyMenu` sur `RestaurantPolicy`, vérifiées directement par
  test (`Gate::allows`) en plus des middlewares `role:restaurant`, `verified`,
  `throttle:api` et du CSRF stateful.
- Aucun identifiant de restaurant dans les URL : catégorie ou plat d'un autre
  restaurant répond 404, jamais 403, pour ne pas révéler son existence.
- Champs serveur (`restaurant_id`, identifiants, dates, `deleted_at`) refusés
  par `prohibited`. Prix entier strictement positif et borné, catégorie
  obligatoire pour qu'un plat reste visible publiquement, listes d'ingrédients
  et d'allergènes bornées, allergènes limités aux codes standardisés d'ADR-004
  §4, menu plafonné à 50 catégories et 500 plats, champ `image` interdit
  jusqu'à l'upload contrôlé du ticket #63. Test E2E 419 sur une écriture sans
  jeton CSRF.
- Audit avant/après de chaque création, modification, suppression,
  disponibilité et vérification, avec l'acteur connecté.

### Correctifs de la revue sécurité
- Plafonds de catégories et de plats vérifiés sous verrou de la fiche
  (`FOR UPDATE`) dans une transaction : deux créations concurrentes ne peuvent
  plus dépasser 50 catégories ou 500 plats.
- Test négatif `PUT /api/v1/restaurant/dishes/{id}` avec une catégorie d'un
  autre restaurant : 404 `CATEGORY_NOT_FOUND`, plat inchangé et aucun audit.
- Test `Cache-Control: no-store, private` sur le menu privé et les listes
  privées de catégories et de plats.
- Points non bloquants de la revue suivis dans #69.

---

## [Non publié] : Fiche et horaires du restaurant (#61)

### Ajouté
- Lecture et mise à jour de la fiche du restaurateur connecté
  (`GET`/`PUT /api/v1/restaurant/profile`) : nom, description, téléphone,
  email, adresse, ville, cuisine, fourchette de prix et horaires.
- Formulaire web « Fiche et horaires » dans l'espace restaurateur : champs
  préremplis, sept journées avec ouverture, fermeture et case « Fermé »,
  erreurs par champ, message de confirmation et rechargement depuis l'API.
- Validation applicative des horaires JSONB (ADR-004 §4) : sept jours exacts,
  format `HH:MM`, fermeture complète avec deux bornes nulles, service après
  minuit accepté, heures identiques ou demi-plage refusées avec
  `details.opening_hours.<jour>`. Une seule plage par jour (ADR-004) : deux
  services qui se chevauchent ne sont pas représentables, les bornes identiques
  et les demi-plages sont donc refusées. Le formulaire applique le schéma Zod
  partagé `OpeningHoursPayloadSchema` avant l'appel API.
- `is_public` dans la fiche privée : la règle `approved` + actif reste calculée
  par le serveur, le web ne la réimplémente pas.
- Conversion web testée `opening-hours.ts` : une journée fermée conserve ses
  heures en mémoire pour être rouverte sans perte.
- Tests Feature : fiche complète, horaires, jours fermés, isolation entre
  restaurants, absence de fiche (404), audit avant/après, CSRF, 401/403/422.
- Test E2E : connexion, modification de la fiche et des horaires, relecture
  après rechargement, fiche publique à jour et description rendue en texte.
- Contrat Zod partagé `RestaurantProfileSchema`.

### Modifié
- L'observateur d'audit restaurant écrit les valeurs castées : `opening_hours`
  apparaît en objet JSON dans `before`/`after`, plus en chaîne brute.

### Sécurité
- Policy `viewProfile` et `updateProfile` (propriétaire uniquement), vérifiée
  directement par test (`Gate::allows`) en plus des routes
  `role:restaurant` + `verified` + `throttle:api` et du CSRF stateful.
- Aucun identifiant de restaurant dans l'URL : pas d'IDOR. Les champs serveur
  (`owner_id`, `slug`, `country`, `is_active`, `onboarding_*`, `location`,
  `lat`, `lng`) sont refusés par `prohibited`.
- Le slug reste stable après un changement de nom ; la réponse privée
  n'expose ni `owner_id`, ni le réviseur admin, ni la localisation.
- Audit `restaurant_updated` avec avant/après ; téléphone, email et adresse
  restent expurgés par `AuditPayload` (ADR-021).
- Tests négatifs 401, 403 (client, admin, email non vérifié), 404 et 422,
  isolation entre restaurants, tentative de `restaurant_id` forgé, refus 422
  sans fuite SQL et sans modification des champs serveur.
- Le formulaire valide les horaires avec `OpeningHoursPayloadSchema` avant
  l'appel API ; `is_public` est calculé par le serveur pour que le web ne
  réimplémente pas la règle de visibilité.
- Revue sécurité : correctifs livrés après la revue. Les heures restent
  auditées en objet (valeurs castées), les PII de contact sont expurgées, et
  le rendu React échappe la description (E2E XSS sans dialogue).

### Corrigé après revue sécurité
- Dépendances Symfony mises à jour vers 7.4.24 (CVE-2026-133743,
  CVE-2026-133751, CVE-2026-133755, CVE-2026-133746, CVE-2026-133754) ;
  `pnpm check:security` de nouveau vert.
- Audit des descriptions longues : budget porté à 32768 octets, Unicode non
  échappé, test avec 2000 caractères non ASCII.
- Tests négatifs 429 sur la fiche, 419 sur le `PUT` sans jeton CSRF, et 422
  sur `location`, `created_at` et `updated_at`.
- Suivi #68 : localisation, email public et re-modération à trancher.

---

## [Non publié] : Revue sécurité de l'onboarding (#60)

### Corrigé
- Les champs serveur (`owner_id`, `slug`, `country`, `is_active`,
  `is_verified`, `is_demo`, `onboarding_*`) ne sont plus mass-assignables :
  ils sont hors de `$fillable`, refusés par `prohibited` dans la requête de
  soumission, et posés par `forceFill()` ou affectation directe.
- Le contact du responsable est masqué (`null`) pour les fiches `approved`
  dans la liste admin ; il reste disponible pour les demandes à traiter.
- Une collision de slug concurrente est retentée au lieu de renvoyer 500.
- Tests négatifs ajoutés : champs serveur interdits, configuration CSRF
  stateful de la soumission et des décisions admin, XSS du motif et de la
  description dans le back-office et l'espace restaurateur.

### Sécurité
- La revue ne relève plus de risque de mass assignment latent sur la fiche
  restaurant ; le prochain endpoint d'édition (#61) ne peut plus hériter d'un
  `$fillable` qui accepte `owner_id`, `slug` ou `onboarding_status`.
- Le suivi des points différés (audit des lectures admin, invalidation du
  cache, historique des motifs) est dans #66.

---

## [Non publié] : Onboarding restaurateur et validation admin (#60)

### Ajouté
- Soumission d'une fiche restaurant par un restaurateur vérifié
  (`POST /api/v1/restaurant/onboarding`) : nom, description, téléphone, email,
  adresse, ville, cuisine, fourchette de prix et localisation facultative. La
  fiche est créée en `pending` et n'apparaît pas publiquement.
- Statut d'onboarding lisible par son propriétaire
  (`GET /api/v1/restaurant/onboarding`) avec le motif d'un refus ou d'une
  suspension.
- Back-office admin : liste filtrable des restaurants
  (`GET /api/v1/admin/restaurants`) et décisions `approve`, `reject` avec motif
  et `suspend` avec motif (`POST /api/v1/admin/restaurants/{id}/...`).
- Pages web : formulaire d'onboarding dans l'espace restaurateur, écran de
  statut et page `/fr/admin/restaurants` de validation.
- ADR-027 : `restaurants.onboarding_status` (`pending`, `approved`,
  `rejected`, `suspended`), motifs et traçabilité de la décision.
- Migration additive : type ENUM, colonnes de décision, index de visibilité et
  reprise de toutes les fiches existantes en `approved`.
- Événements d'audit dédiés : soumission, approbation, refus et suspension.
  Le texte du motif reste sur la fiche, jamais dans le journal.

### Modifié
- La découverte publique exige `onboarding_status = approved` et
  `is_active = true` : liste, fiche, menu, clic et sitemap ; une fiche refusée
  ou suspendue répond `404 RESTAURANT_NOT_FOUND`.
- Une fiche sans horaires expose `opening_hours: {}` (objet JSON) au lieu d'un
  tableau vide, conforme au schéma Zod partagé.
- Le seed de démonstration et la factory créent des fiches `approved`.

### Sécurité
- Policy sur la soumission, la lecture du statut et chaque décision admin ;
  routes admin derrière `role:admin` et `verified`.
- Aucun identifiant de restaurant dans les routes restaurateur : pas d'IDOR.
- Tests négatifs 401, 403, 409, 422, isolation entre restaurateurs et
  transition invalide ; description rendue en texte par React et JSON-LD
  échappé.
- `pnpm check:security` et revue sécurité dédiée avant fusion.

---

## [Non publié] : Revue sécurité de l'authentification (#59)

### Corrigé
- `POST /api/v1/auth/forgot-password` appelle désormais le broker pour tout
  email, connu ou inconnu, dans une fenêtre de réponse uniforme de 1 seconde :
  le chemin connu ne se distingue plus par sa latence (oracle temporel).
- Les échecs de connexion et les demandes de réinitialisation, anonymes, sont
  audités avec l'acteur `system` et le compte comme sujet, jamais comme acteur.
- Le boot refuse `MAIL_MAILER=log` ou `array` et une URL `APP_URL` ou
  `FRONTEND_URL` non HTTPS en staging/production : un jeton ne peut plus
  partir dans un fichier de log ou en clair par configuration.
- Les emails et téléphones historiques sont normalisés par migration
  (`UserIdentifierNormalizer`) et un index unique sur `lower(email)` protège
  les variantes de casse ; connexion, inscription et réinitialisation
  recherchent l'email sans tenir compte de la casse.
- Le test 429 manquant sur `POST /auth/reset-password` couvre désormais le
  limiteur de cette route.

### Sécurité
- Garde-fous `DeploymentGuards` testés en unité : mailer réel et URLs HTTPS
  exigés hors local/testing.
- Le suivi des risques différés (OTP téléphone, 2FA admin, runbook de
  déploiement, énumération à l'inscription, jetons dans l'URL, E2E et
  alerting) est consigné dans #65.

---

## [Non publié] : Comptes restaurateur, inscription et connexion (#59)

### Ajouté
- Inscription restaurateur (`POST /api/v1/auth/register`) avec nom, email,
  téléphone et mot de passe ; le rôle est toujours `restaurant`, aucune
  inscription admin publique.
- Vérification d'email par URL signée temporaire, page web de vérification,
  renvoi limité et blocage de l'espace restaurateur tant que l'email n'est pas
  confirmé (`AUTH_EMAIL_NOT_VERIFIED`).
- Connexion par email ou téléphone avec le même mot de passe, déconnexion qui
  invalide la session et révoque le token courant, profil `GET /auth/me`.
- Réinitialisation par email signé : demande neutre (aucune énumération de
  compte), jeton aléatoire à usage unique haché en base, révocation de tous
  les tokens et sessions.
- Pages web `/fr/auth/login`, `/register`, `/forgot-password`,
  `/reset-password`, `/verify-email` et `/restaurateur`, responsive et
  accessibles au clavier ; aucune indexation ni cache PWA.
- ADR-026 : `users.role` reste le rôle primaire, Spatie Permission en est le
  miroir pour les permissions fines.
- Index unique partiel `users_phone_unique` sur `users.phone` quand il n'est
  pas nul.
- Route admin `GET /api/v1/admin/dashboard/health`, protégée par le rôle
  `admin`, pour prouver le contrôle serveur des rôles.
- Commande `roles:sync` pour aligner les comptes existants sur Spatie au
  déploiement (idempotente).
- Journal d'audit : inscription, connexions réussies et échouées,
  déconnexion, demande et exécution de réinitialisation, vérification email.

### Sécurité
- Mots de passe argon2id, jamais renvoyés ni journalisés ; politique de 10
  caractères minimum sans complexité imposée (ADR-007a).
- Sessions Sanctum régénérées à la connexion, CSRF sur les routes stateful,
  cookies `SameSite=Lax` et `Secure` hors local/testing (boot refusé si
  désactivé en staging/production), quota `auth` de 10 requêtes par minute.
- Messages identiques pour compte inconnu et mauvais mot de passe ; un hash
  factice constant garde un seul `Hash::check` sur les deux chemins.
- Demandes de réinitialisation neutres ; la notification part en file pour
  que le SMTP ne constitue pas un oracle temporel.
- Tests négatifs 401, 403, 409, 422 et 429, jeton de vérification invalide ou
  expiré, session volée rejetée après déconnexion.
- Aucun email, téléphone, mot de passe, jeton ou lien signé dans le journal
  d'audit.

---

## [Non publié] : Revue sécurité du journal d'erreurs (#56)

### Corrigé
- La trace n'est plus reprise de `getTraceAsString()` : quand
  `zend.exception_ignore_args` est désactivé, ce format peut contenir les
  arguments d'un appel, donc un mot de passe ou un jeton. La trace est
  reconstruite à partir des cadres, sans aucun argument.
- Le logger fichier par défaut est remplacé pour les exceptions journalisées :
  il reçoit une entrée `errors.unhandled` expurgée, jamais le message ni la
  trace bruts. La trace reste disponible dans le journal et dans le fichier.
- Les messages `QueryException` sont reconstruits avec le SQLSTATE et le SQL à
  marqueurs `?`, sans les bindings interpolés par Laravel ni le détail du
  driver : un nom, un email ou un téléphone de requête ne fuit plus par ce
  chemin.
- Les clés `name`, `phone` et `address` sont expurgées comme les autres PII,
  dans le corps, la query, l'URL et les messages.
- Les marqueurs `[truncated]` sont comptés dans la limite de la colonne : une
  URL de 1000 caractères ou un fichier de 500 caractères ne fait plus échouer
  l'insertion et perdre l'événement.
- Un 500 explicite (`abort(500, ...)`) et un 503 renvoient un message
  générique ; les 4xx, la validation, l'authentification et les réponses
  portées par une `HttpResponseException` gardent leur rendu.
- Une panne de dispatch est absorbée : la réponse reste générique et le
  fichier de log reçoit les données expurgées (type, message, fichier, ligne,
  trace, `request_id`) au lieu de les perdre.
- Le job accepte un lot et l'insère en une requête ; un test vérifie
  l'insertion groupée et le fait que la requête HTTP ne touche jamais
  `error_events`.
- La revue sécurité a trouvé et corrigé la persistance de la géolocalisation :
  `lat`, `lng`, `latitude`, `longitude`, `location`, `geo`, `position` et
  `coordinates` sont expurgés dans la query, le corps, l'URL et le texte
  libre. Les coordonnées nues (`6.3654,2.4183`) le sont aussi. ADR-002 §2.6 et
  ADR-007 §4 sont de nouveau respectés.
- Les libellés PII en texte libre capturent désormais plusieurs mots : `name`,
  `firstname`, `lastname`, `address`, `password`, `phone` ou `mobile` ne
  laissent plus la fin de la valeur après le premier espace. Les numéros
  locaux béninois à 10 chiffres sont couverts.
- `pin`, `pan`, `security_code`, `account_number` et les alias de secrets sont
  expurgés dans le contexte structuré ; les clés courtes (`lat`, `lng`, `pin`,
  `pan`, `tel`) utilisent des frontières pour ne pas expurger `template`,
  `latest` ou `company`.
- Le contexte est plafonné par `errors.max_context_bytes` et par un budget
  global de nœuds (`PayloadBudget`) : un corps imbriqué ne fait plus payer un
  parcours non borné sur le chemin d'erreur.
- Le canal `errors` dédié écrit `errors-*.log` en rotation quotidienne, avec
  `LOG_ERROR_DAYS` plafonné à 90 jours ; le canal global `single` ne reçoit plus
  les traces du journal.
- Le job assainit aussi `level`, `type`, `exception`, `request_id` et
  `fingerprint` ; un dispatch direct ne peut plus y écrire un secret.
- La garde de récursion et les erreurs SQL sur `error_events` renvoient `false`
  au lieu de laisser le logger brut recopier une exception et ses bindings.
- Un 500 explicite (`abort(500, ...)`) est journalisé ; une
  `HttpResponseException` reste une réponse construite, rendue par le routeur
  avant le handler, et n'est pas journalisée.

### Sécurité
- Revue sécurité #56 : la première passe avait trouvé un finding **bloquant**
  (géolocalisation persistée, ADR-002/ADR-007) et un **élevé** (PII et secrets
  en texte libre partiellement expurgés). Les deux sont corrigés et couverts
  par des tests négatifs dédiés. Aucun secret réel dans le diff.
- Tests négatifs : pas de trace ni de détail interne côté client, pas de mot
  de passe, token, PIN, nom, email, téléphone, adresse ou géolocalisation dans
  le journal ni dans le log fichier, purge bornée à 90 jours, pas de requête
  vers `error_events` pendant la réponse, 401/403/404/422/429 non journalisés.
- Aucune route n'expose le journal ; la lecture admin, le test XSS stocké et la
  minimisation du contexte commande/paiement sont suivis dans l'issue #58.
- Risque résiduel documenté : un nom isolé dans un message d'exception libre
  n'est pas détectable de façon fiable, et les champs libres de requête (`q`,
  `city`, futurs `notes`) doivent être limités avant le lot commande/paiement.

### Vérifié
- `phpunit` : **249 tests, 9 088 assertions**, dont 33 tests `ErrorJournalTest`
  et 7 tests `ErrorSanitizerTest`.
- `vendor/bin/pint --test` : 174 fichiers, PASS.
- `pnpm check:ci:full` et `pnpm check:security` : gate complet vert.
- `php artisan schedule:list` : `errors:prune` à 04:00, sans chevauchement.
- Migration `2026_11_25_000001_create_error_events_table` appliquée en local
  et sur la base de test.

## [Non publié] : Journal d'erreurs (#56)

### Ajouté
- Table `error_events` : niveau, type et classe de l'exception, message,
  fichier, ligne, trace tronquée, contexte de requête JSON, utilisateur, URL,
  `request_id`, empreinte de regroupement et `occurred_at`. Index sur la date,
  le niveau, le type et l'empreinte avec la date.
- `App\Observability\ErrorRecorder`, branché sur le handler d'exceptions :
  seules les exceptions non gérées sont conservées (pas les 4xx, la validation
  ni l'authentification), avec un contexte HTTP borné.
- `App\Observability\ErrorSanitizer` : expurgation récursive des clés sensibles
  et des motifs dans le texte libre (mots de passe, tokens, secrets,
  `Bearer`/`Basic`, cartes validées par Luhn, emails, téléphones, identifiants
  d'URL), borne des messages, traces et payloads.
- Job `WriteErrorEvent` : écriture asynchrone après la réponse, réapplication
  de l'expurgation, échantillonnage d'une même empreinte (60 s) et absorption
  des échecs sans boucle de rapports.
- Commande `errors:prune` : purge par lots au-delà de 90 jours, planifiée
  chaque jour à 04:00 sans chevauchement. La rétention n'est pas
  surchargeable en ligne de commande.
- Modèle `ErrorEvent` en lecture seule pour le futur écran admin.
- Annexe `docs/annexes/error-events.md`.

### Modifié
- Une exception non gérée renvoie désormais `INTERNAL_ERROR` (500, message
  générique) sur l'API, même avec `APP_DEBUG=true` : aucun message, fichier,
  ligne ni trace de l'exception ne sort vers le client.
- `ARCHITECTURE.md` §7, `docs/security-checklist.md` §8, l'annexe des codes
  d'erreur et la matrice OWASP A09 décrivent le journal d'erreurs et ne
  mentionnent plus Sentry au lancement.

### Sécurité
- Aucune adresse IP ni user agent dans `error_events` : le `request_id` suffit
  à recouper l'audit et les logs sans ajouter de PII.
- Le job réapplique l'expurgation : un dispatch direct ne peut pas écrire un
  secret. Un payload trop long devient un marqueur de troncature.
- Le canal `errors` dédié reçoit une entrée `errors.unhandled` expurgée, jamais
  le message ni la trace bruts, avec rotation à 90 jours. La trace est
  reconstruite sans arguments d'appel et les messages `QueryException` perdent
  leurs bindings SQL.
- Un 500 explicite (`abort(500, ...)`) renvoie aussi un message générique et
  est journalisé.
- Les marqueurs de troncature sont comptés dans la limite : une URL de
  1000 caractères ne fait plus échouer l'insertion et perdre l'événement.
- Aucune route n'expose le journal. Les erreurs attendues ne sont pas
  journalisées, et une panne de file ou de base ne modifie jamais la réponse.
- Tests négatifs : pas de trace côté client, pas de token ni mot de passe dans
  le payload, pas de nom, email, téléphone ou adresse dans le journal ni dans
  le log fichier, purge bornée à 90 jours, requête sans insertion synchrone.
  La revue sécurité ci-dessus ajoute la géolocalisation, les alias de secrets
  et les PII en texte libre.

### Tests
- `ErrorJournalTest` : 22 tests à la livraison initiale (écriture contrôlée,
  exception HTTP non gérée, réponse générique, expurgation, barrière du job,
  échantillonnage, rétention, index, planification, absence de route publique,
  dispatch seul, message binaire, bindings SQL, arguments de trace, URL
  tronquée, lot groupé, log fichier, 500 explicite, réponse HTTP personnalisée,
  panne de file), puis 33 après la revue sécurité.
- PHPUnit 231/231 vert à la livraison initiale, 249/249 après la revue.

## [Non publié] : Throttle API et SSR (#54)

### Ajouté
- Limiteurs nommés par route : `public-reads` à 300 req/min par IP,
  `public-clicks` à 60, `magic-link-writes` à 60 par restaurant signé,
  `sanctum-csrf` à 10, `auth` à 10 et `api` à 60 par utilisateur authentifié.
  `throttleApi()` global est retiré ; `ApiRoutesThrottleTest` refuse une route
  API sans limiteur nommé et vérifie que le limiteur existe.
- Clé de service SSR `X-NuDF-SSR-Key` (`SSR_SERVICE_KEY` côté API,
  `API_SERVICE_KEY` côté web, jamais `NEXT_PUBLIC_`) : lectures seulement,
  comparaison à temps constant, bypass désactivé si la valeur est vide ou plus
  courte que 32 caractères.
- Cache HTTP `ApiCacheControl` : liste et menu publics en `max-age=60, public` ;
  fiche, lien magique, statistiques, écritures et erreurs en `no-store, private`.
  Une réponse avec utilisateur authentifié, cookie, géolocalisation (`lat`,
  `lng`, `radius`) ou filtre `fresh=1` n'est jamais publique.
- Compteur des 429 par limiteur et par heure
  (`metrics:rate-limit:429:<limiteur>:<AAAAMMJJHH>`), sans adresse IP.
- `Retry-After` et `X-RateLimit-*` sont reportés sur le format d'erreur JSON
  des 429.
- Annexe `docs/annexes/rate-limits-v1.md` et mesure avant/après
  `docs/perf/throttle-2026-11-24.md`.

### Modifié
- Les lectures publiques passent de 60 à 300 req/min par IP : une page SSR
  rendue par Next ne consomme plus 1/60 de la capacité du site par appel.
- Le client HTTP serveur de Next joint la clé de service ; le tracking de clic
  du navigateur reste un `fetch` séparé, sans en-tête de service.
- `AGENTS.md`, `ARCHITECTURE.md` §7, l'annexe OWASP A07 et le catalogue
  d'endpoints décrivent les nouveaux budgets et en-têtes.

### Sécurité
- La clé de service ne contourne que les lectures : clics et écritures du lien
  magique gardent leurs budgets, clé valide comprise. Clé absente, invalide,
  courte ou hors `SSR_ALLOWED_IPS` : quota public normal. Une clé valide a
  300 req/min par IP visiteuse et un plafond global anti-abus de 6000 req/min.
- La géolocalisation (`lat`, `lng`, `radius`) et `fresh=1` ne sont jamais
  cacheables : coordonnées du visiteur et fraîcheur ne doivent pas entrer dans
  un cache partagé ou un CDN. Les réponses publiques portent
  `Vary: Cookie, Authorization` en plus de `Origin`.
- `/sanctum/csrf-cookie` est limité par `sanctum-csrf` (10 req/min/IP), séparé
  de `auth`, avant `StartSession` : un 429 ne crée aucune session et une
  rafale CSRF ne verrouille pas la connexion.
- La clé n'entre jamais dans le bundle navigateur (variable non publique,
  garde `window`, Vitest) et n'est jamais envoyée par la requête de clic E2E.
  L'IP visiteuse de quota n'est jointe qu'aux appels serveur.
- La fiche qui incrémente `views_count` et les statistiques privées ne sont
  jamais cacheables ; le lien magique reste `no-store`.
- Aucune adresse IP dans le compteur de 429 ; aucun secret commité.
- En production, `TRUSTED_PROXIES` est obligatoire (ou `direct`) et les CIDR
  `/0` sont refusés ; sans cela les quotas par IP deviendraient globaux ou
  falsifiables.

### Corrigé (revue sécurité #54)
- Le plafond SSR n'est plus un compartiment unique : Next transmet
  `X-NuDF-Client-IP`, l'API applique 300 req/min par visiteur et un plafond
  global de 6000 req/min. Un client ne peut plus épuiser le budget SSR de tous
  les autres via une page publique.
- Le clic public exige un corps JSON ; les clics et les écritures du lien
  magique ont des limiteurs séparés, et ces dernières sont limitées après
  validation de la signature. Un formulaire cross-site ou une rafale de
  signatures invalides ne consomme plus le quota du restaurateur.
- `/sanctum/csrf-cookie` a son propre limiteur `sanctum-csrf`, séparé de
  `auth` ; ses 429 sont comptés sous ce nom et non plus `unknown`.
- Les réponses publiques portent `Vary: Cookie, Authorization` : un cache
  partagé ne peut plus resservir une réponse anonyme à une requête
  authentifiée sans rappeler l'API.
- La clé SSR est normalisée côté web (`trim`) et sa source peut être
  restreinte par `SSR_ALLOWED_IPS`.
- En production, le bootstrap refuse `TRUSTED_PROXIES` vide (sauf `direct`)
  et les CIDR `/0` sont ignorés : les quotas par IP ne deviennent pas globaux
  ou falsifiables par une configuration distraite.
- `ApiRoutesThrottleTest` vérifie aussi que chaque limiteur nommé existe.
- Tests : PHPUnit 209, Vitest 121, Playwright 93/93 sur build production ;
  `pint`, `eslint`, `tsc` et `pnpm check:ci:full` verts.
- Suivi des durcissements d'exploitation restants :
  https://github.com/EssielO5/nudf/issues/57 (`Suivi sécurité #54`).

## [Non publié] : En-têtes de sécurité (#53)

### Ajouté
- Middleware web `src/middleware.ts` et politique `src/lib/security-headers.ts` :
  CSP à nonce par requête (`script-src` sans `unsafe-inline`), HSTS sur HTTPS,
  `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` et
  `Permissions-Policy`. Contrat et exceptions :
  `docs/annexes/security-headers.md`.
- Middleware API `SecurityHeaders` : CSP sans ressource, aucun cadrage,
  permissions refusées, referrer aligné sur ADR-007a, HSTS sur HTTPS. Il est
  réappliqué aux réponses d'erreur par `$exceptions->respond()`.
- Route attrape-tout `[locale]/[...rest]` : un chemin inconnu sous une locale,
  y compris avec un segment à extension, rend la 404 applicative dynamique,
  couverte par la nonce CSP, au lieu de la 404 globale prérendue de Next.
- `src/lib/api-url.ts` : origine API unique pour le client HTTP, le tracking de
  clic et `connect-src`.
- Tests : Feature API (succès, 404, 422, HSTS), Vitest de la politique, spec
  Playwright (en-têtes, nonce, 404, violations CSP, lien magique, iframe,
  caméra et micro, service worker) et sonde CSP branchée sur les parcours
  existants.

### Modifié
- Le lien magique garde `no-store`, `no-referrer` et `noindex` ; le referrer
  est désormais posé par le middleware (#53), plus par `next.config.mjs`.
- Le layout `[locale]` et les pages légales sont rendus à la demande : une CSP
  à nonce ne peut pas réutiliser un HTML prérendu. Lighthouse légal passe de
  97 à 95, au-dessus du seuil de 90 (`docs/perf/security-headers-2026-11-23.md`).
- `@nudf/shared-types` configure Zod en mode `jitless` avant la création des
  schémas : la sonde `Function("")` de Zod 4 déclenchait une violation CSP
  `script-src eval` sur l'écran restaurateur, alors que l'exception était
  rattrapée et que le parseur interprété suffit.

### Corrigé
- Revue sécurité #53 : les préflights CORS de l'API portent les en-têtes
  (middleware `SecurityHeaders` en tête de pile) ; la variante à barre oblique
  finale du lien magique est normalisée par rewrite et garde `no-store`,
  `no-referrer` et `noindex` ; les chemins racine à extension non statique
  (`/wp-login.php`) rendent la 404 applicative avec nonce ; `X-Powered-By` est
  retiré (PHP et Next) ; un test HSTS sur erreur complète la couverture.
  Le report CSP et les chemins déguisés en asset restent des limites
  documentées dans `docs/annexes/security-headers.md`.

### Sécurité
- Aucun script inline nouveau sans nonce ; `unsafe-inline` reste limité aux
  styles (attributs `style` de Next et React), documenté comme exception.
- `Permissions-Policy` limite la géolocalisation à `self` (« Autour de moi »)
  et refuse caméra, micro, notifications, paiement, USB, presse-papiers et le
  reste. Le refus est prouvé par la politique effective
  (`document.featurePolicy.allowsFeature`) et par `getUserMedia`, pas seulement
  par l'en-tête.
- HSTS est posé sur HTTPS et forcé en production, même si le proxy omet
  `X-Forwarded-Proto` ; le navigateur ignore HSTS reçu hors TLS. En
  développement, il est absent. `TRUSTED_PROXIES` reste requis pour l'IP
  d'audit de l'API (#55).
- E2E complet 91/91, aucune violation CSP sur les parcours publics et
  restaurateur existants.

## [Non publié] : Revue sécurité du journal d'audit (#55)

### Corrigé
- `AuditEvent` n'est plus mass-assignable (`$guarded = ['*']`) et
  `WriteAuditEvent` réapplique l'expurgation et la borne de payload : un
  `create()` direct ou un dispatch brut du job ne peut plus stocker un mot de
  passe, un token ou un payload non borné.
- Un trigger PostgreSQL refuse `UPDATE`, `DELETE` et `TRUNCATE` bruts sur
  `audit_events`. `audit:prune` est la seule voie de suppression, via le
  drapeau de session `nudutin.audit_prune` ; le garde Eloquent reste en amont.
- L'IP et le user agent ne sont enregistrés qu'en contexte HTTP. En console,
  worker ou commande, les trois champs de contexte restent `NULL` au lieu de
  `127.0.0.1` et `Symfony`. `TRUSTED_PROXIES` permet de déclarer les proxies
  de confiance en production.
- Les champs `phone`, `email` et `address` sont expurgés (`[REDACTED]`) dans
  les payloads d'audit : la modification reste traçable sans conserver la
  valeur personnelle.
- L'observateur d'audit des commandes est enregistré avant l'observateur
  d'analyse : une erreur analytics ne peut plus empêcher la preuve d'audit.
- `verifyToday` et `toggleDish` verrouillent la ligne (`lockForUpdate`) avant
  de lire l'avant et d'écrire l'après, pour que deux actions concurrentes ne
  produisent pas un journal incohérent.
- `paymentSucceeded()` et `paymentRefunded()` acceptent le montant, la devise
  et la référence prestataire vérifiés ; le montant remboursé n'est plus
  forcément le total de la commande.
- La purge des jobs d'audit en échec devient `audit:prune-failed`, limitée à
  `WriteAuditEvent` et fixée à 48 h. La commande globale
  `queue:prune-failed` n'est plus planifiée, pour ne pas effacer les échecs de
  paiement ou de remboursement.
- Le service compose `scheduler` exécute `php artisan schedule:work` : la
  rétention de 12 mois est réellement appliquée en local.
- Le test « aucune route publique » inspecte désormais les contrôleurs et les
  middlewares, et un test de rollback vérifie qu'aucun événement n'est mis en
  file hors commit.

### Sécurité
- Revue sécurité #55 : aucun secret réel dans le diff, aucun finding bloquant
  ou élevé après correction, tests négatifs ajoutés pour le stockage direct,
  le trigger append-only, le contexte console, la PII restaurant, les jobs en
  échec et l'exposition des routes.
- `TRUSTED_PROXIES` reste vide par défaut : aucune confiance implicite à
  `X-Forwarded-For`.

### Vérifié
- `phpunit` : **175 tests, 2 085 assertions**, dont 29 tests d'audit.
- `vendor/bin/pint --test` : 148 fichiers, PASS.
- `pnpm check:security` : aucun secret, `composer audit` sans avis, gate OK.
- `php artisan schedule:list` : `audit:prune` à 03:30 et
  `audit:prune-failed` à 03:45, plus aucune planification de
  `queue:prune-failed`.

---

## [Non publié] : Journal d'audit métier (#55)

### Ajouté
- Ticket #55, journal d'audit métier : table `audit_events` append-only
  (`actor_type`, `actor_id`, `type`, `subject_type`, `subject_id`, `before`,
  `after`, `request_id`, `ip_address`, `user_agent`, `occurred_at`), service
  unique `AuditRecorder`, middleware `X-Request-Id`, garde append-only du
  modèle et tests négatifs (mise à jour, upsert, incrément, suppression,
  suppression forcée, troncature massive).
- Actions existantes journalisées : vérification du menu du jour, bascule de
  disponibilité d'un plat et changement de fiche restaurant.
- Hooks de commande, paiement et remboursement posés au niveau modèle ;
  `AuditRecorder::adminAction()` est prêt pour les actions admin des lots
  suivants.
- Expurgation des mots de passe, tokens, secrets, cookies, signatures et
  données carte, payloads bornés à 8 192 octets par défaut.
- Écriture asynchrone conforme à ADR-021 §3 : job `WriteAuditEvent` mis en
  file après le commit, worker `queue:work` ajouté au compose ; le job écrit
  un lot en une requête.
- Rétention de 12 mois et commande `audit:prune`, planifiée à 03:30 sans
  chevauchement, qui supprime par lots de 1 000.
- Purge quotidienne des jobs d'audit en échec dans `failed_jobs` après 48 h,
  pour ne pas conserver leurs données personnelles indéfiniment.

### Modifié
- `RestaurateurController` écrit l'action et son événement d'audit dans la
  même transaction, puis la file prend le relais au commit.
- `ARCHITECTURE.md` §7 et la nouvelle annexe `docs/annexes/audit-events.md`
  décrivent le journal, ses types, ses hooks et sa purge.
- `Order::isPaymentSuccessful()` devient le point unique de la réussite d'un
  paiement pour les observateurs d'analyse et d'audit.

### Vérifié
- `pnpm check:ci:full` vert : ESLint, TypeScript, Vitest, garde-fous,
  tirets, sécurité, Pint 143 fichiers et PHPUnit 154/154 (2 006 assertions).
- `AuditJournalTest` : 16 tests et 90 assertions sur l'acteur, la requête,
  l'avant/après, l'append-only unitaire et massif, l'expurgation, la
  troncature, la file d'écriture et son lot, les hooks commande et paiement,
  la purge, la planification et l'absence de route qui expose le journal.
- Base `nudutin_test` propre après la suite : 50 restaurants de démonstration
  et aucun fixture `audit-*` résiduel.
- Aucun tiret cadratin et aucun secret détecté.

---

## [Non publié] : Pages légales et audit cookies (#52)

### Ajouté
- Quatre pages publiques françaises indexables : mentions légales, politique
  de confidentialité, cookies et conditions d'utilisation, sous
  `/[locale]/legal/*`. Les routes `/en/legal/*` renvoient 404 : l'anglais reste
  différé en v1.
- Contenu dans `src/lib/legal-content.ts`, avec des champs « À compléter » pour
  l'entité, le RCCM, l'IFU, l'adresse, le contact, l'hébergeur, le responsable
  du traitement, les bases légales, les durées de conservation et la
  juridiction. Aucune donnée d'entité n'est inventée.
- Bandeau « Texte non validé juridiquement » sur chaque page, date de révision
  affichée et sitemap daté au 2026-11-23.
- Liens légaux dans le pied de page, depuis toutes les locales vers la version
  française.
- Tests Vitest du contenu, des URL et du sitemap ; E2E d'accès depuis le pied
  de page, clavier sur les quatre pages, contraste, mobile 360, 404 d'un
  document inconnu, sitemap et cookies.

### Modifié
- `/sitemap.xml` liste désormais 56 URLs en local : accueil, liste, quatre
  pages légales et 50 fiches, sans lien magique, route admin, `/api` ni
  `?fresh=1`.
- `next-intl` ne dépose plus `NEXT_LOCALE` (`localeCookie: false`) et le
  middleware supprime un cookie hérité : la locale est dans le chemin, la
  détection de langue est désactivée et le cookie de langue n'était pas
  nécessaire.

### Sécurité
- Routes publiques de l'API rendues stateless : plus de session Laravel, de
  `Set-Cookie` ni de ligne `sessions` avec IP/user agent sur le clic contact ou
  le lien magique. Le middleware stateful Sanctum est appliqué uniquement au
  groupe authentifié `/api/v1/restaurant/*`.
- Audit cookies rejoué en contexte neuf avec service worker bloqué, y compris
  `/fr` et `/` avec un navigateur anglais ; un `NEXT_LOCALE` hérité est
  supprimé.
- Politique de confidentialité complétée avec les durées connues : analytics
  bruts 90 jours, journal d'audit 12 mois (ADR-021), jobs d'audit en échec
  48 heures, sessions de connexion 2 heures. Les routes publiques ne créent
  plus de session.

### Vérifié
- Audit cookies du 2026-11-23 : aucun cookie déposé sur la racine, l'accueil,
  la liste, une fiche, les pages légales et l'arrivée directe sur `/en` ;
  aucun stockage local ou de session ; aucun script ni requête tiers ; aucun
  cookie après le clic contact fire-and-forget. Aucune bannière de consentement
  nécessaire. Détail et date de révision sur la page Cookies.
- E2E légales : quatre pages liées depuis le pied de page, canonical absolu,
  champs à compléter visibles, focus clavier sur les quatre pages, contraste AA
  (titres, texte, badge, pied de page), mobile 360 sans débordement.
- Playwright 77/77 sur le build de production, dont les 8 tests légales et
  cookies et la non-régression des parcours accueil, liste, fiche et
  restaurateur.
- Correctif #52 : `PublicRoutesStatelessTest` 5/5,
  `RestaurantStatsEndpointTest` 15/15, Playwright cookies et légales 10/10 sur
  le build de production.
- Build de production : 18 pages statiques, dont les 4 pages légales françaises
  (les 4 routes `/en/legal/*` renvoient 404).
- Lighthouse mobile : page de confidentialité 96 en performance et 100 en
  accessibilité, bonnes pratiques et SEO (LCP 2,7 s, CLS 0) ; accueil inchangé
  à 95/100/100/100. Pages légales statiques, sans appel API. Détail :
  `docs/perf/pages-legales-2026-11-23.md`.
- `pnpm check:ci` vert : ESLint, TypeScript, Vitest 101/101, garde-fous,
  tirets et sécurité.
- Aucune PII, aucun secret, aucune donnée personnelle inventée dans le diff.

## [Non publié] : Lot 1, socle et données (#46 à #51)

### Ajouté
- Intégration du ticket #48 (analytics et agrégats) au socle public déjà
  livré : journal `analytics_events`, agrégats `restaurant_daily_stats`,
  endpoint restaurateur, commandes `analytics:aggregate` et `analytics:prune`.
- ADR-023 (événements et agrégats) et ADR-024 (rétention) entrent dans le lot ;
  l'ADR des variantes de #50 est renuméroté ADR-025 après collision de
  numérotation.
- Test négatif d'intégration : un événement d'analyse refuse toute mise à jour
  et toute suppression applicative (append-only), en plus des tests de
  confidentialité existants.

### Modifié
- Fusion de `fix/P1-48-review-securite` dans `russ_playground` ; le conflit de
  `shared-contract.test.ts` conserve les tests des variantes (#50) et des
  statistiques (#48).
- `RestaurantVariantsTest` supprime les fiches et propriétaires qu'il crée :
  sans cela, le second passage de la suite laissait 4 restaurants et 4 comptes
  et faisait échouer les comptes attendus de #46, #47 et #49.
- `ARCHITECTURE.md` référence ADR-025 ; le CHANGELOG et les annexes décrivent
  le lot complet.

### Vérifié
- `pnpm check:ci:full` vert : ESLint, TypeScript, Vitest 94/94, garde-fous,
  tirets, sécurité, Pint 129 fichiers et PHPUnit 138/138 (1 916 assertions).
- PHPUnit relancé deux fois de suite sur une base `nudutin_test` recréée :
  138/138 les deux fois, sans résidu (50 restaurants, 71 comptes après run).
- Playwright 69/69 avec build de production servi par `next start`, dont SEO,
  pagination, variantes, analytics, clavier, mobile 360 px et PWA.
- Lighthouse mobile (build production, optimiseur d'images préchauffé) :
  accueil 95, liste 94, fiche 90 ; accessibilité, bonnes pratiques et SEO à
  100 ; CLS 0 ; LCP 2,9 à 3,6 s. Premier passage à froid de la fiche : 87,
  puis 90 et 90, variance de mesure déjà documentée au #50.
- Seed : 50 restaurants, 850 plats, 9 combinaisons de variantes (3 cartes x
  3 menus), aucun doublon au rejeu.
- Sitemap : 52 URLs (accueil, liste, 50 fiches), aucune URL privée, `?fresh=1`,
  `/r/`, `/api` ou `/admin` ; `robots.txt` ferme admin et API.
- Analytics sur la base locale : agrégation d'une journée en 10 lignes,
  65 vues et 2 clics ; aucune métadonnée avec email ou adresse IP.
- Revue sécurité d'intégration : 401, 403 (client, admin, autre restaurant),
  404, 422 et 429 couverts ; isolation entre restaurants, journal append-only
  et absence de PII vérifiés ; aucun secret détecté.

## [Non publié] : Variantes de menus et mises en page (#50)

### Ajouté
- Deux champs additifs `restaurants.card_variant`
  (`standard|featured|compact`) et `restaurants.menu_variant`
  (`sections|columns|accordion`), avec valeurs par défaut et contraintes
  `CHECK` en base.
- Exposition des deux champs dans l'API publique et dans les schémas Zod
  partagés.
- Trois variantes de fiche (standard, mise en avant, compacte) et trois
  variantes de menu (sections, deux colonnes, accordéon), en composants
  serveur, sans JavaScript client ni requête supplémentaire.
- Assignation déterministe des variantes par `RestaurantSeeder` : cycle de
  trois cartes et blocs de trois menus, soit les neuf combinaisons sur chaque
  groupe de neuf fiches de démonstration.
- Tests Vitest du mapping fermé et de l'échappement HTML, tests PHPUnit du
  contrat, du seed déterministe et des contraintes de liste fermée, tests
  Playwright par variante, clavier, mobile 360 px, mouvement réduit, XSS et
  contenu long.
- Documentation : `DECISIONS/ADR-025-supersede-004-variantes-visuelles.md`,
  `ARCHITECTURE.md` §6.3, `GLOSSARY.md`, `docs/annexes/endpoints-v1.md`,
  `apps/web/PRODUCT.md` et `apps/web/README.md`.

### Modifié
- `FreshnessBadge` : fond `secondary/5` pour porter le contraste au seuil
  WCAG AA de 4,5:1 sur le texte secondaire.
- `RestaurantCard` devient un dispatcher ; la carte standard reste le repli.
- Les fixtures Playwright sont alignées sur le seed de 50 restaurants :
  filtre cuisine pour la fiche historique, plafond web de `per_page`, nombre
  de pages lu depuis l'API.

### Sécurité
- Les noms, descriptions et ingrédients publics restent rendus comme du texte
  par React ; aucun `dangerouslySetInnerHTML` dans le chemin des variantes.
- Les photos viennent du mapping local `restaurant-images.ts`, jamais d'une
  URL fournie par l'API ; un slug ou une cuisine inconnus retombent sur le
  visuel générique.
- Les valeurs de variantes sont refusées hors liste fermée par la base ; un
  test PHPUnit vérifie le rejet d'une valeur inconnue.
- Tests négatifs verts : balise HTML échappée, image sans source valide,
  contenu très long sans débordement horizontal.
- `pnpm check:security` vert, aucun secret détecté.

### Vérifié
- PHPUnit : 100/100, 1 384 assertions sur les fichiers de test existants.
- Vitest : 93/93.
- Playwright : 16/16 sur le fichier variantes. Dernier run complet : 68/69,
  l'unique échec étant la course sur l'arrêt API, corrigée puis rejouée
  isolément ; le run complet final a été interrompu à la demande du
  propriétaire.
- `pnpm check:ci` et `pnpm check:security` verts.
- Revue design `impeccable` : contexte du produit, détecteur mécanique sans
  finding, captures desktop 1440 px et mobile 360 px des trois variantes.
- CLS : 0 sur la liste et les trois variantes de fiche.
- Lighthouse mobile (build production, optimiseur d'images préchauffé).
  Avant #50 : liste 93, fiche 90. Après : liste 94, fiche sections 91,
  fiche deux colonnes 90, fiche accordéon 90 ; accessibilité, bonnes
  pratiques et SEO à 100 ; LCP 3,1 à 3,4 s ; CLS 0.
  La mesure isolée varie de quelques points avec la charge de la machine ;
  le protocole est un build de production servi par `next start`, une
  exécution Lighthouse par page.

## [Non publié] : Données de démonstration 50 restaurants (#49)

### Ajouté
- Jeu de démonstration : 50 restaurants actifs, 850 plats (17 par
  restaurant), 9 cuisines et 4 villes (Cotonou, Abomey-Calavi, Ouidah,
  Porto-Novo), horaires, descriptions, ingrédients et allergènes cohérents.
- Colonne additive `restaurants.is_demo` et champ `is_demo` dans l'API
  publique ; badge « Démo » dans la liste et sur la fiche.
- Tests du volume, de l'idempotence, de l'unicité des slugs, de la
  complétude des menus, de la diversité, des prix en centimes, des contacts
  fictifs, des clés sandbox et du refus du seed en production.
- Test de pagination sur les 50 fiches, page par page.
- Photos de démonstration réutilisées par cuisine, sans nouveau fichier ni
  nouvelle licence (`public/images/CREDITS.md` mis à jour).

### Modifié
- `UserSeeder` : 50 restaurateurs et 20 clients, emails `.test`, téléphones
  fictifs, upsert idempotent.
- `RestaurantSeeder`, `MenuSeeder`, `PaymentSeeder` et `InteractionSeeder` :
  upsert déterministe, aucune donnée aléatoire, aucun doublon au rejeu.
- Tous les seeders de démonstration refusent tout environnement hors `local`
  et `testing`, y compris un appel direct `--class=...` (garde-fou partagé).
  Un `APP_ENV=staging` ou une faute de frappe échoue fermé.
- `README.md` documente le volume, les contacts fictifs et la remise à zéro.

### Sécurité
- Aucun email réel : domaine réservé `.test`. Téléphones fictifs `+22900`
  (préfixe national non attribué, non appelable). Clés FedaPay sandbox
  déterministes `demo_pk_*` / `demo_sk_*`, jamais un secret réel.
- Reprise d'une base existante : les anciens emails `ownerN@restaurant.bj`,
  `clientN@gmail.com` et `admin@nudf.bj` sont renommés vers `.test`, sans
  perdre les favoris, conversations et messages liés.
- Les notes de démonstration ne produisent aucun `aggregateRating` JSON-LD
  (test existant étendu à `is_demo`).
- Seed de démonstration interdit en production, verrouillé par un test.

### Vérifié
- PHPUnit : 91 tests verts sur les suites restaurants, démonstration,
  pagination, fraîcheur, requêtes, liens magiques et PostGIS
  (21 + 60 + 10 tests, 1 251 assertions).
- Vitest 86/86 ; typecheck web et ESLint verts.
- `pnpm check:ci` vert (lint, types, tests, garde-fous, tirets, sécurité).
- Seed sur base existante : passage de 12 à 50 restaurants sans doublon,
  850 plats et 200 catégories ; base de démonstration à 21 Mo.
- Durée du seed : environ 14 s au premier passage (hachage argon2id des
  71 comptes en dev), environ 2 s au rejeu idempotent.

## [Non publié] : Analytics et agrégats quotidiens (#48)

### Ajouté
- Tables `analytics_events` (append-only, sans PII) et
  `restaurant_daily_stats` (une ligne par restaurant et par jour), avec index
  sur restaurant et date, contrainte de non-négativité et unicité
  `(restaurant_id, date)`.
- Journal d'analyse : vue de fiche, clic contact, ajout au panier (type réservé
  au lot client), commande créée, paiement réussi, remboursement et changement
  de statut. Les événements de cycle de vie sont protégés par un index unique
  partiel contre les rejeux.
- `AnalyticsRecorder` : écriture centralisée, compteurs `views_count` et
  `clicks_count` incrémentés dans la même instruction SQL que l'événement.
- Modèle `Order` minimal et `OrderObserver` : les futurs endpoints de commande
  et de paiement alimentent le journal sans dupliquer la logique.
- Commande `analytics:aggregate`, idempotente, avec option `--date`, et
  planification horaire `withoutOverlapping`. Une annulation ou un
  remboursement tardif recalcule la journée d'origine. Les journées suivent
  `Africa/Porto-Novo` (UTC+1, `ANALYTICS_TIMEZONE`), alors que les horodatages
  restent stockés en UTC.
- Commande `analytics:prune`, planifiée quotidiennement à 03:15 : rétention
  des événements bruts de 90 jours (`ANALYTICS_RETENTION_DAYS`), agrégats
  `restaurant_daily_stats` conservés (ADR-024).
- Agrégation quotidienne en SQL (`COUNT(*) FILTER`, `GROUP BY`, sommes) :
  aucune journée d'événements n'est chargée en mémoire, y compris sous une
  rafale de vues ou de clics.
- Endpoint `GET /api/v1/restaurant/dashboard/stats` (`period=today|7d|30d`,
  `restaurant={slug}` optionnel), réservé au restaurateur propriétaire par
  `RestaurantPolicy::viewStats`.
- Schémas Zod `RestaurantDailyStatSchema` et `RestaurantStatsResponseSchema`
  dans `@nudf/shared-types`.
- `docs/annexes/analytics-events.md` : catalogue des événements, sémantique
  des agrégats, confidentialité et exploitation.
- ADR-023 : refonte assumée d'ADR-013 pour le stockage des événements.
- ADR-024 : rétention des événements bruts et conservation des agrégats.
- Tests Feature : événements de vue, clic, panier, commande, paiement et
  statut, confidentialité du payload, agrégation idempotente, annulation et
  remboursement, fuseau de Cotonou, endpoint 401/403/404/422/429, `period=`
  vide, fiche désactivée et isolation entre restaurants.
- Tests Feature de la purge (rétention par défaut, `--days`, date invalide,
  idempotence), du 429 des écritures publiques (vue et clic), des rôles
  client/admin propriétaires et du revenu après annulation seule ou
  remboursement seul.

### Modifié
- `GET /api/v1/restaurants/{slug}` et `POST .../click` écrivent désormais
  l'événement d'analyse sans requête SQL supplémentaire ; le budget de
  requêtes de la fiche reste inchangé.
- `User` utilise `Laravel\Sanctum\HasApiTokens` pour l'authentification des
  routes protégées.
- `DailyStatsAggregator` calcule les vues, clics, commandes et revenus en SQL
  et applique la règle de revenu « paiements réussis moins remboursements »
  même lorsqu'une commande est annulée sans remboursement.
- `ARCHITECTURE.md` §4 et §5, `GLOSSARY.md`, `docs/annexes/analytics-events.md`
  et `docs/annexes/endpoints-v1.md` documentent les tables, les termes, la
  rétention et le contrat de statistiques.

### Vérifié
- PHPUnit 130/130, 1783 assertions sur la base dédiée
  `nudutin_test_48_full`, après rebase sur `russ_playground` (#49 inclus).
- Laravel Pint vert sur 125 fichiers ; Vitest 87/87, 14 fichiers.
- `pnpm check:ci` et `pnpm check:ci:full` verts (ESLint, TypeScript, garde-fous,
  tirets, sécurité, Pint et PHPUnit).
- `php artisan schedule:list` : `analytics:aggregate` horaire et
  `analytics:prune` quotidien à 03:15.

### Sécurité
- 401 sans session, 403 pour un client, un admin, un compte sans restaurant ou
  le restaurant d'un autre, 404 pour un slug inconnu ou une fiche désactivée,
  422 pour une période invalide, 429 au-delà du quota : couverts par des tests
  Feature. Les tests client et admin possèdent désormais un restaurant, pour
  exercer réellement le contrôle de rôle de la Policy.
- Aucun événement ne contient de nom, téléphone, email, adresse IP, user agent
  ou token : le test vérifie les colonnes exactes de `analytics_events`,
  scanne toutes les valeurs (email, téléphone, IP), inclut un événement
  `cart_item_added` et contrôle aussi la réponse de l'endpoint de stats.
- Journal append-only : les écritures de cycle de vie sont idempotentes, le
  modèle refuse toute mise à jour ou suppression applicative et la clé
  étrangère `restrictOnDelete` empêche une purge en cascade du journal. La
  purge de rétention `analytics:prune` est l'unique exception, documentée par
  ADR-024.
- Rétention de 90 jours des événements bruts et agrégats conservés : la
  croissance du journal est bornée. L'agrégation ne charge plus une journée
  en mémoire, ce qui réduit le risque de saturation sous une rafale publique.
  Elle ignore les journées antérieures à la fenêtre de rétention, pour ne pas
  écraser un agrégat conservé après une purge partielle.
- 429 verrouillé sur `POST /restaurants/{slug}/click` et
  `GET /restaurants/{slug}` : le throttle global 60/min/IP reste la référence,
  sans plafond dédié plus strict qui casserait le SSR Next.

## [Non publié] : Base de données et budget de requêtes (#47)

### Ajouté
- Index additifs du socle public : `restaurants.price_range`,
  `favorites.restaurant_id` et `messages.sender_id` (clés étrangères sans
  index côté référençant sous PostgreSQL).
- Tests du budget SQL : liste à deux tailles de page, fiche, menu avec plats
  et catégories supplémentaires (aucun N+1).
- Test de schéma des index de filtre et de toutes les clés étrangères des
  tables applicatives.
- Tests de plafond `per_page`, de tri stable sur égalité de nom, de pagination
  page par page et d'injection dans les filtres, sans fuite SQL.
- Test de throttle de la liste publique : 60 requêtes 200, puis 429
  `RATE_LIMITED` (le seul test 429 existant couvrait les liens magiques).
- Pages d'erreur de la liste : illustration partagée, copy food-themed,
  trois variantes pour l'erreur de chargement, 404 thématique quand la page
  est hors bornes, retour aux restaurants.
- `docs/perf/database-queries-2026-11-22.md` : protocole, budget de requêtes,
  index et séries p95.

### Modifié
- Plafond de pagination centralisé dans `ListRestaurantsRequest`
  (`DEFAULT_PER_PAGE` 15, `MAX_PER_PAGE` 100) et utilisé par le contrôleur.
- `page` borné à 10 000 (décision propriétaire du 2026-11-22) : au-delà,
  422 `VALIDATION_FAILED` au lieu d'une page vide pour les pages très grandes
  et d'un overflow en page 1 aux valeurs extrêmes.
- `docs/annexes/endpoints-v1.md` documente le rejet 422 de `page` et
  `per_page` hors plage. Le budget SQL est verrouillé par des tests de
  non-régression, sans nouveau seuil d'acceptation, dans
  `docs/perf/database-queries-2026-11-22.md`.
- `docs/annexes/error-codes.md` aligne `VALIDATION_FAILED` sur la réponse
  réelle (`details.<champ>`).

### Vérifié
- PHPUnit 79/79, 672 assertions ; Pint vert sur 99 fichiers ; Vitest 83/83 ;
  `pnpm check:ci`, `pnpm check:ci:full` et `pnpm check:security` verts.
- Compteurs SQL avant et après identiques : liste 2, fiche 3, menu 3.
- p95 applicatif sur disque conteneur : liste 30,3 à 31,6 ms sur trois séries
  de 20 appels, fiche 32,3 ms, menu 33,6 ms, contrôle `/up` 8,7 ms. Budget de
  300 ms tenu.
- p95 sur le montage Windows : 295,6 à 338,4 ms, contrôle `/up` à 276,7 ms.
  L'écart vient du montage hôte, pas d'une requête ajoutée. Aucun budget
  déplacé.
- Mesures complètes : `docs/perf/database-queries-2026-11-22.md`.

### Sécurité
- `per_page` hors 1..100 et `page` hors 1..10000 : 422
  `VALIDATION_FAILED`, jamais une page énorme ni un overflow vers la page 1.
- Route publique de lecture : throttle 60 req/min verrouillé par un test 429.
- Charges d'injection dans `price_range`, `is_verified` et `sort` : 422 sans
  `SQLSTATE` ni détail PostgreSQL ; filtre texte lié, zéro ligne.
- Index de filtre public partiel sur `deleted_at IS NULL` ; index de clés
  étrangères complets, aucune donnée exposée.
- Index créés en `CONCURRENTLY`, hors transaction et rejouables après un
  build interrompu, pour ne pas bloquer les écritures lors d'un futur
  déploiement.

## [Non publié] : SEO et pagination publics (#46)

### Ajouté
- `/sitemap.xml` : accueil, liste non filtrée et toutes les fiches actives,
  sans lien magique `/r/`, route admin, API ni `?fresh=1`.
- `/robots.txt` : public autorisé ; `/admin`, `/*/admin` et `/api` interdits ;
  le lien magique `/r/` reste crawlable pour que son `noindex` soit lu ;
  sitemap déclaré.
- Canonical absolu, description et Open Graph sur l'accueil, la liste et la
  fiche ; `NEXT_PUBLIC_SITE_URL` fixe l'origine publique.
- JSON-LD restaurant et menu, sans `aggregateRating` ni nombre d'avis inventé.
- Pagination API enrichie de `meta.prev` et `meta.next` (URL absolues ou
  `null` aux bornes), contrat `@nudf/shared-types` aligné.
- Tests Vitest (URL, canonical, sitemap, JSON-LD, état de liste), Feature
  (métadonnées de pagination, tri stable) et Playwright (robots, sitemap,
  canonical, Open Graph, `rel=prev`/`next`, clavier, `noindex`).

### Modifié
- Tri de la liste stable : note, nom puis id en départage ; l'ordre ne change
  plus entre deux requêtes identiques.
- Les pages `?fresh=1` restent accessibles mais passent en `noindex`.
- Les liens de pagination portent `rel=prev`/`rel=next` en plus des liens
  d'en-tête générés par les métadonnées.
- Métadonnées rendues dans `<head>` pour tous les clients
  (`htmlLimitedBots`) : sans cela, Next 15.5 les streame en fin de `<body>` et
  Lighthouse ne lit ni description ni canonical.
- Sitemap des restaurants actifs mis en cache 5 minutes
  (`unstable_cache`) : un crawler ne peut plus consommer le throttle API à
  chaque hit.
- `ARCHITECTURE.md` §6.5 et `docs/annexes/endpoints-v1.md` décrivent la
  stratégie d'indexation et le nouveau contrat de pagination.

### Vérifié
- Vitest 76/76, PHPUnit 66/66, Playwright 52/52 (API et web réels).
- `pnpm check:ci` et `pnpm check:ci:full` verts.
- Lighthouse mobile : liste SEO 100, performance 94, accessibilité 96,
  bonnes pratiques 100 ; fiche SEO 100, performance 96, accessibilité 100,
  bonnes pratiques 100. Le seul écart d'accessibilité de la liste est le
  contraste d'une pastille de carte, antérieur à ce ticket.
- Mesures complètes : `docs/perf/seo-pagination-2026-11-22.md` (navigation à
  chaud, p95 API, fan-out sitemap).

### Sécurité
- `/sitemap.xml`, `/robots.txt` et le JSON-LD n'exposent ni lien magique, ni
  route admin, ni note inventée ; slugs invalides écartés.
- JSON-LD échappé : aucun `</script>` ne peut sortir de la balise, même via
  un nom de restaurant ou de plat.
- `?fresh=1`, pages hors bornes et `/r/` restent `noindex` ; `/r/` conserve
  `no-referrer` et `no-store`.
- Décision propriétaire 2026-11-22 : `/r/` n'est plus dans le `Disallow` de
  `robots.txt`. Google peut crawler la page pour lire son `noindex` (ADR-014),
  qui reste la protection ; le lien magique ne doit pas être partagé
  publiquement.
- Sitemap borné et caché 5 minutes : un crawler ne peut pas épuiser le
  throttle API de 60 requêtes par minute.

---

## [Non publié] : Hygiène du dépôt (#51)

### Supprimé
- Trois résidus prouvés morts : `apps/api/public/favicon.ico` (fichier vide),
  `apps/api/tests/Unit/ExampleTest.php` (test factice) et
  `apps/web/src/stores/use-ui-store.ts` (store Zustand jamais importé).
  Détail et justification dans `TRASH.md` (§ Nettoyage du dépôt).

### Modifié
- Test de la sonde `/` renommé `RootEndpointTest` ; suite `Unit` conservée
  avec `tests/Unit/.gitkeep` pour qu'un futur test soit bien exécuté.
- `.gitignore` dédoublonné, y compris le bloc environnements.
- `scripts/check-secrets.test.mjs` : garde de non-régression `git check-ignore`
  sur les `.env` imbriqués et les `.env.example`.
- `apps/api/.gitattributes` : références `export-ignore` mortes retirées.
- `.github/workflows/ci.yml` : commentaire aligné sur le déclenchement manuel
  et référence à la Charte remplacée par `AGENTS.md`.
- Documentation alignée : README API/web/packages corrigés, types partagés
  décrits comme synchronisés avec le contrat API, statut historique propagé
  dans `AGENTS.md`, `README.md`, `analyse_russ_v1.md` et `plan_test.md`.
- `TRASH.md` restructuré comme registre machine et dépôt, avec inventaire et
  caches locaux.

### Vérifié
- Aucune référence active aux fichiers supprimés (code, docs, tests).
- ADR, migrations actives et de roadmap, preuves `docs/perf/`, recherches et
  images référencées conservés.
- `pnpm check:ci` et `pnpm check:ci:full` verts ; PHPUnit et Pint verts ;
  Vitest et garde-fous verts ; `pnpm check:security` sans secret.

### Sécurité
- Aucune donnée, aucun secret et aucun journal applicatif supprimé.
- Le scan de secrets et les audits de dépendances restent verts.

---

## [Non publié] : Chantier MVP transactionnel, décisions et sécurité obligatoire

### Contexte
Le MVP local de découverte et de fraîcheur est tagué `v0.4.0-mvp-local`. Le
propriétaire ouvre le chantier transactionnel : comptes, back-office
restaurateur, panier, commande, paiement FedaPay, abonnement et observabilité.
Aucun déploiement n'est engagé.

### Ajouté
- ADR-017 : périmètre transactionnel, commande sans flotte de livraison.
- ADR-018 : comptes client, restaurateur et admin, onboarding et rôles.
- ADR-019 : FedaPay Marketplace, frais, KYC, webhooks et remboursements.
- ADR-020 : plans configurables, pilote gratuit et facturation différée.
- ADR-021 : journal d'audit métier, journal d'erreurs et back-office admin.
- ADR-022 : sécurité obligatoire par ticket, tests négatifs et revue dédiée.
- `docs/security-checklist.md` : checklist opposable par type de fonctionnalité.
- `.github/ISSUE_TEMPLATE/ticket.md` : section sécurité obligatoire.
- Skill projet `security-review` pour la revue dédiée.
- Recherche primaire `docs/research/2026-11-20-paiements-hebergement-monitoring.md`.
- Spec `docs/specs/mvp-transactionnel.md`, publiée en issue #45.
- Découpage du lot 1 en tickets #46 à #51, avec dépendances natives.
- Découpage du lot 2 en tickets #52 à #56, avec dépendances natives.
- Découpage du lot 3 en tickets #59 à #64, avec dépendances natives.
- Gestion des commandes restaurant déplacée au lot 4 avec le cycle de commande client.
- Découpage du lot 4 en tickets #72 à #76, avec dépendances natives.
- Découpage du lot 5 en tickets #82 à #85, avec dépendances natives.
- Isolation des cuisines de fixtures E2E : suite Playwright 126/126.
- Scripts `check-secrets`, `check-security` et `check-ci`, avec tests.

### Modifié
- `AGENTS.md` : état du chantier, gate sécurité, CI locale, DoD et pièges.
- `CODING_STANDARDS.md` : règle bloquante de sécurité et checks mécaniques.
- `ARCHITECTURE.md` : cible transactionnelle, tables actives, section sécurité.
- `README.md` : état réel au 2026-11-22 et commandes de gate local.
- `GLOSSARY.md` : rôles, commande, paiement, abonnement et observabilité.
- `.github/workflows/ci.yml` : déclenchement manuel uniquement.
- `.githooks/pre-commit` : scan de secrets.

### Sécurité
- Aucun secret, token ou donnée carte dans le code, les logs ou les fixtures.
- Webhooks FedaPay : signature, idempotence, rejeu et montant côté serveur.
- Tests négatifs obligatoires : 401, 403, 404, 422, 429, isolation, upload,
  webhook et XSS.
- Audits de dépendances et scan de secrets bloquants en local.

### Vérifié le 2026-11-22
- `composer update` des dépendances Laravel et Symfony concernées :
  `composer audit --abandoned=ignore` ne remonte plus aucun avis.
- `pnpm check:ci` et `pnpm check:ci:full` verts.
- PHPUnit 65 tests, 360 assertions ; Pint 93 fichiers ; Vitest 49/49 ;
  33 tests de garde.
- `pnpm audit` : 5 vulnérabilités low/moderate, aucune high/critical.
- Scan de secrets : aucun secret détecté.

### Notes
- Aucun comportement applicatif n'est modifié par cette entrée.
- Le tag `v0.4.0-mvp-local` reste la référence du dernier état livré.
- La CI GitHub ne se déclenche plus automatiquement, pour ne pas notifier le
  propriétaire du dépôt. Le gate est `pnpm check:ci`.

---

## [Non publié] : Checklist d'architecture et de performance

### Ajouté
- `AGENTS.md`, `ARCHITECTURE.md` §6 et `CODING_STANDARDS.md` §6 : checklist
  opposable pour les nouvelles pages publiques et les layouts partagés.
  Navigation via `next/link`, prefetch mesuré et jamais complet sur
  `?fresh=1`, images `next/image` avec `sizes`, `use client` limité, pas de
  fetch lourd dans un layout, mesure avant/après et respect des budgets
  existants.
- Aucun changement de code, de CI, de budget ou de seuil.

---

## [Non publié] : API locale, stalls 2-3 s supprimés (issue #44)

### Contexte
Ticket de suite du ticket navigation : le CTA d'en-tête tient son budget par
prefetch complet, mais `?fresh=1` ne doit jamais être prefetché et payait un
RSC de 2 à 3 s (3113 ms clic vers visible en rouge TDD). Même `/` (JSON
trivial) stallait à 2,9 s : la cause était dans le démarrage par requête,
pas dans SQL/Redis. Cette livraison clôt le ticket navigation.

### Corrigé
- `apps/api/docker/php-opcache.ini` (nouveau) : OPcache du serveur built-in
  (`enable_cli=1`, `validate_timestamps=0`, sans `file_cache`).
- `apps/api/Dockerfile` : copie de l'ini vers `conf.d`, commentaire OPcache.
  Contrepartie dev inchangée : `docker compose restart api` après modif PHP.
- `apps/web/e2e/navigation.spec.ts` : `test.fixme` vers `test` pour
  `?fresh=1`, timeouts d'assertion à 15000 ms.
  Owner-decision: 2026-11-05 plan §13 | ADR-016.

### Vérifié
- `/up` est la sonde de santé réelle (`bootstrap/app.php`), pas `/health` :
  p95 108 à 143 ms sur 20 appels, tous 200. `/api/v1/restaurants` :
  p95 126 à 169 ms, sans 429. Avant : p95 1366 ms et 2617 ms.
- CTA `?fresh=1`, `PERF_BUDGET=1`, serveur neuf : 343, 339, 343 ms, 3/3 sous
  1500 ms, aucun rechargement document.
- Protocole et sorties : `docs/perf/api-bench-2026-11-06.md`.
- Suite E2E 42 passés 1 ignoré, lint 0 warning, typecheck src+e2e, Vitest
  49/49, PHPUnit 65 tests 360 assertions, `next build` sans API,
  `test:hooks` 26/26, `check:guardrails` et `check:dashes` verts.

---

## [Non publié] : Navigation perf web, mesure instrumentée et budget CTA

### Contexte
Revue passe 2 (`8e3d736..6ada0c9`) : la conversion en navigation client est
prouvée, mais le CTA restait lent (0 run sur 6 sous 1500 ms, 2454 à 6620 ms)
et la session 3 avait déplacé le budget à 8000/3000 sans décision dans le
plan. La fiche tenait (254 à 372 ms). Le diagnostic devait établir où
partaient les 2 à 6 s. Revue passe 3 (`6ada0c9..dee58e8`) : le budget est tenu
3/3 sur le CTA d'en-tête et la fiche, mais la clôture restait bloquée par le CTA
`?fresh=1` (ticket API #44, soldé depuis) et par les preuves et garde-fous
corrigés ici.

### Diagnostiqué
- `measureClickNavigation` ventile maintenant le clic vers le départ de la
  requête RSC, la durée de cette requête et la réponse vers `main#tables`
  visible, avec l'état au clic (prefetch exact, âge, état du document).
- Sur le CTA, le clic démarrait le RSC en 7 à 38 ms, le RSC durait 2156 à
  2989 ms, puis la réponse rendait `main#tables` en 16 à 40 ms. La fiche, même
  protocole : RSC en 114 à 130 ms, visible en 156 à 201 ms.
- Cause : la route liste est `force-dynamic` et son prefetch par défaut ne
  remplit que la frontière de chargement, pas le payload complet. Le clic
  payait donc un rendu SSR complet de la liste, dépendant de l'API locale :
  l'API liste montre des stalls de 2,1 à 3,4 s en direct et le `/health` de
  1 à 3 s (sonde réelle `/up`, cf. entrée #44), alors que la fiche ne paie
  qu'un appel détail à 0,13 s.
  L'ancien matcher de prefetch acceptait aussi `/fr/restaurants/<slug>`, donc
  la mesure pouvait partir avant le prefetch de la liste.

### Corrigé
- `site-header.tsx` : les deux CTA « Trouver un resto » (desktop et mobile),
  déjà en `next/link` depuis `8e3d736`, reçoivent `prefetch={true}`. Le payload
  complet de la liste est préchargé ; le clic le sert depuis le prefetch, sans
  requête RSC ni JavaScript supplémentaire (0 octet décodé).
- `navigation.spec.ts` : matcher de prefetch exact par `pathname`, préchauffage
  API et route puis attente du prefetch exact, purge `cache:clear` unique en
  `beforeAll`, budgets nommés à 1500 ms strict (plan §13) et rapport
  instrumenté.
- Specs e2e migrées vers `api-bootstrap.ts` et `config.ts` : `home`, `journey`,
  `restaurant-detail`, `restaurants-list`, `restaurateur`, plus
  `navigation.spec.ts`. `pnpm check:guardrails` passe.

### Vérifié
- `next build`, puis 3 runs consécutifs avec serveur `next start` neuf
  (occupant de :3000 tué), `PERF_BUDGET=1`, `navigation.spec.ts`, session 5 :
  - run 1 : CTA 47 ms, fiche 157 ms ;
  - run 2 : CTA 42 ms, fiche 162 ms ;
  - run 3 : CTA 47 ms, fiche 169 ms.
  Le rejeu de la revue, même protocole, donne :
  - run 1 : CTA 69 ms, fiche 924 ms ;
  - run 2 : CTA 59 ms, fiche 334 ms ;
  - run 3 : CTA 49 ms, fiche 203 ms.
  Sur ces six runs de référence : CTA 42 à 69 ms, fiche 157 à 924 ms, 3/3
  sous 1500 ms pour chaque série. Les 52/46/48 ms du diagnostic ne sont pas
  des runs finaux.
  Passe 3, après ajout des tests différé et mobile, 3 runs :
  - run 1 : CTA 49 ms, différé 63 ms, mobile 60 ms, fiche 217 ms ;
  - run 2 : CTA 36 ms, différé 70 ms, mobile 53 ms, fiche 155 ms ;
  - run 3 : CTA 46 ms, différé 38 ms, mobile 50 ms, fiche 176 ms.
  Tous sous 1500 ms. Prefetch : 717 à 9 016 ms selon les stalls.
  CTA : prefetch exact 2, dont l'auto-prefetch du lien « Tables » ; âge 563 à
  578 ms, aucune requête RSC au clic, 0 octet JS, marqueur conservé, aucune
  requête document. Le test ne prouve pas que le prefetch complet du CTA est
  terminé : il prouve le résultat utilisateur. Le budget est le critère ; le
  prefetch complet est une optimisation.
  Fiche : RSC 114 à 131 ms en session 5, visible 157 à 924 ms sur les six runs,
  3 337 octets JS.
- Préchauffage : en session 5, les prefetchs ont terminé entre 715 et 3 605 ms
  selon les stalls API ; le diagnostic a observé jusqu'à 6 172 ms. Pour un clic
  moins de 5 minutes après un prefetch complet terminé, le clic ne dépend plus
  de cette variance. Le clic pendant le prefetch (1,2 à 12,9 s) et l'expiration
  à 5 minutes ne sont pas couverts.
- Coût du prefetch : 1 render SSR et 1 appel API liste par page localisée,
  prefetch de 715 à 3 605 ms (6 172 en diagnostic), cache de 5 minutes, données
  mobiles. Conservé comme décidé ; à retirer si l'API le rend inutile.
- Suite E2E complète sur le serveur de production, session 5 : 39 passés et
  1 ignoré (pagination fraîcheur, seed avec moins de 2 menus frais), 2,8 à
  3,5 min ; navigation dans la suite : CTA 40 ms, fiche 293 ms. Passe 3, après
  ajout des tests différé, mobile et `?fresh=1` ignoré : 41 passés et 2 ignorés,
  2,8 à 2,9 min.
- Vitest 49/49, typecheck `src` et `e2e`, ESLint 0 warning, `pnpm test:hooks`
  26/26, `check:dashes` et `check:guardrails` verts.
- `next build` sans API : pages toujours `force-dynamic`, aucun changement
  d'API, de cache, d'image ou de page.

### Notes
- `PERF_BUDGET=1` reste réservé au run isolé de `navigation.spec.ts`, serveur
  neuf avant chaque run.
- Flake `home.spec.ts:314` (lien « La preuve ») : non reproduit sur le run
  complet, les 3 runs navigation ni 5 répétitions ciblées ; à surveiller.
- Pagination : décision propriétaire du 2026-11-05, les 2 liens restent natifs
  (plan §13), inchangé.
- Le timeout `PREFETCH_TIMEOUT_MS = 20000` et le `timeout: 60000` de
  `playwright.config.ts` sont des timeouts d'orchestration, pas des budgets
  d'acceptation (ADR-016).

### Reste
- Ticket API #44 « API locale : supprimer les stalls de 2 à 3 s » : livré et
  clos (OPcache du serveur built-in). Critères tenus : `/api/v1/restaurants`
  p95 126 à 169 ms sur 20 appels, `/up` p95 108 à 143 ms, CTA `?fresh=1` à
  343, 339, 343 ms, 3/3 sous 1500 ms. Le ticket navigation est livré et clos :
  plus aucun point bloqué.
- Réactiver la CI (`workflow_dispatch` rangé) pour que `check:guardrails`
  tourne ; le check figure déjà dans `.github/workflows/ci.yml`.
- Non couverts : expiration du prefetch à 5 minutes, clic pendant le prefetch
  (1,2 à 12,9 s).

---

## [Non publié] : Garde-fous de revue et de critères d'acceptation

### Contexte
La revue du ticket navigation a montré qu'un seuil d'acceptation peut être
déplacé pour verdir un test, sans décision propriétaire, et que l'environnement
ne l'empêchait pas : hooks limités aux tirets, e2e hors typecheck, helper
partiel non contrôlé, URL API figée dans les specs. Cette entrée ne corrige
pas le ticket navigation ; elle ajoute les garde-fous qui rendent l'écart
visible et bloquant.

### Ajouté
- `CODING_STANDARDS.md` : règles de revue bloquantes (critère déplacé,
  chiffres du CHANGELOG non traçables, promesse d'extraction non tenue, URL
  API en dur, typecheck incomplet) et jugements qui restent à la revue.
- Hook `commit-msg` : un changement de seuil, de budget ou de timeout dans
  `apps/web/e2e` exige une ligne `Owner-decision: AAAA-MM-JJ plan|ADR`.
  Le script vérifie la forme et la date ; la revue vérifie que la décision
  citée existe.
- Hook `pre-commit` : `check-e2e-guardrails` sur les specs modifiées, pour
  refuser une nouvelle copie de `repoRoot`, de `cache:clear` ou de l'URL API.
- `apps/web/tsconfig.e2e.json` : `pnpm --filter web typecheck` couvre
  désormais `src` et `e2e`.
- `AGENTS.md` : règle « critères d'acceptation figés » et pointeur vers
  `CODING_STANDARDS.md`.

### Vérifié
- `pnpm test:hooks` : tests des scripts de garde, verts.
- `pnpm --filter web typecheck` : `src` + `e2e`, vert.
- `pnpm check:dashes` vert.
- `pnpm check:guardrails` constate la dette restante : 5 specs dupliquent
  encore `repoRoot` et `cache:clear` (`home`, `journey`, `restaurant-detail`,
  `restaurants-list`, `restaurateur`), et 5 specs figent l'URL API. Le
  pre-commit bloque toute nouvelle occurrence dans une spec modifiée.

### Notes
- Le check complet `check:guardrails` est un audit manuel dans cette entrée.
  Depuis `217f1a2`, les six specs sont migrées et il est vert ; il figure dans
  `.github/workflows/ci.yml`, mais la CI reste rangée et ne tourne pas sur
  `russ_playground`.
- Aucun changement de code produit, d'API, de cache ou de design.
- ADR-016 passe en **Accepté** le 2026-11-06 (décision propriétaire) : citation
  ADR-013 retirée du header, preuves chiffrées renvoyées à
  `docs/perf/navigation-runs-2026-11-05.md`, document ramené à 698 mots
  (ADR-000c §2).

### Reste
- Session 5 du ticket navigation : fait, voir l'entrée « Navigation perf web »
  ci-dessus. `check:guardrails` est vert et branché dans le workflow ; la CI
  reste à réactiver.

---

## [Non publié] : Navigation interne en client (perf web)

### Contexte
Mesure du 2026-11-04 en `next dev` : un clic sur le CTA « Trouver un resto »
(`/fr` -> `/fr/restaurants`) prenait 4252 ms, rechargeait le document et
réexécutait 8 850 750 octets (8,85 Mo) de JavaScript pour 8 fichiers. La base
(12 restaurants, 89 plats) et l'API à chaud (100 à 160 ms) ne suffisaient pas
à expliquer la lenteur : les liens internes étaient des ancres natives, donc
chaque clic repartait sur un document complet.

### Corrigé
- 14 liens internes passent de `<a href>` à `next/link` : en-tête (5),
  carte restaurant (1), carte « À la une » (2), recherche géo (1), accueil
  (3), en-tête restaurateur (1) et écran de lien invalide (1). Le clic
  devient une navigation client : le document ne se recharge plus et le
  JavaScript déjà chargé n'est pas réexécuté.
- Pagination : décision propriétaire du 2026-11-05, les deux liens
  « Précédent » et « Suivant » restent des ancres natives, aucun code
  modifié. Motif : `next/link` vers la même route avec d'autres search params
  reçoit le payload RSC (200) sans committer l'URL en production Next 15.5
  (vercel/next.js#83386), défaut déjà contourné dans le formulaire de filtres
  (`restaurant-filters.tsx`). La session 1 affirmait un échec du test de
  pagination avec `next/link` : aucune preuve n'a été commitée, l'affirmation
  est retirée. Écart documenté et daté : 14 liens sur 16.

### Ajouté
- E2E `navigation.spec.ts` : deux mesures de navigation client (CTA accueil
  vers liste, première carte vers fiche). Le test pose `window.__navMarker`,
  vérifie qu'il survit au clic, compte les requêtes `document` et les octets
  JavaScript décodés pendant le clic.
- Budget `PERF_BUDGET=1`, build de production uniquement. La session 3 avait
  porté des seuils provisoires 8000 ms (liste) et 3000 ms (fiche) sans
  décision dans le plan ; la session 5 les retire et remet 1500 ms strict sur
  les deux parcours (décision propriétaire du 2026-11-05, plan §13).
- Helper E2E `api-bootstrap.ts` : `repoRoot()` et `clearApiCache()` sortent de
  `navigation.spec.ts`, sur le motif de `cache-contract.ts`.

### Vérifié
- Rouge avant correctif, sur le code `aac97b5` : marqueur perdu, rechargement
  document, 8 850 750 octets JavaScript en dev (8 fichiers) pour le CTA.
- Build de production avant correctif : CTA 1978 ms, rechargement oui,
  477 863 octets JavaScript décodés (12 fichiers) ; carte vers fiche 746 ms,
  rechargement oui, 476 053 octets.
- Session 3, protocole : `next build`, puis serveur `next start` neuf avant
  chaque run (occupant de :3000 tué), `PERF_BUDGET=1`, suite
  `navigation.spec.ts` complète. Trois runs consécutifs verts :
  - run 1 : CTA 923 ms, fiche 863 ms ;
  - run 2 : CTA 1935 ms, fiche 368 ms ;
  - run 3 : CTA 1467 ms, fiche 244 ms.
  Dans les trois : aucun rechargement document, marqueur conservé,
  4 433 octets JavaScript décodés (1 fichier) pour le CTA et 3 337 octets
  (1 fichier) pour la fiche. Ces runs étaient sous les seuils provisoires
  8000/3000 de l'époque ; 1935 ms dépasse 1500 ms, donc ils ne prouvent pas le
  budget actuel de 1500 ms.
- Écart avec les 410 ms de la session 1 : cette valeur venait d'un run
  ponctuel sur un serveur déjà chaud, sans protocole reproductible. La mesure
  instrumentée de la session 3 montre que la navigation client est bien en
  place (4 433 octets, aucun document) et que le coût restant est le SSR de
  la liste : Laravel liste repart à 2 s au froid malgré les chauffes (l'API
  détail reste à 0,13 s) et Next rend 12 cartes. Les images ne conditionnent
  pas `main#tables` (428 ms images bloquées, 404 ms réchauffées).
- Variance mesurée avant les trois runs finaux : liste 2462 à 5095 ms, fiche
  246 à 1897 ms, avec un health API à 1 à 6 s et un rendu de 12 cartes sous
  charge CPU. La session 5 explique ces pics par les stalls de l'API locale et
  sort le clic du CTA d'en-tête de cette dépendance par le prefetch complet ;
  le CTA `?fresh=1` reste hors périmètre.
- Suite E2E complète sur le serveur de production : 39 passés et 1 ignoré
  (pagination fraîcheur, seed avec moins de 2 menus frais), dont les deux
  scénarios de navigation (budget non asserté dans ce mode).
- Vitest 49/49, `tsc --noEmit` vert, ESLint 0 warning, `next build` vert
  depuis un `.next` vide et sans API (pages toujours `force-dynamic`),
  `check:dashes` vert.
- Aucun changement d'API, de cache, d'image ni de design. Aucune page
  `force-dynamic` retirée (ADR-013).

### Notes
- Le test chauffe l'API directement (3 essais, arrêt sous 1 s) puis attend le
  prefetch RSC de la destination. `networkidle` ne suffit pas : le prefetch
  démarre après l'hydratation et peut être encore en vol quand le réseau
  retombe au repos.
- En `PERF_BUDGET=1`, la purge `cache:clear` est faite une seule fois en
  `beforeAll`, avant le préchauffage. Elle n'est jamais rejouée entre le
  préchauffage et la mesure, sinon l'API se refroidit (1,5 à 3 s) et la
  mesure ne porte plus sur une navigation à chaud.
- Le test de navigation évite `sushis-zen`, sonde de `views_count` de
  `restaurant-detail.spec.ts`, pour ne pas fausser son delta en parallèle.

### Bloqué, soldé depuis (#44)
- Cible de 1500 ms non tenue sur le CTA à la session 3 : le clic déclenchait
  un RSC complet de 2 à 3 s, dépendant des stalls de l'API locale. La fiche
  tenait (254 à 372 ms). Les seuils provisoires 8000/3000 sont retirés en
  session 5 ; le CTA d'en-tête devient déterministe par prefetch complet (voir
  l'entrée « Navigation perf web » ci-dessus). Le CTA `?fresh=1` restait lent et
  partait dans le ticket API #44, livré et clos : test actif, 343, 339, 343 ms,
  3/3 sous 1500 ms. Le ticket navigation est clos.

### Reste
- Ticket API #44 : livré et clos (OPcache du serveur built-in). Le prefetch
  complet absorbait les stalls côté CTA d'en-tête, mais les rendait visibles au
  préchauffage (718 à 6 172 ms) ; l'API locale passe désormais sous 300 ms.
  Périmètre, critères et preuves dans les entrées #44 et session 5.
- Pagination : reconvertir les 2 liens si une montée de Next corrige
  vercel/next.js#83386 ; reproduire d'abord le test de pagination.
- `PERF_BUDGET=1` à réserver au run isolé de `navigation.spec.ts`, serveur
  neuf avant chaque run : face à la suite complète en 6 workers, la contention
  fausse la mesure.

---

## [Non publié] : Intégration finale Next 15 (#43)

### Contexte
Dernier ticket du parent #19 : vérifier la suite complète et Lighthouse,
aligner la documentation, puis livrer `chore/19-next-15` sur
`russ_playground` avec un commit de finition distinct des tickets #40, #41
et #42.

### Corrigé
- Liste `/restaurants`, décalage de mise en page : le squelette de chargement
  (`loading.tsx`) reprend désormais la structure de la page (titre puis
  grille de cartes) et réserve la hauteur de la liste, ce qui maintient le pied
  de page sous la ligne de flottaison. Mesure mobile : CLS 0,175 -> 0.
- Liste `/restaurants`, accessibilité du chargement : le squelette ne porte
  plus `id="tables"` (doublon avec la page pendant le streaming) et garde
  `aria-busy="true"` avec `aria-live="polite"`.
- Liste `/restaurants`, LCP : les trois premières cartes chargent leur photo
  en priorité (`priority` de `next/image`) au lieu de la découvrir après le
  layout. Aucun changement visuel une fois la page chargée.

### Modifié
- Documentation alignée sur la cible réelle : `README.md`, `ARCHITECTURE.md`,
  `apps/README.md`, `apps/web/README.md`, `apps/web/PRODUCT.md` et `AGENTS.md`
  (Next.js 15.5, React 19, Zod 4, next-intl 4, ADR-015 ; audit vert ; piège
  Device Guard décrit comme intermittent ; ADR-014 et ADR-015 ajoutés à
  l'index d'`ARCHITECTURE.md`).

### Sécurité
- `apps/api/composer.lock` : patchs Symfony (`http-foundation` 7.4.22,
  `mime` 7.4.22, `yaml` 8.1.10 et polyfills). `composer audit` repasse à zéro
  avis (2 high et 1 medium apparus depuis le dernier run, advisories
  PKSA-xmwy-rmx5-m7h4, PKSA-xz3r-9gp4-4m1z et PKSA-wtxr-p26d-nn42). Aucune
  dépendance directe, aucune migration, aucun contrat API modifié.

### Ajouté
- E2E `restaurants-list.spec.ts` : la première rangée de cartes charge ses
  photos sans `loading="lazy"` (donc en priorité, élément LCP) et la quatrième
  reste différée, ce qui verrouille le comportement sans dépendre d'une mesure
  Lighthouse.

### Vérifié
- `pnpm install --frozen-lockfile` OK (lockfile reproductible) ;
  `pnpm audit --prod --audit-level=high` code 0 (3 low, 4 moderate, aucun
  high/critical) ; `composer audit --abandoned=ignore` sans avis.
- `next build` (15.5.29) vert, `tsc --noEmit` vert, ESLint 0 warning,
  Vitest 49/49, PHPUnit 65/65 (`DB_HOST=postgres`), Pint `--test` PASS,
  Playwright 38/38.
- Lighthouse mobile en `next start` (Edge) : accueil 93/100/100/100, liste
  93-94/96/100/100, fiche 91/100/100/100, écran restaurateur 96/100/100/60 (SEO
  non bloquant, ADR-014).
- `pnpm check:dashes` et `pnpm check:lot` verts sur la branche finale.
- Constat non bloquant, hors périmètre du lot : le badge « vérifié il y a
  X jours » de la liste mesure un contraste de 4,48:1 pour un seuil de 4,5:1 ;
  l'accessibilité reste à 96, au-dessus du seuil de 90.

### Notes
- Aucun changement de schéma, de données ni de contrat API. Next 16 reste hors
  périmètre (ADR-015).
- Commit de finition distinct des tickets #40, #41 et #42 ;
  `chore/19-next-15` est mergée dans `russ_playground`.

---

## [Non publié] : Non-régression comportementale Next 15 (#42)

### Contexte
Le parent #19 exigeait de prouver que la migration (#40, #41) n'a changé
ni les parcours, ni les compteurs, ni la protection du lien magique. Les
nouveaux défauts de cache de Next 15 (routes dynamiques, préchargement,
cache du routeur client) devaient être vérifiés explicitement.

### Ajouté
- E2E `restaurant-detail.spec.ts` : le parcours liste vers fiche compte une
  seule vue, une requête RSC de préchargement n'en compte aucune, et la
  réponse de fiche (HTML et RSC) reste `no-store`.
- E2E `restaurants-list.spec.ts` : la liste filtrée et paginée (HTML et RSC)
  reste `no-store`.
- E2E `restaurateur.spec.ts` : en-têtes réels du lien magique
  (`Cache-Control: no-store`, `Referrer-Policy: no-referrer`,
  `X-Robots-Tag: noindex, nofollow`) en HTML et RSC, métadonnées
  `robots`/`referrer`, et règle `NetworkOnly` présente dans le `sw.js`
  régénéré par le build.
- Helper e2e `cache-contract.ts` : contrôle `no-store` HTML et RSC partagé
  par la fiche et la liste ; les en-têtes du lien magique se vérifient en une
  seule boucle au lieu de deux blocs recopiés.

### Vérifié
- Playwright 37/37 (31 scénarios existants + 6 nouveaux), Vitest 49/49,
  PHPUnit 65/65 (`DB_HOST=postgres`), `tsc --noEmit` vert, ESLint
  0 warning, build Next 15.5.29.
- Lighthouse mobile : accueil 95/100/100/100, fiche 94/100/100/100,
  écran restaurateur 95/100/100/60 (SEO non bloquant, ADR-014).
- Aucun défaut de cache Next 15 à corriger : pages publiques et lien
  magique répondent déjà avec `no-store` ; une requête RSC de préchargement
  ne déclenche aucun GET de fiche et ne compte aucune vue.
- Filtres, tri, pagination, fiche, écran restaurateur, confirmation et
  toggles passent leurs scénarios existants sans réécriture.
- Aucun changement de code produit, de schéma, de données ou de contrat API.
- Refactor de factorisation (helper `no-store` et boucle du lien magique) :
  24/24 scénarios des trois fichiers e2e retouchés rejoués, typecheck e2e vert.

### Notes
- Livraison sur `russ_playground` (règle AGENTS.md) et sur `chore/19-next-15`
  (branche demandée par l'issue), au même commit atomique.

---

## [Non publié] : Audit vert et chaîne PWA (#41)

### Contexte
Le parent #19 exigeait un audit sans high/critical et une PWA intacte après
la migration Next 15 (#40). `serialize-javascript@6` et zod 3 portaient les
derniers avis high ; le lien magique devait rester hors du service worker.

### Modifié
- **zod 3.25.76 → 4.6.7** dans `apps/web` et `packages/shared-types` :
  GHSA-mrhx-c7xc-m3w5 (high) touche toutes les versions < 4.6.6 et aucun
  patch 3.x n'existe. `z.record` prend désormais la clé et la valeur ;
  `OpeningHoursSchema` est le seul record du workspace.
- **serialize-javascript** : l'override pnpm `^7.0.3` (déjà présent depuis
  ADR-015) résout 7.1.4, compatible workbox-build 7.1.0/7.1.1 ; aucune
  dérogation ajoutée.

### Ajouté
- Test de contrat `shared-contract.test.ts` : `OpeningHoursSchema` et refus
  d'une réponse de liste sans méta.
- Règle `NetworkOnly` extraite dans `apps/web/pwa-runtime-caching.mjs` et
  verrouillée par `pwa-runtime-caching.test.ts` : URL signées fr/en hors
  cache, fiche publique et liste non capturées.

### Vérifié
- `pnpm audit --prod --audit-level=high` : code 0 (3 low, 4 moderate, aucun
  high/critical), rejoué à la finition.
- `next build` vert ; `public/sw.js` régénéré contient
  `registerRoute(/^\w+:\/\/[^/]+\/(?:fr|en)\/r\//, new NetworkOnly)`.
- Vitest 49/49 (dont 3 nouveaux), `tsc --noEmit` vert, ESLint 0 warning.
- Preuves consignées au commit 95073e3 (non rejouées ici) : Playwright
  31/31, PHPUnit 65/65, Pint PASS.

### Notes
- Aucun changement de schéma, de données ni de contrat API : la mise à jour
  zod est une adaptation de signature, pas de forme.
- Livraison sur `russ_playground` (AGENTS.md, main intouchable) et non sur
  `chore/19-next-15` comme l'écrivait l'issue ; écart documenté dans l'issue.

---

## [Non publié] : Tracking /click et fiabilité e2e (#39)

### Contexte
En vérifiant #37, le scénario `journey` « parcours complet » échouait sur
le POST `/click` : d'abord suspecté comme bug produit (tracking perdu
après navigation interne), le diagnostic a prouvé le contraire en 4 temps.
Aucun changement de comportement produit.

### Corrigé
- **Race hydratation/test** : le test cliquait dès le HTML visible, avant
  l'attachement des handlers React. Prouvé : accès direct OK, navigation
  interne KO, reload OK, puis `networkidle` avant le clic OK. Le test
  `journey` attend désormais `networkidle` avant le clic téléphone.
- **Service worker en dev** : `next-pwa` était actif même en
  `next dev` (`disable: false`) et interceptait les navigations pendant les
  runs. Désactivé en développement (`NODE_ENV`), inchangé en production.
- **Throttle en full suite** : 60 req/min par IP partagée, prouvé
  (70 requêtes rafale = 33×429). Chaque fichier e2e purge le quota avant
  chaque test (`cache:clear`, pattern déjà établi) ; timeouts 30 s sur les
  attentes de pages enchaînées. Le 429 lui-même reste verrouillé par PHPUnit.
- **API mono-worker** : le serveur built-in ne traitait qu'une requête à la
  fois (~1 s chacune), les rafales saturaient. `Dockerfile --no-reload` +
  `PHP_CLI_SERVER_WORKERS: 4` dans `docker-compose.yml`. Contrepartie dev :
  `docker compose restart api` après une modif PHP.

### Vérifié
- Playwright 31/31 en `next start` (2,1 min), Vitest 44/44, `tsc --noEmit`,
  ESLint 0 warning, `next build` verts.
- PHPUnit 65/65 et Pint PASS inchangés (aucun code PHP touché par #39).

---

## [Non publié] : Dette section D, revue lot restaurateur (#38)

### Contexte
Solde de la section D de la revue du lot restaurateur, renvoyée à un
lot suivant au #36 : 4 nettoyages effectués, 1 point examiné et gardé
avec justification. Aucun changement de comportement.

### Corrigé
- **D1, helpers de tests partagés** : nouveau trait
  `Tests\Concerns\MagicLinkAssertions` (`webLinkPrefix`, `queryParam`,
  `assertWebUrlOpensRead`) ; les ~30 lignes dupliquées entre
  `RestaurateurMagicLinkTest` et `ReminderMagicLinkTest` disparaissent.
  Le préfixe utilise `magic_link.web_locale` au lieu du `/fr/` figé et
  la signature est vérifiée systématiquement (219 assertions).
- **D2, enum `ReminderType`** : `'rappel' | 'relance'` en chaînes nues à
  travers commande, mailable et tests deviennent un enum backed
  (`App\Mail\ReminderType`). Mailable typé d'abord (suite rouge :
  TypeError), puis commande et tests (suite verte).
- **D4, `restaurateur-screen.tsx` découpé** : état et écritures dans le
  parent, présentation dans `restaurateur-header`, `restaurateur-stats`,
  `confirm-menu-section` et `restaurateur-menu`. Mêmes DOM, rôles,
  libellés et testids, page appelante inchangée.
- **D5, hygiène `menu_updated_at` en e2e** : le scénario de confirmation
  capture la date d'entrée via tinker et la restaure après les
  assertions (même canal docker exec que `restaurant:link`). Prouvé :
  valeur identique avant et après le run, spec 10/10.

### Gardé (décision)
- **D3, `MenuAssembler::forPublic`** : examiné, conservé. Les deux entrées
  nommées verrouillent le contrat public (la fiche publique n'expose
  jamais `toggle_url` ni bucket sans catégorie) : supprimer `forPublic`
  obligerait à exposer `build()` et ses options, affaiblissant le verrou
  pour 3 lignes économisées.

### Vérifié
- PHPUnit 65/65 (359 assertions), Pint PASS.
- Vitest 44/44, `tsc --noEmit`, ESLint 0 warning, `next build` verts.
- Spec e2e restaurateur 10/10 après découpe et hygiène.
- Aucun tiret cadratin ni demi-cadratin (`check:dashes` vert).

---

## [Non publié] : Revue lot restaurateur, solde (C1 à C3)

### Contexte
Solde de la revue du lot restaurateur (#33 à #36) : 3 correctifs dans
le lot, section D renvoyée à un lot suivant (décision 2026-11-03).

### Corrigé
- **C1, `activeOnly` sans défaut supprimé** : `ResolvesRestaurant` ne renvoie
  plus que les restaurants actifs ; les 6 appels passaient déjà
  `activeOnly: true` (A2). Aucun futur appelant ne peut exposer un
  restaurant désactivé par défaut.
- **C2, signature du lien web en source unique** : `MagicLinkGenerator`
  extrait la requête signée de la route de lecture en un seul point
  documenté (`readSignatureQuery`) au lieu d'un re-parsing implicite ; le
  préfixe de langue sort du code dur vers `magic_link.web_locale` (`fr` par
  défaut, ticket #32). Test : locale `en` configurée donne `/en/r/{slug}`
  (rouge constaté, puis vert).
- **C3, vocabulaire Restaurateur** (GLOSSARY.md) : « propriétaire » remplacé
  par « restaurateur » dans `endpoints-v1.md`, `error-codes.md`
  (`RESTAURANT_NOT_OWNER`) et `ReminderMagicLinkTest`. Schéma (`owner_id`,
  relation `owner`) et noms de codes inchangés.

### Vérifié
- PHPUnit 65/65 (359 assertions), Pint PASS (91 fichiers).
- Aucun tiret cadratin ni demi-cadratin (`check:dashes` vert).

---

## [Non publié] : Corrections revue #36 (A1 à B4, décisions 2026-11-03)

### Contexte
Revue statique du lot restaurateur (#36, décisions propriétaire 2026-11-03) :
7 corrections dans le lot (A1 à A3, B1 à B4), sections C (rien à faire) et D
(nettoyage facultatif) mises de côté. TDD : chaque correctif API est arrivé
par un test rouge puis vert.

### Corrigé
- **A1, throttle absent sur `/api/v1/r/*` (OWASP A07)** : `$middleware->throttleApi()`
  dans `bootstrap/app.php` (60 req/min par IP, limiteur `api`
  d'`AppServiceProvider`) ; l'annexe `owasp-mitigations-v1.md` est désormais
  vraie. Test : 61e lecture signée en une minute répond 429 `RATE_LIMITED`.
  Aucune route `/auth/*` n'existe encore : `throttle:auth` (10 req/min) sera
  branché à leur création.
- **A2, restaurant désactivé lisible côté restaurateur** : `activeOnly: true`
  sur `show`, `verifyToday` et `toggleDish` (`RestaurateurController`),
  comme les 3 routes publiques. Test : `is_active = false` répond 404
  `RESTAURANT_NOT_FOUND` sur les 3 routes restaurateur.
- **A3, durée du lien figée à 30 jours (option a)** : `restaurant:link` perd
  son option `--days` ; la durée vient de `config/magic_link.php`
  (surchargée en test via `MAGIC_LINK_DAYS`). `MagicLinkGenerator::webUrl()` et
  `defaultExpiresAt()` ne prennent plus de durée en paramètre : aucun appelant
  ne peut fabriquer un lien d'une autre durée. Tests : la commande n'a plus
  d'option `days`, l'URL imprimée expire à `config` + 5 jours quand
  `magic_link.days = 5`. E2E : le lien expiré est produit par
  `MAGIC_LINK_DAYS=-1`, plus par `--days=-1`.
- **B2, parcours clavier verrouillé en e2e** : nouveau scénario (40 Tab max,
  sans souris) : bouton « Confirmer le menu » et toggle « Lasagnes maison »
  atteignables, contour de focus 3 px (règle `:focus-visible` globale).
- **B3, états d'erreur couverts en e2e** : écran `error.tsx` sur API coupée
  (titre, aide, bouton « Réessayer », aucune donnée du restaurant) ;
  confirmation en échec (message conservé, bouton restauré, aucun succès
  inventé). Limite assumée : la récupération après redémarrage API n'est pas
  rejouée (les connexions keep-alive éventées par la coupure empoisonnent le
  pool du serveur Next, artefact d'environnement).
- **B4, tri des plats par nom documenté** : `endpoints-v1.md` (§2 menu public,
  §9 écran restaurateur) : plats triés par `name` croissant au sein de chaque
  catégorie, restaurant désactivé en 404 sur les 3 routes restaurateur. Test
  API : plats créés dans le désordre ressortent triés dans chaque catégorie.

### Ajouté
- **B1, ADR-014** : écrans à lien porteur (`/fr/r/{slug}`) : `noindex` assumé,
  score SEO Lighthouse non applicable, seuil ≥ 90 exigé sur performance,
  accessibilité et bonnes pratiques. L'AC Lighthouse du ticket #36 est amendé
  en ce sens.

### Vérifié
- PHPUnit 64/64 (361 assertions), Pint PASS (91 fichiers), Vitest 42/42,
  `tsc --noEmit`, ESLint 0 warning, `next build` vert.
- Playwright 30/30 sur API seedée (10 scénarios `restaurateur.spec.ts`,
  quota throttle purgé en `beforeAll` car les fetches SSR partagent l'IP du
  serveur Next ; le contrôle lui-même est prouvé côté API).
- Lighthouse mobile de l'écran restaurateur : performance 97,
  accessibilité 100, bonnes pratiques 100 (SEO 60, `noindex` voulu, ADR-014).
- Aucun tiret cadratin ni demi-cadratin (`check:dashes` vert).

### Reste
- Section D de la revue (helpers de tests partagés, enum `$reminderType`,
  `MenuAssembler::forPublic`, découpage de `restaurateur-screen.tsx`,
  hygiène `menu_updated_at` en e2e) : renvoyée à un lot suivant.
- Traductions anglaises de l'écran restaurateur : toujours renvoyées au
  ticket #32.

---

## [Non publié] : Finition lot restaurateur (#36)

### Contexte
Le lot #25 (écran restaurateur) a livré la lecture signée (#33), l'écran web
(#34) et le lien dans les relances (#35). #36 relit et verrouille le lot :
mobile 360, accessibilité, états d'erreur et d'attente, documentation et commit
de finition distinct des commits #33, #34 et #35.

### Vérifié
- Playwright 27/27, dont 7 scénarios `restaurateur.spec.ts` sur un vrai lien
  signé : écran, confirmation, toggle, échec de toggle, lien expiré, lien
  invalide, mobile 360 sans débordement et cibles de 44 px.
- PHPUnit 59/59 (281 assertions), Pint PASS (91 fichiers), Vitest 42/42,
  `tsc --noEmit`, ESLint 0 warning, `next build` vert.
- Lighthouse mobile de l'écran restaurateur : performance 93, accessibilité 100,
  bonnes pratiques 100. SEO 60, uniquement parce que la page est `noindex` par
  exigence (US 27, secret porteur) : l'audit `is-crawlable` est le seul en
  échec, ce qui est le comportement voulu.
- Focus clavier visible, libellés accessibles, états `role="status"` et
  `role="alert"`, contraste et cibles tactiles vérifiés par le scénario mobile
  et l'audit Lighthouse.
- Annexe `endpoints-v1.md` §9 cohérente avec `GET /api/v1/r/{slug}` et les URLs
  d'action signées ; `error-codes.md` inchangé (`AUTH_MAGIC_LINK_INVALID`).
- Aucun tiret cadratin ni demi-cadratin (`pnpm check:dashes` vert).

### Reste
- Traductions anglaises de l'écran restaurateur : renvoyé au ticket #32.
- Preview et déploiement, vraies photos : hors lot.

---

## [Non publié] : Écran restaurateur (#34)

### Contexte
Le lien magique (#33) savait lire le restaurant et fournir les URLs d'action,
mais le Restaurateur n'avait pas d'écran. #34 livre la page mobile-first
`/fr/r/{slug}`, sans compte ni dashboard : deux totaux, confirmation du menu,
bascule de disponibilité par plat et lien vers la fiche publique.

### Ajouté
- Page `/fr/r/{slug}` ouverte par le vrai lien signé : restaurant, fraîcheur,
  « Vues de la fiche », « Clics vers le contact », catégories et plats réels.
- Confirmation du menu : `POST` de l'URL signée, fraîcheur mise à jour et
  « Vérifié aujourd'hui » affiché sans rechargement.
- Toggle de disponibilité par plat (`role="switch"`, état textuel, attente,
  retour à l'état précédent et message d'erreur en cas d'échec).
- Lien « Voir ma fiche publique » vers `/fr/restaurants/{slug}`.
- États honnêtes : lien invalide ou expiré sans donnée du restaurant, échec
  réseau avec nouvelle tentative.
- `noindex`, `no-referrer`, `no-store` et `X-Robots-Tag` sur la page.
- Schémas Zod partagés pour la lecture et les réponses d'action.
- E2E `restaurateur.spec.ts` : 6 scénarios sur un vrai lien produit par
  `restaurant:link`.

### Vérifié
- Playwright 26/26 (6 nouveaux scénarios restaurateur), Vitest 38/38,
  `tsc --noEmit`, ESLint 0 warning, `next build` vert.
- PHPUnit 58/58 (271 assertions) et Pint PASS (91 fichiers), API inchangée.
- Aucun tiret cadratin ni demi-cadratin.

---

## [Non publié] : Accueil vivant, finition carnet de quartier (#30, #31)

### Contexte
Le lot #26 a remplacé la carte statique et « Comment ça marche » par une
preuve en 3 temps branchée sur l'API (#30). La finition #31 donne à l'accueil
sa direction carnet de quartier et ferme les points mobile et accessibilité,
sans nouvelle palette ni nouvelle typographie.

### Ajouté
- Carte vedette : tampon de vérification circulaire sur la photo, lisible par
  les technologies d'assistance (`role="img"`, date publique en `aria-label`),
  avec le ticket de menu à filets pointillés. Le tampon affiche l'âge réel du
  menu sans borne haute : preuve de vérification indépendante d'ADR-010,
  distincte de la pastille de fraîcheur de la liste (seuils 7/30 jours).
- Preuve en 3 temps : composition asymétrique avec grande photo de
  démonstration légendée « Photo de démonstration, pas la table vedette » et
  accent mangue sous le titre. Les trois preuves restent une liste ordonnée de
  données réelles.
- Révélation CSS à l'entrée dans le viewport (`animation-timeline: view()`),
  sans JavaScript. Sans support du navigateur, le contenu reste visible.
- Clés i18n `stamp_verified`, `stamp_days`, `preuve_photo_alt` et
  `preuve_photo_caption` en français et en anglais.

### Corrigé
- Accueil à 360 px : la colonne du hero et le formulaire de recherche peuvent
  rétrécir (`min-w-0`) ; plus de bouton « Chercher » hors écran ni de
  débordement horizontal.
- Cibles tactiles de 44 px minimum : wordmark, liens de navigation, CTA mobile,
  lien « Voir tous les restaurants » du hero et contact du pied de page.
- Ancre `#preuve` : `scroll-mt-20` pour que la section ne passe pas sous
  l'en-tête collant.
- `prefers-reduced-motion: reduce` supprime la révélation (aucune animation,
  opacité 1, pas de translation) ; `@media print` force aussi le contenu
  visible.

### Vérifié
- Playwright 20/20 sur l'application et l'API réelles (dont 4 nouveaux
  scénarios : 360 px, tampon et photo de preuve, reduced motion, hiérarchie et
  focus).
- Vitest 35/35, `tsc --noEmit`, ESLint 0 warning, `next build` vert API
  arrêtée.
- Lighthouse mobile accueil : performance 95, accessibilité 100,
  bonnes pratiques 100, SEO 100.

---

## [Non publié] : Carte vedette, règle de saut et clé anglaise (#29)

### Contexte
Revue du ticket #29 : la carte « À la une » gardait la table en tête même
lorsque son menu était illisible ou sans plat disponible, et l'état vide
anglais référençait une clé absente.

### Modifié
- Règle assumée du 2026-11-01 (option B) : jusqu'à trois tables fraîches
  essayées dans l'ordre déterministe ; la carte retient la première dont le
  menu expose au moins un plat disponible. Menu en erreur ou sans plat
  disponible : table inexploitable, cause journalisée table par table. Aucune
  table exploitable : première table et sa description, sans donnée inventée.
- Ordre déterministe extrait dans `rankRestaurants` ;
  `pickFeaturedRestaurant` renvoie le premier du classement.
- `getHomeSpotlight` réduit au câblage ; `freshMenuCount` reste `meta.total`.
- Runner unitaire : Vitest en devDependency de `apps/web` (`pnpm --filter web
  test`), sans DOM.
- Traduction anglaise `Home.cta_all` ajoutée à `messages/en.json`.

### Vérifié
- Tests unitaires Vitest (11) écrits avant l'implémentation, rouges puis verts.
- `tsc --noEmit` et ESLint 0 warning.
- `next build` vert API arrêtée ; accueil HTTP 200 API arrêtée, message de
  dégradation affiché.
- Playwright `home.spec.ts` et `journey.spec.ts` : 6/6 verts sur API seedée.

---

## [Non publié] : Accueil vivant, carte vedette et compteur (#29)

### Contexte
Ticket #29 (parent #26) : l'accueil affichait « 4 menus vérifiés » et une carte
« Ce soir » figés dans le code. Le compteur et la carte sont désormais branchés
sur la fraîcheur réelle de l'API, sans changement de contrat.

### Modifié
- Accueil rendu à la demande (`force-dynamic`) : la fraîcheur est lue à chaque
  visite et `next build` n'appelle plus l'API.
- Compteur `fresh=1` : « X menus vérifiés cette semaine » vient de `meta.total`
  (ICU zéro, un, plusieurs).
- Carte « À la une » : restaurant frais choisi par nombre de coordonnées
  publiques, puis note, puis ordre de l'API. Photo de démo, nom, cuisine, ville,
  jusqu'à trois plats disponibles (mis en avant, puis catégorie des plats, puis
  le reste), prix FCFA, badge de fraîcheur et lien vers la fiche.
- API indisponible : hero et recherche conservés, compteur et carte retirés,
  message discret. Aucun menu frais : état vide honnête avec lien vers les
  tables. Menu vide ou illisible : description du restaurant.

### Vérifié
- Playwright 14/14 (dont le nouveau scénario accueil, Edge headless).
- `tsc --noEmit`, ESLint 0 warning, `next build` vert sans API.
- API arrêtée et base à zéro menu frais vérifiées manuellement : HTTP 200,
  aucune donnée inventée.

---

## [Non publié] : Hygiène tirets et garde-fous de lot

- Purge de 508 tirets cadratins et demi-cadratins dans 56 fichiers texte, hors
  ADRs immuables.
- `check:dashes` global, hook `pre-push`, activation des hooks via `prepare`.
- `check:lot` vérifie l'arbre propre et la branche poussée.
- Règle de commits séparés par lot précisée dans `AGENTS.md`.

---

## [Non publié] : Lot réparations MVP local (filtre fraîcheur, 404, E2E liste)

### Contexte
Issue #20 : le MVP local semblait terminé mais trois défauts le rendaient
trompeur. Le filtre « menus à jour » affichait toujours 12 restaurants (l'API
`?fresh=1` en renvoyait 4), une URL de restaurant inexistante répondait HTTP 200,
et la liste n'avait pas les 5 scénarios E2E demandés par #7. Aucune feature
ajoutée, contrat API inchangé (ADR-005).

### Corrigé
- **Filtre « menus à jour »** : la page liste transmet `fresh` et `per_page` à
  l'API ; `per_page` est borné à 1..24 (12 par défaut) et les deux params
  survivent aux liens de pagination et au formulaire de filtres. `is_verified`
  n'est plus envoyé par l'interface.
- **Cause racine côté API** : `QueryBuilder::for($base)` lisait la requête
  globale, qui ne partageait pas le `filter[]` traduit par le FormRequest sur un
  GET nu sans Content-Type JSON. Passage à `QueryBuilder::for($base, $request)`
  + test de régression (GET nu sur `cuisine_type` et `price_range`).
- **Vrai 404 fiche** : `notFound()` propage le 404 de l'API avec le statut HTTP
  404 ; une fiche valide reste en 200.
- **Vues comptées une fois** : lecture de la fiche et du menu derrière
  `cache()` React, et `cacheOnFrontEndNav: false` côté PWA (le service worker
  refetchait la page ouverte et doublait `views_count`, ADR-013).
- **Liste isolée** : la page liste passe dans le groupe `(list)` pour que son
  `loading.tsx` ne s'applique plus à la fiche.

### Ajouté
- 5 scénarios E2E liste : cuisine Béninoise (3), prix 1 + état vide, fraîcheur
  (URL `fresh=1`, total comparé à l'API, non frais absent, survie au changement
  de page), tri par nom, pagination `per_page=5&page=2` (bornes 0 et 999).
- 3 scénarios E2E fiche : 404 réel + page introuvable, fiche valide 200 + menu,
  une seule vue comptée.
- Garde-fou des tirets : `scripts/check-no-dashes.mjs` (+ 4 tests Node),
  `.githooks/pre-commit` et `commit-msg`, activation via
  `node scripts/setup-git-hooks.mjs` ; scripts racine `hooks` et `test:hooks`.

### Vérifié
- **PHPUnit 33/33** (130 assertions) · **Pint** PASS (82 fichiers).
- **tsc** vert · **ESLint 0 warning** · **next build** vert.
- **Playwright 13/13** (5 liste + 3 fiche + 5 parcours/visuel), Edge headless.
- **Lighthouse mobile** : accueil **96/100/100/100**, fiche
  **90/100/100/100** (perf/a11y/best-practices/seo).
- Garde-fou : `node --test scripts/check-no-dashes.test.mjs` 4/4.

### Notes
- Issue #7 fermée avec la preuve des 5 scénarios ; #20 reste ouverte pour la
  revue du propriétaire.
- Aucun ADR : ni données, ni contrat API, ni architecture modifiés. La
  correction API rétablit le comportement déjà documenté (params nus) sans
  changer le contrat.

---

## [Non publié] - Suivi : README + board MVP

README remis à l'état réel (Phase 1 livrée en local, Phase 2 quasi terminée,
périmètre exact : pas de commande/paiement). Board GitHub aligné :
**#6 (accueil + géoloc)** et **#8 (fiche + menu + JSON-LD)** clôturées avec
preuves Lighthouse/E2E ; **#7 (liste)** laissée ouverte car son critère
« 5 scénarios E2E dédiés » n'est pas tenu (la suite couvre le parcours, pas
5 scénarios filtres/tri/pagination). Aucun changement de code.

---

## [Non publié] - Lot UI Maquis (direction choisie, TDD)

### Contexte
Après le lot « UI visuelle », le propriétaire a choisi la direction **MAQUIS**
parmi trois prototypes (ZEM, MAQUIS, FRAÎCHEUR). Objectif : un front chaleureux,
local, photo-led, qui donne envie d'y aller - sans copier Deliveroo/Uber Eats.
Impeccable a été installé en local projet (`.opencode/`, gitignoré) et
`PRODUCT.md` vit dans `apps/web/` : le design reste côté front.

### Ajouté
- **Palette MAQUIS** : sable, palmier, hibiscus, mangue ; typographies
  Bricolage Grotesque + Source Sans 3 via `next/font` (`display: optional`
  pour supprimer le CLS).
- **Accueil** : hero photo plein cadre, recherche ville + « Autour de moi »,
  carte « menu du soir » (prix FCFA), section « Comment on choisit une table ».
- **Liste** : cartes photo, note, distance (ou ville si pas de géoloc), badge
  et jauge de fraîcheur, filtres restylés, en-tête « Les tables du quartier ».
- **Fiche** : hero photo + titre, menu par catégories, sidebar fraîcheur,
  description, contact, horaires ; menu avant les infos sur mobile.
- **Photos de démo** : 12 photos Unsplash dans `apps/web/public/images/`
  (crédits : `CREDITS.md`), mapping front `restaurant-images.ts`.
- **Données seed** : descriptions courtes par restaurant ; dates de fraîcheur
  alignées sur le seeder (2/9/20 jours, 2 non vérifiés).
- **PWA** : icônes 192/512 générées, favicon SVG, manifest aux couleurs MAQUIS.
- **Hygiène** : `TRASH.md` (résidus, caches, artefacts, commandes de suppression).

### Vérifié
- **E2E 5/5** (dont « direction Maquis : hero, carte du soir, photos »).
- **PHPUnit 32/32** (126 assertions) · **Pint** PASS (82 fichiers).
- **tsc**, **ESLint 0 warning**, **next build** verts.
- **Lighthouse mobile** : accueil **96/100/100/100**, fiche **94/100/96/100**
  (perf/a11y/best-practices/seo) - CLS 0.
- Détecteur Impeccable : **1 warning assumé** (`cream-palette`) - le sable est
  le sol MAQUIS, pas le cream+serif par défaut ; le reste est à zéro.

### Notes
- Photos de démonstration à remplacer par les vraies photos des restaurateurs.
- `PRODUCT.md` est le brief produit/design ; pas de `DESIGN.md` pour l'instant.
- Chrome DevTools MCP et Figma MCP restent hors scope (décision propriétaire).

---

## [Non publié] - Lot UI visuelle Phase 1 (fini le HTML nu)

### Contexte
Retour propriétaire : site en HTML nu (« pirate ») - globals.css jamais importé
depuis T-021, aucune image, notes à 0. Spec visuelle validée avant code.

### Ajouté
- Header sticky (logo, nav) + footer + hero accueil + « Comment ça marche ».
- `RestaurantVisual` (dégradé déterministe + initiale, sans licence) sur cartes
  et cover fiche ; nav d'ancres catégories sticky ; JSON-LD `Restaurant`.
- Palette terracotta (`--primary`/`--ring`, clair + sombre) ; notes seed
  réalistes (3.8-4.7, 20-300 avis) ; prix en FCFA fr-FR ; ville non dupliquée.
- Test E2E « structure visuelle » (banner/nav/footer, visuel, note 4,2).

### Vérifié
- **E2E 4/4** · tsc + lint verts · build vert · phpunit 32/32 (inchangé) ·
  captures relues (accueil + fiche pro, badges, menu).

---

## [Non publié] - Suivi : CSS jamais chargé (fix 1 ligne)

Bug bloquant visuel (présent depuis T-021) : `globals.css` (Tailwind) n'était
**importé par aucun fichier** → pages rendues en HTML nu. Nos E2E (textes),
Lighthouse (perf/a11y) et smokes ne vérifiaient jamais le visuel.
Fix (TDD) : garde-fou E2E « stylesheet + style computé » (rouge constaté),
puis `import "@/app/globals.css"` dans `[locale]/layout.tsx` → bundle CSS
12 Ko, **E2E 3/3**, tsc + lint verts, build vert.

---

## [Non publié] - Suivi : E2E clic tracking + CSRF endpoints publics

Test E2E du clic téléphone (`POST /click` 200 + payload) : a révélé un **419**
en vrai navigateur - le middleware CSRF stateful Sanctum s'applique aux requêtes
`Origin: localhost:3000` (en tests PHPUnit, pas d'Origin → invisible).
Fix : `api/v1/restaurants/*/click` + `api/v1/r/*` en `except` CSRF (endpoints
sans session/cookie ; lien magique gardé par signature). **E2E 2/2** ensuite.

---

## [Non publié] - Lot mini-stats Phase 2 (TDD strict)

### Contexte
ADR-013 : compteurs dénormalisés (pas d'events, pas de PII). **TDD strict** :
5 tests écrits avant le code (rouges : 5/5 en échec), puis implémentation → vert.

### Ajouté
- Migration `views_count`/`clicks_count` (INTEGER NOT NULL DEFAULT 0, additive).
- `show` : +1 vue (UPDATE direct, `updated_at` intact) ; `POST
  /api/v1/restaurants/{slug}/click` (`ClickRequest` : `target` phone|address,
  422 `VALIDATION_FAILED`, 404 `RESTAURANT_NOT_FOUND`) ; compteurs exposés
  (Resource + shared-types).
- Web : `ContactLinks` client (tracking fire-and-forget au clic tél, jamais
  bloquant) ; seed tél/adresse (le-palais) ; assertion E2E téléphone.

### Vérifié
- `phpunit` 32/32 (126 assertions) · `pint` vert · `tsc` + `lint` verts ·
  `next build` vert · **E2E 2/2** · annexe §2 (ligne `POST click`).
- DB dev repartie à blanc (nouvelle migration + seed contact, autorisé).

---

## [Non publié] - Lot ADRs Phase 2 (011 éco, 012 hors-scopes, 013 stats)

Décisions propriétaires (plan Phase 2, bot WhatsApp reporté à plus tard) :
- **ADR-011 modèle éco** (Accepté) : abonnement restaurateur (tiers = ENUM
  `subscription_plan`), **zéro commission** ; montants exacts hors ADR ;
  FedaPay live en prod uniquement ; introduire une commission = nouvel ADR.
- **ADR-012 hors-scopes v1** (Accepté) : livraison, paiement client en prod,
  admin complet, i18n `en`, app native, fidélité, multi-villes, WhatsApp -
  exclus par écrit ; en sortir un = nouvel ADR.
- **ADR-013 mini-stats** (Accepté) : `views_count`/`clicks_count` dénormalisés
  (+1 vue dans `show`, `POST .../click` fire-and-forget, exposés publics),
  pas de table d'events, pas de PII (ADR-002 sauf revirement).
- `ARCHITECTURE.md` §5 complété (010→013). Tous ≤ 3 pages (ADR-000c).

---

## [Non publié] - Suivi : jours négatifs dans le mail de relance

Bug trouvé à la vérification du lot fraîcheur (non couvert : les tests
n'asservissaient que le nombre et le type des mails) : Carbon 3 renvoie un
diff **signé** - le corps affichait « depuis -14 jours » au lieu de « 15 jours ».
Fix (TDD : test renforcé rouge → vert) : diff **calendaire** (`startOfDay`) +
`abs()`, appliqué aussi à `RestaurantResource.freshness_days` (même piège).
Tests : 27/27 (112 assertions), pint vert.

---

## [Non publié] - Lot fraîcheur Phase 2 (TDD strict)

### Contexte
ADR-010 : `menu_updated_at`, badge, filtre, lien magique, relances J+7/J+14.
**TDD strict** (règle 2026-10-03) : 9 tests écrits avant le code (rouge :
6 erreurs + 3 échecs), puis implémentation → vert.

### Ajouté
- Migration `restaurants.menu_updated_at` (NULLABLE + index, additive).
- `POST /api/v1/r/verify/{slug}` (pose maintenant) + `PATCH .../dishes/{dish}`
  (toggle dispo, 422 `DISH_NOT_OWNED_BY_RESTAURANT`) - routes **signées** 30 j ;
  `restaurant:link` (génère le lien) ; `restaurants:remind-stale` (J+7 rappel /
  J+14 relance, schedule quotidien 08h) + `MenuStaleReminder` (sans Blade).
- API : filtre `fresh=1` (≤ 7 j), champs `menu_updated_at` + `freshness_days` ;
  `FreshnessBadge` web (vert ≤ 7 j, orange 8-30 j) sur cartes + fiche ;
  case « Menus à jour » ; `freshness` ICU ; assertion E2E badge.
- Seeders : dates échelonnées déterministes (4×2 j, 4×9 j, 2×20 j, 2×NULL).

### Corrigé (découvertes runtime, transparente)
- Carbon 3 renvoie des diffs **signés en float** (`-2.0`, `-1e-6`) →
  `(int) abs(...)` dans la Resource.
- Tests sensibles au vieillissement du seed → dates **normalisées en setUp**
  (déterministes à chaque run).
- `php artisan` Windows inutilisable (Device Guard) → tout PHP via
  `docker compose exec api` ; DB dev repartie à blanc (autorisé).

### Vérifié
- `phpunit` 27/27 (110 assertions) · `pint` vert · `tsc` ×2 + `lint` verts ·
  `next build` vert · **E2E 2/2** (badge inclus).

---

## [Non publié] - Suivi : TDD/SDD + ADR-010 en ARCHITECTURE

- `ARCHITECTURE.md` §5 : ligne ADR-010 ajoutée (liste complète à nouveau).
- `AGENTS.md` §3 + DoD : **TDD toujours** (test avant code, rouge → vert →
  refactor, aucun lot sans tests verts) et **SDD = document du propriétaire**
  (2026-10-03) - l'agent n'invente jamais de spec : sans SDD clair, il rappelle
  au propriétaire de le fournir et attend.

---

## [Non publié] - Lot ADR-010 : fraîcheur des menus

Décision propriétaire (plan Phase 2) : `DECISIONS/ADR-010-fraicheur-menus.md`
(**Accepté**, ~500 mots) - colonne `restaurants.menu_updated_at` (TIMESTAMP
NULLABLE, migration additive, ADR-004 intact), posée uniquement par action
restaurateur ; badge « il y a X jours » (vert ≤ 7 j, orange 8-30 j) ; filtre
`fresh=1` (≤ 7 j) ; lien magique 30 j (vérifié aujourd'hui + toggle plat) ;
relances J+7/J+14 ; mini-stats et bot WhatsApp reportés ; hors-scopes listés
(livraison, fidélité, multi-villes, en, natif, admin, paiement prod).
Restes Phase 2 : ADR modèle éco + hors-scopes, puis lots d'implémentation.

---

## [Non publié] - Purge post-1-Tests

- `.gitignore` racine : couvre aussi `test-results/` (lancements depuis la racine).
- `AGENTS.md` : procédure E2E + Lighthouse (`--locale=fr-FR`) rejouables.
- `@playwright/test` épinglé en devDependency web (`1.63.0` exact, lockfile
  régénéré via conteneur - local : toujours `npx` tant que pnpm est bloqué).

---

## [Non publié] - Lot 1-Tests : E2E Playwright + Lighthouse + durcissement

### Contexte
Acceptation Phase 1 : parcours complet + Lighthouse ≥ 90 mobile. Correctifs
préalables intégrés : page liste `force-dynamic` (build sans API prouvé :
`next build` vert postgres arrêté), README `shared-types` réécrit.

### Ajouté
- `apps/web/playwright.config.ts` + `apps/web/e2e/journey.spec.ts` (2 tests :
  accueil → géoloc mockée → liste triée → fiche → menu ; fallback ville).
  Playwright 1.63.0 via `npx` (pas de dep workspace, pnpm bloqué), navigateur =
  Edge installé (`channel: msedge`), `tsconfig` exclut `e2e/` (résolution npx).

### Vérifié
- **E2E 2/2 verts** (Edge headless réel).
- **Lighthouse 13.5.0 mobile** (via `CHROME_PATH`=Edge) : accueil
  99/93/96/100, fiche 91/94/96/100 (perf/a11y/best-practices/seo - tous ≥ 90).

### Incidents (transparence)
- `channel: msedge` ignoré si on lance depuis la racine (config non trouvée →
  Chromium fantôme) : **toujours lancer depuis `apps/web`**.
- Serveurs zombies sur `:3000` faussent les runs (anciens `next start` survivants)
  → hygiène par port avant/après (cf. AGENTS.md).
- `getByText(/FCFA/)` matche 8 plats (strict violation) → `.first()` ; le reste
  était du flakiness environnemental, pas un bug applicatif.

---

## [Non publié] - Lot 1-Web : découverte web (liste, fiche, menu)

### Contexte
Phase 1 web (plan) : accueil géoloc + fallback, liste tri/filtres, fiche + menu
groupé + badge, i18n fr, loading/empty/error, OG tags. Décisions validées :
filtre `city` côté API, badge = `is_verified` (fraîcheur X jours → Phase 2),
infra `en` gardée / UI fr-only, icônes PWA non inventées, pas de runner (1-Tests).

### Ajouté
- `packages/shared-types` (package `@nudf/shared-types`, types + schémas Zod des
  3 endpoints, consommé par le web) ; `pnpm-lock.yaml` régénéré.
- Lib web : `api-client.ts` (GET typé + `ApiClientError`), `format.ts`
  (mètres→km, centimes→FCFA, gamme de prix).
- Pages `[locale]` : accueil (`GeoSearch` : bouton géoloc query-only ADR-002 +
  fallback ville + lien tout voir), `/restaurants` (SSR, filtres cuisine/prix/tri,
  pagination, `EmptyState`), `/restaurants/[slug]` (fiche + menu groupé + badge
  « vérifié » + horaires + OG tags WhatsApp), `loading.tsx`, `error.tsx`,
  `not-found.tsx` ; `messages/fr.json` ; `localeDetection: false` (`/` → `/fr`).
- API : filtre exact `city` + test (Cotonou = 10, Ouidah = 1).

### Vérifié
- `tsc` web + shared-types verts · `next lint` 0 warning · `next build` vert
  (SSG `/fr`, `/en`, fiche dynamique) · `phpunit` 18/18 · `pint` vert.
- Smoke runtime (`next start` + API conteneur) : `/fr`, liste, liste geo triée
  (0 m → 4,0 km), fiche (prix FCFA, menu), 404 custom affichée.

### Incidents & environnement (transparence)
- **Device Guard bloque les exécutables natifs** (`pnpm.exe`, `php_*.dll` Windows) :
  `pnpm install` remplacé par 2 jonctions locales (gitignorées) + outils appelés
  en direct (`tsc`/`next` via `.ps1`, PHP via `docker compose exec api`) ;
  `turbo` contourné (`next build` direct, équivalent ici). **La CI reste la vérité**
  pnpm (lockfile régénéré via `node:24-alpine` + corepack, `--lockfile-only`).
- `php artisan serve` ignore les `-e` Docker (probable interaction cli-server /
  Dotenv) : le **`.env` local passé sur les noms compose** (`postgres`, `redis`,
  `mailhog`) - CLI Windows = remettre `127.0.0.1` (cf. AGENTS.md).
- Fiche inconnue : UI 404 custom OK mais **statut HTTP 200** (soft-404 Next, à
  traiter ultérieurement) ; icônes PWA toujours dues (design, bloqué proprio).

---

## [Non publié] - Suivi : CI rangée (2026-10-02)

Décision propriétaire : plus de runs CI pour l'instant (3 runs verts sur
`russ_playground`). `workflow_dispatch` **commenté** dans `ci.yml` (réactiver en
décommentant) ; aucun trigger `push` - les pushs ne déclenchent rien, `main`
jamais touché. `pull_request` conservé (inopérant sans PR).

---

## [Non publié] - Lot 1-API : endpoints publics découverte

### Contexte
Phase 1 (plan) : visiteur → géoloc → liste → fiche + menu. 4 modèles, 3 endpoints
publics, seeders réalistes. Décisions validées : contrat = plan (geo sur
`/restaurants`, menu par `{slug}`) + annexe alignée ; shared-types → 1-Web ;
policies → T-026.

### Ajouté
- Modèles `Restaurant` (route key slug, casts, relations), `Category`, `Dish` ;
  relation `User::restaurants()`.
- `GET /api/v1/restaurants` (Form Request, `ST_DWithin` + tri KNN mètres, Spatie
  whitelist filtres/tris, `{data, meta}`, `distance_m` si geo),
  `GET /api/v1/restaurants/{slug}`, `GET /api/v1/restaurants/{slug}/menu`
  (`{categories: [{category, dishes}]}`) ; 404 → `RESTAURANT_NOT_FOUND`.
- Tests : `RestaurantApiTest` (12 tests : enveloppe, pagination, filtres, tri,
  geo mètres/tri/rayon, 6 cas 422, fiche 200/404, menu structuré) ;
  `PostgisProximityTest` adapté (10 en zone / 12) ; trait `SeedsTestDatabase`.
- Seeders Cotonou : 12 restos (10 ≤ 5 km + 2 hors zone), menus déterministes par
  cuisine (prix FCFA ×100 = centimes, ADR-004), `opening_hours` format ADR-004 §4.

### Modifié
- `UserSeeder` (12 owners), `RestaurantFactory` (horaires FR).
- `docs/annexes/endpoints-v1.md` §2 : `/nearby` fusionné, menu par `{slug}`,
  lignes `{id}/dishes|reviews` marquées « à venir ».

### Corrigé (découvertes runtime)
- Spatie : `allowedFilters()/allowedSorts()` exigent du variadique (pas de tableau) ;
  `defaultSort('distance')` ne résout pas les tris customs → tri défaut manuel ;
  Spatie lit `?filter[]`, pas les params nus → pont `prepareForValidation`
  (params contrat inchangés, whitelist serveur).
- Données : prix seedés en FCFA au lieu de centimes (×100 appliqué).

### Vérifié
- `phpunit` 17/17 (80 assertions) · `pint --test` vert · `route:list` OK.

---

## [Non publié] - Lot 0-E : suivi GitHub Issues (TASKS.md supprimé)

### Contexte
ADR-009 : Issues/Projects = source unique des tâches. `gh` authentifié
(russell-sedj, scopes `repo`+`workflow`) ; Issues déjà activées sur le dépôt.

### Ajouté (distant, repo EssielO5/nudf - jamais `main`)
- 9 labels (`P0..P3`, `api`, `web`, `infra`, `docs`, `data`) + 3 milestones (`P0..P2`).
- 18 issues : T-025..T-040 (description + critères + estimation + dépendances,
  labels prio+zone, milestone) + méta « Activer Issues + Projects » + « Upgrade
  Next 15 + next-intl 4 » (décision 0-D2).

### Supprimé
- `TASKS.md` (import terminé ; historique : git + CHANGELOG).

### Incidents (transparence)
- `gh issue create --milestone` prend un **titre**, pas un numéro (seule la méta,
  sans milestone, passait) → relance corrigée.
- **Accents corrompus** (mojibake) sur les 18 issues + descriptions labels/milestones :
  PowerShell 5.1 lit les scripts UTF-8 sans BOM en Windows-1252 → tout réécrit via
  `gh api PATCH --input` (fichiers JSON UTF-8, octets bruts), vérifié par longueurs
  (titres #3/#17/#19 = 54/34/51 exacts). Leçon gravée en AGENTS.md (pièges).
- `gh issue delete` exige admin (non) → issue de test #2 **fermée** (pas supprimée),
  commentaire corrigé.

### Reste (propriétaire, interface web)
- Activer le board **Projects** (token `gh` sans scope `project`) - tracé dans la
  méta-issue.

---

## [Non publié] - Lot 0-D2 : audit dépendances (composer 0 avis, postcss fixé)

### Contexte
`composer audit` = 8 avis, `pnpm audit` = 31 vulns (2 critical) → job CI `audit`
rouge. Lot correctif ciblé (pas de majeures).

### Modifié
- `composer` : laravel/framework 12.65.0 → 12.69.3, league/commonmark 2.9.0 → 2.10.3,
  league/flysystem → patché. **`composer audit` = 0 avis.**
- `pnpm-workspace.yaml` : `overrides: { postcss: ^8.5.23 }` (les 3 copies nested
  8.4.31 sous next passent en 8.5.x - 2 highs + 2 moderates éliminés ; 31 → 27 vulns).
  Note : pnpm 12 ne lit plus `pnpm.overrides` de `package.json` (workspace uniquement).

### Décision propriétaire (2026-10-01) - option (a) retenue
- Job CI `audit` passé en **non-bloquant** (`continue-on-error: true`, signal conservé) :
  les 11 high/critical restants exigent des majeures (Next 15, serialize-js 7).
- Suivi : issue « Upgrade Next 15 + next-intl 4 » à créer au lot 0-E, migration en
  Phase 1 avec ADR (ADR-003 pinne Next 14).
- Contrainte absolue rappelée : **`main` intouchable** (ni push, ni PR, ni merge) -
  tout se fait sur `russ_playground`, CI via `workflow_dispatch` (cf. AGENTS.md).

### Vérifié
- `pnpm build` vert (SW généré, postcss 8.5.x compatible Next 14) · `pnpm lint` 0 warning ·
  `typecheck` vert · `phpunit` 5/5 (Laravel 12.69) · `pint --test` vert.

---

## [Non publié] - Lot 0-D : sécurité & versions (argon2id, CORS, PHP 8.4, Node 20)

### Contexte
`Hash::make` en bcrypt (audit §1.5), `config/cors.php` absent (§1.6), versions PHP
éparses (§1.7). Référence : ADR-007a (argon2id, défauts Laravel), ADR-008 (PHP 8.4).

### Ajouté
- `apps/api/config/hashing.php` - driver `argon2id` (défauts Laravel : memory 65536,
  threads 1, time 4, `verify: true` fail-closed) + `HASH_DRIVER=argon2id` (`.env.example`).
- `apps/api/config/cors.php` - `paths: api/*` + sanctum, origines depuis
  `CORS_ALLOWED_ORIGINS`, `supports_credentials: true` (le commentaire de
  `bootstrap/app.php:40` est désormais vrai).
- `apps/api/.php-version` → `8.4`.

### Modifié
- `composer.json` : `name: nudutin/api`, `license: proprietary`, `php: ^8.4`
  (+ description/keywords ; `composer.lock` : hash seul, `composer validate` OK).
- `.php-version` racine → `8.4` (source ADR-008).
- Docs : purge drift 0-C (ARCHITECTURE, annexes/README, AGENTS) ; prérequis
  `nudutin_test` + `*_HOST → 127.0.0.1` documentés (AGENTS, api README).
- `Dockerfile` déjà en `php:8.4-cli` (rien à faire).

### Supprimé
- `docs/annexes/adr-divergences-locales.md` (arbitré : Node 20 conservé per ADR-006,
  PHP 8.4 per ADR-008 ; identité git = action propriétaire, cf. rapport 0-D).

### Décisions (arbitrages 0-D)
- **Node 20 conservé** (`.nvmrc` + CI inchangés) : aucune nécessité technique pour 22
  (pnpm 12 exige Node ≥ 18, Next 14 supporte 20) et ADR-006 impose 20 - changer
  exigerait un ADR. Local 24 = écart accepté documenté.
- **`verify: true` conservé** : `Hash::check` lève sur hash non-argon2id (fail-closed).
  Conséquence : les hash bcrypt existants sont inutilisables → bases **reparties
  à blanc** (`down -v` + migrate + seed ; test DB recréée, re-seedée par phpunit).
  Zéro utilisateur réel impacté (pré-lancement).

### Vérifié
- `config('hashing.driver')=argon2id`, `Hash::make` → argon2id, mot de passe seedé
  vérifié `true`, CORS = 2 origines env ; `phpunit` 5/5 ; `pint --test` vert.
- **Dette hors périmètre (pré-existante)** : `composer audit` = 8 avis (laravel low,
  commonmark 1 medium + high) → job CI `audit` rouge ; upgrade dépendances à prévoir
  (lot dédié / Phase 1), pas ici.

---

## [Non publié] - Lot 0-C : base de données exécutable (PostGIS)

### Contexte
Migrations/seeders jamais exécutés (audit §1.12) ; `geometry` au lieu de `geography`
(§1.4) ; doublon `restaurants.subscription_plan` (§1.8). Acceptation : `migrate --seed`
vert sur volume vierge + test vert - obtenu (20/20 migrations, 5 seeders).

### Modifié
- Migration restos : `AddGeometryColumn` (geometry/degrés) → `geography(Point,4326)`
  + index GiST conservé ; colonne `subscription_plan` + TYPE associé supprimés
  (doublon de `subscriptions.plan`, ADR-004) ; `opening_hours` `json` → `jsonb`.
- Migration plats : `ingredients`/`allergens` `json` → `jsonb` (schema-v1 §168-169).
- `RestaurantSeeder` : `ST_GeomFromText` → `ST_GeogFromText`, sans `subscription_plan`.
- `PaymentSeeder` : `subscriptions.plan` en cycle déterministe (essentiel/pro/elite).
- `RestaurantFactory` : sans `subscription_plan`.
- `routes/web.php` : `/` rend du JSON (la vue `welcome` supprimée au 0-B faisait 500).
- `.env.example` : ligne `VITE_APP_NAME` retirée (reliquat) ; `phpunit.xml` : base de
  test dédiée `nudutin_test` (les env CI priment).
- Normalisation Pint repo-wide (dette pré-existante, `pint --test` vert).

### Ajouté
- `tests/Feature/PostgisProximityTest.php` : extension PostGIS, colonne `geography`,
  `ST_DWithin` 5 km + distances en mètres (garde-fou anti-degrés).

### Supprimé
- `docs/annexes/schema-v1.sql` (migrations = source unique, cf. lot 0-C).
  `adr-divergences-locales.md` conservé jusqu'au lot 0-D (écart Node/PHP à arbitrer).

### Vérifié (volume vierge, fichiers finaux)
- `migrate` 20/20 + `seed` 5/5 ; `location=geography`, `opening_hours=jsonb`,
  GiST présent, `opening_hours` objet, plans 2/2/1, 26 users / 5 restos,
  `ST_DWithin` 5 km = 5 (0 → 3997 m) ; `phpunit` 5/5 ; `pint --test` vert.
- `down()` présentes sur 18/20 migrations (les 2 Spatie vendor n'en ont pas, amont).

---

## [Non publié] - Lot 0-B : build & CI (package.json racine, Turbo, API pure)

### Contexte
`turbo.json` sans `turbo` installé, champ `allowBuilds` invalide, reliquat Vite dans
`apps/api`, CI jamais verte (cf. `analyse_russ_v1.md` §1.1-3). Acceptation : `pnpm build` vert.

### Ajouté
- `package.json` racine (`nudf`, `private`, `packageManager: pnpm@12.8.1`,
  `devDependencies: { turbo: ^2 }` → 2.11.5 installé, scripts `build|lint|test|dev`).
- `pnpm-workspace.yaml` : `allowBuilds` corrigé en booléens (`esbuild`, `unrs-resolver`
  via `pnpm approve-builds` - pnpm ≥ 10 bloque les postinstall par défaut).

### Modifié
- `turbo.json` : métadonnées `name/version/description/private/license/source` retirées
  (clés inconnues rejetées par Turbo 2 - elles vivent dans `package.json`).
- `apps/web/src/app/[locale]/layout.tsx` : `setRequestLocale(locale)` ajouté.
- `apps/web/src/i18n/request.ts` : `getRequestConfig` migré vers `requestLocale`
  (next-intl ≥ 3.22, locale retournée explicitement) - le prerender `/fr` + `/en`
  passait en erreur `headers`/dynamique, bloquant `next build`.
- `apps/api/composer.json` : script `dev` sans `npm run dev`/vite (API pure).
- `.github/workflows/ci.yml` : déclencheurs `pull_request` + `workflow_dispatch`
  uniquement ; pnpm lu depuis `packageManager` ; job build → `pnpm build`. 4 jobs conservés.
- `pnpm-lock.yaml` régénéré (lockfileVersion inchangée : 9.0).

### Supprimé
- `apps/api/package.json`, `apps/api/vite.config.js`, `apps/api/resources/`
  (css/js/welcome.blade + vues vendor Spatie MediaLibrary - API pure JSON, ADR-003).

### Vérifié
- `pnpm install` propre · `pnpm build` vert (SSG `/fr`, `/en`) · `pnpm lint` vert
  (0 warning) · `ci.yml` parsé OK. CI distante : premier run vert sur PR de test
  (action propriétaire : push + PR ou `workflow_dispatch`).

---

## [Non publié] - Lot 0-A : simplification gouvernance & docs (ADR-009)

### Contexte
Décisions propriétaire 2026-09-30 (`analyse_russ_v1.md` §2) : doc réduite (~20 → ~8 fichiers),
`AGENTS.md` point d'entrée unique, GitHub Issues/Projects source unique des tâches (lot 0-E).

### Ajouté
- `DECISIONS/ADR-009-simplification-gouvernance.md` (Accepté) - acte suppressions/fusions,
  création d'`AGENTS.md`, suivi Issues, allègement du cérémonial (rigueur conservée : ADR + CHANGELOG + CI).
- `AGENTS.md` - fusion de `CONTRIBUTING.md`, `.ai/AGENT_RULES.md` et de la charte
  (`docs/standards/software-engineering-principles.md`) : carte, commandes exactes, conventions,
  Definition of Done, pièges connus.

### Modifié
- `README.md` - réécrit : état réel, vision (ex-`PROJECT_CONTEXT.md`), décisions produit actées,
  stack, quickstart exact (`docker-compose.yml`, `migrate` + `db:seed` séparés).
- `ARCHITECTURE.md` - réécrit : diagramme conservé, contraintes mises à jour, **nouvelle
  section « Données et évolution »** (migrations = source unique, tables actives v1 / dormantes).
- `docs/annexes/README.md` - réécrit : index des 3 annexes contractuelles + 2 fichiers en sursis.
- `apps/api/README.md` - PHP 8.4 (ADR-008), Node/Vite retiré des prérequis, liens réparés.
- `apps/web/README.md` - commandes turbo marquées « à partir du lot 0-B », écart Node 20/24 noté.
- `packages/README.md` - ligne `eslint-config/` remplacée par une note de suppression.
- `docs/annexes/owasp-mitigations-v1.md` - 2 références à `PROJECT_STATUS.md` repointées vers Issues.
- `.gitignore` - bloc `examples/` (clones d'étude non versionnés, cf. plan_test.md §0.2).

### Supprimé
- `PROJECT_CONTEXT.md` (redondant ADR-001), `PROJECT_STATUS.md` (remplacé par Projects),
  `CONTRIBUTING.md` (fusionné), `CODE_OF_CONDUCT.md` (projet privé),
  `docs/README.md` (index inutile), `docs/standards/software-engineering-principles.md` (fusionnée),
  `packages/eslint-config/` (vide, inutilisé).
- Conservés jusqu'aux lots indiqués : `TASKS.md` (import Issues, lot 0-E),
  `docs/annexes/schema-v1.sql` (validation DB, lot 0-C),
  `docs/annexes/adr-divergences-locales.md` (lots 0-C/0-D).

---

## [Non publié] - Convergence `schema-v1.sql` → migrations Laravel

### Contexte
Décision propriétaire (2026-08-13) : **les migrations Laravel deviennent l'unique source de vérité applicative** pour le schéma de base. L'ancien auto-chargement de `docs/annexes/schema-v1.sql` via `/docker-entrypoint-initdb.d/` est désactivé. Aucune `migrate:fresh` ni pré-remplissage artificiel de la table `migrations` n'est réalisé à ce stade - la convergence est purement structurelle (fichiers), pas encore runtime.

### Ajouté
- `apps/api/database/migrations/2026_08_11_000001_extend_users_table.php` - **3 `CREATE EXTENSION IF NOT EXISTS`** ajoutés en tête de migration (`postgis`, `uuid-ossp`, `pgcrypto`). C'était le seul écart structurel entre les 13 migrations Laravel et `schema-v1.sql` (les 12 tables, les 7 ENUM, les 5 contraintes CHECK, les 17 index, la fonction `set_updated_at()` et les 10 triggers étaient déjà tous produits par les migrations 000001..000013).
- En-tête de fichier `apps/api/database/migrations/2026_08_11_000001_extend_users_table.php` mis à jour pour documenter la nouvelle responsabilité : activation des extensions PG + extension de la table `users` Laravel par défaut.

### Modifié
- `docs/annexes/schema-v1.sql` - **passé en statut `ARCHIVE` (2026-08-13)**. En-tête ajouté signalant :
  - Le fichier reste consultable comme snapshot de référence pour ADR-004.
  - La source de vérité applicative est désormais `apps/api/database/migrations/2026_08_11_*.php`.
  - En cas de divergence, les migrations Laravel priment.
- `docker-compose.yml` - commentaire d'en-tête (lignes 9-13) déjà présent, confirmant la désactivation de l'auto-chargement `initdb.d/`.

### Diff structurel (mesure)
- Tables : 12/12 couvertes par les migrations Laravel (0 manquant).
- ENUM PG : 7/7 créés (`user_role`, `price_range`, `order_status`, `payment_status`, `sender_type`, `subscription_plan`, `gateway_provider`, `gateway_mode` - soit 8 types distincts dans le SQL, tous reproduits).
- Contraintes CHECK : 5/5 (`chk_dishes_price_positive`, `chk_orders_totals_positive`, `chk_orderitems_qty_positive`, `chk_orderitems_price_positive`, `chk_reviews_rating`, `chk_messages_content_not_empty`, `chk_subscriptions_period` - 7/7 en réalité).
- Index : 17/17 (dont 4 index partiels `WHERE deleted_at IS NULL` et 1 GIST PostGIS).
- Triggers `set_updated_at` : 10/10 sur les 10 tables portant `updated_at`.
- **Extensions PG : 3/3 désormais créées par la migration 000001** (auparavant uniquement par `schema-v1.sql` au premier boot du conteneur).

### À faire (propriétaire)
- Pour valider la convergence en conditions réelles : `docker compose down -v && docker compose up -d`, puis `php artisan migrate` (depuis `apps/api/`, après `composer install` + `.env` configuré). Le volume `nudf_postgres_data` est recréé à blanc ; toutes les tables sont créées par les migrations Laravel.
- Ne **pas** pré-remplir la table `migrations` : laisser `migrate` la remplir lui-même en lisant les fichiers 000001..000013 dans l'ordre.

### Sécurité
- Aucune modification de sécurité. Le changement est strictement organisationnel (qui détient la source de vérité) et n'affecte ni les engagements RGPD (ADR-002) ni les engagements de sécurité (ADR-007/007a/007b).
- L'extension `pgcrypto` reste utilisée telle que prévue par ADR-007b (chiffrement au repos, fonctions de hash).

### Commit
- Type : `chore(api): convergence schema-v1.sql → migrations Laravel` (cf. convention ADR-006 §3).

---

## [Non publié] - Bootstrap Next.js 14 (T-021)

### Ajouté
- **T-021 - Initialiser le projet Next.js 14 (`apps/web`)** (DONE). Conforme à ADR-003 §Frontend.
- Stack applicative installée : Next.js 14.2.35 (App Router) + TypeScript strict avec `noUncheckedIndexedAccess: true` ; TanStack Query 5 ; Zustand 5 ; Zod 3 ; next-intl 3 (locales `fr` par défaut, `en`) ; `@ducanh2912/next-pwa` (PWA installable, wrapper App Router) ; Tailwind CSS 3.4 + shadcn/ui (Radix Slot, `lucide-react`, `class-variance-authority`, `tailwindcss-animate`, helper `cn`).
- Arborescence initiale :
  - `src/app/[locale]/layout.tsx` + `src/app/[locale]/page.tsx` - routing i18n, `<html lang={locale}>`, `NextIntlClientProvider`, `QueryClientProvider`.
  - `src/app/manifest.ts` - manifest PWA (`MetadataRoute.Manifest`).
  - `src/middleware.ts` - middleware next-intl (préfixe locale `always`, matcher exclut `api|_next|_vercel`).
  - `src/i18n/request.ts` - locales `fr`/`en`, default `fr`, chargement dynamique des messages.
  - `messages/fr.json` + `messages/en.json` - dictionnaires initiaux (`Home.title`, `Home.subtitle`).
  - `src/components/providers.tsx` - wrapper client TanStack Query.
  - `src/components/ui/button.tsx` - premier composant shadcn/ui (variantes `default | destructive | outline | secondary | ghost | link`, sizes + cva).
  - `src/lib/utils.ts` - helper `cn()` (clsx + tailwind-merge).
  - `src/lib/query-client.ts` - instance TanStack Query partagée (browser singleton, server fresh).
  - `src/stores/use-ui-store.ts` - store Zustand minimal (sidebar collapsed, theme).
- Configuration :
  - `apps/web/tailwind.config.ts` - palette shadcn/ui (CSS variables HSL pour light + dark, `darkMode: 'class'`).
  - `apps/web/postcss.config.mjs` - ajout plugin `autoprefixer`.
  - `apps/web/next.config.mjs` - composition `withNextIntl(withPwa(nextConfig))`, PWA `dest: 'public'`.
  - `apps/web/src/app/globals.css` - réécriture avec tokens shadcn/ui (`@layer base`, CSS vars).
  - `apps/web/.gitignore` - ajouts PWA : `/next-pwa-cache/`, `/public/sw.js`, `/public/workbox-*.js`, `/public/worker-*.js`, `/public/fallback-*.js`.
  - `apps/web/.env.example` - `NEXT_PUBLIC_API_URL=http://localhost:8000`, `NEXT_PUBLIC_DEFAULT_LOCALE=fr`.
  - `apps/web/components.json` - config shadcn/ui CLI (`@/components`, `@/lib/utils`, alias standard).

### Modifié
- `apps/web/package.json` - dépendances ajoutées (cf. liste ci-dessus), script `typecheck` ajouté (`tsc --noEmit`).
- `apps/web/tsconfig.json` - `noUncheckedIndexedAccess: true`, `forceConsistentCasingInFileNames: true`.
- `TASKS.md` - T-021 marquée **DONE** (date 2026-08-11), ajoutée au tableau récapitulatif.
- `PROJECT_STATUS.md` - version bumpée à 0.4.2 ; F-010 (API) et F-011 (web) ajoutées ; section « En cours » mise à jour (T-020 et T-021 closes).

### Supprimé
- Boilerplate `create-next-app` retiré :
  - `apps/web/src/app/fonts/GeistVF.woff` + `apps/web/src/app/fonts/GeistMonoVF.woff` (et le dossier `fonts/`).
  - `apps/web/src/app/page.tsx` (accueil boilerplate avec logos Next.js/Vercel).
  - `apps/web/src/app/layout.tsx` (racine - remplacé par `src/app/[locale]/layout.tsx`).
  - `apps/web/src/app/favicon.ico` (favicon Vercel par défaut).
- `apps/web/README.md` - entièrement réécrit (était le README par défaut `create-next-app`).

### Sécurité
- Aucune modification de sécurité. Les variables d'environnement restent dans `.env.example` (jamais commit via `.gitignore` global et local).

### À fournir
- Icônes PWA `public/icon-192.png` et `public/icon-512.png` - non fournis à ce stade (design en cours). Le manifest les référence ; l'install PWA échouera tant qu'ils ne sont pas ajoutés. Documenté dans `apps/web/README.md`.

### Commit
- Type : `feat(web): bootstrap Next.js 14 + stack frontend (T-021)` (cf. convention ADR-006 §3).

---

## [Non publié] - Charte d'ingénierie adoptée (En vigueur)

### Ajouté
- **`docs/standards/software-engineering-principles.md`** - Charte d'ingénierie logicielle du projet `nudf`, statut **En vigueur**. Document distinct des ADR : il encode une **doctrine permanente** (principes opposables) là où les ADR figent des décisions ponctuelles.
- 10 sections, principes couverts : principes fondateurs, modularité/SRP, procédure de refactorisation, lecture complète et gestion du contexte, vérification systématique, simplicité, architecture cible, communication, articulation avec les autres documents, exceptions et dérogations, entrée en vigueur.
- Ajustements intégrés suite à revue propriétaire : suppression de la mention « Auteur : Joker », ajout d'une section « Principes fondateurs » (prévalence sur préférences individuelles), reformulation des §3 (compréhension suffisante) et §4 (analyse d'impact proportionnée), ajout d'un §5 « Simplicité », correction de la coquille « priorité równi ».

### Modifié
- `docs/README.md` - D-000 passe de **Brouillon** à **En vigueur**.
- `docs/standards/software-engineering-principles.md` - bloc d'en-tête simplifié (Auteur retiré), renumérotation des sections, références croisées internes corrigées (§8.1 au lieu de §7.1, §4.2 au lieu de §4), références à `docs/annexes/adr-divergences-locales.md` remplacées par « entrée dédiée dans CHANGELOG.md ».

### Sécurité
- Aucune modification de sécurité. Les principes adoptés incluent ceux déjà couverts par ADR-007 et 007a/007b (séparation des responsabilités, vérification systématique), sans les contredire.

---

## [Non publié] - Initialisation du monorepo Git (T-019)

### Ajouté
- **T-019 - Initialisation du monorepo** (DONE). Sans code applicatif, conformément à ADR-006 et à l'instruction propriétaire « Aucun code applicatif avant mon signal pour T-019 ».
- Structure monorepo :
  - `apps/web/` + `apps/api/` (placeholders README, code applicatif à venir - T-020/T-021)
  - `packages/shared-types/` + `packages/eslint-config/` (placeholders README)
- Fichiers de configuration racine :
  - `pnpm-workspace.yaml` - workspaces `apps/*` + `packages/*` (ADR-006 §1)
  - `turbo.json` - tasks `build`/`lint`/`test`/`dev`/`clean`, license `UNLICENSED`, `globalDependencies: [tsconfig.json, .env]`
  - `.nvmrc` - `20` (Node 20 LTS imposé par ADR-006 §7)
  - `.php-version` - `8.3` (ADR-003 §Backend)
  - `.editorconfig` - conventions communes (ADR-006 §7)
  - `.gitignore` - durci (Node, PHP, Laravel, Next.js, env, IDE, OS, `.claude/`)
- `docker-compose.yml` - Postgres `postgis/postgis:16-3.4-alpine` (cf. ADR-004), Redis 7-alpine, mailhog. Healthchecks, volumes nommés, réseau `nudf-network`. Vérifié par `docker compose config`.
- `docs/annexes/adr-divergences-locales.md` - divergences locales documentées (Node 22 vs 20 LTS, PHP 8.4 vs 8.3, identité Git @gmail.com vs @nudutin.com) **sans modifier** d'ADR Accepté (cf. APC §15 + ADR-000c).

### Modifié
- `TASKS.md` - T-019 → DONE (date de clôture 2026-07-30, entrée ajoutée au tableau récapitulatif).
- `PROJECT_STATUS.md` - version 0.4.0 → 0.4.1 ; F-008 ajoutée (monorepo Git, 2 commits, branche `main`) ; B-009 levé ; section « Prochaines actions » réécrite pour pointer vers T-020 (Laravel) puis T-021 (Next.js).
- `README.md` - non modifié à ce stade (la section « Démarrage rapide » reste générique jusqu'à T-020).

### Commits (branche `main`)
- `67f8a49 chore(gouvernance): bootstrap documentaire initial` - 33 fichiers (ADR, LICENSE, README, docs/, annexes/, .ai/)
- `8f5ecc1 chore(monorepo): bootstrap structure Turborepo + Docker` - 12 fichiers (config monorepo, docker-compose, placeholders apps/packages)
- Branche par défaut renommée `master → main` (cf. ADR-006 §3).
- **Remote GitHub** non configuré (instruction propriétaire « procede pour le moment sans remote » ; plateforme cible = GitHub).

### Sécurité
- Aucun changement de sécurité. La licence propriétaire `LICENSE` (art. 6) interdit toute désactivation des mécanismes d'audit `ADR-007b §5` ; inchangé.
- `.gitignore` exclut `.env*`, `node_modules/`, `vendor/`, `storage/framework/cache/`, `storage/logs/`, `.claude/`, `coverage/`, etc. - aucun secret applicatif ne peut être commité par erreur.
- `docs/annexes/adr-divergences-locales.md` consigne l'identité Git locale `@gmail.com` et la mitigation prévue (passage à `@nudutin.com` dès que l'alias développeur sera actif).

---

## [Non publié] - Acceptation ADR Phase 1 + Licence propriétaire

### Ajouté
- **Licence propriétaire** - fichier `LICENSE` créé (option P1, « Tous droits réservés »). © 2026 Nùdutin - `contact@nudutin.com`. Couvre : réservation exclusive, utilisations internes autorisées, utilisations tierces interdites, propriété intellectuelle, lien avec les engagements RGPD (ADR-002) et sécurité (ADR-007/007a/007b), absence de garantie, juridiction béninoise.

### Modifié
- **Promotion `REVIEW → ACCEPTÉ`** des 7 ADR de la Phase 1, le 2026-07-30, par décision explicite du propriétaire (Option B - cycle `BROUILLON → REVIEW → ACCEPTÉ` respecté, cf. ADR-000c) :
  - `ADR-003` - Stack technique *(Accepté)*
  - `ADR-004` - Architecture des données *(Accepté)*
  - `ADR-005` - Stratégie API *(Accepté)*
  - `ADR-006` - Monorepo & CI/CD *(Accepté)*
  - `ADR-007` - Architecture de sécurité *(Accepté, parent)*
  - `ADR-007a` - Authentification & autorisation *(Accepté, enfant)*
  - `ADR-007b` - Chiffrement, secrets, audit, backups *(Accepté, enfant)*
- `README.md` - bascule en Phase 2 (Implémentation prête) ; section « Licence » renseignée (référence à `LICENSE` + adresse de contact) ; section « Démarrage rapide » pré-renseignée pour T-019. Version 0.3.0 → 0.4.0.
- `PROJECT_STATUS.md` - version 0.3.0 → 0.4.0 ; F-006 → DONE ; B-007 levé ; phase → 2. *(cf. MAJ détaillées dans fichier).*
- `TASKS.md` - T-002 → DONE ; T-006 → DONE *(à reporter).*

### Sécurité
- Aucun changement de sécurité. La promotion des ADR en `Accepté` **gèle** leurs engagements et rend toute modification ultérieure nécessairement créatrice d'un ADR `supersede-*` (cf. APC §15 + ADR-000c).
- La licence propriétaire interdit explicitement (art. 6) toute désactivation ou altération des mécanismes d'audit et de journalisation prévus par `ADR-007b §5`.

---

## [Non publié] - Phase 1 : Annexes + décomposition technique (BROUILLON)

### Ajouté
- **Annexes ADR** (référencées par ADR-003..007+007a+007b, hors limite de taille - ADR-000c §2) :
  - `docs/annexes/README.md` - index des annexes
  - `docs/annexes/schema-v1.sql` - schéma SQL complet des 12 tables + PostGIS + indexes + ENUM + triggers, **exécutable** (`BEGIN; ... COMMIT;`) - ADR-004
  - `docs/annexes/endpoints-v1.md` - catalogue exhaustif des ~50 endpoints REST v1, regroupés par domaine (auth, restaurants, dishes, client, restaurant, admin, payment, realtime) - ADR-005
  - `docs/annexes/error-codes.md` - ~80 codes d'erreur applicatifs (`AUTH_*`, `ORDER_*`, `PAYMENT_*`, `GEO_*`, etc.), format uniforme `{ error: { code, message, details } }` - ADR-005
  - `docs/annexes/owasp-mitigations-v1.md` - matrice OWASP Top 10 × mitigations Nùdutin, indicateurs de suivi - ADR-007
- **21 tâches techniques T-020..T-040** dans `TASKS.md` :
  - **Strate A (P0)** - T-020 init Laravel 12, T-021 init Next.js 14, T-022 docker-compose, T-023 CI, T-024 migrations+seeders, T-025 auth multi-rôle, T-026 modèles/Policies/Resources, T-027 Pusher+Cloudinary+Sentry
  - **Strate B (P1)** - T-028 home + géoloc, T-029 liste restaurants, T-030 détail restaurant + menu, T-031 détail plat + recherche, T-032 panier persistant, T-033 checkout FedaPay, T-034 confirmation + notif, T-035 dashboard resto, T-036 CRUD catégories/plats, T-037 gestion commandes, T-038 messagerie temps réel, T-039 avis, T-040 favoris
- T-017 → DONE ; T-018 → DONE.

### Modifié
- `TASKS.md` - section « Strate A - Fondations (P0) » + « Strate B - Cœur produit (P1) » ajoutée ; table « Tâches terminées » augmentée (T-017, T-018).
- `TASKS.md` - lien cassé `T-001 §Commentaires` (référençait `ADR-002-nudf-cadrage.md` au lieu de `ADR-001-nudf-cadrage.md`) corrigé.
- `PROJECT_STATUS.md` - F-006 enrichie (« Annexes prêtes ») ; B-008 levé ; section 6 « Dette technique » mise à jour (annexes sorties, B-008 levé) ; section 8 « Prochaines actions » réordonnée.
- `docs/annexes/README.md` - créé (index des annexes).

### Corrigé
- Lien cassé `TASKS.md §T-001` vers `ADR-002-nudf-cadrage.md` (ancien chemin pré-renumérotation) - corrigé en `ADR-001-nudf-cadrage.md`.

### Sécurité
- Aucune modification de sécurité. Les annexes `owasp-mitigations-v1.md` et `error-codes.md` **documentent** les engagements d'ADR-007 / 007a / 007b mais ne les modifient pas.

---

## [Non publié] - Phase 1 : Fondation technique (BROUILLON)

### Ajouté
- **ADR-000b** - Renumérotation des ADR (Accepté). Libère ADR-002 pour la politique RGPD.
- **ADR-000c** - Amendement de la gouvernance (Accepté). Cycle `BROUILLON → REVIEW → ACCEPTÉ` ; limite 3 pages par ADR.
- **ADR-001** - Cadrage produit Nùdutin (Accepté, renuméroté depuis ADR-002). Nom commercial `Nùdutin`, slug `nudf`, périmètre v1.
- **ADR-002** - Politique de gestion des données de localisation utilisateur (Accepté). Privacy by design : géoloc temporaire, jamais persistée.
- **ADR-003** - Stack technique (BROUILLON). Frontend Next.js 14 + TS strict + Tailwind/shadcn + TanStack Query + Zustand + Zod + next-intl + next-pwa. Backend Laravel 12 + PHP 8.3 + Sanctum + Spatie × 3 + Pusher + FedaPay. PostgreSQL 16 + PostGIS + Redis. Vercel + Render + Cloudinary + Sentry.
- **ADR-004** - Architecture des données (BROUILLON). 12 tables, `geography(Point, 4326)`, JSONB, soft delete, anonymisation sur suppression de compte.
- **ADR-005** - Stratégie API (BROUILLON). REST, `/api/v1/...`, Sanctum token, pagination, format d'erreur uniforme, Pusher pour temps réel, rate limiting.
- **ADR-006** - Monorepo & CI/CD (BROUILLON). Turborepo + pnpm workspaces, structure `apps/{web,api}` + `packages/{shared-types,eslint-config}`, GitHub Actions (lint/test/build), Docker, Render + Vercel, Conventional Commits, squash and merge.
- **ADR-007** - Architecture de sécurité (BROUILLON, **parent**). Gouvernance, OWASP Top 10, politique de dépendances, Sentry avec masquage PII systématique (emails, IP, GPS, tokens, `Authorization`), politique de mises à jour.
- **ADR-007a** - Authentification & autorisation (BROUILLON, **enfant** de 007). Argon2id, mots de passe ≥ 10 chars, Sanctum, Spatie Permission, sessions, cookies, HTTPS, HSTS, CSP, CSRF, SameSite=Lax.
- **ADR-007b** - Chiffrement, secrets, audit, backups (BROUILLON, **enfant** de 007). Chiffrement au repos et en transit, rotation trimestrielle des secrets, audit log 12 mois, backups quotidiens (RPO ≤ 24h), stratégie de clés.
- 7 nouvelles tâches dans `TASKS.md` : **T-013** (RGPD, DONE), **T-014** (ADR Phase 1, DONE), **T-015** (ADR-000c, DONE), **T-016** (sécurité, BLOCKED), **T-017** (annexes, BACKLOG), **T-018** (Strates A+B, BACKLOG), **T-019** (init monorepo, BLOCKED).

### Modifié
- `README.md` - bascule en Phase 1 BROUILLON ; section « Démarrage rapide » pré-renseignée.
- `PROJECT_CONTEXT.md` - §5 référence désormais ADR-000b/000c/001-007 ; §6 « Architecture (résumé) » référence ADR-003..007 au lieu d'un placeholder.
- `ARCHITECTURE.md` - diagramme C0 de haut niveau inséré (utilisateur → Vercel/Next.js → Render/Laravel → Postgres+PostGIS / Redis / Pusher / Cloudinary). §3 et §4 pointent vers les ADR.
- `PROJECT_STATUS.md` - Phase 0.2 → Phase 1. F-003 (RGPD), F-004 (rénumérotation), F-005 (gouvernance amendée) ajoutées. F-006 en cours. Blocages recalculés (B-007..B-009). Dette technique recomptabilisée. Version 0.2.0 → 0.3.0.
- `TASKS.md` - T-013 → DONE. T-002 reste BLOCKED mais avec rédaction signalée. T-014..T-019 ajoutées. Tâches terminées mises à jour.
- `ADR-003-stack-technique.md` - précision « Laravel 12 » (vs Laravel 11 initialement indiqué) pour cohérence avec Next.js 14.

### Corrigé
- Liens cassés entre `PROJECT_CONTEXT.md` §5, `ARCHITECTURE.md` §4 et les fichiers `ADR-*.md` après la renumérotation (ADR-001 / ADR-002 pointaient encore vers les anciens chemins).
- Incohérence entre `TASKS.md` (T-013 BACKLOG) et `ADR-002 §Notes` (T-013 marqué DONE par l'ADR) - alignement appliqué.
- Incohérence entre `HANDOVER.md` (« B-006 RGPD ouvert ») et l'état réel (B-006 levé par ADR-002 Accepté) - corrigé par l'ajout d'une nouvelle entrée session.

### Sécurité
- Aucun changement de code (aucun code applicatif n'est écrit).
- **Politique de sécurité** désormais centralisée dans **ADR-007** (BROUILLON) couvrant : Argon2id, mots de passe ≥ 10 caractères, HTTPS obligatoire, HSTS 1 an, CSP strict, CSRF, SameSite=Lax, audit log 12 mois, rotation trimestrielle des secrets, Sentry avec `sendDefaultPii: false` et masquage explicite de `email`, `phone`, `lat`, `lng`, `token`, `Authorization`, `cookies`.
- **Droit à l'effacement** : mécanisme d'anonymisation `users` + cascade favoris/messages, avec conservation des commandes pour obligations comptables (cf. ADR-004 §5, ADR-007 §13).

---

## [Non publié] - Phase 0.2 : Cadrage métier Nùdutin

### Ajouté
- **ADR-002** *(renuméroté ADR-001 le 2026-07-28)* - Adoption du nom commercial `Nùdutin`, du slug technique `nudf`, et du périmètre fonctionnel v1 (utilisateurs : découverte géolocalisée, menus à jour, comparaison, commande ; restaurateurs : vitrine, visibilité, analytics).
- 6 nouvelles tâches dans `TASKS.md` :
  - **T-008** - Décomposer le périmètre produit en user stories (P1, BLOCKED par T-002)
  - **T-009** - Modéliser les données (P1, BLOCKED)
  - **T-010** - Concevoir l'API (P1, BLOCKED)
  - **T-011** - Concevoir l'expérience géolocalisée (P1, BLOCKED)
  - **T-012** - Stratégie menu « régulièrement mis à jour » (P1, BACKLOG)
  - **T-013** - Conformité RGPD & données personnelles (P0, BACKLOG) - **BLOCANT JURIDIQUE**

### Modifié
- `README.md` - adoption du nom `Nùdutin`, ajout d'une section « Description produit » synthétisant la proposition de valeur utilisateur et restaurateur. Version 0.1.0 → 0.2.0.
- `PROJECT_CONTEXT.md` - §1 Vision, §2.1 Objectif principal, §2.2 Objectifs secondaires, §7 Glossaire (NUDF / Nùdutin) complétés. §2.3, §3, §6 restent dépendants de T-002.
- `PROJECT_STATUS.md` - Phase 0 → Phase 0.2 « Cadrage métier ». B-001 levé. Ajout blocages B-003, B-004, B-005. Section 1.1 - F-002 ajoutée.
- `TASKS.md` - T-001 → DONE. T-003 → CANCELLED (démarrage à zéro confirmé). T-008..T-013 ajoutées.

### Corrigé
- Chaîne de caractères parasites insérée involontairement dans une cellule du glossaire (`PROJECT_CONTEXT.md` §7) et dans `ADR-002 §Décision/1` - corrigée en relecture de phase VERIFY. Consignée ici pour transparence (AICP §10).

### Sécurité
- Aucune modification de sécurité à ce stade. **Alerte** : la géolocalisation utilisateur déclenche la tâche **T-013** (conformité RGPD, P0).

---

## [Non publié] - Phase 0 : Bootstrap documentaire

### Ajouté
- Création de l'infrastructure documentaire conforme à l'AICP et à l'APC :
  - `README.md` - point d'entrée
  - `PROJECT_CONTEXT.md` - vision, objectifs, contraintes
  - `PROJECT_STATUS.md` - état d'avancement
  - `CHANGELOG.md` - ce fichier
  - `TASKS.md` - liste de tâches
  - `ARCHITECTURE.md` - architecture technique
  - `CONTRIBUTING.md` - guide de contribution
  - `CODE_OF_CONDUCT.md` - règles de conduite
  - `docs/README.md` - index documentaire
  - `DECISIONS/ADR-000-bootstrap-gouvernance.md` - première décision
  - `DECISIONS/ADR-001-stack-technique.md` - première décision technique (à compléter)
  - `.ai/INDEX.md`, `.ai/AGENT_RULES.md`, `.ai/HANDOVER.md`, `.ai/SESSION_LOG.md`, `.ai/PROMPT_CONTEXT.md`
- Création de l'arborescence `docs/`, `DECISIONS/`, `.ai/`

### Modifié
- *Aucun (projet vide).*
- *(Phase DOCUMENT, post-vérification)* Correction d'un lien cassé dans `PROJECT_CONTEXT.md` §5 (ADR-001 pointait vers `ADR-001.md` au lieu de `ADR-001-stack-technique.md`).

### Déprécié
- *Aucun.*

### Supprimé
- *Aucun.*

### Corrigé
- *Aucun.*

### Sécurité
- *Aucun changement à ce stade.*

---

## Historique des entrées

| Date | Version | Auteur | Résumé |
|---|---|---|---|
| 2026-07-26 | 0.1.0 | Joker | Bootstrap documentaire initial conforme AICP + APC |
| 2026-07-26 | 0.2.0 | Joker | Cadrage métier Nùdutin (vision, périmètre, nom) |
| 2026-07-28 | 0.3.0 | Propriétaire (décision) + Joker | Phase 1 BROUILLON - Fondation technique : ADR-000b, ADR-000c, ADR-001..007 |
| 2026-07-30 | 0.4.0 | Propriétaire (décision) + Joker | Acceptation ADR-003..007+007a+007b ; licence propriétaire P1 |
| 2026-07-30 | 0.4.1 | Propriétaire (signal) + Joker | Initialisation du monorepo Git (T-019), 2 commits sur `main`, sans remote |
| 2026-07-30 | 0.4.2 | Propriétaire (validation) + Joker | Charte d'ingénierie adoptée (`docs/standards/software-engineering-principles.md`, En vigueur) |
| 2026-08-11 | 0.5.0 | Joker | Bootstrap Laravel 12 dans `apps/api` (T-020) |
| 2026-08-11 | 0.5.1 | Joker | Bootstrap Next.js 14 dans `apps/web` (T-021) |
| 2026-08-13 | 0.5.2 | Joker | Convergence `schema-v1.sql` → migrations Laravel (extensions PG intégrées à 000001, annexe en archive) |

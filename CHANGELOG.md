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

## [Non publié] : Mode démo, paiement simulé validé automatiquement (ADR-035)

### Ajouté
- `PAYMENT_PROVIDER=demo` : tout paiement (commande Mobile Money ou offre
  payante) est validé côté serveur à l'initiation, par le chemin normal
  (statut approuvé, `paid_at`, méthode `demo`, audit), sans réseau ni checkout.
  Refusé en staging et production (`DeploymentGuards`). Passer en réel : un seul
  réglage, `PAYMENT_PROVIDER=fedapay`.
- Souscription d'une offre payante par le restaurateur, en mode démo seulement :
  `POST /api/v1/restaurant/subscription/checkout`, `GET /api/v1/restaurant/plans`,
  table `subscription_payments`, audit `subscription_payment_*`.
- `GET /api/v1/config` (`payment.demo_mode`) et bandeau web « Mode démo :
  paiement simulé, aucun argent n'est prélevé ».
- `PaidPlanSeeder` : offres Essentiel, Pro, Premium à PRIX PROVISOIRES (#70
  reste ouvert, aucun prix décidé).
- Tests PHPUnit, Vitest et Playwright (`demo-payment.spec.ts`, actif quand
  l'API tourne en `demo`). Performance : aucune page publique alourdie (un
  appel de config en cache 30 s sur trois pages privées, serveur uniquement).

## [Non publié] : Suivi #62 : course catégorie et parité allergènes (#69)

### Corrigé
- `DELETE /api/v1/restaurant/categories/{id}` verrouille la fiche (même helper
  que la création d'un plat) avant de vérifier les plats : un plat créé en
  parallèle ne devient plus orphelin. Test : le verrou `FOR UPDATE` précède le
  contrôle (la course elle-même n'est pas rejouée en test).

### Ajouté
- Test Vitest de parité des codes d'allergènes entre `App\Support\Allergens` et
  `packages/shared-types`.
- Dépendances : `pnpm audit --prod` est propre (overrides de #90).
- Laissés à la décision du propriétaire : budget du menu public, cache CDN,
  texte libre dans l'audit, option « Aucune catégorie ».

## [Non publié] : Suivi #63 : CSRF multipart et parité CI (#71)

### Ajouté
- `MultipartCsrfTest` : un upload multipart stateful sans jeton CSRF reçoit un
  vrai 419 (environnement basculé hors `testing`, où le middleware est
  neutralisé), avec contre-épreuve sous `testing`.

### Modifié
- CI GitHub (manuelle) : l'extension `exif` est ajoutée au job PHPUnit
  (`ImageSanitizer` lit l'orientation EXIF), à parité avec le Dockerfile.
- Laissés à la décision du propriétaire : révocation d'une fiche non publique,
  rétention des photos supprimées, CDN. Remesure Lighthouse : mesure manuelle.

## [Non publié] : Audit de la liste admin des restaurants (#66)

### Ajouté
- `GET /api/v1/admin/restaurants` écrit un événement `admin_restaurants_listed`
  avant la réponse (noms des filtres appliqués, jamais leurs valeurs, aucun
  sujet). Les refus 401 et 403 n'en écrivent pas. Tests et annexes à jour.
- Laissés ouverts : invalidation du cache public sur décision d'onboarding
  (CDN, lot 6) et historique des motifs (nouvel ADR à décider).

## [Non publié] : Recherche restaurant du back-office commandes (#80)

### Ajouté
- API `GET /api/v1/admin/orders/restaurants` : paramètre `restaurant_id` (entier
  1..2147483647, 422 sinon) qui garde la fiche sélectionnée en tête de liste,
  hors recherche et hors limite, sans doublon. Aucune PII ajoutée.
- Écran `/{locale}/admin/commandes` : champ de recherche (`restaurant_q`, 100
  caractères max) au-dessus du filtre restaurant. La liste est bornée à 100
  options (plus de chargement de 500 fiches), la fiche sélectionnée reste
  proposée, et un message annonce le nombre d'options (`role="status"`).
- Tests : API (fiche sélectionnée hors recherche, inconnue, invalide), Vitest
  (`admin-orders-filters`), E2E (recherche au clavier, fiche conservée).
- Note E2E de #76 obsolète corrigée. Restent ouverts : nom du client (décision
  produit), `withTrashed` de `Order::restaurant()` (analyse), vérification PWA
  en build de production (manuelle).

## [Non publié] : Suivi #86 : limiteurs de paiement et isolation des tests (#89)

### Corrigé
- Les routes de paiement à URL signée appliquaient `throttle:payment-initiate`,
  `payment-status` et `payment-retry` avant `signed` (tri des middlewares par
  classe) : une signature invalide consommait le budget métier de l'IP, et
  `payment-link-probe` (120/min) n'était jamais atteint. Alias
  `throttle.after-signature` (`ThrottleAfterSignature`) qui garde l'ordre
  déclaré.

### Ajouté
- Tests : 429 de `payment-link-probe`, signatures invalides sans effet sur le
  budget métier, réponse minimale de `start` pour un client connecté,
  `checkout_url` null hors `pending`.
- Garde-fou `TestCase` : les tests refusent de tourner hors de la base
  `nudutin_test`.
- Rétention de `payment_events` vérifiée : payload en liste blanche, sans PII
  (test existant) ; la purge comptable reste une décision du propriétaire
  (ADR-032).

## [Non publié] : Suivi #58 : couverture des routes, Policy, audit pnpm (#90)

### Modifié
- Test `ErrorSanitizerTest` : toute route API POST, PUT ou PATCH est soit
  couverte par `BODYLESS_ROUTE_PATTERN`, soit exemptée explicitement ; une
  nouvelle route non classée fait échouer le test (exemptions périmées aussi).
- Journal d'erreurs admin : la Policy est vérifiée avant `find()` (403 même
  pour un identifiant inconnu), test du contrôleur appelé sans middleware.
- `pnpm audit --prod` : overrides `fast-uri`, `postcss-selector-parser` et
  `terser` (6 avis low et moderate fermés). Anonymisation RGPD laissée au
  propriétaire.

## [Non publié] : Suivi revue #87 (#88)

### Modifié
- Trigger de niveau instruction `trg_plans_forbid_truncate` : `TRUNCATE plans`
  est refusé (migration additive), avec test négatif. `assertProtectedFreePlan`
  vérifie aussi le SQLSTATE `23000`.
- Test de concurrence de `PlanSubscriptionTest` : attente observable (signal
  READY des enfants puis survie bloquée sur le verrou) au lieu d'un état
  `running` à 1,5 s ; vérifié par mutation (retrait de `lockForUpdate`).
- Point Lighthouse sous Edge laissé ouvert (mesure manuelle).

## [Non publié] : Repositionner le restaurant depuis la fiche (#67)

### Ajouté
- API `GET`/`PUT /api/v1/restaurant/profile` : `lat` et `lng` exposés au
  propriétaire et acceptés ensemble (bornes -90/90 et -180/180, deux `null`
  retirent la position). `location` est mise à jour en PostGIS ; l'audit
  `restaurant_updated` garde les coordonnées avant et après, seulement si elles
  changent. `location` brut reste refusé.
- Web : bloc « Localisation » dans le formulaire de fiche (position actuelle,
  préremplissage, retrait, message si la géolocalisation est refusée).
- Contrat Zod `RestaurantProfileSchema` (`lat`, `lng`), `endpoints-v1.md`.

### Note
- Aucune re-modération au changement de position : comportement actuel de la
  fiche conservé, décision laissée à #68. La position du visiteur n'est jamais
  persistée (ADR-002).

---

## [Non publié] : Écran admin du journal d'erreurs (#58)

### Ajouté
- API `GET /api/v1/admin/errors`, `GET /api/v1/admin/errors/{id}` et
  `POST /api/v1/admin/errors/{id}/reveal` : lecture seule, rôle `admin`,
  `ErrorEventPolicy`, limiteurs `admin-errors` et `admin-error-reveals`. `request`
  et `trace` masqués par défaut ; la révélation est auditée avant la réponse.
- Écran web `/admin/erreurs` (liste, filtres, recherche, pagination, détail,
  révélation) ; textes non fiables rendus comme du texte, test XSS stocké.
- Commande `errors:anonymize-user` (détache `user_id`, auditée) et ADR-034.

### Modifié
- Le contexte de requête n'inclut plus le corps des routes commande, paiement,
  webhook, remboursement et reversement ; clés libres (`notes`, `q`, `city`...)
  expurgées. `HttpResponseException` 5xx : choix de ne pas journaliser, documenté.

---

## [Non publié] : Minimisation des PII dans sessionStorage (#81)

### Modifié
- `rememberOrder` ne persiste plus nom, téléphone, adresse ni note : la commande
  complète reste en mémoire de la page, le `sessionStorage` (`nudf.last-order.v2`)
  n'en garde que la version expurgée. L'ancienne clé `v1` est purgée.
- Précise ADR-028 §12 (ADR immuable) : après rechargement ou retour FedaPay, la confirmation n'affiche plus l'adresse
  ni la note ; le suivi par référence et téléphone reste disponible.

---

## [Non publié] : Suivi revue sécurité #82 (#86), F1

### Modifié
- `POST /api/v1/payments/start/{order}` renvoie la même commande minimale que
  le statut (plus de nom, adresse, notes, lignes ni `payment_start_url`) ; contrat
  `PaymentIntentResponseSchema` et web alignés. `PaymentResource` supprimé.
- Le TTL de deux heures des URLs signées reste (ADR-032 §4) : décision propriétaire.

---

## [Non publié] : Suivi revue sécurité #85 (#87)

### Ajouté
- Trigger `trg_plans_protect_free` : le plan système `free` ne peut plus être
  supprimé, désactivé ni recodé (migration additive `2026_12_02_000001`).
- Tests : concurrence réelle (deux processus PHP sur une même fiche) et 429 sur
  `GET /api/v1/admin/plans`.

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
- Note mise à jour (#80) : `admin-orders.spec.ts` passe désormais (1/1, il
  relevait de #75). Seul le comptage de la liste Béninoise dépend des fixtures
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

---

## Historique condensé (lots antérieurs à #72)

Cette section résume les entrées anciennes du changelog, du lot #64 jusqu'au bootstrap documentaire ; le détail complet (revues, listes de fichiers, preuves chiffrées) reste dans l'historique git de ce fichier.

### Lot Tableau de bord et statistiques (#64)
- Tableau de bord du restaurateur connecté sur `/restaurateur` : état de la fiche et visibilité publique, fraîcheur du menu, quatre agrégats (vues, clics, commandes, revenus), plan `free` du pilote et actions rapides.
- `GET /api/v1/restaurant/dashboard/stats` enrichi : `onboarding_status`, `is_active`, `is_public`, `menu_updated_at`, `freshness_days` et `plan { code: "free", price: 0, currency: "XOF", billing: "none" }`.
- Vérification du menu depuis le tableau de bord par la session restaurateur, sans lien magique ; contrats Zod partagés mis à jour.
- Sécurité : aucune nouvelle table ni donnée de paiement ; agrégats sans PII isolés par `RestaurantPolicy::viewStats` ; lectures de stats non auditées (à réévaluer si accès admin, suivi #70) ; le nettoyage E2E refuse `nudutin.audit_prune` hors `local`/`testing`.
- Toute offre payante passera par la table `plans` (ADR-020) avec revue paiement.

### Lot Photos du restaurant et des plats (#63)
- Upload, remplacement et suppression de la couverture, du logo (`/api/v1/restaurant/profile/cover` et `/logo`) et de la photo d'un plat (`/api/v1/restaurant/dishes/{id}/image`) ; `GET /api/v1/media/{uuid}/{fichier}` pour la lecture publique par URL signée.
- Section « Photos » dans l'espace restaurateur ; fiche publique avec couverture réelle, logo et vignettes de plat ; `RestaurantProfileSchema` expose `cover_image` et `logo`.
- Sécurité : MIME réel par `finfo`, SVG et GIF refusés, réencodage WebP systématique (EXIF supprimé), refus au-delà de 20 Mpx, disque privé `media`, URL signée HMAC dérivée d'APP_KEY (HKDF), noms générés, 404 sans fuite.
- Quota de stockage de 300 Mo par restaurant sous verrou ; limiteurs `uploads` (10/min/utilisateur, 30/min/IP) et `public-media` (900/min/IP) ; cache média ramené à 1 h avec revalidation ; commandes `media:prune` et `media:resign`.
- Remplacement en staging : l'ancienne photo n'est supprimée qu'après sauvegarde de la colonne ; audit sans nom d'origine ni URL signée.
- Perf : Lighthouse mobile 95-96 performance, 100 sur les autres axes, CLS 0 (à rejouer avec le TTL d'une heure). Tests : 446 PHPUnit, 158 Vitest, E2E photos verts. Suivi #71.

### Lot Menu complet du restaurateur (#62)
- CRUD authentifié des catégories et plats (`/api/v1/restaurant/categories`, `/api/v1/restaurant/dishes`), réordonnancement des catégories, bascule de disponibilité, `GET /api/v1/restaurant/menu` (menu privé complet) et `POST /api/v1/restaurant/menu/verify`.
- Éditeur web « Gérer votre menu » (prix FCFA converti en centimes, ingrédients, allergènes, mise en avant) ; allergènes affichés sur le menu public.
- Sécurité : `CategoryPolicy` et `DishPolicy` (propriétaire uniquement), autre restaurant = 404 jamais 403, champs serveur refusés (`prohibited`), allergènes limités aux codes d'ADR-004 §4, plafonds de 50 catégories et 500 plats vérifiés sous `FOR UPDATE`, champ `image` interdit jusqu'à #63.
- Audit avant/après de chaque écriture ; menu privé en `no-store, private`. Points non bloquants suivis dans #69.

### Lot Fiche et horaires du restaurant (#61)
- `GET`/`PUT /api/v1/restaurant/profile` : nom, description, contact, adresse, ville, cuisine, fourchette de prix, horaires ; formulaire web « Fiche et horaires » avec sept jours et case « Fermé ».
- Validation des horaires JSONB (ADR-004 §4) : sept jours, format `HH:MM`, une seule plage par jour, service après minuit accepté ; schéma Zod `OpeningHoursPayloadSchema` ; `is_public` calculé par le serveur.
- Sécurité : policies `viewProfile` et `updateProfile`, aucun identifiant de restaurant dans l'URL, champs serveur (`owner_id`, `slug`, `is_active`, `location`...) refusés, slug stable, PII de contact expurgées de l'audit, audit `restaurant_updated`.
- Correctifs de revue : Symfony 7.4.24 (cinq CVE), budget d'audit des descriptions à 32768 octets, tests 429 et 419. Suivi #68 (localisation, email public, re-modération).

### Lot Revue sécurité de l'onboarding (#60)
- Champs serveur (`owner_id`, `slug`, `country`, `is_active`, `onboarding_*`...) retirés du `$fillable`, refusés par `prohibited`, posés par `forceFill()` : plus de mass assignment latent.
- Contact du responsable masqué pour les fiches `approved` dans la liste admin ; collision de slug concurrente retentée ; tests négatifs CSRF et XSS ajoutés. Suivi des points différés dans #66.

### Lot Onboarding restaurateur et validation admin (#60)
- `POST`/`GET /api/v1/restaurant/onboarding` (fiche créée en `pending`, statut lisible avec motif) ; back-office admin : `GET /api/v1/admin/restaurants` et décisions `approve`, `reject` (motif), `suspend` (motif).
- Pages web : formulaire d'onboarding, écran de statut, `/fr/admin/restaurants`.
- ADR-027 : `restaurants.onboarding_status` (`pending`, `approved`, `rejected`, `suspended`), migration additive reprenant les fiches existantes en `approved`.
- La découverte publique exige `approved` et `is_active` (liste, fiche, menu, clic, sitemap) ; fiche refusée ou suspendue = 404 `RESTAURANT_NOT_FOUND` ; `opening_hours: {}` pour une fiche sans horaires.
- Événements d'audit dédiés (le motif reste sur la fiche, jamais dans le journal) ; routes admin derrière `role:admin` et `verified`.

### Lot Revue sécurité de l'authentification (#59)
- `forgot-password` appelle le broker pour tout email dans une fenêtre uniforme de 1 s (plus d'oracle temporel) ; échecs de connexion et demandes de réinitialisation audités avec l'acteur `system`.
- `DeploymentGuards` : le boot refuse `MAIL_MAILER=log|array` et les URLs non HTTPS en staging/production.
- Emails et téléphones normalisés par migration, index unique sur `lower(email)`, recherche insensible à la casse ; test 429 sur `reset-password`. Suivi des risques différés (OTP, 2FA admin, runbook) dans #65.

### Lot Comptes restaurateur, inscription et connexion (#59)
- `POST /api/v1/auth/register` (rôle toujours `restaurant`), vérification d'email par URL signée, connexion par email ou téléphone, déconnexion (révoque session et token), `GET /auth/me`, réinitialisation par email signé (jeton à usage unique haché, révocation de tous les tokens).
- Pages web `/fr/auth/login`, `register`, `forgot-password`, `reset-password`, `verify-email` et `/restaurateur` (noindex, hors cache PWA) ; route admin `GET /api/v1/admin/dashboard/health`.
- ADR-026 : `users.role` rôle primaire, Spatie Permission en miroir ; index unique partiel `users_phone_unique` ; commande `roles:sync`.
- Sécurité : argon2id, 10 caractères minimum (ADR-007a), sessions Sanctum régénérées, cookies `SameSite=Lax` et `Secure`, quota `auth` 10/min, messages identiques compte inconnu et mauvais mot de passe, demandes de réinitialisation neutres en file.

### Lot Revue sécurité du journal d'erreurs (#56)
- Trace reconstruite sans arguments d'appel ; logger fichier remplacé par une entrée `errors.unhandled` expurgée ; messages `QueryException` sans bindings ; canal `errors` en rotation quotidienne (`LOG_ERROR_DAYS` plafonné à 90).
- Finding bloquant corrigé : la géolocalisation (`lat`, `lng`, `location`, coordonnées nues) était persistée, contraire à ADR-002 §2.6 et ADR-007 §4 ; PII en texte libre (noms, adresses, numéros béninois à 10 chiffres) et alias de secrets (`pin`, `pan`...) désormais expurgés.
- Contexte plafonné (`errors.max_context_bytes`, `PayloadBudget`) ; marqueurs de troncature comptés dans la limite de colonne ; 500 explicite et 503 en message générique ; panne de dispatch absorbée ; job par lot. Suivi #58.
- Tests : 249 PHPUnit (dont 33 `ErrorJournalTest`), Pint 174 fichiers, `check:ci:full` vert.

### Lot Journal d'erreurs (#56)
- Table `error_events` (niveau, type, classe, message, fichier, ligne, trace tronquée, contexte JSON, utilisateur, URL, `request_id`, empreinte, `occurred_at`) ; `ErrorRecorder` branché sur le handler (exceptions non gérées seulement) ; `ErrorSanitizer` récursif ; job `WriteErrorEvent` asynchrone avec échantillonnage 60 s par empreinte.
- `errors:prune` : rétention 90 jours, planifié à 04:00 ; modèle `ErrorEvent` en lecture seule ; annexe `docs/annexes/error-events.md`.
- Une exception non gérée renvoie `INTERNAL_ERROR` (500 générique) même avec `APP_DEBUG=true` ; aucune IP ni user agent stocké ; aucune route n'expose le journal ; Sentry n'est plus prévu au lancement.
- Tests : 22 `ErrorJournalTest` à la livraison puis 33 ; PHPUnit 231/231 puis 249/249.

### Lot Throttle API et SSR (#54)
- Limiteurs nommés par route : `public-reads` 300/min/IP, `public-clicks` 60, `magic-link-writes` 60 par restaurant signé, `sanctum-csrf` 10, `auth` 10, `api` 60 par utilisateur ; `ApiRoutesThrottleTest` refuse toute route sans limiteur nommé existant.
- Clé de service SSR `X-NuDF-SSR-Key` (`SSR_SERVICE_KEY` / `API_SERVICE_KEY`, jamais `NEXT_PUBLIC_`), lectures seulement, comparaison à temps constant, minimum 32 caractères, `SSR_ALLOWED_IPS` pour restreindre la source ; quota 300/min par IP visiteuse (`X-NuDF-Client-IP`) et plafond global 6000/min.
- Cache HTTP `ApiCacheControl` : liste et menu publics en `max-age=60, public` ; géolocalisation, `fresh=1`, cookie ou utilisateur authentifié jamais cacheables ; `Vary: Cookie, Authorization` ; fiche, lien magique, stats et écritures en `no-store, private`.
- Compteur horaire des 429 par limiteur sans IP ; `Retry-After` et `X-RateLimit-*` sur les 429 ; production : `TRUSTED_PROXIES` obligatoire (ou `direct`), CIDR `/0` refusés.
- Annexe `docs/annexes/rate-limits-v1.md` et `docs/perf/throttle-2026-11-24.md`. Tests : PHPUnit 209, Vitest 121, Playwright 93/93 ; suivi #57.

### Lot En-têtes de sécurité (#53)
- Middleware web `src/middleware.ts` et `security-headers.ts` : CSP à nonce par requête (pas de `unsafe-inline` pour les scripts), HSTS sur HTTPS, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` (géolocalisation limitée à `self`, caméra, micro et le reste refusés).
- Middleware API `SecurityHeaders` (CSP sans ressource, aucun cadrage, HSTS), réappliqué aux erreurs et aux préflights CORS ; `X-Powered-By` retiré.
- Route attrape-tout `[locale]/[...rest]` pour une 404 applicative sous nonce ; `src/lib/api-url.ts` centralise l'origine API ; Zod configuré en `jitless` pour éviter une violation CSP `eval`.
- Layout `[locale]` et pages légales rendus à la demande (Lighthouse légal 97 vers 95, seuil 90 tenu). Annexe `docs/annexes/security-headers.md` ; E2E complet 91/91 sans violation CSP.

### Lot Revue sécurité du journal d'audit (#55)
- `AuditEvent` non mass-assignable ; `WriteAuditEvent` réapplique expurgation et borne ; trigger PostgreSQL refusant `UPDATE`, `DELETE` et `TRUNCATE` (seule voie : `audit:prune` via le drapeau `nudutin.audit_prune`).
- IP et user agent enregistrés uniquement en contexte HTTP ; `phone`, `email` et `address` expurgés ; `TRUSTED_PROXIES` vide par défaut.
- `verifyToday` et `toggleDish` sous `lockForUpdate` ; `paymentSucceeded()` et `paymentRefunded()` acceptent montant, devise et référence vérifiés ; purge des jobs en échec limitée à `audit:prune-failed` (48 h) ; service compose `scheduler` (`schedule:work`).
- Tests : 175 PHPUnit (2 085 assertions, 29 d'audit), Pint 148 fichiers, `check:security` vert.

### Lot Journal d'audit métier (#55)
- Table `audit_events` append-only (acteur, type, sujet, `before`/`after`, `request_id`, IP, user agent, `occurred_at`), service unique `AuditRecorder`, middleware `X-Request-Id`, tests négatifs de mutation et de suppression.
- Actions journalisées : vérification du menu, bascule de disponibilité, changement de fiche ; hooks commande, paiement et remboursement au niveau modèle ; `AuditRecorder::adminAction()` prêt pour les lots admin.
- Écriture asynchrone conforme à ADR-021 §3 (job `WriteAuditEvent` après commit, worker `queue:work` dans le compose) ; payloads bornés à 8 192 octets ; rétention 12 mois, `audit:prune` à 03:30 par lots de 1 000.
- Documentation : `docs/annexes/audit-events.md`, ARCHITECTURE §7. Tests : 16 `AuditJournalTest`, PHPUnit 154/154.

### Lot Pages légales et audit cookies (#52)
- Quatre pages françaises indexables sous `/[locale]/legal/*` (mentions légales, confidentialité, cookies, conditions) ; `/en/legal/*` répond 404 (anglais différé en v1) ; contenu avec champs « À compléter » (aucune donnée d'entité inventée) et bandeau « Texte non validé juridiquement ».
- Sitemap à 56 URLs en local ; `next-intl` ne dépose plus `NEXT_LOCALE` (`localeCookie: false`).
- Routes publiques de l'API rendues stateless (plus de session ni de `Set-Cookie`) ; middleware stateful Sanctum réservé à `/api/v1/restaurant/*`.
- Audit cookies du 2026-11-23 : aucun cookie, stockage ni tiers, donc aucune bannière nécessaire. Durées documentées : analytics bruts 90 jours, audit 12 mois, jobs d'audit en échec 48 h, sessions 2 h.
- Tests : Playwright 77/77, Vitest 101/101 ; Lighthouse confidentialité 96/100/100/100.

### Lot 1, socle et données (#46 à #51), intégration
- Intégration d'analytics (#48) au socle public ; ADR-023 (événements et agrégats) et ADR-024 (rétention) entrent dans le lot ; l'ADR des variantes est renuméroté ADR-025.
- `RestaurantVariantsTest` nettoie ses fixtures pour garantir un second passage identique.
- Vérifié : `check:ci:full` vert, Vitest 94/94, PHPUnit 138/138 (1 916 assertions), Playwright 69/69, Lighthouse mobile accueil 95, liste 94, fiche 90 (CLS 0), sitemap 52 URLs, seed de 50 restaurants et 850 plats sans doublon.

### Variantes de menus et mises en page (#50)
- Colonnes additives `restaurants.card_variant` (`standard|featured|compact`) et `menu_variant` (`sections|columns|accordion`) avec `CHECK` en base, exposées dans l'API et les schémas Zod.
- Trois variantes de fiche et trois de menu en composants serveur sans JavaScript client ; `RestaurantSeeder` assigne les neuf combinaisons de façon déterministe ; ADR-025.
- Sécurité : rendu en texte par React, photos issues d'un mapping local, valeurs hors liste refusées par la base.
- Tests : PHPUnit 100/100, Vitest 93/93, Playwright 16/16 sur les variantes ; Lighthouse liste 94, fiches 90 à 91, CLS 0.

### Données de démonstration, 50 restaurants (#49)
- 50 restaurants actifs, 850 plats (17 chacun), 9 cuisines, 4 villes (Cotonou, Abomey-Calavi, Ouidah, Porto-Novo) ; colonne `restaurants.is_demo`, badge « Démo » en liste et sur la fiche.
- Seeders idempotents et déterministes (50 restaurateurs, 20 clients) ; emails `.test`, téléphones fictifs `+22900`, clés FedaPay sandbox `demo_pk_*` / `demo_sk_*`.
- Tous les seeders de démo refusent un `APP_ENV` hors `local` et `testing` ; pas de `aggregateRating` JSON-LD pour les données de démo.
- Tests : 91 PHPUnit verts, Vitest 86/86 ; seed 14 s au premier passage (argon2id), 2 s au rejeu.

### Analytics et agrégats quotidiens (#48)
- Tables `analytics_events` (append-only, sans PII) et `restaurant_daily_stats` (unique `(restaurant_id, date)`) ; événements : vue, clic contact, ajout au panier, commande, paiement, remboursement, statut ; `AnalyticsRecorder`, `OrderObserver`.
- Commandes `analytics:aggregate` (idempotente, horaire, fuseau `Africa/Porto-Novo`) et `analytics:prune` (03:15, rétention 90 jours, agrégats conservés) ; agrégation en SQL (`COUNT(*) FILTER`).
- `GET /api/v1/restaurant/dashboard/stats` (`period=today|7d|30d`) réservé au propriétaire via `RestaurantPolicy::viewStats` ; ADR-023 (refonte d'ADR-013) et ADR-024 ; annexe `analytics-events.md`.
- Sécurité : 401/403/404/422/429 testés, aucune PII dans les événements, journal append-only, revenu = paiements réussis moins remboursements.
- Tests : PHPUnit 130/130 (1 783 assertions), Vitest 87/87.

### Base de données et budget de requêtes (#47)
- Index additifs (`restaurants.price_range`, `favorites.restaurant_id`, `messages.sender_id`) créés en `CONCURRENTLY` ; tests de budget SQL (liste 2, fiche 3, menu 3 requêtes, aucun N+1) et de schéma des FK.
- Pagination centralisée dans `ListRestaurantsRequest` (`per_page` 15 par défaut, 100 max) ; `page` borné à 10 000 (décision propriétaire 2026-11-22), 422 `VALIDATION_FAILED` au-delà ; tri stable.
- Tests d'injection sans fuite SQL, test 429 de la liste publique, pages d'erreur thématiques de la liste.
- Perf : p95 liste 30 à 32 ms, fiche 32 ms, menu 34 ms sur disque conteneur (budget 300 ms tenu) ; PHPUnit 79/79, Vitest 83/83.

### SEO et pagination publics (#46)
- `/sitemap.xml` (accueil, liste, fiches actives, mis en cache 5 min) et `/robots.txt` ; canonical absolu, Open Graph, JSON-LD restaurant et menu sans note inventée ; `NEXT_PUBLIC_SITE_URL`.
- Pagination API enrichie de `meta.prev` et `meta.next` ; tri stable (note, nom, id) ; `?fresh=1` en `noindex` ; métadonnées rendues dans `<head>` (`htmlLimitedBots`).
- Décision propriétaire 2026-11-22 : `/r/` retiré du `Disallow` pour que Google lise son `noindex` (ADR-014).
- Tests : Vitest 76/76, PHPUnit 66/66, Playwright 52/52 ; Lighthouse liste SEO 100 / perf 94, fiche 96.

### Hygiène du dépôt (#51)
- Suppression de trois résidus morts (`favicon.ico` vide, `ExampleTest.php`, store Zustand inutilisé) ; `.gitignore` dédoublonné, README et statut historique alignés, `TRASH.md` restructuré, garde `git check-ignore` sur les `.env`.
- `check:ci` et `check:ci:full` verts ; aucune donnée ni secret supprimé.

### Chantier MVP transactionnel : décisions et sécurité obligatoire
- Contexte : MVP local tagué `v0.4.0-mvp-local` ; ouverture du chantier comptes, back-office, panier, commande, paiement FedaPay, abonnement et observabilité ; aucun déploiement engagé.
- ADR-017 (périmètre transactionnel), ADR-018 (comptes et rôles), ADR-019 (FedaPay Marketplace, webhooks, remboursements), ADR-020 (plans, pilote gratuit), ADR-021 (audit, erreurs, back-office admin), ADR-022 (sécurité obligatoire par ticket).
- `docs/security-checklist.md`, gabarit de ticket avec section sécurité, skill `security-review`, spec `docs/specs/mvp-transactionnel.md` (issue #45), découpage en lots (lot 1 : #46 à #51, lot 2 : #52 à #56, lot 3 : #59 à #64, lot 4 : #72 à #76, lot 5 : #82 à #85).
- Scripts `check-secrets`, `check-security`, `check-ci` ; CI GitHub passée en déclenchement manuel (le gate est local) ; hook `pre-commit` avec scan de secrets.
- Vérifié le 2026-11-22 : `composer audit` sans avis, PHPUnit 65 tests, Vitest 49/49, 33 tests de garde. Aucun comportement applicatif modifié.

### Checklist d'architecture et de performance
- Règles opposables dans `AGENTS.md`, `ARCHITECTURE.md` §6 et `CODING_STANDARDS.md` §6 : `next/link`, prefetch mesuré (jamais complet sur `?fresh=1`), `next/image` avec `sizes`, `use client` limité, pas de fetch lourd dans un layout, mesure avant/après. Aucun changement de code.

### API locale, stalls 2-3 s supprimés (#44)
- Cause : démarrage par requête du serveur built-in PHP ; correctif : OPcache du serveur built-in (`php-opcache.ini`, `enable_cli=1`, `validate_timestamps=0`) ; contrepartie dev : `docker compose restart api` après modif PHP.
- Résultats : `/up` p95 108 à 143 ms (avant 1366 à 2617), `/api/v1/restaurants` p95 126 à 169 ms ; CTA `?fresh=1` 343, 339, 343 ms, test réactivé (Owner-decision 2026-11-05 plan §13, ADR-016). Le ticket navigation est clos.

### Navigation perf web, mesure instrumentée et budget CTA
- Diagnostic : le CTA « Trouver un resto » payait un RSC complet de 2 à 3 s (route liste `force-dynamic`, stalls de l'API locale) ; la fiche tenait en 114 à 130 ms.
- Correctif : `prefetch={true}` sur les deux CTA de l'en-tête ; matcher de prefetch exact par `pathname`, purge `cache:clear` unique en `beforeAll`, budgets nommés à 1500 ms strict ; specs migrées vers `api-bootstrap.ts` et `config.ts`.
- Résultats (6 runs de référence) : CTA 42 à 69 ms, fiche 157 à 924 ms, tous sous 1500 ms. Suite E2E 39 à 41 passés, 1 à 2 ignorés ; Vitest 49/49 ; `PERF_BUDGET=1` réservé au run isolé de `navigation.spec.ts`.
- Non couverts : expiration du prefetch à 5 min et clic pendant le prefetch.

### Garde-fous de revue et de critères d'acceptation
- `CODING_STANDARDS.md` : règles de revue bloquantes (critère déplacé, chiffres non traçables, URL API en dur, typecheck incomplet).
- Hook `commit-msg` : tout changement de seuil, budget ou timeout dans `apps/web/e2e` exige `Owner-decision: AAAA-MM-JJ plan|ADR` ; hook `pre-commit` `check-e2e-guardrails` ; `tsconfig.e2e.json` fait couvrir `e2e` par le typecheck.
- ADR-016 passe en Accepté le 2026-11-06 (698 mots, preuves renvoyées à `docs/perf/navigation-runs-2026-11-05.md`).

### Navigation interne en client (perf web)
- Constat 2026-11-04 : le CTA prenait 4252 ms et réexécutait 8,85 Mo de JavaScript (ancres natives, document rechargé) ; 14 liens internes sur 16 passent à `next/link`.
- Pagination : décision propriétaire 2026-11-05, les deux liens restent des ancres natives (vercel/next.js#83386).
- E2E `navigation.spec.ts` avec marqueur `window.__navMarker`, budget `PERF_BUDGET=1` (1500 ms strict, plan §13) ; helper `api-bootstrap.ts`.
- Résultat : navigation client prouvée (4 433 octets JavaScript pour le CTA, 3 337 pour la fiche, aucun document rechargé) ; cible 1500 ms tenue après #44.

### Intégration finale Next 15 (#43)
- Liste `/restaurants` : squelette de chargement aligné (CLS 0,175 vers 0), `id="tables"` retiré du squelette, trois premières photos en `priority` (LCP).
- `composer.lock` : patchs Symfony 7.4.22, `composer audit` à zéro avis ; documentation alignée (Next.js 15.5, React 19, Zod 4, next-intl 4, ADR-015) ; Next 16 hors périmètre.
- Vérifié : PHPUnit 65/65, Vitest 49/49, Playwright 38/38 ; Lighthouse accueil 93/100/100/100, liste 93-94, fiche 91, restaurateur 96/100/100/60 (SEO non bloquant, ADR-014).

### Non-régression comportementale Next 15 (#42)
- E2E ajoutés : une seule vue comptée par parcours liste vers fiche, un prefetch RSC ne compte aucune vue, fiche et liste restent `no-store` (HTML et RSC), en-têtes réels du lien magique et règle `NetworkOnly` dans `sw.js` ; helper `cache-contract.ts`.
- Playwright 37/37, Vitest 49/49, PHPUnit 65/65 ; aucun défaut de cache Next 15 à corriger, aucun code produit modifié.

### Audit vert et chaîne PWA (#41)
- zod 3.25.76 vers 4.6.7 (GHSA-mrhx-c7xc-m3w5, high) ; `z.record` adapté, `OpeningHoursSchema` seul record ; override `serialize-javascript` 7 (résout 7.1.4, compatible workbox).
- Règle `NetworkOnly` extraite dans `pwa-runtime-caching.mjs` et verrouillée par test ; `pnpm audit --prod --audit-level=high` code 0 ; Vitest 49/49.

### Tracking /click et fiabilité e2e (#39)
- Aucun bug produit : le test cliquait avant l'hydratation (`networkidle` ajouté), `next-pwa` désactivé en dev, quota 60/min purgé par `cache:clear` entre tests, API en 4 workers (`PHP_CLI_SERVER_WORKERS`, `--no-reload`). Playwright 31/31 en `next start`.

### Dette section D de la revue lot restaurateur (#38)
- Trait `MagicLinkAssertions`, enum `ReminderType`, découpage de `restaurateur-screen.tsx` en quatre composants, restauration de `menu_updated_at` en e2e ; `MenuAssembler::forPublic` conservé (verrou du contrat public).
- PHPUnit 65/65 (359 assertions), Vitest 44/44, spec e2e restaurateur 10/10.

### Revue lot restaurateur, solde (C1 à C3)
- `ResolvesRestaurant` ne renvoie que des restaurants actifs ; signature du lien web en source unique (`readSignatureQuery`), préfixe de langue dans `magic_link.web_locale` ; vocabulaire « restaurateur » aligné (GLOSSARY). PHPUnit 65/65.

### Corrections revue #36 (A1 à B4, décisions 2026-11-03)
- A1 : `throttleApi()` global sur `/api/v1/r/*` (60/min/IP, 429 `RATE_LIMITED`) ; A2 : restaurant désactivé en 404 sur les 3 routes restaurateur ; A3 : durée du lien figée à 30 jours (`config/magic_link.php`, option `--days` supprimée).
- B1 : ADR-014 (écrans à lien porteur en `noindex`, seuil Lighthouse 90 sur perf, accessibilité et bonnes pratiques) ; B2 : parcours clavier en e2e ; B3 : états d'erreur couverts ; B4 : plats triés par nom documenté.
- PHPUnit 64/64, Vitest 42/42, Playwright 30/30 ; Lighthouse restaurateur 97/100/100 (SEO 60 voulu).

### Finition lot restaurateur (#36)
- Verrouillage du lot #25 (#33 lecture signée, #34 écran, #35 lien dans les relances) : Playwright 27/27, PHPUnit 59/59, Vitest 42/42 ; Lighthouse restaurateur 93/100/100 (SEO 60 car `noindex`). Traductions anglaises renvoyées au #32.

### Écran restaurateur (#34)
- Page mobile-first `/fr/r/{slug}` ouverte par lien signé : deux totaux (vues, clics), confirmation du menu, bascule de disponibilité par plat (`role="switch"`), lien vers la fiche publique, états lien invalide ou expiré et échec réseau ; `noindex`, `no-referrer`, `no-store`. Playwright 26/26, Vitest 38/38.

### Accueil vivant, finition carnet de quartier (#30, #31)
- Carte vedette avec tampon de vérification (âge réel du menu, indépendant d'ADR-010) et ticket de menu ; preuve en 3 temps ; révélation CSS `animation-timeline: view()`, sans JavaScript ; `prefers-reduced-motion` respecté.
- Corrections mobile 360 px (`min-w-0`), cibles tactiles de 44 px, `scroll-mt-20`. Playwright 20/20, Vitest 35/35 ; Lighthouse accueil 95/100/100/100.

### Carte vedette, règle de saut et clé anglaise (#29)
- Règle du 2026-11-01 (option B) : jusqu'à trois tables fraîches essayées, la carte retient la première avec au moins un plat disponible ; `rankRestaurants` extrait ; Vitest ajouté (11 tests) ; clé `Home.cta_all` en anglais.

### Accueil vivant, carte vedette et compteur (#29)
- Accueil `force-dynamic` : compteur « X menus vérifiés cette semaine » lu sur `meta.total` de `fresh=1`, carte « À la une » choisie par coordonnées publiques, note puis ordre API ; dégradation honnête si l'API est indisponible. Playwright 14/14.

### Hygiène tirets et garde-fous de lot
- Purge de 508 tirets cadratins et demi-cadratins dans 56 fichiers ; `check:dashes`, hook `pre-push`, `check:lot` (arbre propre, branche poussée), règle de commits séparés par lot.

### Lot réparations MVP local (issue #20)
- Filtre « menus à jour » corrigé (`fresh` et `per_page` transmis, `per_page` borné à 1..24) ; cause API : `QueryBuilder::for($base, $request)` ; vrai 404 de fiche ; vues comptées une fois (`cache()` React, `cacheOnFrontEndNav: false`) ; liste isolée dans le groupe `(list)`.
- 5 scénarios E2E liste (clôture #7) et 3 de fiche ; garde-fou `scripts/check-no-dashes.mjs`.
- PHPUnit 33/33, Playwright 13/13 ; Lighthouse accueil 96/100/100/100, fiche 90/100/100/100.

### Suivi README et board MVP
- README remis à l'état réel (Phase 1 livrée en local, pas de commande ni paiement) ; board : #6 et #8 clôturées, #7 laissée ouverte (5 scénarios E2E manquants). Aucun code.

### Lot UI Maquis (direction choisie)
- Direction MAQUIS choisie parmi trois prototypes : palette sable, palmier, hibiscus, mangue ; Bricolage Grotesque et Source Sans 3 (`next/font`, `display: optional`).
- Accueil (hero photo, carte du soir), liste (cartes photo, jauge de fraîcheur), fiche (hero, menu par catégories) ; 12 photos de démo (`CREDITS.md`) ; icônes PWA ; `PRODUCT.md` dans `apps/web/`.
- E2E 5/5, PHPUnit 32/32 ; Lighthouse accueil 96/100/100/100, fiche 94/100/96/100, CLS 0.

### Lot UI visuelle Phase 1 et correctif CSS jamais chargé
- Le site s'affichait en HTML nu : `globals.css` n'était importé nulle part depuis T-021 ; garde-fou E2E (stylesheet et style calculé) puis import dans `[locale]/layout.tsx`. Ajout en-tête, pied de page, hero, `RestaurantVisual`, palette terracotta, JSON-LD. E2E 4/4.

### Suivi E2E clic tracking et CSRF
- Le test du clic téléphone a révélé un 419 en navigateur réel (CSRF stateful Sanctum sur `Origin: localhost:3000`) ; `api/v1/restaurants/*/click` et `api/v1/r/*` ajoutés en `except` CSRF (lien magique gardé par signature). E2E 2/2.

### Lot mini-stats Phase 2 (ADR-013)
- Colonnes `views_count` et `clicks_count` (migration additive) ; +1 vue dans `show` ; `POST /api/v1/restaurants/{slug}/click` (`target` phone|address, 422 `VALIDATION_FAILED`, 404 `RESTAURANT_NOT_FOUND`) ; `ContactLinks` côté web en fire-and-forget.
- TDD strict (5 tests rouges puis verts) ; PHPUnit 32/32 (126 assertions), E2E 2/2.

### Lot ADRs Phase 2 (011, 012, 013)
- ADR-011 modèle économique : abonnement restaurateur (ENUM `subscription_plan`), zéro commission, FedaPay live en production uniquement. ADR-012 : hors-scopes v1 (livraison, paiement client en production, admin complet, i18n `en`, app native, fidélité, multi-villes, WhatsApp). ADR-013 : compteurs dénormalisés, sans PII. Tous Accepté.

### Suivi jours négatifs dans le mail de relance
- Carbon 3 renvoie des diffs signés : « depuis -14 jours » corrigé par un diff calendaire (`startOfDay`) et `abs()`, aussi dans `freshness_days`. Tests 27/27.

### Lot fraîcheur Phase 2 (ADR-010)
- `restaurants.menu_updated_at` (nullable, indexé) ; `POST /api/v1/r/verify/{slug}` et `PATCH .../dishes/{dish}` (routes signées 30 jours, 422 `DISH_NOT_OWNED_BY_RESTAURANT`) ; `restaurant:link` ; `restaurants:remind-stale` (J+7 rappel, J+14 relance, quotidien à 08h) ; filtre `fresh=1` (7 jours) ; `FreshnessBadge` (vert jusqu'à 7 jours, orange 8 à 30).
- TDD strict (9 tests) ; PHPUnit 27/27, E2E 2/2.

### ADR-010 fraîcheur des menus et suivi TDD/SDD
- ADR-010 Accepté (~500 mots) ; `AGENTS.md` : TDD toujours et SDD = document du propriétaire (2026-10-03) ; ARCHITECTURE §5 complété.

### Purge post-1-Tests et lot 1-Tests
- Playwright 1.63.0 épinglé ; procédure E2E et Lighthouse documentée. Lot 1-Tests : parcours E2E 2/2 (Edge réel), Lighthouse mobile accueil 99/93/96/100, fiche 91/94/96/100 ; incidents : lancer depuis `apps/web`, serveurs zombies sur `:3000`.

### Lot 1-Web et lot 1-API (découverte)
- 1-API : modèles `Restaurant`, `Category`, `Dish` ; `GET /api/v1/restaurants` (`ST_DWithin`, tri KNN en mètres, filtres Spatie, `distance_m`), `GET /restaurants/{slug}` et `/menu` ; seeders 12 restaurants à Cotonou ; PHPUnit 17/17.
- 1-Web : package `@nudf/shared-types` (types et Zod), `api-client.ts`, accueil avec géoloc (query-only, ADR-002), liste, fiche, i18n fr ; Device Guard bloquant les binaires natifs (contournements documentés) ; PHPUnit 18/18.
- Décision 2026-10-02 : CI GitHub rangée (plus de runs automatiques ; `main` jamais touché).

### Lots 0-A à 0-E (phase 0, assainissement)
- 0-A : ADR-009 (gouvernance simplifiée, `AGENTS.md` point d'entrée unique, Issues comme source des tâches).
- 0-B : `package.json` racine, Turbo, API pure JSON (Vite supprimé), CI à 4 jobs ; `pnpm build` vert.
- 0-C : migrations exécutables, `geography(Point,4326)`, `jsonb`, `schema-v1.sql` supprimé ; 20/20 migrations, PHPUnit 5/5.
- 0-D : argon2id (ADR-007a), CORS, PHP 8.4 (ADR-008), Node 20 conservé (ADR-006), `verify: true` conservé.
- 0-D2 : `composer audit` à 0 avis, override `postcss ^8.5.23`, job CI `audit` non bloquant (décision 2026-10-01).
- 0-E : 9 labels, 3 milestones et 18 issues sur GitHub, `TASKS.md` supprimé ; incident d'accents corrompus corrigé via `gh api PATCH --input`.

### Phase 0 et 1 initiales (ADR, monorepo, bootstrap)
- Convergence `schema-v1.sql` vers les migrations Laravel (2026-08-13) : migrations source unique, 3 extensions PG dans la migration 000001, annexe archivée.
- T-021 bootstrap Next.js 14 (Tailwind, shadcn/ui, next-intl, next-pwa) ; T-019 monorepo Turborepo + pnpm, docker-compose Postgres/PostGIS, Redis, mailhog ; charte d'ingénierie adoptée.
- Acceptation de ADR-003 à ADR-007b le 2026-07-30 et licence propriétaire (tous droits réservés) ; annexes (`endpoints-v1.md`, `error-codes.md`, `owasp-mitigations-v1.md`) et tâches T-020 à T-040.
- Phase 1 brouillon : ADR-000b, ADR-000c, ADR-001 à ADR-007b (stack, données, API, monorepo, sécurité, RGPD de géolocalisation).
- Phase 0.2 : nom commercial `Nùdutin`, slug `nudf`, tâches T-008 à T-013 ; Phase 0 : bootstrap documentaire (README, ADR-000, `.ai/`).
- Versions : 0.1.0 (2026-07-26) à 0.5.2 (2026-08-13) ; dépôt initialisé en deux commits sur `main`, sans remote.

---

## [Non publié] : Ménage de la documentation

- `AGENTS.md` devient `CLAUDE.md`, raccourci : commandes, règles, pièges et méthode de session. L'état du chantier vit dans `docs/ETAT.md`.
- Suppression de `plan_test.md`, `analyse_russ_v1.md` et `TRASH.md` (historiques soldés, récupérables dans git). Le skill `security-review` passe dans `.claude/skills/`.
- CHANGELOG condensé : détail conservé pour les lots #72 à #85, résumé pour les lots antérieurs.
- `turbo.json` : `agentGuidance` désactivé pour que Turborepo ne recrée plus `AGENTS.md`.

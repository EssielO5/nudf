# Spec - MVP transactionnel Nùdutin

> Issue : https://github.com/EssielO5/nudf/issues/45
> Source : ADR-017 à ADR-022, `GLOSSARY.md`, recherche paiements du
> 2026-11-20 et décisions propriétaire des 2026-11-20 et 2026-11-22.
> Baseline : tag `v0.4.0-mvp-local`.
> Statut : prête pour découpage en tickets.
> Aucun déploiement, aucun merge sur `main`.

## Problem Statement

Aujourd'hui, un visiteur peut découvrir un restaurant à Cotonou, consulter son
menu et voir si le menu est frais. Il ne peut pas commander, payer ni suivre sa
commande. Le restaurateur ne peut pas gérer sa fiche, ses photos, ses plats,
ses prix ou ses horaires sans passer par l'équipe Nùdutin. Il ne peut pas
recevoir une commande, l'accepter, la refuser ou la marquer prête.

La plateforme n'a ni compte client, ni compte restaurateur, ni back-office, ni
panier, ni commande, ni paiement, ni abonnement. Elle n'a pas non plus de
journal d'audit exploitable, de suivi d'erreurs, de pages légales, de SEO
complet ni de pagination propre. Un restaurant qui veut travailler avec
Nùdutin dépend d'une opération manuelle, et un client ne peut pas transformer
sa découverte en repas.

Le problème est donc double : le client ne peut pas aller au bout de son
parcours, et le restaurateur ne peut pas être autonome. Sans ces deux
parcours, la plateforme ne peut pas être utilisée par de vrais utilisateurs,
même en pilote local.

## Solution

Le MVP transactionnel ajoute quatre parcours liés :

1. **Client** : compte optionnel, commande invité possible, panier
   mono-restaurant, checkout, paiement Mobile Money via FedaPay ou cash,
   confirmation, suivi et historique.
2. **Restaurateur** : inscription, validation admin, back-office complet de la
   fiche, des horaires, des photos, des catégories, des plats, des prix et de
   la disponibilité, réception et traitement des commandes, statistiques.
3. **Admin** : validation des restaurants, supervision des commandes et
   paiements, remboursements, journal d'audit, erreurs et plans.
4. **Socle** : SEO, pagination, index de base, événements d'analyse, 50
   restaurants et environ 850 plats de démonstration, pages légales avec
   champs à compléter, en-têtes de sécurité et gate de sécurité local.

La plateforme ne gère pas de flotte de livraison. Le client choisit le retrait
ou la livraison organisée par le restaurant. Nùdutin ne prend aucune commission
sur les commandes. Le pilote est gratuit. Le paiement en ligne reste en
sandbox FedaPay tant que le KYC live n'est pas validé, avec le cash comme
repli.

## User Stories

### Visiteur

1. En tant que visiteur, je veux explorer les restaurants sans créer de compte, afin de découvrir l'offre immédiatement.
2. En tant que visiteur, je veux utiliser ma position ou saisir un quartier, afin de voir les restaurants proches.
3. En tant que visiteur, je veux trier par distance, afin de choisir le restaurant le plus pratique.
4. En tant que visiteur, je veux filtrer par cuisine, prix et menu à jour, afin de trouver une option qui me correspond.
5. En tant que visiteur, je veux voir depuis quand un menu est vérifié, afin de juger de sa fiabilité.
6. En tant que visiteur, je veux ouvrir une fiche restaurant avec ses horaires, son contact et son menu, afin de décider si j'y vais.
7. En tant que visiteur, je veux partager une fiche sur WhatsApp, afin de proposer une adresse à mes proches.
8. En tant que visiteur, je veux des états de chargement, vide et erreur clairs, afin de ne pas rester bloqué.
9. En tant que visiteur, je veux une interface mobile rapide et accessible, afin de l'utiliser dans la rue.

### Client

10. En tant que client, je veux créer un compte avec mon email, afin de retrouver mes commandes.
11. En tant que client, je veux créer un compte avec mon téléphone, afin de ne pas dépendre d'un email.
12. En tant que client, je veux me connecter avec Google, afin d'aller plus vite.
13. En tant que client, je veux me déconnecter, afin de protéger mes données sur un appareil partagé.
14. En tant que client, je veux réinitialiser mon mot de passe, afin de retrouver mon compte.
15. En tant que client, je veux commander sans compte avec mon nom et mon téléphone, afin de ne pas être bloqué par une inscription.
16. En tant que client, je veux ajouter des plats d'un seul restaurant à mon panier, afin de préparer une commande cohérente.
17. En tant que client, je veux modifier les quantités et retirer un plat, afin de contrôler ma commande.
18. En tant que client, je veux voir le sous-total et le total avant de payer, afin de savoir ce que je vais dépenser.
19. En tant que client, je veux choisir le retrait sur place, afin de récupérer ma commande moi-même.
20. En tant que client, je veux choisir la livraison restaurant et saisir une adresse, afin de me faire livrer.
21. En tant que client, je veux ajouter une note à la commande, afin de préciser une préférence.
22. En tant que client, je veux payer avec MTN Mobile Money, afin d'utiliser mon moyen de paiement habituel.
23. En tant que client, je veux payer avec Moov Money, afin d'utiliser mon wallet.
24. En tant que client, je veux payer avec Celtiis Cash, afin d'utiliser mon wallet.
25. En tant que client, je veux payer par carte, afin de pouvoir régler autrement.
26. En tant que client, je veux payer en cash au retrait ou à la livraison, afin de commander même sans paiement en ligne.
27. En tant que client, je veux voir une confirmation avec une référence, afin de garder une trace.
28. En tant que client, je veux suivre le statut de ma commande, afin de savoir quand elle est acceptée, en préparation, prête ou terminée.
29. En tant que client, je veux annuler avant que le restaurant accepte, afin de changer d'avis sans frais.
30. En tant que client, je veux voir l'historique de mes commandes avec un compte, afin de retrouver une commande passée.
31. En tant que client invité, je veux retrouver ma commande avec ma référence et mon téléphone, afin de suivre sans compte.
32. En tant que client, je veux recevoir un email à chaque changement de statut, afin d'être informé sans rester sur la page.
33. En tant que client, je veux voir le statut d'un remboursement, afin de savoir où en est mon argent.
34. En tant que client, je veux lire la politique de remboursement avant de payer, afin de savoir à quoi m'attendre.

### Restaurateur

35. En tant que restaurateur, je veux créer un compte, afin de gérer mon restaurant.
36. En tant que restaurateur, je veux soumettre mon restaurant à validation, afin d'être publié après accord.
37. En tant que restaurateur, je veux voir que ma demande est en attente, afin de comprendre pourquoi je ne suis pas encore visible.
38. En tant que restaurateur, je veux me connecter avec mon email ou mon téléphone, afin d'accéder à mon espace.
39. En tant que restaurateur, je veux modifier le nom, la description, le téléphone, l'adresse et la cuisine, afin de garder ma fiche exacte.
40. En tant que restaurateur, je veux modifier mes horaires, afin que le client sache quand venir.
41. En tant que restaurateur, je veux ajouter et remplacer des photos, afin de montrer mon restaurant et mes plats.
42. En tant que restaurateur, je veux créer des catégories de menu, afin d'organiser mes plats.
43. En tant que restaurateur, je veux renommer, réordonner et supprimer une catégorie, afin de garder un menu clair.
44. En tant que restaurateur, je veux créer un plat avec nom, description, prix, ingrédients et allergènes, afin de le proposer.
45. En tant que restaurateur, je veux modifier un plat, afin de corriger un prix ou une description.
46. En tant que restaurateur, je veux supprimer un plat, afin de retirer une offre qui n'existe plus.
47. En tant que restaurateur, je veux activer ou désactiver un plat, afin de signaler une rupture sans supprimer la fiche.
48. En tant que restaurateur, je veux vérifier mon menu du jour en un geste, afin de garder le badge de fraîcheur à jour.
49. En tant que restaurateur, je veux recevoir une notification de nouvelle commande, afin de ne pas la manquer.
50. En tant que restaurateur, je veux accepter une commande, afin de confirmer que je peux la préparer.
51. En tant que restaurateur, je veux refuser une commande avec un motif, afin d'expliquer au client.
52. En tant que restaurateur, je veux marquer une commande en préparation, afin d'informer le client.
53. En tant que restaurateur, je veux marquer une commande prête, afin que le client vienne la chercher.
54. En tant que restaurateur, je veux marquer une commande terminée, afin de clôturer le suivi.
55. En tant que restaurateur, je veux voir le nom et le téléphone du client, afin de le joindre si besoin.
56. En tant que restaurateur, je veux consulter mes commandes passées, afin de suivre mon activité.
57. En tant que restaurateur, je veux voir mes statistiques de vues, clics, commandes et revenus, afin de comprendre ce qui marche.
58. En tant que restaurateur, je veux voir mon plan et mon statut d'abonnement, afin de savoir où j'en suis.
59. En tant que restaurateur, je veux recevoir les rappels de fraîcheur, afin de ne pas laisser mon menu vieillir.
60. En tant que restaurateur, je veux utiliser mon lien magique quotidien, afin de vérifier mon menu sans repasser par la connexion.
61. En tant que restaurateur, je veux que ma livraison reste gérée par moi, afin de ne pas dépendre d'une flotte Nùdutin.

### Admin

62. En tant qu'admin, je veux me connecter de façon sécurisée, afin de protéger la plateforme.
63. En tant qu'admin, je veux voir les restaurants en attente, afin de les traiter.
64. En tant qu'admin, je veux approuver un restaurant, afin de le publier.
65. En tant qu'admin, je veux refuser un restaurant avec un motif, afin de garder une trace.
66. En tant qu'admin, je veux suspendre un restaurant, afin de retirer une fiche problématique.
67. En tant qu'admin, je veux consulter les commandes, afin de comprendre un litige.
68. En tant qu'admin, je veux consulter les paiements, afin de vérifier une transaction.
69. En tant qu'admin, je veux traiter un remboursement, afin de rembourser un client hors MTN.
70. En tant qu'admin, je veux consulter le journal d'audit, afin de savoir qui a fait quoi.
71. En tant qu'admin, je veux consulter les erreurs, afin de diagnostiquer un incident.
72. En tant qu'admin, je veux gérer les plans, afin de préparer les offres futures.
73. En tant qu'admin, je veux voir les indicateurs clés, afin de suivre le pilote.

### Système et qualité

74. En tant que système, je veux vérifier la signature des webhooks, afin de refuser un appel frauduleux.
75. En tant que système, je veux dédupliquer les webhooks, afin de ne pas payer deux fois la même commande.
76. En tant que système, je veux recalculer les montants côté serveur, afin de ne pas faire confiance au client.
77. En tant que système, je veux journaliser chaque transition de commande, afin de pouvoir reconstituer un litige.
78. En tant que système, je veux limiter le débit des routes sensibles, afin de résister aux abus.
79. En tant que système, je veux des en-têtes de sécurité, afin de protéger les navigateurs.
80. En tant que système, je veux une pagination avec les bons liens, afin d'être propre pour les utilisateurs et les moteurs.
81. En tant que système, je veux un sitemap et un robots.txt, afin de contrôler l'indexation.
82. En tant que système, je veux des métadonnées et un JSON-LD honnêtes, afin d'éviter les faux avis.
83. En tant que système, je veux 50 restaurants et environ 850 plats de démonstration, afin de tester le volume réel.
84. En tant que système, je veux plusieurs modèles de menus et variantes de mise en page, afin de valider la richesse du catalogue.
85. En tant que système, je veux des événements d'analyse, afin de mesurer le parcours et l'activité des restaurants.
86. En tant que système, je veux des journaux d'erreurs consultables, afin de diagnostiquer sans Sentry payant.
87. En tant que système, je veux des pages légales avec des champs à compléter, afin de préparer l'ouverture publique.
88. En tant que système, je veux un audit cookies, afin de ne pas déposer de traceur non essentiel sans accord.
89. En tant que système, je veux un gate de sécurité local, afin que chaque ticket soit vérifié avant fusion.
90. En tant que système, je veux que les tests négatifs couvrent 401, 403, 404, 422 et 429, afin de prouver les contrôles.

## Implementation Decisions

### Modules

- **Comptes et accès** : inscription, connexion, Google OAuth, rôles, Policies, vérification email restaurateur, lien magique.
- **Restaurants et menus** : fiche, horaires, photos, catégories, plats, disponibilité, fraîcheur.
- **Commandes** : panier local, création de commande, machine à états, acceptation restaurant, annulation, historique.
- **Paiements** : interface `PaymentProvider`, adaptateur FedaPay, cash, webhooks, remboursements, réconciliation.
- **Abonnements** : plans configurables, abonnement gratuit, activation manuelle, future facturation.
- **Observabilité** : journal d'audit métier, journal d'erreurs, pages admin, purge.
- **Socle public** : SEO, pagination, sitemap, robots, métadonnées, JSON-LD, analytics.
- **Données de démonstration** : 50 restaurants, environ 850 plats, modèles de menus et variantes visuelles.

### Rôles et authentification

- Rôles : `client`, `restaurateur`, `admin`.
- Client : navigation sans compte, commande invité avec nom et téléphone, compte optionnel.
- Connexion client : email ou téléphone plus mot de passe, et Google OAuth. Apple et OTP SMS différés.
- Restaurateur : inscription libre, validation admin avant publication, vérification email, lien magique conservé.
- Admin : pas d'inscription publique, compte créé par seeder ou commande.
- Sessions Sanctum pour le web, tokens révocables pour les futurs clients mobiles, argon2id.
- Toute écriture est protégée par une Policy. L'isolation entre restaurants est obligatoire.

### Onboarding restaurateur

- Formulaire : nom du restaurant, responsable, téléphone, email, adresse, cuisine.
- RCCM et IFU optionnels pendant le pilote, obligatoires avant paiement live.
- Statuts : `pending`, `approved`, `rejected`, `suspended`.
- L'admin approuve ou refuse avec un motif. Un restaurant non approuvé n'est pas visible publiquement.
- Les photos passent par un stockage contrôlé, avec type MIME, taille et URL signée.

### Panier et commande

- Un panier ne contient que des plats d'un seul restaurant.
- Le panier vit côté client. La commande est créée au checkout.
- Une ligne de commande conserve un instantané du nom et du prix du plat.
- Le serveur recalcule le sous-total, les frais de livraison restaurant et le total.
- Modes : `pickup` et `restaurant_delivery`.
- Statuts de commande : `pending_payment`, `paid`, `accepted`, `preparing`, `ready`, `completed`, `cancelled`, `rejected`, `refunded`.
- Le restaurant accepte sous 10 minutes. Sans réponse, la commande est annulée et remboursée si elle était payée en ligne.
- Le client peut annuler avant acceptation. Après acceptation, il contacte le restaurant.
- Pas d'annulation partielle en v1.
- Chaque transition est journalisée dans `order_status_events` et `audit_events`.

### Paiement

- FedaPay Marketplace est le prestataire principal. Nùdutin encaisse et reverse.
- L'interface `PaymentProvider` isole FedaPay. Un faux provider sert aux tests.
- Moyens : MTN, Moov, Celtiis et carte via FedaPay, plus cash au retrait ou à la livraison.
- Frais FedaPay supportés par le restaurant et déduits du reversement. Aucune commission Nùdutin.
- Le paiement en ligne reste en sandbox tant que le KYC live n'est pas validé.
- Statuts de paiement : `pending`, `approved`, `declined`, `cancelled`, `expired`, `refunded`.
- Chaque paiement a une référence marchande unique et une contrainte en base.
- Les webhooks sont signés, dédupliqués, traités en asynchrone et vérifiés auprès de FedaPay.
- Les remboursements sont automatiques uniquement pour MTN. Les autres moyens passent par un admin, avec un délai annoncé de 3 à 10 jours ouvrés ou un avoir.
- Aucune donnée carte n'est stockée.

### Abonnement

- Table `plans` configurable : code, nom, prix en centimes, devise, période, limites, état.
- Plan `free` pendant le pilote, sans blocage de fonctionnalité.
- Statuts d'abonnement : `trialing`, `active`, `past_due`, `cancelled`, `expired`.
- Activation manuelle par admin au pilote. Facturation automatique plus tard, après le paiement live.
- Aucun prix ni nom d'offre payante n'est inventé dans le code.

### Modèle de données

- `users`, `restaurants`, `categories`, `dishes`.
- `orders`, `order_items`, `order_status_events`.
- `payments`, `payment_events`, `refunds`, `settlements`.
- `plans`, `subscriptions`.
- `audit_events`, `error_events`.
- Les migrations sont additives. Les montants sont en centimes. Les clés étrangères sont indexées.
- Les données de paiement brutes sont conservées en append-only et expurgées des secrets.

### Contrat API

- Public : liste, fiche, menu et clic restaurant, avec pagination et filtres existants.
- Authentification : inscription, connexion, déconnexion, mot de passe oublié, réinitialisation, Google, profil.
- Client : création de commande, lecture, suivi, annulation, historique, paiement et remboursement.
- Restaurateur : fiche, horaires, photos, catégories, plats, disponibilité, vérification, commandes, statistiques, abonnement.
- Admin : validation et suspension des restaurants, commandes, paiements, remboursements, audit, erreurs, plans.
- Webhook FedaPay : route signée, réponse rapide, traitement asynchrone.
- Lien magique : les routes signées existantes restent compatibles.

### SEO, pagination et analyse

- Pagination avec liens précédent et suivant, canonical et paramètres stables.
- Sitemap et robots.txt.
- Métadonnées et JSON-LD sans notes inventées.
- Événements d'analyse : vue de fiche, clic contact, ajout au panier, commande créée, paiement, changement de statut.
- Agrégats quotidiens pour les statistiques restaurateur.
- Les images utilisent les composants d'image existants, avec tailles explicites.

### Sécurité

- Chaque ticket applique `docs/security-checklist.md` et ADR-022.
- Tests négatifs obligatoires : 401, 403, 404, 422, 429, isolation entre restaurants, signature de webhook, rejeu, montant falsifié, lien magique expiré, upload interdit, XSS.
- En-têtes de sécurité : CSP, HSTS, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`.
- Rate limits : lectures publiques 300 par minute, écritures 60 par minute, authentification 10 par minute.
- Aucun secret, token ou donnée carte dans le code, les logs ou les fixtures.
- Audit obligatoire pour les commandes, paiements, remboursements, abonnements et actions admin.

## Testing Decisions

Un bon test vérifie un comportement externe observable, pas un détail
d'implémentation. Il décrit une règle métier, une transition, une erreur ou une
autorisation. Il ne teste pas un nom de méthode, une structure interne ou un
appel de framework.

### Seam principal

Les tests HTTP Feature de l'API sont le seam principal. Ils couvrent les
contrôleurs, les Form Requests, les Policies, les transitions, la base et les
événements d'audit. Toute règle métier passe par ce seam.

### Seams existants

- **Contrat partagé** : les schémas Zod de `packages/shared-types` sont testés
  avec Vitest. Ils garantissent que le web et l'API parlent le même contrat.
- **E2E Playwright** : trois parcours critiques seulement, client, restaurateur
  et admin. Les specs E2E existantes servent de prior art, avec le helper
  d'API partagé.

### Nouvelle frontière

- **`PaymentProvider`** : une interface avec un faux provider pour les tests
  Feature et un adaptateur FedaPay testé sur des payloads fixes. Aucun appel
  réseau réel dans le gate local. Le sandbox FedaPay reste un test manuel avant
  le live.

### Prior art

- Tests Feature existants pour les restaurants, le menu et le lien magique.
- Tests de contrat partagé pour les schémas de réponse.
- Specs E2E existantes pour l'accueil, la liste, la fiche et le restaurateur.
- Tests de garde pour les seuils, les tirets et les secrets.

### Ce qui est testé

- Comptes et rôles : inscription, connexion, Google, vérification, Policies.
- Restaurants et menus : CRUD, photos, disponibilité, fraîcheur.
- Commandes : panier, création, prix, statuts, acceptation, refus, annulation.
- Paiements : création, webhook, signature, idempotence, rejeu, remboursement.
- Abonnements : plans, activation, statut, absence de blocage au pilote.
- Admin : validation, suspension, remboursement, audit, erreurs.
- SEO et pagination : liens, canonical, sitemap, robots, JSON-LD.
- Sécurité : tests négatifs et isolation entre restaurants.
- Performance : nombre de requêtes et budget API existant.

### Ce qui n'est pas testé

- Les détails d'implémentation des contrôleurs.
- Les composants React isolés pour les règles métier.
- Les appels réseau réels à FedaPay dans le gate local.
- Les animations visuelles au niveau unitaire, elles seront vérifiées en E2E
  et à la revue design.

## Out of Scope

- Flotte de livraison, dispatch et suivi livreur.
- Commission sur les commandes.
- Application native, anglais, bot WhatsApp, multi-villes.
- Déploiement public, domaine, DNS, sauvegardes de production.
- Paiement live avant le KYC FedaPay.
- Back-office complet de la plateforme au-delà de la validation, des
  remboursements, des plans et des journaux.
- Avis clients, favoris, messagerie temps réel, fidélité.
- Facturation automatique des abonnements.
- Photos et contenus réels des restaurateurs.
- Validation juridique finale des pages légales.
- Stockage de données carte.

## Further Notes

### Contraintes

- Branche de travail : `russ_playground`.
- `main` reste intouchée.
- Aucun déploiement.
- Le tag `v0.4.0-mvp-local` reste la baseline.
- Chaque ticket contient une section sécurité, des tests négatifs et une revue
  sécurité dédiée.
- Le gate local est `pnpm check:ci`, avec `pnpm check:ci:full` pour l'API.
- La CI GitHub est manuelle, sans notification automatique.

### Découpage en lots

1. **Lot 1, socle et données** : SEO, pagination, index, analytics, 50
   restaurants, 850 plats, modèles de menus et variantes visuelles.
   - #46, SEO et pagination publics.
   - #47, base de données et budget de requêtes.
   - #48, analytics et agrégats.
   - #49, données de démonstration, 50 restaurants.
   - #50, variantes de menus et mises en page.
   - #51, hygiène et nettoyage du repo.
2. **Lot 2, confiance et exploitation** : pages légales avec placeholders,
   audit cookies, journal d'audit, journal d'erreurs, en-têtes de sécurité,
   révision du throttle.
   - #52, pages légales et audit cookies.
   - #53, en-têtes de sécurité.
   - #54, throttle API et SSR.
   - #55, journal d'audit métier.
   - #56, journal d'erreurs.
3. **Lot 3, restaurateur** : comptes, inscription, validation admin, fiche,
   horaires, photos, catégories, plats, disponibilité, vérification,
   statistiques.
   - #59, inscription et connexion restaurateur.
   - #60, onboarding restaurateur et validation admin.
   - #61, profil et horaires du restaurant.
   - #62, menu complet du restaurateur.
   - #63, photos du restaurant et des plats.
   - #64, tableau de bord et statistiques.
   La gestion des commandes restaurant est livrée avec le lot 4, car elle
   dépend de la création de commande côté client.
4. **Lot 4, client** : comptes, panier, checkout, retrait, livraison restaurant,
   suivi, historique, annulation, animations, gestion des commandes restaurant.
   - #72, panier et commande invité.
   - #73, cycle de commande restaurant et suivi client.
   - #74, compte client et historique.
   - #75, admin commandes en lecture.
   - #76, animations et finition du parcours.
   Google OAuth reste différé jusqu'à réception des credentials. Le paiement
   en ligne arrive avec le lot 5 ; le lot 4 livre le cash.
5. **Lot 5, paiement et abonnement** : FedaPay sandbox, cash, webhooks,
   remboursements, plans, abonnement gratuit, future facturation.
   - #82, paiement en ligne FedaPay sandbox.
   - #83, expiration, relance et suivi de paiement.
   - #84, remboursements et reversements.
   - #85, plans et abonnement gratuit.
   Le live FedaPay reste bloqué par le KYC et les credentials ; le sandbox
   utilise un faux provider dans les tests et un adaptateur FedaPay réel.
6. **Lot 6, déploiement** : preview, production, domaine, sauvegardes,
   monitoring. Hors périmètre immédiat.

### Dépendances

- Le lot 2 peut avancer en parallèle du lot 1.
- Le lot 3 dépend du lot 1 pour les données et les menus.
- Le lot 4 dépend du lot 3 pour les restaurants et les commandes.
- Le lot 5 dépend du lot 4 pour le checkout.
- Le lot 6 dépend de tous les autres.

### Décisions ouvertes

- Les noms et prix des plans payants seront décidés plus tard.
- Les fournisseurs OAuth et SMS seront choisis dans un ticket dédié.
- Le délai de remboursement hors MTN sera confirmé avec FedaPay.
- Le taux de frais FedaPay sera reconfirmé par écrit avant le live.
- L'hébergement sera tranché au lot 6, avec l'option Vercel et Render.

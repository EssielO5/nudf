```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-29
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : ticket #85, ADR-020, ADR-017, ADR-021, ADR-022
```

# ADR-033 - Plans configurables et abonnement gratuit du pilote

## Titre
**Les offres restaurateur vivent dans la table `plans`, tout restaurant du
pilote reçoit le plan `free` par défaut, un admin seul peut changer son plan,
et aucune facturation ni aucun blocage de fonctionnalité n'est activé.**

## Contexte
ADR-020 a décidé une table `plans` configurable et un pilote gratuit, mais la
base historique contient encore `subscriptions.plan`, un ENUM
`essentiel`, `pro`, `elite` que le domaine ne doit plus lire. Le tableau de
bord restaurateur affichait un plan gratuit codé en dur. Le ticket #85 livre
la source de vérité, l'assignation admin et le statut visible par le
restaurateur, sans inventer de prix ni de nom d'offre payante.

## Décision

### 1. Table `plans`
`plans` porte `code` (unique), `name`, `price` en centimes, `currency`,
`period`, `limits` (JSON), `is_active`, les horodatages et une suppression
logique. `period` vaut `none`, `month` ou `year`. `limits` reste informatif :
aucune limite n'est appliquée pendant le pilote. Les noms et prix des offres
payantes seront saisis en base quand le propriétaire les décidera. Aucun prix
ou nom d'offre payante n'est inventé dans le code.

### 2. Plan `free` système
Un plan `free` est le seul plan créé par le socle. Ses valeurs viennent de
`config/plans.php` et sont insérées par la migration de données, sans nom ni
prix en dur dans la migration. Le plan est idempotent : une base existante ne
le duplique pas et un admin peut modifier son nom en base sans être écrasé.
Les plans payants restent des données d'exploitation, pas des constantes.

### 3. Migration de `subscriptions`
La migration additive ajoute `plan_id` (clé étrangère indexée vers `plans`),
`status` (`trialing`, `active`, `past_due`, `cancelled`, `expired`), rend
`ends_at` facultatif et relaxe l'ancien ENUM `plan` en nullable. Les
abonnements existants sont rattachés au plan `free` et les restaurants du
pilote sans abonnement reçoivent un abonnement gratuit actif. Un index unique
partiel garantit un seul abonnement actif par restaurant. L'ancienne colonne
`plan` reste une trace historique : le domaine ne la lit plus.

### 4. Plan par défaut
Un restaurant sans ligne d'abonnement, ou dont le plan référencé n'existe plus,
reçoit le plan `free` à la lecture. Un abonnement existant conserve son statut :
un abonnement expiré reste affiché comme expiré, sans blocage de fonctionnalité.
L'onboarding crée l'abonnement gratuit dans la même transaction que la fiche. Le
tableau de bord et l'endpoint de statut renvoient donc toujours un plan et un
statut, même sans ligne d'abonnement.

### 5. Assignation admin
`GET /api/v1/admin/plans` liste les plans. `POST
/api/v1/admin/restaurants/{restaurant}/plan` assigne un plan à une fiche. La
requête ne porte qu'un code de plan : `price`, `currency` et `name` sont
interdits, et le serveur relit toujours le prix en base. Un plan inconnu ou
inactif répond `422 PLAN_NOT_FOUND` ou `422 PLAN_INACTIVE`. L'action est
réservée au rôle `admin` et à la Policy, puis journalisée en
`subscription_changed` avec le plan et le statut avant et après, jamais de
donnée de paiement.

### 6. Statut restaurateur
`GET /api/v1/restaurant/subscription` et `plan` dans les statistiques
renvoient le code, le nom, le prix, la devise, la période, le statut et
`billing: "none"`. Le restaurateur ne peut pas modifier son plan : la seule
route d'écriture est admin.

### 7. Pilote gratuit
Aucune fonctionnalité n'est conditionnée à un plan pendant le pilote. Les
limites de `plans` ne sont pas évaluées et aucune facturation automatique
n'existe : l'activation reste manuelle. Bloquer une fonctionnalité, activer
une facturation ou introduire une commission exigera un nouvel ADR.

## Conséquences
- **Positives** : noms et prix modifiables sans migration, plan gratuit
  visible par le restaurateur, assignation admin tracée, ancien ENUM ignoré,
  aucun blocage ni paiement dans le périmètre.
- **Négatives** : une colonne historique `plan` reste en base, la table
  `plans` exige une discipline d'exploitation pour les offres futures, et le
  pilote ne produit aucun revenu.
- **Permanentes** : l'ancien ENUM n'est plus la source de vérité ; toute
  facturation, tout blocage par plan ou tout changement de statut
  d'abonnement automatisé passe par un nouvel ADR.

## Alternatives rejetées
- *Garder l'ENUM `essentiel`, `pro`, `elite`* : rejeté, contraire à ADR-020 et
  impossible à renommer sans migration.
- *Créer le plan gratuit dans la migration avec un nom et un prix en dur* :
  rejeté, la migration lit la configuration et ne fige aucune offre.
- *Exiger une ligne `subscriptions` pour afficher un plan* : rejeté, une fiche
  sans abonnement doit rester utilisable et afficher le plan gratuit.
- *Bloquer les fonctions hors plan pendant le pilote* : rejeté, le pilote est
  gratuit et sans friction.
- *Accepter le prix ou la devise depuis le client* : rejeté, le prix vient
  toujours de la base.

## Notes
- Migrations : `2026_11_29_000012_create_plans_table` et
  `2026_11_29_000013_add_plan_reference_to_subscriptions_table`.
- Contrat : `docs/annexes/endpoints-v1.md`, codes :
  `docs/annexes/error-codes.md`, audit : `docs/annexes/audit-events.md`,
  quotas : `docs/annexes/rate-limits-v1.md`.
- Tests : `apps/api/tests/Feature/PlanSubscriptionTest.php`,
  `apps/web/src/lib/plan-contract.test.ts` et `apps/web/e2e/plans.spec.ts`.
  Les fixtures utilisent un plan de test clairement identifié, à prix nul ou
  symbolique : aucun nom ni prix d'offre commerciale n'est créé pour les tests.
- Le plan `free` est un défaut système, pas une offre commerciale. Son nom et
  son prix zéro viennent de la configuration, et les offres payantes restent
  des données saisies en base.

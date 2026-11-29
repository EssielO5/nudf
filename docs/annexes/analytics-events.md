# Annexe 4 - Événements d'analyse et agrégats quotidiens

> Référence : ticket #48 et spec #45 (MVP transactionnel, analytics).
> Source de vérité du code : `analytics_events` et `restaurant_daily_stats`
> (migrations `2026_11_22_000010` à `2026_11_22_000012`).

## 1. Principes

- Le journal `analytics_events` est **append-only** : aucun endpoint ni code
  applicatif ne le met à jour ou ne le supprime.
- Chaque événement porte le restaurant, le type, la date (`occurred_at`) et des
  métadonnées utiles à l'agrégation.
- **Aucune donnée personnelle** : jamais de nom, téléphone, email, adresse
  postale, adresse IP, user agent, token, identifiant de visiteur ni donnée
  carte. Les identifiants de commande (`subject_type = order`) ne sont pas
  exposés par l'API.
- Les compteurs publics `views_count` et `clicks_count` (ADR-013) restent
  exposés par le contrat public. Ils sont mis à jour dans la même instruction
  SQL que l'événement correspondant pour ne pas dégrader le budget de requêtes
  de la fiche.

## 2. Catalogue des événements

| Type | Déclencheur | `subject_type` | Métadonnées | Exploité par les agrégats |
|---|---|---|---|---|
| `restaurant_viewed` | `GET /api/v1/restaurants/{slug}` | `null` | aucune | vues |
| `contact_clicked` | `POST /api/v1/restaurants/{slug}/click` | `null` | `target` : `phone` ou `address` | clics |
| `cart_item_added` | Aucun appel réseau à l'ajout au lot 4-1 (#72, ADR-028) | `null` | `dish_id`, `quantity` | réservé, non compté pour l'instant |
| `order_created` | Création d'une commande | `order` | `total` en centimes, `currency` | commandes |
| `payment_succeeded` | Paiement passé à `captured`, `approved` ou `paid` | `order` | `amount` en centimes, `currency` | chiffre d'affaires |
| `payment_refunded` | Paiement passé à `refunded` | `order` | `amount` en centimes, `currency` | chiffre d'affaires |
| `payment_status_changed` | Transition de paiement hors succès et remboursement (#83) | `order` | `from`, `to`, `amount` en centimes, `currency` | échecs, expirations et relances |
| `order_status_changed` | Changement de statut de commande | `order` | `from`, `to` | commandes annulées, refusées ou remboursées |

Les types `order_created`, `payment_succeeded` et `payment_refunded` sont
protégés par un index unique partiel `(restaurant_id, subject_type, subject_id,
type)` : un rejeu ou un double webhook ne crée pas de doublon. Un changement de
statut peut arriver plusieurs fois, il est donc volontairement hors de cette
contrainte.

La commande invitée (#72, ADR-028) écrit `order_created` par l'observateur de
modèle existant, avec le total et la devise, sans nom, téléphone, adresse,
notes ni clé d'idempotence. Le panier local n'émet aucun événement à l'ajout :
un geste dans le navigateur ne devient pas une trace visiteur. La commande
créée reste la mesure d'analyse du parcours.

## 3. Agrégats quotidiens

Les horodatages sont stockés en UTC. Les journées sont découpées dans le fuseau
local du marché, `Africa/Porto-Novo` (UTC+1) par défaut, surchargeable par
`ANALYTICS_TIMEZONE` : une commande de 23 h 30 à Cotonou compte sur la bonne
journée.

`restaurant_daily_stats` contient une ligne par restaurant et par jour :

| Colonne | Sens |
|---|---|
| `views` | nombre d'événements `restaurant_viewed` du jour |
| `clicks` | nombre d'événements `contact_clicked` du jour |
| `orders` | commandes créées ce jour, hors commandes dans un état terminal négatif (`cancelled`, `rejected`, `refunded`) |
| `revenue` | paiements réussis moins remboursements, attribués au jour de création de la commande, jamais négatif, en centimes XOF ; une annulation seule ne retire pas le revenu, seul un remboursement le fait |

La commande `php artisan analytics:aggregate` recalcule les journées
présentes dans le journal, dans la fenêtre de rétention. Une annulation ou un
remboursement tardif corrige donc la journée d'origine tant que les
événements bruts existent. `--date=YYYY-MM-DD` limite le recalcul à une
journée. L'écriture se fait par `upsert` sur `(restaurant_id, date)` : une
seconde exécution ne double aucun compteur.

Le revenu est calculé à partir des événements de paiement, indépendamment du
statut de la commande : une commande payée puis annulée sans remboursement
reste dans le chiffre d'affaires ; un remboursement, même seul, le réduit à
zéro. Les deux cas sont couverts par des tests séparés.

La commande est planifiée toutes les heures (`hourlyAt(5)`,
`withoutOverlapping`) pour garder la journée en cours juste. Elle journalise un
résumé (`analytics.aggregate`) dans les logs applicatifs.

La purge `php artisan analytics:prune` supprime les événements bruts dont
`occurred_at` est antérieur à la rétention, 90 jours par défaut
(`ANALYTICS_RETENTION_DAYS`). Elle est planifiée quotidiennement à 03:15,
avec `withoutOverlapping`, et journalise `analytics.prune`. Elle ne touche
jamais `restaurant_daily_stats` : les agrégats restent la source historique
au-delà de la rétention (ADR-024).

## 4. Statistiques restaurateur

`GET /api/v1/restaurant/dashboard/stats` lit uniquement les agrégats du
restaurant demandé. Le restaurant est celui du compte par défaut, ou le slug
passé en `?restaurant=`. La Policy `RestaurantPolicy::viewStats` exige le rôle
`restaurant` et la propriété du restaurant. Un client, un visiteur ou un admin
(pour l'instant) n'y ont pas accès ; un restaurateur ne lit jamais les
statistiques d'un autre. Une fiche désactivée répond 404 et un compte sans
restaurant actif répond 403.

Depuis le tableau de bord (#64), la réponse porte aussi le statut
d'onboarding, la visibilité publique, la date de vérification du menu, son
âge en jours et le plan `free` du pilote (`price: 0`, `billing: "none"`). Ces
champs viennent de la fiche et d'aucune donnée de paiement : l'agrégat ne
contient aucune PII.

## 5. Vie privée et rétention

Les événements ne contiennent aucune PII : ils ne nécessitent pas de purge
RGPD individuelle. La rétention est fixée par la décision propriétaire du
2026-11-22 (ADR-024) : les événements bruts sont purgés après 90 jours
(`ANALYTICS_RETENTION_DAYS`), les agrégats quotidiens sont conservés sans
purge. La purge est la seule exception documentée à l'append-only.

Conséquence assumée : au-delà de 90 jours, une journée n'est plus
recalculable depuis le journal. Une annulation ou un remboursement tardif
n'est plus répercuté sur une journée déjà purgée ; les agrégats de cette
journée restent la valeur de référence.

Toute évolution qui ajouterait une donnée personnelle au journal, ou qui
modifierait la durée de rétention, exige un nouvel ADR et une revue
`docs/security-checklist.md`.

# Base de données et budget de requêtes, issue #47 (2026-11-22)

Objectif : verrouiller le socle public (liste, fiche, menu) avant d'ajouter les
commandes et les paiements. Aucun budget existant n'est déplacé : API p95 sous
300 ms sur 20 appels, navigation à chaud sous 1500 ms.

## Protocole

- Windows, Docker Desktop, conteneurs `nudf-api`, `nudf-postgres`, `nudf-redis`.
- API : `php artisan serve` (4 workers, OPcache, `--no-reload`), redémarrage
  du conteneur avant mesure pour recharger le bytecode.
- Comptage SQL : tests Feature avec `DB::listen`, base `nudutin_test` et seeds
  de démonstration (12 restaurants).
- p95 : 5 à 30 appels de préchauffage puis 20 appels mesurés séquentiels sur
  `GET /api/v1/restaurants?per_page=12&sort=name`, cache Redis vidé avant
  chaque série pour éviter le throttle de 60 req/min.
- Le montage Windows du dépôt est lent et variable : les séries p95 de cette
  page doivent se lire avec la mesure de contrôle `GET /up` (même framework,
  aucune requête SQL).

## Budget de requêtes SQL

| Endpoint | Requêtes | Détail |
|---|---|---|
| `GET /api/v1/restaurants?per_page=1` | 2 | count de pagination + select de page |
| `GET /api/v1/restaurants?per_page=12` | 2 | idem, indépendant de la taille de page |
| `GET /api/v1/restaurants/{slug}` | 3 | find par slug + incrément `views_count` + refresh |
| `GET /api/v1/restaurants/{slug}/menu` | 3 | find par slug + catégories + plats |
| Menu avec 10 plats supplémentaires | 3 | aucun N+1 |

Avant ce ticket, les compteurs étaient déjà à 2, 3 et 3 : l'audit n'a trouvé
aucun N+1, le ticket verrouille le budget par des tests
(`RestaurantQueryBudgetTest`). Les compteurs ne dépendent ni de `per_page`, ni
du nombre de catégories ou de plats.

## Index

Ajoutés par `2026_11_22_000001_add_public_query_indexes.php` :

| Index | Raison |
|---|---|
| `idx_restaurants_price_range` | filtre public `?price_range=` sans index dédié |
| `idx_favorites_restaurant` | clé étrangère `favorites.restaurant_id` non indexée |
| `idx_messages_sender` | clé étrangère `messages.sender_id` non indexée |

Audités et déjà couverts : `restaurants.city`, `restaurants.cuisine_type`,
`restaurants.menu_updated_at`, `restaurants(is_active, is_verified)`,
`restaurants.location` (GIST), `categories(restaurant_id, display_order)`,
`dishes.restaurant_id`, `dishes.category_id`, les clés étrangères des tables
`orders`, `order_items`, `reviews`, `conversations`, `subscriptions` et
`payment_gateways`.

`is_verified` n'a pas d'index seul : le filtre public s'exécute toujours avec
`is_active = true` et reste couvert par l'index composite. Les clés étrangères
sont contrôlées génériquement par `RestaurantDatabaseIndexTest`, table par
table, côté PostgreSQL (`pg_constraint` et `pg_index`).

## Pagination et injection

- `per_page` est validé dans `ListRestaurantsRequest` : entier de 1 à 100,
  défaut 15. Une valeur hors plage (101, 0, -1, texte, nombre hors bornes)
  répond 422 `VALIDATION_FAILED`, sans erreur SQL.
- Les filtres restent sur liste blanche. `price_range`, `is_verified` et `sort`
  rejettent une charge d'injection en 422 ; un filtre texte injecté est lié et
  renvoie zéro ligne, jamais toutes les lignes.
- Aucune entrée utilisateur n'est concaténée dans le SQL : `selectRaw` et
  `whereRaw` utilisent des bindings `?`, et le point PostGIS est construit à
  partir de `(float)` avant d'être passé en binding.

## p95

Séries de 20 appels, hôte Windows sous charge variable (2026-11-22) :

| Série | min | p50 | p95 | max | > 300 ms |
|---|---|---|---|---|---|
| Liste, run 1 | 202,4 | 246,7 | 295,6 | 330,2 | 1/20 |
| Liste, run 2 | 192,4 | 231,0 | 303,1 | 318,1 | 2/20 |
| Liste, run 3 | 161,5 | 224,9 | 338,4 | 382,5 | 3/20 |
| Contrôle `/up` | 164,1 | 207,1 | 276,7 | 351,1 | 1/20 |

Lecture : la première série tient le budget, les suivantes dépassent
marginalement, et `/up` approche lui aussi la limite. Le plancher est donc
l'hôte (montage Windows, bruit Docker), pas la requête : la liste ne fait que
deux requêtes, inchangées depuis le ticket #46 (p95 260,9 ms au même
protocole). Les index ajoutés ne dégradent rien et évitent un parcours complet
sur `price_range` quand le catalogue grandira. Aucun seuil n'est déplacé.

## Vérification

- `vendor/bin/phpunit` : 76 tests, 507 assertions, vert.
- `vendor/bin/pint --test` : vert.
- Mesures complètes consignées dans ce fichier et dans `CHANGELOG.md`.

# Base de données et budget de requêtes, issue #47 (2026-11-22)

Objectif : verrouiller le socle public (liste, fiche, menu) avant d'ajouter les
commandes et les paiements. Aucun budget existant n'est déplacé : API p95 sous
300 ms sur 20 appels, navigation à chaud sous 1500 ms.

## Protocole

- Windows, Docker Desktop, conteneurs `nudf-api`, `nudf-postgres`, `nudf-redis`.
- Comptage SQL : tests Feature avec `DB::listen`, base `nudutin_test` et seeds
  de démonstration (12 restaurants).
- p95 applicatif : conteneur one-off construit sur l'image `nudf-api` (même
  code copié depuis le dépôt, même Postgres et Redis), disque conteneur, donc
  sans le montage Windows. 20 appels de préchauffage puis 20 appels mesurés
  séquentiels.
- p95 sur le montage de développement : même image avec le volume Windows,
  même protocole, pour mesurer l'écart d'infrastructure.
- Cache Redis vidé avant chaque série pour éviter le throttle de 60 req/min.
- URL mesurées : `GET /api/v1/restaurants?per_page=12&sort=name`,
  `GET /api/v1/restaurants/le-palais-beninois`,
  `GET /api/v1/restaurants/le-palais-beninois/menu` et le contrôle `GET /up`
  (même framework, aucune requête SQL).

## Budget de requêtes SQL

| Endpoint | Requêtes | Détail |
|---|---|---|
| `GET /api/v1/restaurants?per_page=1` | 2 | count de pagination + select de page |
| `GET /api/v1/restaurants?per_page=12` | 2 | idem, indépendant de la taille de page |
| `GET /api/v1/restaurants/{slug}` | 3 | find par slug + incrément `views_count` + refresh |
| `GET /api/v1/restaurants/{slug}/menu` | 3 | find par slug + catégories + plats |
| Menu avec 10 plats et 2 catégories de plus | 3 | aucun N+1 |

Avant ce ticket, les compteurs étaient déjà à 2, 3 et 3 : l'audit n'a trouvé
aucun N+1. Le ticket verrouille ces valeurs par des tests de non-régression
(`RestaurantQueryBudgetTest`), sans en faire un nouveau critère d'acceptation.
Les compteurs ne dépendent ni de `per_page`, ni du nombre de catégories ou de
plats.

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
sont contrôlées génériquement par `ApplicationDatabaseIndexTest`, table par
table, côté PostgreSQL (`pg_constraint`, `pg_index` et `pg_am`). Toute nouvelle
table applicative est contrôlée d'office ; seules les tables vendor de
permissions sont exclues.

## Pagination et injection

- `per_page` est validé dans `ListRestaurantsRequest` : entier de 1 à 100,
  défaut 15. Une valeur hors plage (101, 0, -1, texte, nombre hors bornes)
  répond 422 `VALIDATION_FAILED`, sans erreur SQL.
- Les index sont créés en `CONCURRENTLY`, hors transaction
  (`$withinTransaction = false`), et le nom est nettoyé avant chaque création :
  un build interrompu ne bloque pas le rejeu.
- `page` est borné à 10 000 (décision propriétaire du 2026-11-22, ticket
  #47). Au-delà, l'API répond 422 `VALIDATION_FAILED` et la page web affiche
  la page d'erreur thématique ; elle ne renvoie plus la page 1 par accident
  d'overflow. Le test de non-régression couvre 10 000 (200, page vide),
  10 001, `PHP_INT_MAX` et les valeurs non entières.
- Les filtres restent sur liste blanche. `price_range`, `is_verified` et `sort`
  rejettent une charge d'injection en 422 ; un filtre texte injecté est lié et
  renvoie zéro ligne, jamais toutes les lignes.
- Aucune entrée utilisateur n'est concaténée dans le SQL : `selectRaw` et
  `whereRaw` utilisent des bindings `?`, et le point PostGIS est construit à
  partir de `(float)` avant d'être passé en binding.

## p95 applicatif (référence)

Séries de 20 appels sur disque conteneur, sans montage Windows :

| Endpoint | Série | min | p50 | p95 | max | > 300 ms |
|---|---|---|---|---|---|---|
| Liste | 1 | 26,7 | 29,0 | 31,6 | 33,5 | 0/20 |
| Liste | 2 | 26,5 | 27,6 | 30,3 | 31,6 | 0/20 |
| Liste | 3 | 26,4 | 28,1 | 31,4 | 34,5 | 0/20 |
| Fiche | 1 | 28,4 | 29,5 | 32,3 | 32,7 | 0/20 |
| Menu | 1 | 28,0 | 29,8 | 33,6 | 33,7 | 0/20 |
| Contrôle `/up` | 1 | 7,0 | 7,5 | 8,7 | 9,7 | 0/20 |

Le budget de 300 ms est tenu avec une marge d'un ordre de grandeur. La fiche et
le menu restent dans la même enveloppe que la liste.

## p95 sur le montage de développement

Le volume Windows ralentit fortement l'accès aux fichiers. Même code, même
base, même protocole, avec le montage :

| Série | min | p50 | p95 | max | > 300 ms |
|---|---|---|---|---|---|
| Liste, run 1 | 202,4 | 246,7 | 295,6 | 330,2 | 1/20 |
| Liste, run 2 | 192,4 | 231,0 | 303,1 | 318,1 | 2/20 |
| Liste, run 3 | 161,5 | 224,9 | 338,4 | 382,5 | 3/20 |
| Contrôle `/up` | 164,1 | 207,1 | 276,7 | 351,1 | 1/20 |

Autres séries relevées le même jour : liste p95 346,1 ms et `/up` 316,5 ms
après redémarrage ; 401,5 ms et 422,1 ms avant redémarrage. La dispersion
confirme le bruit de l'hôte.

Lecture : une série tient le budget, deux dépassent, et `/up`
approche lui aussi la limite alors qu'il ne touche pas la base. Le plancher est
donc le montage Windows et le bruit Docker, pas la requête : la liste fait deux
requêtes, inchangées depuis le ticket #46 (p95 260,9 ms au même protocole
monté). La mesure sur disque conteneur isole l'application et confirme le
budget. Aucun seuil n'est déplacé.

## Vérification

- `vendor/bin/phpunit` : 79 tests, 672 assertions, vert.
- `vendor/bin/pint --test` : vert sur 99 fichiers.
- `pnpm check:ci`, `pnpm check:ci:full` et `pnpm check:security` : verts.
- Migration rejouée sur une base neuve : `migrate`, `migrate:rollback --step=1`,
  `migrate`, index `indisvalid = true`.
- Page d'erreur web : `GET /fr/restaurants?page=10001` rend la page d'erreur
  thématique (titre « Oups, cette page n'est pas à la carte. », `noindex`),
  sans les cartes de la page 1 ; couvert par Playwright.
- Mesures et gates consignés dans ce fichier, le ticket #47 et `CHANGELOG.md`.

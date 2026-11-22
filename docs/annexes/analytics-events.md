# Annexe 4 - Evenements d'analyse et agregats quotidiens

> Reference : ticket #48 et spec #45 (MVP transactionnel, analytics).
> Source de verite du code : `analytics_events` et `restaurant_daily_stats`
> (migrations `2026_11_22_000010` et `2026_11_22_000011`).

## 1. Principes

- Le journal `analytics_events` est **append-only** : aucun endpoint ni code
  applicatif ne le met a jour ou ne le supprime.
- Chaque evenement porte le restaurant, le type, la date (`occurred_at`) et des
  metadonnees utiles a l'agregation.
- **Aucune donnee personnelle** : jamais de nom, telephone, email, adresse
  postale, adresse IP, user agent, token, identifiant de visiteur ni donnee
  carte. Les identifiants de commande (`subject_type = order`) ne sont pas
  exposes par l'API.
- Les compteurs publics `views_count` et `clicks_count` (ADR-013) restent
  exposes par le contrat public. Ils sont mis a jour dans la meme instruction
  SQL que l'evenement correspondant pour ne pas degrader le budget de requetes
  de la fiche.

## 2. Catalogue des evenements

| Type | Declencheur | `subject_type` | Metadonnees | Exploite par les agregats |
|---|---|---|---|---|
| `restaurant_viewed` | `GET /api/v1/restaurants/{slug}` | `null` | aucune | vues |
| `contact_clicked` | `POST /api/v1/restaurants/{slug}/click` | `null` | `target` : `phone` ou `address` | clics |
| `cart_item_added` | Panier client (lot 4) | `null` | `dish_id`, `quantity` | reserve, non compte pour l'instant |
| `order_created` | Creation d'une commande | `order` | `total` en centimes, `currency` | commandes |
| `payment_succeeded` | Paiement passe a `captured` ou `paid` | `order` | `amount` en centimes, `currency` | chiffre d'affaires |
| `payment_refunded` | Paiement passe a `refunded` | `order` | `amount` en centimes, `currency` | chiffre d'affaires |
| `order_status_changed` | Changement de statut de commande | `order` | `from`, `to` | commandes annulees, refusees ou remboursees |

Les types `order_created`, `payment_succeeded` et `payment_refunded` sont
proteges par un index unique partiel `(restaurant_id, subject_type, subject_id,
type)` : un rejeu ou un double webhook ne cree pas de doublon. Un changement de
statut peut arriver plusieurs fois, il est donc volontairement hors de cette
contrainte.

## 3. Agregats quotidiens

`restaurant_daily_stats` contient une ligne par restaurant et par jour :

| Colonne | Sens |
|---|---|
| `views` | nombre d'evenements `restaurant_viewed` du jour |
| `clicks` | nombre d'evenements `contact_clicked` du jour |
| `orders` | commandes creees ce jour, hors commandes dans un etat terminal negatif (`cancelled`, `rejected`, `refunded`) |
| `revenue` | paiements reussis moins remboursements, attribues au jour de creation de la commande, jamais negatif, en centimes XOF |

La commande `php artisan analytics:aggregate` recalcule toutes les journees
presentes dans le journal. Une annulation ou un remboursement tardif corrige
donc la journee d'origine. `--date=YYYY-MM-DD` limite le recalcul a une journee.
L'ecriture se fait par `upsert` sur `(restaurant_id, date)` : une seconde
execution ne double aucun compteur.

La commande est planifiee toutes les heures (`hourlyAt(5)`, `withoutOverlapping`)
pour garder la journee en cours juste. Elle journalise un resume
(`analytics.aggregate`) dans les logs applicatifs.

## 4. Statistiques restaurateur

`GET /api/v1/restaurant/dashboard/stats` lit uniquement les agregats du
restaurant demande. Le restaurant est celui du compte par defaut, ou le slug
passe en `?restaurant=`. La Policy `RestaurantPolicy::viewStats` exige le role
`restaurant` et la propriete du restaurant. Un client, un visiteur ou un admin
(pour l'instant) n'y ont pas acces ; un restaurateur ne lit jamais les
statistiques d'un autre.

## 5. Vie privee et retention

Les evenements ne contiennent aucune PII : ils peuvent etre conserves sans
purge RGPD individuelle. La duree de conservation et une eventuelle purge
d'historique seront fixees avec le journal d'audit (ADR-021, lot 2). Toute
evolution qui ajouterait une donnee personnelle au journal exige un nouvel ADR
et une revue `docs/security-checklist.md`.

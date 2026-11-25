```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-25
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : ticket #60, ADR-018, ADR-026
```

# ADR-027 - Statut d'onboarding des restaurants

## Titre
**`restaurants.onboarding_status` porte la validation admin ; seules les fiches `approved` et actives sont publiques.**

## Contexte
ADR-018 impose une validation admin avant publication d'un restaurant. Le
schéma initial ne connaissait que `is_active` et `is_verified` : le premier
désactive une fiche, le second affiche un badge de confiance. Aucun des deux
ne décrit le cycle d'une demande, et confondre validation et vérification
empêcherait de retirer une fiche problématique sans perdre son historique.

Le ticket #60 ouvre la soumission restaurateur et les décisions admin. Sans
règle unique, une fiche à moitié créée pourrait apparaître publiquement, ou un
refus ne laisserait aucune trace exploitable par le restaurateur.

## Décision
1. **Colonne unique** : `restaurants.onboarding_status`, de type ENUM
   PostgreSQL `restaurant_onboarding_status`, valeurs `pending`, `approved`,
   `rejected`, `suspended`, valeur par défaut `pending`.
2. **Reprise des données** : la migration additive passe toutes les fiches
   existantes en `approved`. Les nouvelles fiches démarrent en `pending`. Le
   jeu de démonstration (#49) est explicitement `approved`.
3. **Traçabilité de la décision** : `onboarding_reason` (motif du refus ou de
   la suspension, nullable), `onboarding_reviewed_at` (date de décision) et
   `onboarding_reviewed_by` (compte admin, clé étrangère indexée, `NULL` si le
   compte est supprimé). Le motif est visible par le restaurateur concerné.
4. **Visibilité publique** : toute route publique de découverte (liste,
   fiche, menu, clic, sitemap) exige `onboarding_status = approved` **et**
   `is_active = true`. Une fiche `pending`, `rejected` ou `suspended` répond
   `404 RESTAURANT_NOT_FOUND`, sans révéler son existence. Le lien magique
   signé reste accessible à son propriétaire pour une fiche active, même non
   approuvée : ce n'est pas une route publique.
5. **Transitions autorisées** :
   - `pending` vers `approved` ou `rejected` ;
   - `approved` vers `suspended` ;
   - `rejected` ou `suspended` vers `approved` (correction ou réactivation).
   Une fiche publiée qui doit être retirée est **suspendue**, jamais refusée :
   le refus ne concerne qu'une demande non encore approuvée. Toute autre
   décision répond `409 ONBOARDING_INVALID_TRANSITION` ; approuver une fiche
   déjà approuvée répond `409 ONBOARDING_ALREADY_APPROVED`. Une resoumission
   par le restaurateur après refus n'est pas ouverte par ce ticket : la
   correction passe par la fiche (ticket #61) puis une nouvelle décision admin.
6. **Un compte, une fiche** au lot 3 : la soumission est refusée en `409
   ONBOARDING_ALREADY_SUBMITTED` si le compte possède déjà un restaurant. Le
   modèle multi-restaurants reste possible plus tard, avec une route portant
   l'identifiant et sa Policy.
7. **Autorisation** : `RestaurantPolicy` porte `submitOnboarding`,
   `viewOnboarding`, `viewAnyOnboarding` et `reviewOnboarding`. Les routes
   admin restent derrière `role:admin` et `verified` ; une Policy seule ne
   remplace pas le middleware, et inversement.
8. **Audit** : `restaurant_onboarding_submitted`, `_approved`, `_rejected` et
   `_suspended` sont des types dédiés. Le payload garde le statut avant et
   après et la présence d'un motif ; le texte du motif reste sur la fiche et
   n'est pas recopié dans le journal, pour ne pas y introduire de PII.

## Conséquences
- **Positives** : un seul état de validation lisible en base et dans l'API,
  une disparition publique immédiate, une trace admin par décision, aucun
  IDOR sur la soumission (pas d'identifiant de restaurant dans l'URL).
- **Négatives** : deux colonnes voisines (`is_active` et `onboarding_status`)
  doivent rester distinctes dans les écrans et les tests. Une désactivation
  (`is_active = false`) et une suspension sont deux actions différentes.
- **Permanentes** : toute nouvelle valeur de statut, toute transition
  supplémentaire ou toute ouverture multi-restaurants passe par un nouvel ADR.

## Alternatives rejetées
- *Réutiliser `is_verified` comme validation* : le badge public et la
  validation admin ont des cycles différents ; les fusionner rendrait une
  suspension indistinguable d'une fiche jamais vérifiée.
- *Table `restaurant_onboarding` séparée* : un seul état courant et un motif
  ne justifient pas une jointure supplémentaire ; le journal d'audit garde
  l'historique complet des décisions.
- *Statut nullable* : une fiche sans statut serait un cas ambigu à chaque
  lecture ; `pending` explicite est plus sûr.
- *Filtre uniquement côté web* : l'API est la frontière de confiance ; le
  filtrer côté web laisserait une fiche non approuvée accessible par URL
  directe et par le sitemap.

## Notes
- Le contrat est décrit dans `docs/annexes/endpoints-v1.md` ;
  les codes dans `docs/annexes/error-codes.md` et les événements dans
  `docs/annexes/audit-events.md`.
- `GET /api/v1/restaurant/onboarding` renvoie `{ restaurant: null }` tant
  qu'aucune fiche n'existe : le web affiche le formulaire sans traiter un 404
  comme une erreur.
- La migration est additive et ne modifie aucune migration appliquée. L'index
  de la clé étrangère `onboarding_reviewed_by` est livré par une migration
  séparée, conformément au garde-fou d'index des clés étrangères.
- Les listes et menus publics peuvent être servis par le cache HTTP de 60 s
  (#54), et le sitemap est régénéré au plus toutes les 5 minutes. Une décision
  admin retire immédiatement la fiche du détail et du menu par slug (`404`),
  mais ces caches peuvent retarder sa disparition de la liste ou du sitemap.
  Une invalidation pilotée par la décision est hors périmètre de #60 et sera
  traitée avec le CDN du lot 6 ; le détail reste la source de vérité.

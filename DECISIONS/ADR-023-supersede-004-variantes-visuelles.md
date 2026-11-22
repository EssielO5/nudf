```
Version      : 1.0
Auteur       : Propriétaire (décision #45/#50), agent (intégration)
Date         : 2026-11-22
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : ticket #50, spec parente #45 (décision propriétaire 2026-11-22)
```

# ADR-023 - Variantes visuelles du catalogue (complète ADR-004)

## Titre
Deux champs de présentation additifs sur `restaurants` choisissent la mise en
page publique d'une fiche et de son menu.

## Contexte
ADR-004 fige le schéma des données et exige une nouvelle migration et un nouvel
ADR pour toute colonne ajoutée après acceptation. Le ticket #50 demande trois
variantes de fiche et trois variantes de menu pour que le catalogue de
démonstration ne ressemble pas à une liste unique, sans personnalisation par le
restaurateur, sans nouvelle police, sans nouveau token et sans dépendance
client lourde.

Le choix de mise en page est éditorial et propre à la démonstration. Il ne
change ni les plats, ni les prix, ni la fraîcheur, ni les filtres publics.

## Décision
1. **Deux colonnes** sur `restaurants`, ajoutées par migration additive :
   - `card_variant` : `standard`, `featured`, `compact` ;
   - `menu_variant` : `sections`, `columns`, `accordion`.
2. **Liste fermée en base** : chaque colonne est `NOT NULL` avec un défaut sûr
   (`standard`, `sections`) et une contrainte `CHECK`. Une valeur inconnue est
   refusée par PostgreSQL, pas seulement par l'application.
3. **Aucun index** : les variantes sont lues avec la fiche, jamais utilisées
   comme filtre ou tri. Ajouter un index serait une complexité sans besoin.
4. **Lecture publique** : les deux champs sont exposés par l'API publique et
   par les schémas Zod partagés. Ils n'ouvrent aucune écriture.
5. **Assignation déterministe** : `RestaurantSeeder` alterne les cartes et
   change de menu par blocs de trois fiches. Aucun tirage aléatoire.
6. **Pas de réglage restaurateur** : les champs ne sont pas dans `$fillable`.
   Le seed les écrit explicitement avec `forceFill`; une future écriture devra
   passer par une décision et une autorisation dédiées.
7. **Rendu serveur** : les variantes sont des composants serveur. Elles
   n'ajoutent ni JavaScript client, ni requête, ni image supplémentaire.

## Conséquences
- **Positives** : le catalogue de démonstration gagne trois compositions de
  fiche et trois lectures de menu sans modifier le contrat de contenu. Les
  valeurs restent contrôlées même en cas d'écriture directe en base.
- **Négatives** : deux champs de présentation vivent dans la table métier ; ils
  devront être ignorés par les exports métier et ne doivent jamais devenir un
  critère de recherche.
- **Permanentes** : ajouter une variante exige un nouvel ADR et une migration
  qui étend les contraintes `CHECK`. Retirer un défaut sûr exige le même
  chemin.

## Alternatives rejetées
- *Table dédiée aux variantes* : rejeté, deux champs scalaires ne justifient
  pas une jointure et un cycle de vie propre.
- *ENUM PostgreSQL* : rejeté pour ce lot, car ajouter une valeur demande alors
  une migration de type en plus de la contrainte. Le `CHECK` donne la même
  fermeture avec un coût d'exploitation plus faible.
- *JSON de présentation sur le restaurant* : rejeté, il rendrait les valeurs
  non contraintes et plus difficiles à valider côté API.
- *Choix par le restaurateur* : hors périmètre du ticket #50 ; il faudrait une
  Policy, une validation et une revue sécurité dédiées.

## Notes
- ADR-004 reste immuable ; cet ADR documente la seule extension de schéma du
  lot #50.
- Aucune donnée personnelle, aucun secret et aucun événement d'audit : les
  variantes sont du contenu public de présentation.

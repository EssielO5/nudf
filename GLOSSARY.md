# Nùdutin

Glossaire du contexte produit Nùdutin (Cotonou) : le vocabulaire que les specs,
le code et les échanges doivent employer de la même façon.

## Rôles

**Visiteur**:
Personne qui cherche un restaurant à Cotonou. Elle n'a pas de compte et sa
géolocalisation n'est jamais persistée.
_Avoid_: Client, utilisateur

**Restaurateur**:
Personne qui tient un restaurant et confirme son menu via un lien signé, sans
compte.
_Avoid_: Propriétaire, gérant, vendeur

## Périmètre

**MVP local**:
Parcours visiteur fonctionnel en local, avec données et photos de démonstration,
sans déploiement public ni écran restaurateur.
_Avoid_: MVP livré, MVP terminé

**MVP public**:
MVP local complété par de vraies photos, un déploiement public et une stack
sécurisée et à jour.
_Avoid_: MVP (seul), mise en prod

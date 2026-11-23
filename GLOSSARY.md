# Nùdutin

Glossaire du contexte produit Nùdutin (Cotonou) : le vocabulaire que les specs,
le code et les échanges doivent employer de la même façon.

## Rôles

**Visiteur**:
Personne qui explore les restaurants sans compte. Sa géolocalisation n'est
jamais persistée.
_Avoid_: Client, utilisateur

**Client**:
Personne qui passe une commande, avec ou sans compte. Un client invité donne
son nom et son téléphone au checkout. Un client avec compte peut retrouver son
historique et ses préférences.
_Avoid_: Acheteur, consommateur

**Restaurateur**:
Personne qui tient un restaurant, gère sa fiche et son menu depuis son compte,
et confirme le menu du jour via un lien signé.
_Avoid_: Propriétaire, gérant, vendeur

**Admin**:
Personne de l'équipe Nùdutin qui valide les restaurants, traite les
remboursements et consulte les journaux. Pas d'inscription publique.
_Avoid_: Super-admin, opérateur

## Catalogue

**Variante de fiche**:
Mise en page d'un restaurant dans la liste publique : `standard`, `featured`
(mise en avant) ou `compact`. Elle est assignée par le seeder de démonstration,
jamais choisie par le visiteur.
_Avoid_: Thème, gabarit

**Variante de menu**:
Mise en page du menu d'une fiche publique : `sections`, `columns` (deux
colonnes) ou `accordion`. Le contenu et l'ordre des plats ne changent pas.
_Avoid_: Modèle de menu, layout

## Commande

**Panier**:
Sélection de plats avant la commande. Un panier ne contient que des plats d'un
seul restaurant. Il vit sur l'appareil et n'est pas une commande.
_Avoid_: Commande, caddie

**Commande**:
Engagement d'achat créé au checkout, avec des lignes, un prix recalculé côté
serveur, un mode de retrait ou de livraison restaurant, un statut et un
paiement.
_Avoid_: Panier, ticket

**Commande invité**:
Commande passée sans compte, identifiée par une référence et un téléphone.
_Avoid_: Commande anonyme

**Retrait**:
Le client récupère la commande au restaurant. La plateforme ne gère pas de
livraison.
_Avoid_: Livraison

**Livraison restaurant**:
Livraison organisée par le restaurant lui-même. La plateforme ne fournit ni
flotte, ni dispatch, ni suivi livreur.
_Avoid_: Livraison Nùdutin

## Paiement

**Paiement**:
Règlement d'une commande, en ligne via un prestataire ou en cash au retrait ou
à la livraison. Un paiement a son propre statut, distinct de la commande.
_Avoid_: Transaction, encaissement

**Prestataire de paiement**:
Service qui encaisse pour Nùdutin. FedaPay est le prestataire principal.
_Avoid_: Banque, opérateur

**Frais de paiement**:
Coût prélevé par le prestataire, supporté par le restaurant et déduit du
reversement. Ce n'est pas une commission Nùdutin.
_Avoid_: Commission

**Remboursement**:
Retour d'argent au client après annulation, refus ou litige. Automatique
uniquement pour MTN via FedaPay, manuel pour les autres moyens.
_Avoid_: Rétrocession, annulation

**Reversement**:
Paiement du restaurant par Nùdutin après une commande encaissée. FedaPay règle
à 72 heures. Au pilote, le reversement est manuel et journalisé.
_Avoid_: Payout, virement

**Référence marchande**:
Identifiant unique d'une commande chez le prestataire. Elle empêche un double
débit et permet la réconciliation.
_Avoid_: ID de transaction

## Abonnement

**Plan**:
Offre configurable du restaurateur : code, nom, prix, période, limites. Les
plans vivent en base, pas dans un enum.
_Avoid_: Abonnement, formule

**Abonnement**:
Lien entre un restaurant et un plan, avec un statut et une période. Le pilote
est gratuit avec le plan `free`. La facturation automatique arrive plus tard.
_Avoid_: Plan, licence

## Observabilité

**Événement d'audit**:
Événement métier conservé 12 mois en append-only avec acteur, type, sujet,
avant, après, identifiant de requête, IP, user agent et date : commande,
paiement, remboursement, changement de statut, action admin. Il sert au
support, à la comptabilité et à la sécurité.
_Avoid_: Log, trace

**Erreur**:
Exception ou échec technique conservé pour le diagnostic, avec une rétention
plus courte que l'audit métier.
_Avoid_: Événement, audit

**Événement d'analyse**:
Trace append-only d'une action observée sur un restaurant : vue de fiche, clic
contact, ajout au panier, commande créée, paiement ou changement de statut.
Aucune donnée personnelle, adresse IP ni token.
_Avoid_: Log, événement d'audit

**Agrégat quotidien**:
Total par restaurant et par jour (vues, clics, commandes, chiffre d'affaires),
recalculable depuis les événements d'analyse. Il alimente les statistiques
privées du restaurateur.
_Avoid_: Statistique temps réel, KPI

## Périmètre

**MVP local**:
Parcours visiteur, fraîcheur et écran restaurateur fonctionnels en local, avec
données et photos de démonstration. Référence : tag `v0.4.0-mvp-local`.
_Avoid_: MVP livré, MVP terminé

**MVP transactionnel**:
MVP local complété par les comptes, le back-office restaurateur, le panier, la
commande, le paiement et le modèle d'abonnement. Aucun déploiement engagé.
_Avoid_: MVP public, v1

**MVP public**:
MVP transactionnel complété par le contenu réel, le déploiement, le cadre
légal et l'exploitation. Aucun engagement de date.
_Avoid_: Mise en prod

```
Version      : 1.0
Auteur       : Propriétaire (rédaction), Claude (miniMax-M3) (intégration)
Date         : 2026-07-26
Statut       : Accepté
Immuable     : Oui (cf. APC §15)
Source       : Brief propriétaire, 2026-07-26 — dernière position
```

# ADR-002 — Politique de gestion des données de localisation utilisateur

## Titre
**Adoption d'une politique privacy by design pour la géolocalisation utilisateur dans Nùdutin.**

## Contexte
Nùdutin utilise la géolocalisation pour permettre aux utilisateurs de découvrir les restaurants situés à proximité.

Fonctionnalités principales concernées :
- Recherche de restaurants autour de l'utilisateur.
- Calcul de distance.
- Tri par proximité.
- Amélioration de l'expérience de découverte.

La localisation constitue une **donnée personnelle** pouvant permettre d'identifier indirectement les habitudes ou déplacements d'un utilisateur.

Le projet adopte donc une approche **privacy by design**.

## Problème
Sans politique explicite, le risque d'accumulation non maîtrisée de données de localisation est élevé — tant sur le plan juridique (RGPD) que sur le plan de la confiance utilisateur.

## Options étudiées

| Option | Avantages | Inconvénients | Verdict |
|---|---|---|---|
| Géolocalisation persistée + analytics | Personnalisation forte, données précieuses | Surface juridique élevée, coût de conformité, méfiance utilisateur | Rejetée |
| Géolocalisation uniquement côté client (pas d'envoi serveur) | Aucun risque serveur | UX de découverte dégradée, calculs de distance lourds côté client | Rejetée |
| **Géolocalisation temporaire, traitée à la requête, jamais persistée** | Conformité RGPD simplifiée, privacy by design, confiance, architecture simple | Limite les fonctions avancées (livraison avec suivi, reco basée historique) | **Retenue** |

## Décision

Nùdutin appliquera les règles suivantes :

### 2.1 Autorisation explicite obligatoire
- L'application **DOIT** demander explicitement l'autorisation d'accéder à la localisation avant toute collecte.
- Exemple de message : « Nùdutin utilise votre position pour vous proposer les restaurants les plus proches de vous. Votre position n'est utilisée que pour améliorer votre expérience de recherche. »
- L'utilisateur doit pouvoir : accepter, refuser, modifier son choix ultérieurement.

### 2.2 Collecte minimale des données
- **Données autorisées :**
  - Latitude actuelle
  - Longitude actuelle
  - Date/heure temporaire de la requête
- **Données interdites par défaut :**
  - Historique complet des déplacements
  - Trajets utilisateur
  - Positions successives enregistrées
  - Profil comportemental basé sur la localisation

### 2.3 Absence d'historique permanent
- Nùdutin **NE CONSERVE PAS** l'historique des positions utilisateurs.
- La localisation est utilisée uniquement pour effectuer une recherche, calculer les restaurants proches, afficher les résultats.
- Après traitement : la position n'est pas enregistrée en base de données ; aucune table `user_locations` n'est créée dans le MVP ; aucune analyse comportementale n'est effectuée.

### 2.4 Traitement temporaire
```
Utilisateur ouvre Nùdutin
        ↓
Demande permission GPS
        ↓
Utilisateur accepte
        ↓
Latitude + Longitude récupérées
        ↓
Recherche PostGIS restaurants proches
        ↓
Résultats affichés
        ↓
Données de localisation supprimées
```

### 2.5 Refus de localisation
- L'utilisateur doit pouvoir utiliser Nùdutin sans autoriser la localisation.
- Alternatives proposées : recherche manuelle par ville, par quartier, par nom de restaurant.
- Exemple de message : « Nous ne pouvons pas accéder à votre position. Recherchez votre zone manuellement. »

### 2.6 Sécurité
- Les données de localisation :
  - ne doivent jamais être exposées publiquement ;
  - ne doivent jamais être incluses dans les logs applicatifs ;
  - ne doivent jamais être envoyées à des services tiers non nécessaires.

## Conséquences

### Techniques

**Base de données**
- Aucune des tables suivantes ne doit être créée dans le MVP :
  - `locations`
  - `user_positions`
  - `tracking_history`

**Backend (référencé à titre indicatif dans le brief, à confirmer via T-002 / ADR-003)**
- Endpoints géolocalisés pressentis : `GET /api/restaurants/nearby?lat=…&lng=…&radius=…`
- Traitement : recevoir la position, effectuer la requête géospatiale, retourner les restaurants, ne rien sauvegarder.

**Frontend (idem, indicatif)**
- API navigateur `navigator.geolocation.getCurrentPosition()` avec demande d'autorisation, gestion du refus, fallback recherche manuelle.

> ⚠️ **Limite d'interprétation (APC §10)** : les noms « Laravel » et « Next.js » apparaissent dans le brief comme exemples d'implémentation. **Ils ne constituent pas une décision de stack** — T-002 et ADR-003 restent ouverts.

**Politique de confidentialité**
- La politique de confidentialité doit expliquer clairement :
  - Données collectées : informations de compte, commandes, préférences, **localisation temporaire uniquement avec consentement**.
  - Utilisation : « vous proposer les restaurants situés autour de vous. »
  - Conservation : « Nùdutin ne conserve pas votre historique de déplacement. Votre position est utilisée uniquement pendant votre recherche et n'est pas stockée après traitement. »
  - Droits utilisateur : refus d'accès, retrait d'autorisation, suppression des données personnelles, contact responsable du traitement.

### Positives
- ✅ Réduction du risque juridique.
- ✅ Architecture plus simple.
- ✅ Moins de données sensibles à sécuriser.
- ✅ Meilleure confiance utilisateur.
- ✅ Conformité future facilitée.

### Négatives
- Certaines fonctionnalités futures nécessiteront une nouvelle décision (ADR) :
  - Livraison avec suivi GPS.
  - Recommandations basées sur historique.
  - Analyse des zones fréquentées.
  - Publicité géolocalisée.

## Alternatives rejetées
- *Géolocalisation persistée* — incompatible avec le privacy by design.
- *Géolocalisation entièrement côté client* — UX dégradée.

## Notes
- Cet ADR rend caduque le placeholder « Blocages juridiques » de T-013 (RGPD) : T-013 devient **DONE** (politique fixée).
- Cette politique s'applique au **MVP** ; toute évolution crée un nouvel ADR.
- La numérotation de cet ADR (002) prime sur l'ordre chronologique : c'est la **dernière position** assignée par le propriétaire qui détermine le numéro, conformément à l'arbitrage du 2026-07-26 (cf. ADR-000b).

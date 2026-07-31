```
Version      : 1.0
Auteur       : Claude (miniMax-M3)
Date         : 2026-07-26
Statut       : Accepté
Immuable     : Oui (cf. APC §15)
```

# ADR-001 — Cadrage produit Nùdutin *(renuméroté ADR-002 → ADR-001 le 2026-07-26, cf. ADR-000b)*

## Titre
**Adoption du nom commercial *Nùdutin*, du slug technique `nudf`, et du périmètre fonctionnel v1.**

## Contexte
Suite au bootstrap documentaire (ADR-000), le projet `nudf` était structurellement complet mais fonctionnellement vide. Le propriétaire a fourni, le 2026-07-26, une description fonctionnelle explicite qui constitue le premier cadrage produit du projet.

## Problème
Sans cadrage figé :
- Le nom et la promesse produit sont ambigus.
- La portée fonctionnelle reste indéterminée.
- Aucune décision technique (stack, modèle de données, API) ne peut être prise de manière informée.

## Options étudiées

| Option | Avantages | Inconvénients | Verdict |
|---|---|---|---|
| Conserver `nudf` comme nom unique | Simplicité | Aucun marqueur de marque, peu lisible utilisateur | Rejetée |
| Renommer entièrement le projet | Cohérence nom/technique | Coût de renommage, perte du slug existant | Rejetée |
| **Distinguer nom commercial `Nùdutin` et slug technique `nudf`** | Clarté produit + compatibilité machine | Deux identifiants à maintenir en cohérence | **Retenue** |

## Décision
1. **Nom commercial** : **Nùdutin** (avec accent grave sur le `u`). Utilisé dans tous les textes destinés aux utilisateurs.
2. **Slug technique** : **`nudf`** (ASCII, sans accent). Utilisé dans les chemins, identifiants, DNS, namespaces, etc.
3. **Périmètre fonctionnel v1** (cf. `PROJECT_CONTEXT.md` §2.2) :
   - **Utilisateurs** : découverte géolocalisée, consultation de menus à jour, comparaison, commande.
   - **Restaurateurs** : vitrine numérique, visibilité, analytics.
4. **Différenciateur clé** : *fraîcheur des menus* — engagement de mise à jour régulière, à concevoir en T-012.

## Conséquences

**Positives**
- Cadre de décision clair pour la stack technique (T-002).
- User stories décomposables (T-008).
- Identité produit et identité technique séparées — pas d'ambiguïté.

**Négatives**
- Nécessité de tenir la **carte de correspondance** Nùdutin ↔ nudf dans les futurs livrables (mailings, déploiements, branding).
- La géolocalisation utilisateur **engage une conformité RGPD** (T-013 ajouté, P0).

**Neutres**
- Le nom `Nùdutin` peut être interprété phonétiquement comme un clin d'œil au provençal/occitan, mais ce n'est pas une hypothèse retenue ; tout cadrage linguistique ultérieur créerait un ADR dédié.

## Alternatives rejetées
- *Projet mobile natif uniquement* — non imposé par le propriétaire ; à arbitrer en T-002.
- *Livraison sans fonctionnalité de commande* — trop réducteur par rapport à la vision.

## Notes
- Cet ADR rend T-001 caduque (DONE).
- Aucun code n'a été écrit.
- T-013 (RGPD) est créé en P0 — la géolocalisation est un déclencheur juridique.

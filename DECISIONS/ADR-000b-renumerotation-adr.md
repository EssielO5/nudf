```
Version      : 1.0
Auteur       : Claude (miniMax-M3)
Date         : 2026-07-26
Statut       : Accepté
Immuable     : Oui (cf. APC §15)
```

# ADR-000b — Renumérotation des ADR

## Titre
**Renumérotation des ADR pour faire place à ADR-002 (RGPD géolocalisation).**

## Contexte
Le 2026-07-26, le propriétaire a fourni un document intitulé « ADR-002 — Politique de gestion des données de localisation utilisateur » et a explicitement demandé son **utilisation en dernière position**. or un `ADR-002` (cadrage produit Nùdutin) existait déjà.

Pour respecter APC §15 (ADR numérotés séquentiellement, jamais deux ADR pour un même numéro), une renumérotation a été appliquée le 2026-07-26.

## Décision

| Ancien nom | Nouveau nom | Raison |
|---|---|---|
| `ADR-001-stack-technique.md` | `ADR-003-stack-technique.md` | Libère le numéro 002 |
| `ADR-002-nudf-cadrage.md` | `ADR-001-nudf-cadrage.md` | Remonte au numéro 001 (cadrage produit est le prérequis logique) |
| *(nouveau)* | `ADR-002-rgpd-geolocalisation.md` | Politique RGPD, fournie par le propriétaire |

**Notes :**
- Les **fichiers** sont renommés.
- Les **titres internes** des ADR déjà Acceptés ne sont pas modifiés sur le fond (APC §15 — immuabilité du contenu décisionnel) ; seul le **numéro** dans le titre est mis à jour, avec une mention de renumérotation.
- L'ADR-003 (stack technique) reste en **BROUILLON** — son contenu est libre d'évoluer.

## Conséquences
- **Positives** : numérotation séquentielle restaurée,ADR-002 conforme au choix propriétaire.
- **Négatives** : les liens internes vers `ADR-001-*` et `ADR-002-*` qui existaient avant la renumérotation deviennent invalides. **Mitigation** : mise à jour immédiate de toutes les références dans `PROJECT_CONTEXT.md`, `ARCHITECTURE.md`, `TASKS.md`, `HANDOVER.md`, `SESSION_LOG.md`, `CHANGELOG.md`.
- **Permanentes** : cette renumérotation est elle-même un ADR, donc immuable. Toute future collision créera un nouvel ADR de gouvernance.

## Alternatives rejetées
- *Refuser la renumérotation et forcer ADR-003* — incompatible avec la volonté explicite du propriétaire.
- *Deux ADR-002 distincts* — viole APC §15.
- *Modifier le contenu de l'ADR-002 Accepté* — viole APC §15.

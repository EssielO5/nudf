```
Version      : 0.1
Auteur       : Claude (miniMax-M3)
Date         : 2026-07-30
Compatibilité: AICP 1.x · APC 1.x
Statut       : Documenté en phase Bootstrap
```

# Divergences locales vs ADR

> Ce fichier **documente les écarts** entre l'environnement local d'un développeur et les versions imposées par les ADR.
> Il **ne modifie aucun ADR Accepté**. Il sert de traçabilité pour les revues.

---

## Divergence 1 — Node.js

| Champ | Valeur |
|---|---|
| **Date** | 2026-07-30 (session #6 — T-019) |
| **Environnement** | Windows 11 Pro, Node.js **v22.14.0** |
| **ADR de référence** | ADR-006 §7 (Node 20 LTS) |
| **Écart** | +2 versions mineures (Node 22) |
| **Risque** | Faible — Next.js 14 supporte officiellement Node 18.17+, 20 LTS, et 22 LTS. |
| **Mitigation** | `.nvmrc` épingle **20 LTS** comme exigence CI/CD ; tout développeur peut surcharger localement. |
| **Statut** | ⚠️ Divergence acceptée et documentée. La CI Render+Vercel imposera Node 20 LTS sans surcharge possible. |

## Divergence 2 — PHP

| Champ | Valeur |
|---|---|
| **Date** | 2026-07-30 (session #6 — T-019) |
| **Environnement** | Windows 11 Pro, PHP **8.4.10** |
| **ADR de référence** | ADR-003 §Backend (Laravel 12 + PHP 8.3) |
| **Écart** | +1 version mineure (PHP 8.4) |
| **Risque** | Faible — Laravel 12 supporte officiellement PHP 8.3 (minimum) ; PHP 8.4 est annoncé compatible via Composer platform check. |
| **Mitigation** | `.php-version` épingle **8.3** comme exigence CI/CD. |
| **Statut** | ⚠️ Divergence acceptée et documentée. La CI Render imposera PHP 8.3 sans surcharge possible. |

## Divergence 3 — Identité Git locale

| Champ | Valeur |
|---|---|
| **Date** | 2026-07-30 (session #6 — T-019) |
| **Environnement** | `Essiel NOUDAYI <essielnoudayi229@gmail.com>` |
| **ADR de référence** | ADR-007 §9 (audit log sur actions admin) — indirect |
| **Écart** | Email personnel (`@gmail.com`) et non `@nudutin.com` |
| **Risque** | Moyen — l'audit log peut être référencé à un email non professionnel. |
| **Mitigation** | (1) À terme, configurer `git config user.email "essiel@nudutin.com"` quand la boîte mail professionnelle sera active. (2) Tous les commits locaux restent internes au dépôt privé ; aucun email personnel n'est exposé publiquement (le remote GitHub n'est pas encore configuré). |
| **Statut** | ⚠️ Divergence acceptée temporairement. À corriger dès que `contact@nudutin.com` aura son alias développeur. |

---

## Convention d'ajout

Toute nouvelle divergence locale suit ce format (1 entrée par écart) :
- **Date** d'observation
- **Environnement** précis (OS, version)
- **ADR** violé
- **Risque** évalué
- **Mitigation** prévue
- **Statut** (acceptée / à corriger / rejetée)

Ce fichier **ne remplace pas un ADR**. Toute correction durable d'une divergence = nouvel ADR ou amendement formel.
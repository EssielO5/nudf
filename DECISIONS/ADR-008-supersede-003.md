```
Version      : 1.0
Auteur       : Propriétaire (décision), Joker (intégration)
Date         : 2026-08-13
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : Décision propriétaire — ajustement runtime backend
Supersède    : ADR-003 (section Backend — version PHP uniquement)
Promotion    : BROUILLON (2026-08-13) → Accepté (2026-08-13)
```

# ADR-008 — Passage de PHP 8.3 à PHP 8.4 pour `apps/api`

## Titre
**Mise à jour de la version PHP cible du backend Laravel, de 8.3 vers 8.4.**

## Contexte
ADR-003 fixait la stack technique du projet, dont **Laravel 12 sur PHP 8.3**. Lors du bootstrap technique (T-022 à T-025), un conflit de résolution Composer a révélé que plusieurs dépendances verrouillées dans `composer.lock` (`spatie/laravel-activitylog`, `symfony/clock`, `symfony/css-selector`, `symfony/event-dispatcher`, `symfony/string`, `symfony/translation`, `symfony/yaml`, `nesbot/carbon`) exigent PHP ^8.4.

L'environnement de développement local tourne déjà en PHP 8.4.10, créant une divergence avec la cible 8.3 imposée par ADR-003 et le `Dockerfile`.

Deux options ont été évaluées : forcer l'environnement de développement et de build vers 8.3 (via un lock file régénéré en conteneur PHP 8.3), ou aligner l'ensemble du projet sur PHP 8.4.

Vérification effectuée avant décision :
- **Render** : le déploiement se fait via Docker (Dockerfile custom), donc Render n'impose aucune version PHP — la version est entièrement déterminée par l'image de base choisie dans le Dockerfile.
- **Laravel 12** : supporte officiellement PHP 8.2, 8.3 et 8.4.
- Point de vigilance identifié : les versions récentes de Laravel 13 (hors périmètre actuel) tirent des composants Symfony 8 qui exigeront PHP 8.4 de façon obligatoire — un passage à 8.4 dès maintenant anticipe cette contrainte future.

## Décision
Le backend `apps/api` cible désormais **PHP 8.4** (au lieu de 8.3) pour :
- L'image de base du `Dockerfile` (`php:8.4-cli` ou variante équivalente)
- L'environnement de développement local
- Le fichier `apps/api/.php-version`
- La résolution `composer.lock` (aucune régénération forcée en conteneur 8.3 n'est plus nécessaire)

Tous les autres éléments de la stack définis dans ADR-003 (Laravel 12, PostgreSQL 16 + PostGIS, Redis, infrastructure Render/Vercel/Cloudinary, etc.) restent inchangés.

## Conséquences
- **Positives** : élimine la divergence entre l'environnement local (8.4) et la cible de build (8.3) ; supprime le besoin de contournement Docker pour régénérer `composer.lock` ; anticipe la contrainte Symfony 8 / Laravel 13 mentionnée ci-dessus.
- **Négatives** : nécessite de vérifier que toutes les extensions PHP compilées manuellement (ex. `zip`) restent buildables sous l'image 8.4 ; toute image Docker ou script CI référençant explicitement `php:8.3` doit être mise à jour.
- **Permanentes** : toute évolution future de la version PHP crée un nouvel `ADR-XXX-supersede-008`.

## Alternatives rejetées
- *Régénérer `composer.lock` en environnement PHP 8.3 via conteneur Docker éphémère* — techniquement viable, mais maintient une friction récurrente (toute future mise à jour de dépendance devrait repasser par ce contournement) sans bénéfice, puisque 8.4 est officiellement supporté par Laravel 12 et non contraint côté Render.

## Notes
- Ce document ne modifie pas ADR-003 lui-même (immuable) ; il le complète et prévaut sur sa section "Backend — version PHP" pour toute référence future.
- Actions techniques associées : mise à jour du `Dockerfile`, création/mise à jour de `apps/api/.php-version`, vérification du build Docker complet après changement d'image de base.

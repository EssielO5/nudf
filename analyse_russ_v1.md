# Analyse Nùdutin v1 - Audit Russ

> Auteur : Russ (+ agent). Date : 2026-09-30.
> Statut : archivé depuis le 2026-11-22. Le §1 est soldé (corrections livrées des
> lots 0-B à 0-D, suivi désormais dans GitHub Issues) ; ce document reste une
> pièce historique et ne décrit pas l'état courant du dépôt.
> Portée : ce document ne DÉCRIT PAS le projet (voir `README.md`, `ARCHITECTURE.md`,
> `DECISIONS/`). Il regroupe les **incohérences vérifiées**, les **décisions actées**,
> les **enseignements issus de recherches externes**, la **veille** et les
> **directives** qui en découlent. Plan d'exécution : `plan_test.md`.

---

## §1 - Incohérences et bugs vérifiés (avec preuves)

> Les noms de fichiers et les états ci-dessous reflètent l'audit du 2026-09-30.
> Certains fichiers cités ont été supprimés ou renommés depuis ; le §1 est
> soldé et conservé comme preuve historique.

### A. Bloquants / cassants

1. **Pas de `package.json` racine, `turbo` absent partout.**
   `turbo.json` existe, mais aucune dépendance `turbo` dans `pnpm-lock.yaml` ni
   aucun `package.json`. Le job CI `pnpm turbo run build` ne peut pas fonctionner ;
   la CI n'a vraisemblablement jamais passé.
   → Correction : créer `package.json` racine (`turbo` en devDependency) - cf. `plan_test.md` §0.6.

2. **README : `pnpm --filter api run dev` est faux.**
   `apps/api` est du PHP. Son `package.json` est un reliquat du squelette Laravel
   (Vite + Tailwind 4 + axios), contraire à « API pure, aucun rendu Blade » (ADR-003).
   De plus il n'a pas de champ `name`, donc le filtre pnpm est fragile.
   → Correction : supprimer le package et ses dépendances front (cf. `plan_test.md` §0.6).

3. **`pnpm-workspace.yaml` contient un champ inventé `allowBuilds:`** avec des valeurs
   placeholder commitées (`set this to true or false`).
   → Correction : supprimer, utiliser `onlyBuiltDependencies` si besoin (cf. §0.6).

### B. Schéma de données / sécurité

4. **`geometry` au lieu de `geography`.**
   ADR-004 et `docs/annexes/schema-v1.sql:120` imposent `geography(Point,4326)`.
   La migration `apps/api/database/migrations/2026_08_11_000002_create_restaurants_table.php`
   utilise `AddGeometryColumn(...)` qui crée `geometry(Point,4326)` :
   les distances `ST_DWithin` seraient en degrés si le point n'est pas casté -
   bug silencieux garanti sur la recherche de proximité.
   → Correction : colonne `geography` + index GiST, seeder en `ST_GeogFromText` (cf. §0.7).

5. **Argon2id exigé (ADR-007a) mais absent.**
   Pas de `config/hashing.php`, pas de `HASH_DRIVER` ; `UserSeeder` utilise
   `Hash::make()` donc bcrypt par défaut.
   → Correction : `config/hashing.php` + `HASH_DRIVER=argon2id` (cf. §0.8).

6. **`config/cors.php` manquant.**
   `apps/api/bootstrap/app.php:37` dit que les origines sont définies dans
   `config/cors.php` (lu depuis `CORS_ALLOWED_ORIGINS`), mais le fichier n'existe pas :
   la variable est ignorée, CORS retombe sur les défauts.
   → Correction : créer le fichier ou retirer la variable et le commentaire (cf. §0.8).

7. **Versions PHP non alignées.**
   ADR-008 impose PHP 8.4 ; `.php-version` racine vaut encore `8.3`,
   `apps/api/.php-version` n'existe pas, `composer.json` exige `^8.2` et déclare
   `"license": "MIT"`, `"name": "laravel/laravel"` pour un projet propriétaire.
   → Correction : aligner 8.4 partout + `name: nudutin/api`, `license: proprietary` (cf. §0.8).

8. **Double source de vérité des abonnements.**
   `restaurants.subscription_plan` (migration) + `subscriptions.plan` (table dédiée,
   seule prévue par ADR-004).
   → Correction : supprimer la colonne redondante, la donnée vit en `subscriptions` (cf. §0.7).

### C. Documentation / statuts (doc drift)

9. **`TASKS.md`** : T-018 dupliqué (une fois BACKLOG `TASKS.md:194`, une fois DONE `:201`) ;
   T-005 encore BACKLOG alors que T-019 l'a réalisé ; T-009/010/011 BLOCKED alors que
   T-014 a livré données et API ; T-022..T-024 committés (`d7f33c0`) mais encore BACKLOG ;
   T-020 marqué BACKLOG dans la strate A mais DONE dans le tableau final.

10. **`PROJECT_STATUS.md`** : « Code applicatif : Aucun » (`PROJECT_STATUS.md:23`) alors que
    Laravel, Next, migrations et seeders existent ; version `0.4.3` en en-tête vs
    `0.4.2` dans le résumé ; « en attente de T-020 » alors que T-020 est clos.

11. **`README.md`** : « Aucune ligne de code applicatif n'est encore écrite » - faux ;
    « remote GitHub à ajouter » - `origin/main` existe déjà.

12. **Migrations et seeders jamais exécutés en conditions réelles** (la doc renvoie la
    validation au propriétaire) et CI probablement jamais tournée : personne ne sait
    si `migrate --seed` passe. C'est le premier point à vérifier (cf. §0.7).

13. **Admin sans plan** : rôle `admin` + endpoints admin documentés, mais aucune tâche
    UI/admin dans T-020..T-040.

14. **`packages/shared-types` vide** alors qu'ADR-004 en fait une dépendance
    (typage partagé web/API).

15. **Zéro test métier** (2 `ExampleTest` Laravel seulement).

### D. Contexte d'exécution / agent

16. Shell d'exécution du 2026-09-30 : `git` et `docker` OK, mais `php`, `composer`,
    `pnpm` introuvables (`node` v24 présent). À régler avant toute exécution
    (cf. `plan_test.md` §0.10).

17. Docs qui renvoient vers `.ai/` (`CONTRIBUTING.md` §§2/7, `README.md`) alors que
    le dossier a été retiré du dépôt (commit `4d89e12`) et gitignoré : références
    mortes pour tout agent clonant le projet.

---

## §2 - Décisions actées par le propriétaire (2026-09-30)

1. Turbo conservé → `package.json` racine avec `turbo` en devDependency.
2. `apps/api/package.json` supprimé (API pure, ADR-003).
3. Suivi de tâches sur GitHub Issues/Projects ; `TASKS.md` supprimé après import.
4. Modèle éco v1 : **abonnement, zéro commission**.
5. Priorité produit : **découverte + fraîcheur des menus** (pas commande/paiement d'abord).

Preuves IA (pour mémoire) : le dépôt a été produit par l'agent Claude Code
(mentions « Claude (miniMax-M3) » remplacées par « IA » puis « Joker », commits
`4d89e12` et `3d5131d` ; `.claude/`, `.claude-code/`, `.cursor/`, `.copilot/` gitignorés).

---

## §3 - Enseignements externes (issus des recherches)

Non présents dans les docs du projet ; à appliquer :

1. **Cold start des marketplaces** : ne pas ouvrir les deux côtés à la fois.
   Amorcer un seul côté, onboarding « concierge », fournir un outil à utilité
   immédiate pour le restaurateur même sans clients (sa fiche menu partageable).
2. **Le point dur n°1 est l'onboarding des restaurateurs** - les atteindre, puis
   leur faire tenir le produit à jour, pas le code. Prévoir du temps terrain.
3. **La « fraîcheur des menus » est exactement l'endroit où les autres se sont
   cassé les dents** (bataille OpenMenu / AllMenus / Seamless documentée) :
   il faut un rituel de mise à jour ultra-simple + preuve publique de fraîcheur.
4. **PostGIS** : toujours `ST_DWithin` (index-aware) pour filtrer, jamais
   `ST_Distance`/`ST_Buffer` ; index GiST obligatoire ; tri distance côté serveur
   avec l'opérateur KNN `<->` ; type `geography` pour des distances en mètres.
5. **Anti-fraude** : dès qu'il y a avis et commandes, prévoir la validation
   des comptes et la modération des faux avis/réservations.
6. **Tendance** : la découverte resto par agrégation de données + IA explose
   (Zest, Zesty de DoorDash) - à surveiller comme signal concurrentiel.

## §4 - Veille concurrentielle (Bénin + région)

- **BéninRestoo** (Cotonou/Calavi, en production, apps iOS/Android, livraison ~25 min)
  : concurrent direct sur livraison + menus.
- **Kangoo** (Cotonou) : livraison repas/colis.
- **Chowdeck** (Nigeria/Ghana, série A 9 M$, rentable, 20 000 livreurs, expansion
  Afrique de l'Ouest) : menace régionale si extension au Bénin.
- Glovo / Bolt Food : présents sur d'autres marchés africains, intégration aux
  assistants IA en cours.
- Conclusion : la **livraison** est déjà servie au Bénin ; l'angle
  **découverte + menus frais** est le plus défendable pour Nùdutin.

## §5 - Projets open source à piller (code prêt)

| Projet | Stack | À copier |
|---|---|---|
| **TastyIgniter** (~3,7k étoiles, MIT) | Laravel | Modèles menu/commandes/horaires, multi-établissements, système d'extensions |
| **OpenOrder** | Turborepo + Fastify + Next + Prisma | Structure monorepo identique : storefront SSR, dashboard temps réel, KDS, widget embarquable |
| **CoopCycle** (~600 étoiles) | Symfony/PHP | Dispatch livreurs, géocodage OSM, tarification (si livraison un jour) |
| **geoql/restaurants** | Nuxt + Hasura + Mapbox | UX « dessine une zone, trouve les restos » |
| **Map My Food** | MERN | MVP minimal découverte + commande (référence de périmètre v0) |
| **Lunch Hunt** | - | Positionnement découverte + deals locaux, sans commission (inspiration business) |
| **Zest / DoorDash Zesty** | - | Tendance découverte par données réelles et IA (veille) |

Exemplaires clonés localement dans `examples/` (non versionné, voir `.gitignore`).

## §6 - Directives inspirées des recherches (à suivre après P0)

1. Onboarding concierge : 20-50 restaurants saisis à la main, une seule ville
   (Cotonou), avant d'ouvrir le côté clients.
2. Premier livrable restaurateur : une fiche menu partageable sur WhatsApp
   (utile avec zéro client) - pas un dashboard complet.
3. Ne jamais persister la géoloc utilisateur (déjà couvert par ADR-002) ;
   recherche et tri distance 100 % côté serveur.
4. Badge public « menu vérifié il y a X jours » + filtre « menus à jour » ;
   relances automatiques J+7/J+14.
5. Sécuriser avis et commandes contre faux comptes dès la v1.
6. v1 francophone uniquement (`en` reporté) ; PWA avant toute app native ;
   Expo seulement si les stores deviennent indispensables (ADR dédié).

## §7 - Décisions à trancher plus tard (hors plan actuel)

Livraison (propre flotte vs hors-scope), i18n `en`, app native (Expo) vs PWA,
admin complet, paiement FedaPay en prod, multi-villes, programme de fidélité.

## §8 - Sources

- https://github.com/tastyigniter/TastyIgniter
- https://github.com/gunning4it/openorder
- https://github.com/coopcycle/coopcycle-web
- https://github.com/geoql/restaurants
- https://github.com/shivam6862/Map-My-Food
- https://beninrestoo.com
- https://www.afrik.com/chowdeck-la-pepite-nigeriane-qui-veut-conquerir-l-afrique-de-l-ouest
- https://postgis.net/documentation/tips/st-dwithin/
- https://nextmarket.io/insights/marketplace-cold-start-problem-solutions

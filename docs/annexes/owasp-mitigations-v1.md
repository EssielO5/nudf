```
Version      : 0.1
Auteur       : Joker
Date         : 2026-07-28
Compatibilité: AICP 1.x · APC 1.x
Statut       : Phase 1 BROUILLON - Annexes ADR
Parent       : DECISIONS/ADR-007-architecture-securite.md (parent)
              + ADR-007a (auth) + ADR-007b (chiffrement, secrets, audit, backups)
```

# Annexe 4 - Matrice OWASP Top 10 × mitigations Nùdutin v1

> Synthèse opérationnelle de **ADR-007 §3**. Chaque ligne pointe vers l'ADR enfant qui porte la décision, et vers le composant qui l'implémente.

---

## A01 - Broken Access Control

**Risque :** un utilisateur accède à des ressources d'un autre (commande, avis, restaurant, conversation).

**Mitigations actives :**
- **Spatie Permission** + **Policies Laravel** (toute autorisation par Policy, jamais d'`if ($user->role === ...)` dans un controller). - ADR-007a §2
- **Middleware** `auth:sanctum` + `role:<x>` + `verified` sur toutes les routes `/api/v1/{client,restaurant,admin}/*`. - ADR-005 §3
- **Tests Feature** par endpoint, vérifiant qu'un user A ne peut pas lire/écrire une ressource de B. - ADR-006 §2
- **Audit log** sur toute modification d'autorisation. - ADR-007b §5

**Statut :** ✅ Prévu dès le MVP. Bloqueur = T-016 (sécurité).

---

## A02 - Cryptographic Failures

**Risque :** vol de données en transit ou au repos ; mots de passe faiblement hachés.

**Mitigations actives :**
- **TLS 1.2+** obligatoire (Render, Vercel, Cloudinary). Cible post-MVP : SSL Labs A+. - ADR-007b §2
- **Argon2id** pour les mots de passe (paramètres Laravel par défaut). - ADR-007a §1
- **Rotation trimestrielle** des secrets (FedaPay live, Cloudinary, Pusher, Sanctum). - ADR-007b §3
- **Aucun secret commité** (`.gitignore` durci). - ADR-006 §3, ADR-007b §3
- **Backups chiffrés** côté Render Postgres. - ADR-007b §4
- **Webhooks FedaPay** : signature HMAC vérifiée (`PAYMENT_WEBHOOK_SIGNATURE_INVALID` → 401). - Annexe 3

**Statut :** ✅ Prévu. Cible SSL Labs A+ = post-MVP.

---

## A03 - Injection (SQL, NoSQL, OS, LDAP)

**Risque :** exfiltration ou destruction de données via champs utilisateur.

**Mitigations actives :**
- **Eloquent ORM exclusivement** dans Laravel - pas de `DB::raw()` sur input user sans paramètre lié.
- **Form Requests** pour toute validation d'entrée (cf. ADR-006 §7) - impossible d'atteindre le contrôleur avec un payload non filtré.
- **Zod** côté client pour double validation.
- **PostGIS** : requêtes géospatiales via bindings (`ST_MakePoint(?, ?)`), jamais string interpolation.
- **Audit `composer.json`** : aucune dépendance d'évaluation de chaîne (`eval`, `unserialize`).

**Statut :** ✅ Discipline applicative. Tests = T-016.

---

## A04 - Insecure Design

**Risque :** fonctionnalités conçues sans tenir compte de la sécurité.

**Mitigations actives :**
- **Privacy by design** dès la phase de cadrage (ADR-002) : géoloc jamais persistée, `users.email` anonymisé sur suppression de compte.
- **Revue ADR obligatoire** avant tout ajout de fonctionnalité touchant les données personnelles.
- **ADR immuables** une fois Acceptés - toute dérive crée un nouvel ADR.
- **Dette technique documentée** (suivi GitHub Issues, cf. ADR-009) - pas de raccourci silencieux.

**Statut :** ✅ Processus en place. Risque résiduel = revue humaine, à durcir par checklist de revue.

---

## A05 - Security Misconfiguration

**Risque :** headers manquants, debug activé en prod, services exposés par défaut.

**Mitigations actives :**
- **CSP** strict avec nonces sur scripts inline. - ADR-007a §4
- **HSTS** 1 an, `includeSubDomains`, `preload`. - ADR-007a §3
- **Headers stricts** : `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`. - ADR-007a §4
- **Permissions-Policy** restreignant caméra / géoloc / notifications. - ADR-007a §4
- **CORS** whitelist explicite (jamais `*`). - ADR-005 §9
- **`APP_DEBUG=false` en production** (`.env` Render). - ADR-007b §3
- **Pas d'admin exposé** via Filament (choix architectural). - ADR-007 §3 A10
- **Backoffice Next.js** : routes `(admin)/` protégées par middleware `role:admin`.

**Statut :** ✅ Prévu. Audit en environnement staging = T-016.

---

## A06 - Vulnerable & Outdated Components

**Risque :** exploit via dépendance connue.

**Mitigations actives :**
- **Verrouillage strict** : `composer.lock`, `pnpm-lock.yaml` committés. - ADR-006 §3
- **Dependabot hebdomadaire** (alertes GitHub). - ADR-007 §2
- **Bloqueur CI** si vulnérabilité critical/high non corrigée à J+7. - ADR-007 §2
- **Politique de mise à jour** : critical 72h, high 7j, medium 30j, low opportuniste. - ADR-007 §5
- **Whitelist de licences** : MIT, BSD, Apache-2.0 ; GPL à arbitrer. - ADR-007 §2

**Statut :** ✅ Politique définie. Implémentation = T-019 (init monorepo) puis T-016.

---

## A07 - Identification & Authentication Failures

**Risque :** contournement d'auth, credential stuffing, sessions faibles.

**Mitigations actives :**
- **Laravel Sanctum** - token bearer révocable, pas de JWT stateless. - ADR-007a §1
- **Argon2id** pour les mots de passe (cf. A02).
- **Politique de mot de passe** : ≥ 10 caractères. - ADR-007a §1
- **Vérification e-mail obligatoire** avant endpoints protégés. - ADR-007a §1
- **Rate limiting** : lectures publiques 300 req/min par IP, écritures 60, `/auth/*` 10 (ADR-005 §9, ADR-007a §1). Une clé de service SSR, en lecture seule et jamais exposée au navigateur, sort les rendus Next du quota public (#54). Détail : `docs/annexes/rate-limits-v1.md`.
- **HTTPS obligatoire** + **SameSite=Lax** + `Secure` + `HttpOnly`. - ADR-007a §3
- **Pas de 2FA en MVP** - risque résiduel tracé, report v2 (cf. ADR-007 §11). Mitigation = audit log et alertes Sentry.

**Statut :** ⚠️ MVP sans 2FA. Risque accepté et tracé. 2FA = release v2.

---

## A08 - Software & Data Integrity Failures

**Risque :** mise à jour malveillante, payload modifié en transit, CI/CD compromis.

**Mitigations actives :**
- **Lockfiles** verrouillés (cf. A06).
- **Webhooks FedaPay** : signature HMAC vérifiée (cf. A02).
- **Déploiement production manuel** (`workflow_dispatch` GitHub Actions). - ADR-006 §6
- **Migrations DB** : commande manuelle, **pas** de `migrate --force` en prod sans backup réussi. - ADR-006 §6
- **Pas d'auto-update de dépendances en prod** (Dependabot = PR, revue humaine).
- **Sentry release tracking** : corrélation commit ↔ déploiement.

**Statut :** ✅ Discipline CI/CD en place.

---

## A09 - Security Logging & Monitoring Failures

**Risque :** incident non détecté, pas de traçabilité des actions.

**Mitigations actives :**
- **Journal d'audit métier** `audit_events` append-only, rétention de 12 mois. - ADR-021, annexe 5
- **Journal d'erreurs** `error_events` expurgé, rétention de 90 jours : niveau, type, message, fichier, ligne, trace tronquée, `request_id`, utilisateur et URL ; corps de requête plafonné et budget de parcours. - ADR-021, annexe 7
- **Aucun log** ne contient de mot de passe, token, secret, PIN, donnée carte, `Authorization`, nom, adresse, email, téléphone ou géolocalisation (`lat`, `lng`, `location`) pour les champs et libellés connus ; les motifs sensibles sont masqués dans le texte libre. Un nom isolé dans un message libre reste un risque résiduel documenté. - ADR-002 §2.6, ADR-007 §4, ADR-007a §5, ADR-021 §8
- **Copie fichier** du journal d'erreurs sur le canal `errors` dédié, rotation quotidienne plafonnée à 90 jours (`LOG_ERROR_DAYS`) ; le canal global ne reçoit plus ces traces. - ADR-021, annexe 7
- **Réponse générique** sur exception non gérée : `INTERNAL_ERROR`, jamais de trace ni de chemin serveur. - Annexe 2
- **Health endpoint admin** : `/api/v1/admin/dashboard/health` vérifie DB / Redis / Pusher / FedaPay (ticket admin à venir). - Annexe 2 §6
- **Uptime** `/up` et supervision gratuite ; aucun service payant au lancement. - ADR-021 §6
- **Vérification mensuelle** des backups (RPO/RTO). - ADR-007b §4

**Statut :** ✅ Journal d'audit et journal d'erreurs livrés ; alerting externe, health endpoint admin et écrans admin différés (ADR-021). Vérification opérationnelle = T-016.

---

## A10 - Server-Side Request Forgery (SSRF)

**Risque :** application forcée d'appeler des URL internes.

**Mitigations actives :**
- **Pas d'admin exposé** via URL utilisateur (Filament non utilisé). - ADR-007 §3 A10
- **Pas d'URL utilisateur consommée côté serveur** : les photos sont validées par contenu, réencodées en WebP et stockées sur le disque privé `media` (ticket #63) ; aucun fetch d'URL arbitraire. Cloudinary reste la cible de déploiement, avec le même contrat d'URL signée.
- **Pusher / FedaPay** : URLs d'API whitelistées en config, pas d'URL fournies par l'utilisateur.
- **Webhook FedaPay** : endpoint interne, pas de SSRF possible (Laravel initie, ne reçoit pas d'URL).

**Statut :** ✅ Surface SSRF très faible. Audit périodique = post-MVP.

---

## Synthèse par ADR

| OWASP | ADR parent | ADR enfant | Annexe |
|---|---|---|---|
| A01 | 007 | 007a, 007b | error-codes (FORBIDDEN_*) |
| A02 | 007 | 007a, 007b | - |
| A03 | 007 | 007a | - |
| A04 | 007 (process) | - | GitHub Issues, ADR-002 |
| A05 | 007 | 007a | - |
| A06 | 007 | - | - |
| A07 | 007 | 007a | error-codes (AUTH_*, RATE_*) |
| A08 | 007 | 007b | error-codes (PAYMENT_WEBHOOK_SIGNATURE_INVALID) |
| A09 | 007 | 007b | - |
| A10 | 007 | - | - |

## Indicateurs de suivi (post-MVP)

| Indicateur | Cible | Fréquence |
|---|---|---|
| Taux de patches sécurité appliqués < J+7 (critical/high) | 100 % | Hebdomadaire |
| Vulnérabilités Dependabot ouvertes en critical/high | 0 | Continu |
| Audit log alimenté sur actions sensibles | 100 % | Continu (test) |
| Backups vérifiés (RPO/RTO respectés) | 100 % | Mensuel |
| SSL Labs rating (api.nudutin.bj, nudutin.bj) | A+ | Trimestriel |
| Tests Feature sur autorisations croisées | 100 % endpoints | À chaque PR |
| Taux d'incidents Sentry 5xx | < 0.1 % requêtes | Hebdomadaire |
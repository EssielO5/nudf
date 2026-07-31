```
Version      : 1.0
Auteur       : Propriétaire (décision), Claude (miniMax-M3) (intégration)
Date         : 2026-07-30
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : Brief propriétaire — Phase 1 — Fondation technique
Parent       : cet ADR est le parent d'ADR-007a et ADR-007b (cf. ADR-000c §Règle de taille)
Promotion   : BROUILLON (2026-07-28) → REVIEW (2026-07-30) → Accepté (2026-07-30)
```

# ADR-007 — Architecture de sécurité du projet `nudf`

## Titre
**Centralisation des décisions de sécurité transverses pour la v1.**

## Contexte
ADR-003 à ADR-006 traitent chacun un sous-domaine (stack, données, API, monorepo). La sécurité, **transverse**, est disséminée dans tous. Le propriétaire a demandé qu'elle soit centralisée dans un ADR dédié pour éviter la dilution, et garantir une lecture unique par les revues, audits et pentests futurs.

Pour respecter la règle de taille (ADR-000c — 3 pages max), cet ADR **parent** expose le périmètre et renvoie à deux ADR enfants spécialisés :
- **ADR-007a** — Authentification & autorisation
- **ADR-007b** — Chiffrement, secrets, audit, backups

## Décision

### 1. Périmètre couvert
- Authentification, autorisation, rôles, permissions (→ **ADR-007a**).
- Sessions, cookies, CSRF, en-têtes de sécurité, transport (→ **ADR-007a**, **ADR-007b**).
- Secrets, rotation, chiffrement, backups, audit (→ **ADR-007b**).
- Politique de dépendances et OWASP Top 10 (→ cet ADR, §2 et §3).
- Observabilité et masquage PII Sentry (→ cet ADR, §4).
- Mises à jour (→ cet ADR, §5).
- Conformité RGPD transverse (→ cet ADR, §6).

### 2. Politique de dépendances
- Verrouillage strict (`composer.lock`, `pnpm-lock.yaml`).
- Audit Dependabot **hebdomadaire** ; alertes GitHub activées.
- **Bloqueur CI** si vulnérabilité **critical** ou **high** non corrigée à J+7.
- Licences acceptées : MIT, BSD, Apache-2.0 ; GPL à arbitrer.

### 3. OWASP Top 10 — synthèse
Les 10 mitigations détaillées sont annexées à `docs/annexes/owasp-mitigations-v1.md` (hors limite de taille, cf. ADR-000c). Couvre a minima :
- A01 access control → Spatie Permission + Policies (cf. ADR-007a)
- A02 cryptographic failures → cf. ADR-007b
- A03 injection → Eloquent + prepared statements exclusivement
- A04 insecure design → privacy by design (ADR-002) + revues ADR obligatoires
- A05 misconfiguration → CSP, HSTS, headers stricts (cf. ADR-007a)
- A06 vulnerable components → politique §2 ci-dessus
- A07 auth failures → ADR-007a
- A08 integrity failures → Sanctum CSRF + signatures webhook FedaPay
- A09 logging & monitoring → Sentry (cf. §4) + audit log (cf. ADR-007b)
- A10 SSRF → pas d'admin exposé via URL utilisateur ; Filament non utilisé.

### 4. Observabilité et PII — Sentry
- Sentry obligatoire (ADR-003 §Infrastructure).
- `sendDefaultPii: false` côté SDK.
- `beforeSend` filtre explicitement les champs : `email`, `phone`, `password`, `token`, `Authorization`, `cookies`, `lat`, `lng`, `location`.
- Aucune coordonnée GPS dans les événements Sentry ; aucune IP client.
- Header `Authorization` jamais présent dans les breadcrumbs.
- Échantillonnage : `tracesSampleRate: 0.2` (à ajuster post-MVP).

### 5. Mises à jour
- Patchs **critical** (Laravel, Symfony, Node, Next.js, dépendances directes) : appliqués sous **72h**.
- Patchs **high** : **7 jours**.
- Patchs **medium** : intégrés à la release mensuelle.
- Patchs **low** : opportunistes.

### 6. Conformité RGPD (rappel transversal)
- Droit à l'effacement : mécanisme d'anonymisation exposé (cf. ADR-002 + ADR-004 §5).
- Cookies strictement nécessaires ; tout cookie hors-NECESSAIRE déclenche demande de consentement.
- Pas de cookie tiers d'analytics tiers non validés au MVP.
- AIPD non requise au MVP (P0 levée par ADR-002), réévaluée à chaque nouvelle fonction de tracking.

## Conséquences
- **Positives** : lecture unique ; facilite revue et pentest ; sécurité non dispersée.
- **Négatives** : trois fichiers (007 + 007a + 007b) à suivre, discipline « si on touche la sécu, on touche ces ADR ».
- **Permanentes** : tout ajout d'en-tête, nouvelle dépendance sécurité ou nouvel en-tête HTTP = mise à jour de l'ADR enfant concerné (statut gelé → nouvel ADR `supersede-007x`).

## Alternatives rejetées
- *Disperser la sécurité dans 003-006* — explicitement refusé par le propriétaire.
- *Audit externe préalable à l'Accepté* — programmé **après** stabilisation MVP.
- *2FA obligatoire MVP* — report v2 (coût UX).
- *Un seul ADR-007 monolithe* — violerait ADR-000c (3 pages max).

## Notes
- Annexe : `docs/annexes/owasp-mitigations-v1.md` (couvre les 10 catégories OWASP).
- Audit log et rotation des secrets → **ADR-007b**. Politique de mots de passe → **ADR-007a**.
- `T-016` (sécurité renforcée) couvre l'implémentation des engagements des trois ADR.
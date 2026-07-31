```
Version      : 1.0
Auteur       : Propriétaire (décision), Claude (miniMax-M3) (intégration)
Date         : 2026-07-30
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : Phase 1 — Fondation technique
Parent       : ADR-007 — Architecture de sécurité
Promotion   : BROUILLON (2026-07-28) → REVIEW (2026-07-30) → Accepté (2026-07-30)
```

# ADR-007a — Authentification & autorisation

## Titre
**Hachage des mots de passe, sessions, cookies, en-têtes de sécurité et transport.**

## Contexte
Fils de **ADR-007** (Architecture de sécurité). Couvre la **couche 1** de la sécurité : vérifier l'identité d'un utilisateur, l'autoriser à certaines actions, et protéger le transport.

## Décision

### 1. Authentification
- **Laravel Sanctum** (cf. ADR-005 §Authentification) — token bearer.
- Hashing : **Argon2id** (paramètres par défaut Laravel, suffisant face aux GPU modernes).
- **Politique de mot de passe** :
  - Longueur **minimale 10 caractères**.
  - Validation : mélange non imposé (Aucune exigence type « au moins 1 chiffre » — jugé faux sentiment de sécurité).
  - Pas d'historique récent imposé en MVP (2FA reporté — cf. ADR-007 §5).
- **Vérification e-mail obligatoire** avant tout endpoint protégé client ou restaurant.
- Endpoint `/api/v1/auth/forgot-password` + `/reset-password` exposés.
- Rate limiting sur `/api/v1/auth/*` : 10 req/min par IP.

### 2. Autorisation
- **Spatie Permission** (rôles + permissions).
- Trois rôles : `client`, `restaurant`, `admin` (cf. ADR-004).
- **Policies Laravel** pour toute autorisation (jamais de `if ($user->role === ...)` dans les controllers).
- Middleware : `auth:sanctum` + `role:<x>` + `verified`.

### 3. Sessions, cookies, transport
- **HTTPS obligatoire** en staging et production.
- **HSTS** 1 an, `includeSubDomains`, `preload`.
- Cookies : `Secure` + `HttpOnly` + **`SameSite=Lax`**.
- Domaines Sanctum stateful : whitelist explicite (jamais `*`).
- CSRF actif sur toutes les routes web (formulaires admin). Sanctum gère l'exemption API via token.

### 4. En-têtes HTTP de sécurité
- **CSP** (Content Security Policy) — base strict, nonces sur scripts inline générés par Next.js.
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- **Permissions-Policy** restreignant caméra / géoloc / notifications au strict nécessaire.

### 5. Headers & logs
- **`Authorization` jamais logué** (ni en clair, ni partiellement, ni haché).
- Aucun log applicatif ne contient de donnée personnelle identifiée en clair (email, téléphone, lat/lng).

## Conséquences
- **Positives** : couche 1 de sécurité explicite et auditable.
- **Négatives** : 2FA reporté = fenêtre de risque sur les comptes à haut privilège (admin) ; mitigation par audit log (cf. ADR-007b) et alertes Sentry.
- **Permanentes** : toute évolution (ex. ajout 2FA) crée un ADR `supersede-007a`.

## Alternatives rejetées
- *bcrypt* — algorithme plus ancien, Argon2id lauréat PHC 2015.
- *Jetons JWT maison* — Sanctum fait le job, JWT stateless complique la révocation.
- *Mots de passe avec exigences de complexité strictes* — reconnu comme contre-productif (NIST SP 800-63B).

## Notes
- Le chiffrement au repos / en transit et la rotation des secrets sont traités dans **ADR-007b**.
- Les engagements OWASP A01, A05, A07 sont assurés ici.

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

# ADR-007b — Chiffrement, secrets, audit, backups

## Titre
**Chiffrement au repos et en transit, gestion des secrets, journalisation d'audit et stratégie de sauvegardes.**

## Contexte
Fils de **ADR-007** (Architecture de sécurité). Couvre la **couche 2** : protéger la donnée stockée, la donnée en mouvement, savoir qui a fait quoi, et pouvoir restaurer.

## Décision

### 1. Chiffrement au repos
- TLS managé par les fournisseurs (Render, Vercel, Cloudinary) — chiffrement côté hôte par défaut.
- **Colonnes sensibles** : `password` (hashé Argon2id, cf. ADR-007a), coordonnées et autres PII non chiffrées au niveau ligne en MVP (confiées à la sécurité de la base).
- Si export de coordonnées requis (ex. vers un service tiers de logistics futur) : chiffrement applicatif `Crypt::encryptString()` à la clef.

### 2. Chiffrement en transit
- **TLS 1.2+** uniquement ; cipher suites durcies.
- Cible post-MVP : **SSL Labs A+** mesuré sur `api.nudutin.bj` et `nudutin.bj`.
- Webhooks FedaPay : signature HMAC vérifiée à la réception.

### 3. Secrets & rotation
- Tous les secrets via variables d'env (Render / Vercel).
- **Aucun secret commité** (`.gitignore` durci par ADR-006 §3).
- **Rotation trimestrielle** documentée pour :
  - `FEDAPAY_SECRET_KEY` (live)
  - `SANCTUM_*` (clés d'app)
  - `CLOUDINARY_URL`
  - `PUSHER_APP_SECRET`
- `php artisan key:generate` exécuté à l'install ; clé d'application régénérée sur **incident** documenté.

### 4. Backups
- Render Postgres : backups quotidiens automatiques, **RPO ≤ 24h, RTO ≤ 4h**.
- Vérification de restauration **mensuelle** sur staging.
- Backups **chiffrés** côté fournisseur.
- Restaurations tracées dans l'audit log.

### 5. Audit & journalisation
- **Laravel-activitylog** (Spatie) activé sur :
  - Connexions / déconnexions
  - Modifications de rôles / permissions
  - Modifications d'état de commande
  - Modifications du profil restaurant / admin
  - Toute action `admin` sur `restaurants` ou `users`
- **Conservation 12 mois** puis purge automatique.
- Aucune entrée d'audit ne contient de mot de passe, token, ou `Authorization`.
- Accès à l'audit log : rôle `admin` uniquement.

### 6. Politique de gestion des clés
- Une clé **maître d'application** (`APP_KEY`) — régénérée sur incident.
- Secrets applicatifs (FedaPay, Cloudinary, Pusher) — rotation cf. §3.
- Comptes de service (Render, Vercel) — MFA activé, accès limité à 2 personnes maximum.

## Conséquences
- **Positives** : discipline clés+données+audit+backup traçable.
- **Négatives** : coût opérationnel (rotation trimestrielle, vérification mensuelle de restauration).
- **Permanentes** : tout changement de stratégie = `ADR-XXX-supersede-007b`.

## Alternatives rejetées
- *Chiffrement des colonnes PII au repos dès le MVP* — complexité disproportionnée vs menace réelle (BD managée Render).
- *Audit log infini* — explosion de volume, conservation 12 mois suffit pour MVP (à revoir si litige).
- *Backups cross-region* — coûteux ; Bénin-first, redondance régionale suffisante en MVP.

## Notes
- OWASP A02 (cryptographic failures) couvert par §1+§2.
- OWASP A09 (logging & monitoring failures) couvert par §5.
- La couche authentification/autorisation vit dans **ADR-007a**.
- La couche gouvernance (dépendances, OWASP, Sentry, mises à jour) vit dans **ADR-007**.

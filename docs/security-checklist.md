# Checklist sécurité Nùdutin

> Référence opposable pour chaque ticket, chaque spec et chaque revue.
> Source : ADR-022, ADR-007, ADR-007a, ADR-007b et
> `docs/annexes/owasp-mitigations-v1.md`.
> La sécurité se traite avant le code, pas après. Une case non remplie
> bloque la fusion.

## 1. Cadrage du ticket

- [ ] Les données touchées sont listées : publiques, personnelles, financières,
      techniques.
- [ ] Les acteurs et leurs droits sont listés : visiteur, client, restaurateur,
      admin, système.
- [ ] Les frontières de confiance sont identifiées : navigateur, API, base,
      FedaPay, stockage, email.
- [ ] Le pire scénario est écrit : fuite, fraude, déni de service, accès
      croisé, corruption de commande ou de paiement.
- [ ] Les tests négatifs sont prévus avant l'implémentation.
- [ ] Les événements d'audit sont identifiés.

## 2. Authentification et sessions

- [ ] Mots de passe hachés en argon2id, jamais en clair ni en md5/sha1.
- [ ] Aucun mot de passe, token ou code de vérification dans les logs.
- [ ] Rate limit sur connexion, inscription, mot de passe oublié et
      vérification.
- [ ] Régénération de session à la connexion, invalidation à la déconnexion.
- [ ] Cookies `Secure`, `HttpOnly`, `SameSite` adaptés.
- [ ] CSRF actif sur les routes web stateful.
- [ ] Expiration des tokens et révocation possibles.
- [ ] Pas d'énumération de comptes : messages identiques pour email ou
      téléphone inconnu.
- [ ] OAuth : vérification de l'état, du nonce et de l'audience du token.
- [ ] Lien magique : signature vérifiée, expiration vérifiée, pas de cache,
      pas de fuite dans le referrer.

## 3. Rôles, permissions et isolation

- [ ] Une Policy ou une Gate protège chaque écriture.
- [ ] Le rôle est vérifié côté serveur, jamais uniquement côté client.
- [ ] Un restaurateur ne peut lire ou modifier que son restaurant, ses plats,
      ses commandes et ses statistiques.
- [ ] Un client ne peut lire que ses propres commandes.
- [ ] Un admin ne peut pas modifier une commande ou un paiement sans laisser
      une trace d'audit.
- [ ] Les routes admin ne sont pas accessibles par un compte client ou
      restaurateur.
- [ ] Les identifiants numériques ne sont pas la seule protection : pas
      d'IDOR.
- [ ] Tests négatifs 401, 403 et 404 sur les ressources d'un autre acteur.

## 4. API publique

- [ ] Validation d'entrée par Form Request ou schéma équivalent.
- [ ] Mass assignment maîtrisé : `$fillable` ou `$guarded` explicite.
- [ ] Les erreurs ne révèlent ni stack trace, ni SQL, ni chemin serveur.
- [ ] Format d'erreur uniforme respecté.
- [ ] Pagination plafonnée, pas de `limit` illimité.
- [ ] Rate limit sur les routes de lecture et d'écriture.
- [ ] CORS avec origines explicites, jamais `*` avec credentials.
- [ ] En-têtes de sécurité : CSP, HSTS, `X-Content-Type-Options`,
      `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`.
- [ ] Aucun secret dans le bundle client. Seules les variables
      `NEXT_PUBLIC_*` réellement publiques sont exposées.

## 5. Commandes

- [ ] Le prix, les frais et le total sont recalculés côté serveur.
- [ ] Le client ne peut pas modifier le prix, la quantité ou le restaurant
      après validation.
- [ ] Chaque ligne de commande conserve un instantané du nom et du prix.
- [ ] Les transitions de statut sont contrôlées et journalisées.
- [ ] Une commande ne peut pas être acceptée par un autre restaurant.
- [ ] Une commande payée ne peut pas être marquée payée deux fois.
- [ ] L'annulation et le refus suivent une règle explicite et traçable.
- [ ] Tests négatifs : commande d'un autre client, plat d'un autre restaurant,
      quantité négative, prix falsifié, double soumission.

## 6. Paiements et webhooks

- [ ] Le montant et la devise sont recalculés côté serveur avant l'appel au
      prestataire.
- [ ] La référence marchande est unique et contrainte en base.
- [ ] Le webhook vérifie la signature du prestataire.
- [ ] Le timestamp est contrôlé pour limiter le rejeu.
- [ ] L'événement est dédupliqué par identifiant prestataire.
- [ ] Le statut final est vérifié auprès de l'API prestataire, pas seulement
      dans le retour navigateur.
- [ ] Le traitement lourd est asynchrone, la réponse webhook est rapide.
- [ ] Le payload brut est conservé en append-only et expurgé des données
      sensibles.
- [ ] Aucune donnée carte n'est stockée, loggée ou transmise à un autre
      service.
- [ ] Les remboursements sont autorisés, tracés et limités à un admin.
- [ ] Les environnements sandbox et live sont séparés par configuration.
- [ ] Tests négatifs : signature invalide, rejeu, montant falsifié, commande
      déjà payée, webhook d'un autre marchand.

## 7. Uploads et images

- [ ] Type MIME réel vérifié, pas seulement l'extension.
- [ ] Taille maximale définie.
- [ ] Stockage hors dossier public, accès par URL signée si nécessaire.
- [ ] Images réencodées et métadonnées supprimées.
- [ ] Nom de fichier nettoyé, pas de traversée de chemin.
- [ ] SVG interdit ou assaini.
- [ ] Un utilisateur ne peut pas écraser l'image d'un autre restaurant.
- [ ] Tests négatifs : fichier trop lourd, type interdit, double extension,
      contenu malveillant.

## 8. Données personnelles et logs

- [ ] Minimisation : seulement les données nécessaires.
- [ ] Pas de PII dans les logs, les traces ou les messages d'erreur.
- [ ] Le journal d'erreurs est expurgé (mots de passe, tokens, secrets, PIN,
      cartes, emails, téléphones, noms, adresses, `lat`/`lng`/`location`),
      tronqué et purgé après 90 jours ; aucune trace n'est renvoyée au client.
- [ ] Téléphone et email masqués dans les écrans admin si non nécessaires.
- [ ] Rétention définie et purge planifiée.
- [ ] Accès aux données limité par rôle.
- [ ] Export et suppression de compte prévus avant l'ouverture publique.
- [ ] Consentement cookies audité : pas de traceur non essentiel sans accord.
- [ ] Géolocalisation utilisateur jamais persistée (ADR-002).

## 9. Frontend

- [ ] Pas de `dangerouslySetInnerHTML` sans justification et assainissement.
- [ ] Les données serveur sont échappées par React, pas concaténées en HTML.
- [ ] Pas de secret dans le code client ni dans les variables publiques.
- [ ] Pas de redirection ouverte : les URLs de retour sont validées.
- [ ] Les erreurs affichées ne révèlent pas de détails internes.
- [ ] Les formulaires sensibles ont un rate limit côté serveur.
- [ ] CSP compatible avec les besoins réels, sans `unsafe-inline` gratuit.
- [ ] Le service worker ne conserve ni réponse d'API privée, ni page de
      session, ni payload RSC contenant des données personnelles ; la
      déconnexion purge les caches connus.

## 10. Back-office et audit

- [ ] Chaque action admin est journalisée : acteur, avant, après, requête.
- [ ] Les pages admin sont protégées par rôle, CSRF et rate limit.
- [ ] Les données financières sont en lecture seule sauf action explicite.
- [ ] Les exports contiennent seulement les colonnes nécessaires.
- [ ] Les logs ne sont pas modifiables depuis l'interface.
- [ ] Une suppression ou un remboursement est réversible ou compensable.

## 11. Dépendances et secrets

- [ ] `pnpm audit --prod --audit-level=high` vert.
- [ ] `composer audit --abandoned=ignore` vert.
- [ ] `pnpm check:secrets` vert.
- [ ] Aucun `.env` ou fichier de credentials commité.
- [ ] Les secrets de production ne sont pas dans le dépôt ni dans les logs.
- [ ] Les dépendances nouvelles sont justifiées et maintenues.
- [ ] Les lockfiles sont à jour.

## 12. Tests négatifs minimaux

- [ ] 401 sans authentification.
- [ ] 403 avec un rôle insuffisant.
- [ ] 404 sur une ressource inexistante ou non accessible.
- [ ] 422 sur une entrée invalide.
- [ ] 429 sur le rate limit.
- [ ] Isolation entre restaurants.
- [ ] Signature de webhook invalide.
- [ ] Rejeu de webhook.
- [ ] Montant ou prix falsifié.
- [ ] Lien magique expiré ou signature invalide.
- [ ] Upload de type interdit.
- [ ] Payload XSS dans un champ affiché.
- [ ] Accès admin refusé à un client ou restaurateur.

## 13. Preuves avant fusion

- [ ] La section sécurité du ticket est remplie.
- [ ] Les tests négatifs sont écrits et verts.
- [ ] `pnpm check:security` est vert.
- [ ] `pnpm check:ci` est vert.
- [ ] La revue sécurité est faite et ses remarques sont traitées.
- [ ] Le CHANGELOG mentionne les changements de sécurité.
- [ ] Aucun secret ni PII dans le diff.

## 14. Incident

- [ ] Révoquer les tokens et sessions compromis.
- [ ] Faire tourner les secrets concernés.
- [ ] Identifier l'étendue via `audit_events` et les logs.
- [ ] Corriger, tester et documenter.
- [ ] Prévenir le propriétaire et ouvrir un ticket de suite.

## Références

- OWASP Top 10 et ASVS.
- OWASP Cheat Sheets : Authentication, Session Management, Access Control,
  Input Validation, File Upload, Payment Card, Logging.
- `DECISIONS/ADR-007-architecture-securite.md`
- `DECISIONS/ADR-007a-authentification-autorisation.md`
- `DECISIONS/ADR-007b-chiffrement-secrets-audit-backups.md`
- `DECISIONS/ADR-022-securite-obligatoire.md`
- `docs/annexes/owasp-mitigations-v1.md`

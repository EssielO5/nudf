```
Version      : 1.0
Auteur       : Propriétaire (décision), agent (intégration)
Date         : 2026-11-28
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : revue sécurité #76, ADR-007a, ADR-022
Précise      : docs/annexes/security-headers.md §2.3 (Permissions-Policy)
```

# ADR-031 - Copie de référence et Permissions-Policy du presse-papiers

## Titre
**L'écriture du presse-papiers est autorisée pour l'origine, sur geste
utilisateur, pour la seule copie de la référence de commande. La lecture reste
refusée.**

## Contexte
Le ticket #76 ajoute un bouton « Copier la référence » sur la confirmation et
le suivi. Le site envoyait `Permissions-Policy: clipboard-read=(),
clipboard-write=()`, et l'annexe `docs/annexes/security-headers.md` annonçait
que le presse-papiers était refusé. L'API asynchrone était donc bloquée.

Le premier correctif a utilisé `document.execCommand("copy")` avec une zone
texte temporaire. Ce chemin legacy n'est pas couvert par la Permissions-Policy :
le contrôle était contourné de fait, sans décision écrite. La revue sécurité
#76 a signalé cette contradiction. Le propriétaire a retenu l'option d'une
autorisation explicite et bornée, plutôt qu'un contournement silencieux ou la
suppression de la copie.

## Décision

### 1. Périmètre
L'autorisation ne couvre que la copie de la référence publique d'une commande,
depuis la confirmation ou le suivi. Aucun autre usage du presse-papiers n'est
autorisé. Aucune lecture n'est exposée.

### 2. Permissions-Policy
La politique devient :
```
clipboard-read=(), clipboard-write=(self)
```
`clipboard-read=()` reste refusé. `clipboard-write=(self)` est limité à
l'origine du site. L'annexe `docs/annexes/security-headers.md` §2.3 et
`apps/web/src/lib/security-headers.test.ts` sont mis à jour avec la politique.

### 3. Chemin de copie
`apps/web/src/lib/clipboard.ts` utilise `navigator.clipboard.writeText` en
priorité. En cas d'API absente ou de refus, il retombe sur une zone texte
temporaire et `document.execCommand("copy")`. Les deux chemins :
- ne sont déclenchés que par un geste explicite de l'utilisateur ;
- ne copient qu'un texte court fourni par la page, la référence serveur ;
- ne lisent jamais le presse-papiers ;
- suppriment la zone texte et rendent le focus à l'élément précédent ;
- affichent un message d'échec si la copie échoue.

### 4. Tests
`apps/web/src/lib/clipboard.test.ts` couvre l'absence de DOM, le succès
asynchrone, le repli et l'échec des deux chemins.
`apps/web/e2e/order-motion.spec.ts` couvre la copie asynchrone réelle sous la
politique, le repli forcé, le focus clavier et le rendu texte d'un payload HTML
dans le nom, l'adresse, la note et le motif d'annulation.

### 5. Documentation
`docs/annexes/security-headers.md`, `CHANGELOG.md` et
`docs/perf/animations-2026-11-27.md` mentionnent l'exception et son périmètre.

## Conséquences
- **Positives** : la copie fonctionne sous un contrat explicite, sans lecture
  du presse-papiers et sans PII. Le contrôle n'est plus contourné en silence.
- **Négatives** : un script same-origin peut écrire dans le presse-papiers
  après un geste utilisateur, comme toute page autorisant cette permission. Le
  repli `execCommand` est déprécié et pourra disparaître. La politique est moins
  restrictive qu'avant.
- **Permanentes** : toute lecture du presse-papiers, tout autre usage de
  l'écriture ou tout élargissement de la politique exige un nouvel ADR.
  L'annexe et le test des en-têtes doivent rester alignés.

## Alternatives rejetées
- *Garder `clipboard-write=()` et retirer la copie* : rejetée, elle supprime
  une fonction utile du parcours ; elle reste possible si le besoin disparaît.
- *Garder `execCommand` sans changer la politique* : rejetée, c'est un
  contournement silencieux d'un contrôle de sécurité et l'annexe resterait
  fausse.
- *Autoriser aussi `clipboard-read`* : rejetée, aucune lecture n'est nécessaire
  et le risque augmenterait sans bénéfice.
- *Copier via une route serveur ou un service tiers* : rejetée, elle ajouterait
  un transfert de données et une dépendance pour un texte déjà affiché.

## Notes
- Revue : `#76`, `docs/security-checklist.md` §9 et §13.
- Politique : `apps/web/src/lib/security-headers.ts`.
- Tests : `apps/web/src/lib/security-headers.test.ts`,
  `apps/web/src/lib/clipboard.test.ts`,
  `apps/web/e2e/order-motion.spec.ts`.

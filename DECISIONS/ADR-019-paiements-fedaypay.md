```
Version      : 1.0
Auteur       : Propriétaire (décisions), agent (intégration)
Date         : 2026-11-22
Statut       : Accepté
Immuable     : Oui (cf. APC §15 + ADR-000c)
Source       : grilling 2026-11-20/22, recherche paiements 2026-11-20
```

# ADR-019 - Paiements FedaPay, frais et remboursements

## Titre
**Nùdutin encaisse via FedaPay Marketplace, paie les frais du prestataire par le restaurant, et garde le cash comme repli pendant le pilote.**

## Contexte
Le client doit pouvoir payer avec MTN Mobile Money, Moov Money et Celtiis
Cash, les moyens dominants au Bénin. Une intégration directe avec chaque
opérateur demande trois contrats, trois KYC et trois réconciliations. FedaPay
couvre ces moyens avec une seule API, une sandbox et des webhooks signés. Le
propriétaire a un IFU et pourra activer le compte live après le KYC.

## Décision
1. **Prestataire principal** : FedaPay, avec une abstraction
   `PaymentProvider` pour permettre Kkiapay ou un autre prestataire plus tard.
   Les intégrations directes MTN, Moov et Celtiis sont hors scope du MVP.
2. **Modèle d'encaissement** : FedaPay Marketplace. Nùdutin encaisse pour le
   restaurant, puis reverse. Un seul checkout, un seul support, une seule
   réconciliation.
3. **Moyens** : MTN, Moov, Celtiis et cartes via FedaPay. Le cash au retrait ou
   à la livraison reste disponible pendant le pilote et tant que le KYC live
   n'est pas terminé.
4. **Frais** : 1,80 % sur Mobile Money et 3,60 % sur carte, supportés par le
   restaurant et déduits du reversement. Ce ne sont pas des commissions
   Nùdutin. Le client ne paie pas de frais séparés au checkout.
5. **Séquence** : le client paie d'abord, puis le restaurant accepte sous
   10 minutes. Sans réponse, la commande est annulée et remboursée. Un refus
   restaurant déclenche le même traitement.
6. **Statuts de paiement** : `pending`, `approved`, `declined`, `cancelled`,
   `expired`, `refunded`. Les statuts de commande sont distincts.
7. **Idempotence** : référence marchande unique par commande, contrainte
   unique en base, aucun double débit. Un webhook rejoué ne crée pas un second
   paiement.
8. **Webhooks** : signature vérifiée, timestamp contrôlé, événement dédupliqué,
   payload conservé en append-only, traitement asynchrone, réponse 2xx rapide.
   Le montant et la devise sont toujours recalculés côté serveur.
9. **Remboursements** : automatique via FedaPay uniquement pour MTN. Pour Moov,
   Celtiis et carte, remboursement manuel validé par un admin, avec un délai
   annoncé de 3 à 10 jours ouvrés ou un avoir. Aucune promesse d'instantané.
10. **KYC** : sandbox tant que le compte FedaPay live n'est pas validé. Aucun
    paiement réel avant le KYC. Les documents ne sont jamais commités.
11. **Reversements** : FedaPay règle à 72 heures. Au pilote, les reversements
    sont manuels et journalisés. L'automatisation viendra après le volume.
12. **Données carte** : aucune donnée carte n'est stockée ni journalisée.
    Le prestataire porte la saisie et la conformité PCI.

## Conséquences
- **Positives** : un seul contrat, Mobile Money couvert, zéro abonnement
  FedaPay, frais proportionnels au volume.
- **Négatives** : 72 heures de settlement, remboursement hors MTN manuel,
  dépendance à un prestataire unique, et KYC obligatoire avant le live.
- **Permanentes** : changer de prestataire, passer au direct ou modifier la
  répartition des frais exige un nouvel ADR.

## Alternatives rejetées
- *Intégrations directes MTN, Moov et Celtiis* : rejeté au MVP, trois KYC et
  trois réconciliations pour un gain non démontré.
- *Kkiapay en principal* : rejeté pour le pilote, abonnement mensuel et frais
  de reversement, malgré une commission légèrement plus basse.
- *Chaque restaurant encaisse directement* : rejeté au MVP, onboarding trop
  lourd pour les petits restaurants. Réévaluable si le cadre juridique ou le
  volume le justifie.
- *Le client paie les frais* : rejeté, effet négatif sur la conversion et
  surprise au checkout.

## Notes
- Les tarifs FedaPay et les conditions de remboursement doivent être
  reconfirmés par écrit avant le live.
- La politique de remboursement sera affichée dans les conditions client.
- Toute évolution du modèle Marketplace ou des frais passe par un nouvel ADR.

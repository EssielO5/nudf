# Paiements, hébergement et monitoring pour Nùdutin

**Date de recherche** : 20 novembre 2026  
**Périmètre** : choix d'un prestataire de paiement Mobile Money pour le Bénin, hébergement du monorepo Next.js + Laravel + PostGIS + Redis, et observabilité pour un pilote de 10 à 50 restaurants.  
**Statut** : document de recherche. Il éclaire une décision, il ne la remplace pas. Les prix et conditions doivent être reconfirmés par écrit avec chaque prestataire avant engagement.

> **Avertissement prix** : les tarifs ci-dessous sont ceux affichés publiquement le 20 novembre 2026. Ils changent souvent, sont hors taxes la plupart du temps, et dépendent du volume, de la région et des options. Les montants marqués « estimation » sont des ordres de grandeur calculés à partir des grilles publiques, pas des devis.

## Résumé exécutif

1. **Paiements** : pour le MVP, partir sur **un agrégateur unique, FedaPay en principal**, et garder Kkiapay comme second candidat ou repli. FedaPay couvre MTN, Moov, Celtiis, BMO, Coris et les cartes au Bénin, sans abonnement, avec sandbox, webhooks signés et API documentée. Kkiapay est moins cher en commission Mobile Money au Bénin (1,5 % contre 1,8 %, mais portée par le client par défaut) et ajoute un abonnement de 9 900 FCFA HT par mois et 7 000 FCFA par reversement bancaire.
2. **Ne pas intégrer les opérateurs en direct au MVP** : MTN MoMo exige un KYC production et un compte marchand, Moov Money n'expose pas de documentation développeur publique, Celtiis Cash passe par un NDA, un dossier RCCM/IFU/CIP et un contrat. Trois intégrations directes, c'est trois fois plus de KYC, de webhooks et de réconciliation pour un bénéfice de frais non démontré.
3. **Point dur FedaPay** : la documentation indique que le remboursement n'est possible que via **MTN Mobile Money**. Il faut donc prévoir un processus manuel pour Moov, Celtiis et carte, et ne pas promettre un remboursement instantané dans l'interface.
4. **Hébergement pilote** : la combinaison la plus simple est **Vercel Pro pour Next.js + Render pour Laravel, le worker, Postgres/PostGIS et Redis**. Compter environ **63 $ à 88 $ par mois** selon que l'on prend le workspace Render Hobby ou Pro. C'est le meilleur ratio qualité-prix pour une petite équipe qui ne veut pas exploiter un serveur.
5. **Option la moins chère** : **Hetzner + Coolify** revient à environ 18 à 25 € par mois, mais vous exploitez vous-même Postgres, Redis, les sauvegardes, les mises à jour et le TLS. Ce n'est pas un bon choix pour un service qui encaisse des paiements sans personne d'astreinte.
6. **Montée en charge** : Render Pro/Scale ou AWS/GCP avec Postgres managé HA, Redis séparé, workers dédiés et CDN. Le déclencheur n'est pas le nombre de restaurants mais le volume de commandes, la charge du worker et le besoin de PITR/HA.
7. **Monitoring** : Sentry pour les erreurs et les traces, Better Stack ou Axiom pour les logs, UptimeRobot pour l'uptime. Sentry n'est **pas** un historique complet des événements métier : il regroupe des erreurs, échantillonne et applique des quotas et une rétention.
8. **Audit métier** : journaliser les événements de commande, de paiement et d'abonnement dans **Postgres**, en append-only, avec acteur, avant/après, identifiant de requête et horodatage. C'est la source de vérité pour le support et la comptabilité, pas Sentry.
9. **Coût observabilité pilote** : environ **26 $ par mois** avec Sentry Team et les offres gratuites Better Stack et UptimeRobot. Environ **56 $** si les logs dépassent le gratuit et passent sur Better Stack Nano.
10. **Décisions à prendre avant le code** : entité juridique et KYC, qui supporte les frais, politique de remboursement hors MTN, caractère automatique ou non de l'abonnement restaurateur, fréquence de reversement et tolérance au risque d'une indisponibilité de l'agrégateur.

## Méthode et limites

La recherche privilégie les sources primaires : documentation officielle, pages tarifaires, portails développeur et pages statut. Les pages secondaires ne sont citées que lorsqu'elles apportent un calcul ou un ordre de grandeur, et elles sont alors signalées.

Limites rencontrées le 20 novembre 2026 :

- **CinetPay** : les pages `cinetpay.com/tarifs`, `cinetpay.com` et `docs.cinetpay.com` ont renvoyé une erreur HTTP 403 ou une erreur de transport. Les frais, la sandbox, les webhooks et les remboursements CinetPay sont donc marqués **non vérifiés**. Il faut demander une grille et un accès sandbox au commercial.
- **Moov Money** : aucune documentation d'API publique n'a été trouvée sur le site officiel de Moov Africa Bénin. L'offre marchand existe, mais les conditions techniques sont à obtenir auprès de Moov.
- **Frais marchands MTN MoMo au Bénin** : le portail développeur documente l'API et le KYC, pas une grille de commission marchand publique. Le tarif est à négocier.
- **Prix de certaines plateformes** : Clever Cloud et Scalingo présentent leurs prix via des calculateurs JavaScript. Les montants retenus sont des ordres de grandeur issus de leurs grilles publiées, à confirmer.

## 1. Paiements au Bénin

### 1.1 Paysage et acteurs

Les moyens de paiement disponibles au Bénin incluent les wallets MTN MoMo, Moov Money et Celtiis Cash, des wallets complémentaires (BMO, Coris Money selon les prestataires) et les cartes Visa/Mastercard ([FedaPay](https://docs.fedapay.com/fr/payment-methods), [Kkiapay](https://docs.kkiapay.me/v1/paiements/methodes-de-paiement), [PayDunya](https://developers.paydunya.com/doc/FR/introduction)). Les agrégateurs permettent d'encaisser plusieurs de ces moyens avec un seul contrat et une seule API.

Comparatif synthétique :

| Prestataire | Couverture Bénin | Frais Mobile Money | Frais carte | Abonnement | Reversement | Sandbox | Webhooks signés | Remboursement |
|---|---|---|---|---|---|---|---|---|
| **FedaPay** | MTN, Moov, Celtiis, BMO, Coris | 1,80 % | 3,60 % | 0 | 72 h vers la balance, retrait Mobile Money 0 XOF (hors frais inter-réseaux), banque 3 500 XOF | Oui | `X-FEDAPAY-SIGNATURE` | MTN Mobile Money uniquement |
| **Kkiapay** | MTN, Moov, Celtiis, cartes, wallets selon pays | 1,50 % au Bénin, porté par le client par défaut | 2,10 % UEMOA, 3 % hors UEMOA | 9 900 FCFA HT/mois pour l'offre Intégration | Fonds MM le jour même, carte à 72 h, banque 7 000 FCFA | Oui | `x-kkiapay-secret` | non vérifié |
| **PayDunya** | MTN, Moov, Celtiis, cartes | 2,00 % | 3,50 % | 0 | délai non vérifié | Oui | hash SHA-512 de la MasterKey | non vérifié |
| **CinetPay** | non vérifié | non vérifié | non vérifié | non vérifié | non vérifié | non vérifié | non vérifié | non vérifié |

Sources : [FedaPay, tarifs](https://www.fedapay.com/pricing), [FedaPay, moyens de paiement](https://docs.fedapay.com/fr/payment-methods), [FedaPay, remboursements](https://docs.fedapay.com/fr/dashboard/refunds), [Kkiapay, tarifs](https://kkiapay.me/tarifs/), [Kkiapay, frais](https://docs.kkiapay.me/v1/paiements/frais), [Kkiapay, reversements](https://docs.kkiapay.me/v1/paiements/remboursements), [Kkiapay, webhooks](https://docs.kkiapay.me/v1/tableau-de-bord/webhook), [PayDunya, tarifs](https://paydunya.com/service-fees), [PayDunya, IPN](https://developers.paydunya.com/doc/FR/http_json), [CinetPay, tarifs](https://cinetpay.com/tarifs) (page inaccessible le 20 novembre 2026).

Lecture : FedaPay et Kkiapay sont les deux options les plus documentées pour un développeur au Bénin. PayDunya est crédible mais plus cher en Mobile Money. CinetPay reste un acteur à considérer pour un déploiement multi-pays, mais il manque ici de données vérifiables.

Facilité d'intégration, en résumé :

- **FedaPay** : SDK PHP et Node.js, documentation en français, sandbox, widget et mode sans redirection pour MTN, Moov et Celtiis ([documentation](https://docs.fedapay.com/), [méthodes](https://docs.fedapay.com/fr/payment-methods)).
- **Kkiapay** : SDK JavaScript, SDK admin PHP, Python et Node.js, documentation en français, sandbox avec numéros de test béninois ([documentation](https://docs.kkiapay.me/v1/master.md), [sandbox](https://docs.kkiapay.me/v1/compte/kkiapay-sandbox-guide-de-test)).
- **PayDunya** : API HTTP/JSON, SDKs, sandbox et IPN ; la vérification de l'IPN demande une revérification de statut car le hash n'est pas une signature du corps ([HTTP/JSON](https://developers.paydunya.com/doc/FR/http_json)).
- **CinetPay** : **non vérifié**, faute d'accès aux pages publiques.

### 1.2 FedaPay

#### Couverture et tarifs

FedaPay se présente comme une plateforme de collecte et de dépôt, disponible au Bénin, en Côte d'Ivoire, au Togo, au Sénégal et au Niger, avec 20 moyens de paiement et la devise XOF ([page d'accueil](https://www.fedapay.com/)). Au Bénin, la collecte couvre MTN, Moov, Celtiis, BMO, Coris Money, Visa et Mastercard ([méthodes de paiement](https://docs.fedapay.com/fr/payment-methods)).

La grille publiée pour le Bénin est la suivante ([tarifs](https://www.fedapay.com/pricing)) :

| Opération | Tarif affiché |
|---|---|
| Collecte MTN Bénin | 1,80 % |
| Collecte Moov Bénin | 1,80 % |
| Collecte Celtiis | 1,80 % |
| Collecte BMO | 4,00 % |
| Collecte Coris Money | 4,00 % |
| Collecte Mastercard | 3,60 % |
| Collecte Visa | 3,60 % |
| Reversement vers Mobile Money | 0 XOF |
| Reversement vers compte bancaire | 3 500 XOF |
| Dépôt vers un destinataire Mobile Money | 150 à 2 500 XOF selon la tranche |

La page précise qu'il n'y a pas d'abonnement : « Pas de frais tant que vous ne recevez un paiement » ([tarifs](https://www.fedapay.com/pricing)). Les dépôts (payouts) sont activés sur demande et facturés par tranche de montant, par exemple 150 XOF pour 0 à 10 000 XOF et 2 500 XOF au-delà de 500 000 XOF ([tarifs](https://www.fedapay.com/pricing)).

#### Onboarding et KYC

Le compte test (sandbox) est disponible immédiatement après inscription, sans frais réels. Le compte live doit être activé et validé par l'équipe FedaPay, avec les documents de l'organisation ([créer un compte](https://docs.fedapay.com/fr/introduction/createaccount)).

Les exigences dépendent du type de compte ([types de comptes](https://docs.fedapay.com/fr/introduction/compte)) :

- **Business** : RCCM, justificatif RCCM, identité du gérant, IFU et justificatif IFU. Aucune limite de montant.
- **Travailleur indépendant** : identité, IFU et justificatif IFU, avec une limite de 10 transactions par semaine et de 300 000 XOF par transaction.
- **Marketplace** : mêmes documents que Business, plus la gestion de sous-comptes et de commissions. C'est le type de compte pertinent si Nùdutin doit encaisser pour le compte des restaurants et reverser ensuite.
- **ONG** et **gouvernement** : documents spécifiques.

Pour un compte Business ou Marketplace au Bénin, l'IFU est obligatoire ([types de comptes](https://docs.fedapay.com/fr/introduction/compte)). Il faut aussi signer les documents contractuels : engagement sur l'honneur, CGU et contrat de prestation ([types de comptes](https://docs.fedapay.com/fr/introduction/compte)).

#### API et intégration

FedaPay propose une API REST, des SDK PHP, Node.js, Ruby, React et Angular, ainsi qu'un widget Checkout.js ([documentation](https://docs.fedapay.com/), [SDK](https://docs.fedapay.com/fr/sdks/overview)). Le flux de base est :

1. Créer une transaction avec `amount`, `currency`, `description`, `callback_url` et éventuellement `customer`.
2. Générer un token de paiement et rediriger le client vers l'URL de paiement.
3. Attendre le webhook ou interroger l'API pour connaître le statut final.
4. Ne jamais faire confiance au statut renvoyé dans l'URL de retour : la documentation demande explicitement de vérifier auprès de l'API ([gestion des collectes](https://docs.fedapay.com/fr/integration-api/collects-management)).

Le mode sans redirection existe pour MTN, Moov et Celtiis au Bénin, ce qui permet de garder l'utilisateur dans l'application. Il n'est pas disponible pour tous les opérateurs ([méthodes de paiement](https://docs.fedapay.com/fr/payment-methods)).

**Idempotence** : FedaPay expose un champ `merchant_reference` unique. La documentation précise que si la référence existe déjà, la création de la transaction échoue, et qu'il est possible de retrouver une transaction par cette référence ([gestion des collectes](https://docs.fedapay.com/fr/integration-api/collects-management)). C'est une brique utile, mais ce n'est pas une clé d'idempotence générique sur toutes les routes : il faut tout de même une contrainte unique en base et un état de commande explicite.

#### Statuts et cycle de vie

Les statuts documentés sont `pending`, `approved`, `declined`, `canceled`, `refunded`, `transferred` et `expired` ([gestion des collectes](https://docs.fedapay.com/fr/integration-api/collects-management)). Deux subtilités importantes :

- `canceled` et `declined` ne sont **pas** des statuts finaux : une nouvelle tentative de paiement peut être lancée.
- Une collecte `pending` non finalisée expire automatiquement après 24 heures.

Conséquence : le modèle de commande ne doit pas traiter `declined` comme une annulation définitive, et doit prévoir une expiration à 24 heures avec possibilité de relance.

#### Webhooks

FedaPay envoie des POST HTTP et attend un statut 2xx. En cas d'échec, il réessaie jusqu'à 9 fois, avec des intervalles exponentiels ne dépassant pas 2 minutes, puis désactive le webhook après 10 essais sans succès ([webhooks](https://docs.fedapay.com/fr/integration-api/webhooks)).

Chaque webhook est signé via l'en-tête `X-FEDAPAY-SIGNATURE`, avec un secret unique par endpoint et par environnement (test ou live). La signature inclut un horodatage pour limiter les attaques par rejeu ([webhooks](https://docs.fedapay.com/fr/integration-api/webhooks)). La documentation demande aussi :

- de répondre 2xx rapidement, avant tout traitement lourd ;
- de traiter les événements en asynchrone via une file d'attente ;
- de dédupliquer les événements, car un même événement peut arriver plusieurs fois ;
- d'utiliser HTTPS avec TLS 1.2 ou 1.3.

FedaPay fournit des SDK qui savent vérifier la signature, en PHP et en Node.js ([webhooks](https://docs.fedapay.com/fr/integration-api/webhooks)).

#### Reversements et trésorerie

Le délai de settlement est un point structurant : une transaction approuvée doit attendre **72 heures** avant d'être transférée sur la balance FedaPay ([récupérer ses fonds](https://docs.fedapay.com/fr/dashboard/funds)). La page d'accueil parle de « 3 jours ouvrés », ce qui peut allonger le délai autour d'un week-end ([page d'accueil](https://www.fedapay.com/)). Ensuite :

- le retrait vers Mobile Money est possible pour un montant compris entre 1 000 et 500 000 XOF, sans frais affichés ;
- le retrait vers un compte bancaire est possible à partir de 53 500 XOF, avec 3 500 XOF de frais ;
- les paiements par carte ne sont pas encore disponibles pour les retraits ;
- chaque balance est indépendante par devise et par moyen de paiement, et ne peut pas être combinée avec une autre ([récupérer ses fonds](https://docs.fedapay.com/fr/dashboard/funds)).

Pour un pilote, cela signifie qu'il faut soit avancer la trésorerie, soit expliquer aux restaurants que le reversement n'est pas instantané. Le modèle Marketplace avec sous-comptes peut automatiser la répartition, mais il faut vérifier les conditions commerciales et le délai de reversement des sous-comptes ([types de comptes](https://docs.fedapay.com/fr/introduction/compte)).

#### Remboursements

La documentation est explicite : « Le remboursement est uniquement possible via **MTN Mobile Money** » ([remboursements](https://docs.fedapay.com/fr/dashboard/refunds)). Le remboursement est initié depuis le tableau de bord, pour une transaction approuvée ou transférée, avec l'email du client et une description.

C'est une contrainte produit majeure. Si un client paie avec Moov, Celtiis ou une carte, FedaPay ne documente pas de remboursement automatisé. Il faut soit un payout manuel, soit un avoir, soit un processus support. À vérifier avec FedaPay si cette limitation est toujours d'actualité et si elle s'applique aux comptes Marketplace.

### 1.3 Kkiapay

Kkiapay est un agrégateur béninois édité par Open SI SA ([documentation](https://docs.kkiapay.me/v1/master.md)). Il couvre MTN Mobile Money, Moov Money, Celtiis Cash, Orange Money, Mixx By Yas et Airtel Money selon les pays, plus Visa/Mastercard et des wallets comme Wave, Coris Money et Nitapay ([méthodes de paiement](https://docs.kkiapay.me/v1/paiements/methodes-de-paiement)).

#### Tarifs

Pour le Bénin, l'offre Intégration est affichée à **9 900 FCFA HT par mois**, avec 1,5 % de commission Mobile Money supportée par le client par défaut, et 2,1 % pour les cartes UEMOA ou 3 % hors UEMOA ([tarifs](https://kkiapay.me/tarifs/)). La documentation des frais confirme 1,5 % au Bénin, 1,9 % au Togo, en Côte d'Ivoire, au Niger et au Burkina Faso, et 1,3 % au Sénégal ([frais](https://docs.kkiapay.me/v1/paiements/frais)).

La documentation précise que les frais sont par défaut supportés par le client, mais qu'il est possible de demander à ce qu'ils soient à la charge du marchand ([frais](https://docs.kkiapay.me/v1/paiements/frais)). C'est une nuance importante : le taux affiché n'est pas directement comparable à celui de FedaPay si le client paie les frais en plus.

Le reversement vers un compte bancaire coûte **7 000 FCFA par reversement, quel que soit le montant**. Le reversement vers Mobile Money est gratuit, sauf Wave où 1 % s'applique ([reversements](https://docs.kkiapay.me/v1/paiements/remboursements)).

#### Onboarding

L'activation demande les informations personnelles, les informations d'entreprise et les documents administratifs. Pour une entreprise enregistrée au Bénin : numéro et copie du RCCM, numéro et copie de l'IFU, pièce d'identité du gérant. Pour un consultant individuel : IFU, justificatif de domicile et pièce d'identité ([activation](https://docs.kkiapay.me/v1/compte/activation-de-compte)). Kkiapay annonce une vérification sous 24 heures ([activation](https://docs.kkiapay.me/v1/compte/activation-de-compte)).

La sandbox est disponible depuis le tableau de bord, avec des numéros de test MTN, Moov et Celtiis au Bénin, et des cartes de test ([guide sandbox](https://docs.kkiapay.me/v1/compte/kkiapay-sandbox-guide-de-test)).

#### Webhooks et reversements

Kkiapay signe les webhooks avec l'en-tête `x-kkiapay-secret`, en utilisant le secret hash défini dans le tableau de bord ([webhooks](https://docs.kkiapay.me/v1/tableau-de-bord/webhook)). En cas d'échec, il tente 5 fois de suite, dans un intervalle de 500 ms incrémentable ([webhooks](https://docs.kkiapay.me/v1/tableau-de-bord/webhook)).

Le payload contient `transactionId`, `isPaymentSucces`, `method`, `amount`, `fees`, `performedAt` et `event` (`transaction.success` ou `transaction.failed`) ([webhooks](https://docs.kkiapay.me/v1/tableau-de-bord/webhook)). La documentation consultée ne décrit ni clé d'idempotence ni référence marchand unique équivalente à FedaPay : **non vérifié**.

Les fonds Mobile Money passent du solde d'opération au solde de disponibilité le jour même ; les cartes attendent 72 heures ([reversements](https://docs.kkiapay.me/v1/paiements/remboursements)). Le reversement peut être configuré par période (3, 7 ou 30 jours), par palier (à partir de 50 000 FCFA) ou instantané pour les marchands professionnels, dans la limite de 300 000 FCFA par semaine ([reversements](https://docs.kkiapay.me/v1/paiements/remboursements)).

#### Remboursements

Kkiapay documente les **reversements** (payouts), pas les remboursements clients. La page « Remboursements » de la documentation renvoie en réalité à la récupération des avoirs du marchand ([reversements](https://docs.kkiapay.me/v1/paiements/remboursements)). La capacité à rembourser une transaction carte ou Mobile Money est **non vérifiée**. À demander explicitement au support avant de choisir Kkiapay pour un parcours avec annulation.

### 1.4 CinetPay

CinetPay est un agrégateur souvent cité pour l'Afrique de l'Ouest. Ses pages publiques `cinetpay.com` et `docs.cinetpay.com` ont renvoyé une erreur 403 ou une erreur de transport lors de la recherche du 20 novembre 2026, y compris `https://cinetpay.com/tarifs`.

Par conséquent, les éléments suivants sont **non vérifiés** :

- la couverture exacte des wallets au Bénin ;
- les frais Mobile Money et carte ;
- l'existence et les limites de la sandbox ;
- la signature des webhooks et les mécanismes de rejeu ;
- les délais de settlement ;
- la procédure de remboursement.

CinetPay reste un candidat à évaluer si Nùdutin doit s'étendre hors du Bénin, mais il ne peut pas être recommandé sur la base des sources publiques consultées. La démarche à prévoir : demander une grille tarifaire écrite, un compte sandbox, la documentation des webhooks et la politique de remboursement.

### 1.5 PayDunya

PayDunya est présent au Bénin, avec une API HTTP/JSON, une sandbox et des IPN ([documentation](https://developers.paydunya.com/doc/FR/introduction)). Il couvre MTN Bénin, Moov Bénin et Celtiis Cash, ainsi que les cartes ([opérateurs disponibles](https://developers.paydunya.com/doc/FR/introduction)).

#### Tarifs

La grille publiée pour le Bénin est de **2,00 %** sur Mobile Money pour un flux mensuel de 200 à 99 999 999 FCFA, **1,85 %** de 100 à 500 millions de FCFA et **1,80 %** au-delà. Les cartes sont à **3,50 %**. Les payouts sont à **1,50 %** ([tarifs](https://paydunya.com/service-fees)). La page précise « Pas de frais d'abonnement ni d'installation requis » ([tarifs](https://paydunya.com/service-fees)).

PayDunya est donc plus cher que FedaPay et Kkiapay sur le Mobile Money béninois, mais moins cher que FedaPay sur la carte (3,50 % contre 3,60 %).

#### Intégration et webhooks

L'API propose un paiement avec redirection, recommandé dans 99 % des cas, et un paiement sans redirection via des endpoints dédiés ([HTTP/JSON](https://developers.paydunya.com/doc/FR/http_json)). La sandbox utilise des endpoints `sandbox-api` et des clés de test ([HTTP/JSON](https://developers.paydunya.com/doc/FR/http_json)).

L'IPN est un POST `application/x-www-form-urlencoded`. La réponse contient un champ `hash`, présenté comme le hash SHA-512 de la MasterKey du compte, destiné à vérifier que les données viennent de PayDunya ([HTTP/JSON](https://developers.paydunya.com/doc/FR/http_json)). Ce n'est pas une signature HMAC du corps de la requête : le hash est statique pour un compte donné. Il faut donc, en plus de le vérifier, **re-interroger l'API de statut** et dédupliquer par token de facture. Un paiement `pending` peut devenir `cancelled` après 24 heures ([HTTP/JSON](https://developers.paydunya.com/doc/FR/http_json)).

PayDunya met en avant une offre **Collect** pour les paiements récurrents ou de masse, avec automatisation des demandes de paiement ([Collect](https://paydunya.com/collect)). C'est une option à examiner pour l'abonnement restaurateur, mais l'API exacte de récurrence et les conditions ne sont pas détaillées dans la documentation consultée : **non vérifié**.

Les délais de reversement et la politique de remboursement PayDunya ne sont pas documentés dans les pages consultées : **non vérifiés**.

### 1.6 Intégrations directes des opérateurs

#### MTN MoMo API

MTN expose une API MoMo avec les produits suivants : Request Payment, Refund, Payment Status, Account Balance, Transfer et Transfer Status ([portail MoMo](https://momodeveloper.mtn.com/)). Le Bénin fait partie des pays couverts, avec l'environnement cible `mtnbenin`, la devise XOF et le portail développeur `developer-eu.momo.africa` ([guide de configuration production](https://momodevelopercommunity.mtn.com/how-to-59/momo-api-production-configuration-v2-542)).

Exigences :

- **Sandbox** : les credentials (UserId et CredentialToken) sont auto-générés via l'API de provisioning sandbox ([guide](https://momodevelopercommunity.mtn.com/how-to-59/momo-api-production-configuration-v2-542)).
- **Production** : il faut un KYC validé, un compte créé sur le portail développeur de production, et des credentials générés depuis le Partner Portal. Le lien du Partner Portal est spécifique au pays et fourni par le chargé de compte MTN ([guide](https://momodevelopercommunity.mtn.com/how-to-59/momo-api-production-configuration-v2-542)).
- **Callbacks** : l'API demande un `providerCallbackHost` et fonctionne avec OAuth 2.0 ([documentation API](https://momodeveloper.mtn.com/api-documentation/api-description)).

Les frais marchands au Bénin ne sont pas publiés sur le portail : **non vérifié**. L'intégration directe peut réduire le coût unitaire, mais elle ajoute un contrat, un KYC, une gestion de token OAuth, des webhooks spécifiques et une réconciliation propre à MTN.

#### Moov Money API

Moov Africa Bénin propose une offre marchand (« Devenir Marchand », « Paiement marchand ») et des services de paiement de masse ([Moov Money](https://www.moov-africa.bj/moov-money/), [Devenir Marchand](https://www.moov-africa.bj/devenir-marchand/)). Aucune documentation d'API publique, aucun portail développeur et aucune sandbox publique n'ont été trouvés sur le site officiel au 20 novembre 2026.

Il est probable qu'une intégration directe passe par un contrat commercial et une documentation transmise par Moov, mais les conditions, les frais, les webhooks et les délais sont **non vérifiés**. Pour un MVP, cela exclut Moov Money comme intégration directe.

#### Celtiis Cash

Celtiis expose une page « Intégration API » qui décrit un processus en 5 étapes ([Celtiis Cash API](https://www.celtiis.bj/particuliers/celtiis-cash/integration-api/)) :

1. Expression du besoin.
2. Signature d'un NDA.
3. Constitution du dossier avec les documents réglementaires : IFU, RCCM, CIP, décret de création ou lettre de nomination du premier responsable.
4. Signature du contrat adapté au profil : facturier, marchand ou agrégateur.
5. Intégration technique, avec accès au portail développeur après validation.

Les tarifs sont « transparents, compétitifs et adaptés au volume », mais obtenus sur devis ; la documentation technique est transmise après validation de l'expression de besoin ([Celtiis Cash API](https://www.celtiis.bj/particuliers/celtiis-cash/integration-api/)). Aucune sandbox publique n'est mentionnée.

Celtiis est donc adapté à un partenariat direct à moyen terme, pas à un démarrage rapide.

#### Synthèse des intégrations directes

| Opérateur | API publique | Sandbox publique | Prérequis production | Frais publiés | Complexité MVP |
|---|---|---|---|---|---|
| MTN MoMo | Oui, documentée | Oui, self-service | KYC, Partner Portal, chargé de compte | Non publiés | Moyenne à élevée |
| Moov Money | Non trouvée | Non trouvée | Contrat marchand | Non publiés | Élevée |
| Celtiis Cash | Oui, sur demande | Non | NDA, RCCM, IFU, CIP, contrat | Sur devis | Élevée |

Conclusion : une intégration directe n'est rationnelle qu'après avoir mesuré le volume et négocié les frais. Au MVP, elle multiplie les contrats et les points de défaillance sans preuve d'économie.

### 1.7 Recommandation pour le MVP

**Recommandation : un agrégateur unique, FedaPay en principal, avec une abstraction de fournisseur et Kkiapay comme second candidat.**

Pourquoi FedaPay :

- Une seule intégration couvre MTN, Moov, Celtiis, BMO, Coris et les cartes au Bénin ([méthodes de paiement](https://docs.fedapay.com/fr/payment-methods)).
- Pas d'abonnement, ce qui est décisif à faible volume ([tarifs](https://www.fedapay.com/pricing)).
- Sandbox immédiate, SDK PHP et Node.js, documentation en français ([documentation](https://docs.fedapay.com/)).
- Webhooks signés avec timestamp, rejeu et déduplication documentés ([webhooks](https://docs.fedapay.com/fr/integration-api/webhooks)).
- `merchant_reference` unique et recherche par référence, utiles pour la réconciliation ([gestion des collectes](https://docs.fedapay.com/fr/integration-api/collects-management)).
- Compte Marketplace avec sous-comptes et commissions, si Nùdutin doit reverser aux restaurants ([types de comptes](https://docs.fedapay.com/fr/introduction/compte)).
- Payouts vers Mobile Money disponibles sur demande, ce qui couvre les remboursements manuels hors MTN ([méthodes de paiement](https://docs.fedapay.com/fr/payment-methods), [tarifs](https://www.fedapay.com/pricing)).

Pourquoi garder Kkiapay :

- 1,5 % au Bénin contre 1,8 % chez FedaPay, soit 0,3 point d'écart ([Kkiapay, frais](https://docs.kkiapay.me/v1/paiements/frais)).
- Fonds Mobile Money disponibles le jour même, contre 72 heures chez FedaPay ([Kkiapay, reversements](https://docs.kkiapay.me/v1/paiements/remboursements), [FedaPay, fonds](https://docs.fedapay.com/fr/dashboard/funds)).
- Support local et sandbox avec numéros de test béninois ([sandbox](https://docs.kkiapay.me/v1/compte/kkiapay-sandbox-guide-de-test)).
- Mais abonnement de 9 900 FCFA HT par mois et 7 000 FCFA par reversement bancaire ([tarifs](https://kkiapay.me/tarifs/), [reversements](https://docs.kkiapay.me/v1/paiements/remboursements)).

Pourquoi pas PayDunya en principal :

- 2,00 % sur Mobile Money, soit 0,2 point de plus que FedaPay et 0,5 point de plus que Kkiapay ([tarifs](https://paydunya.com/service-fees)).
- IPN avec hash statique de MasterKey, moins robuste qu'une signature de payload, donc nécessite une revérification systématique ([HTTP/JSON](https://developers.paydunya.com/doc/FR/http_json)).
- Peu d'informations publiques sur les délais de reversement et les remboursements.
- Reste intéressant pour les paiements récurrents via Collect, à évaluer séparément.

Pourquoi pas les intégrations directes :

- Trois contrats, trois KYC, trois modèles de statut et trois systèmes de webhooks.
- MTN exige un KYC production et un chargé de compte ([guide](https://momodevelopercommunity.mtn.com/how-to-59/momo-api-production-configuration-v2-542)).
- Moov Money n'a pas de documentation publique.
- Celtiis demande un NDA et un dossier complet avant tout accès technique ([Celtiis](https://www.celtiis.bj/particuliers/celtiis-cash/integration-api/)).
- Les frais marchands ne sont pas publics, donc l'économie n'est pas démontrable avant négociation.

#### Simulation de coût

Hypothèse : 1 000 commandes par mois, panier moyen de 5 000 XOF, soit 5 000 000 XOF de volume, 100 % Mobile Money, un seul reversement bancaire par mois, et Kkiapay applique 1,5 % même lorsque le marchand supporte les frais (à confirmer avec Kkiapay).

| Prestataire | Commission | Abonnement | Reversement | Total mensuel | Remarque |
|---|---:|---:|---:|---:|---|
| FedaPay | 90 000 | 0 | 3 500 | **93 500 XOF** | Hypothèse : frais à la charge du marchand, pas d'abonnement |
| Kkiapay, frais à la charge du marchand | 75 000 | 9 900 | 7 000 | **91 900 XOF** | Le client ne paie pas les frais |
| Kkiapay, frais à la charge du client | 0 | 9 900 | 7 000 | **16 900 XOF** | Le client paie 75 000 XOF en plus |
| PayDunya | 100 000 | 0 | non vérifié | **100 000 XOF + payout** | Payout à 1,50 % si utilisé |
| CinetPay | non vérifié | non vérifié | non vérifié | non vérifié | Site inaccessible |

Sources des taux : [FedaPay](https://www.fedapay.com/pricing), [Kkiapay](https://kkiapay.me/tarifs/), [PayDunya](https://paydunya.com/service-fees).

Lecture : à 5 millions XOF par mois, FedaPay et Kkiapay se tiennent à quelques milliers de francs près si Kkiapay supporte les frais. Avec un seul reversement bancaire par mois, le point d'équilibre se situe vers **4,5 millions XOF de volume mensuel** : en dessous, FedaPay est moins cher grâce à l'absence d'abonnement ; au-dessus, Kkiapay devient compétitif. Si Kkiapay répercute les frais sur le client, le marchand paie beaucoup moins, mais le prix affiché au client augmente de 1,5 %, ce qui peut réduire la conversion. Ce choix est donc aussi un choix d'expérience utilisateur.

À 10 millions XOF par mois, l'écart de 0,3 point représente 30 000 XOF, ce qui absorbe l'abonnement et le coût du reversement Kkiapay. Une renégociation ou un basculement devient pertinent à partir de ce niveau, à condition que Kkiapay confirme ses capacités de remboursement et d'idempotence.

### 1.8 Points de vigilance pour l'implémentation

#### Idempotence

- Créer une référence de commande unique côté Nùdutin, par exemple `CMD-2026-000123`, et la passer dans `merchant_reference` chez FedaPay. La documentation indique qu'une référence déjà utilisée fait échouer la création ([gestion des collectes](https://docs.fedapay.com/fr/integration-api/collects-management)).
- Ajouter une contrainte `unique` en base sur `provider` + `provider_reference` et sur `order_id` pour le paiement actif.
- Ne jamais créer une nouvelle transaction sur simple clic de l'utilisateur : verrouiller la commande, réutiliser la transaction existante si elle est `pending`, et ne relancer qu'après expiration ou échec explicite.
- Chez Kkiapay, l'idempotence n'est pas documentée : **non vérifié**. Utiliser `transactionId` comme clé de déduplication et revérifier le statut avant toute action.

#### Webhooks

- Vérifier la signature avant de lire le payload. FedaPay utilise `X-FEDAPAY-SIGNATURE` avec un secret par endpoint et un timestamp ([webhooks](https://docs.fedapay.com/fr/integration-api/webhooks)).
- Répondre 2xx immédiatement, puis traiter dans une job queue. FedaPay recommande explicitement l'asynchrone ([webhooks](https://docs.fedapay.com/fr/integration-api/webhooks)).
- Dédupliquer par identifiant d'événement et par identifiant de transaction. FedaPay indique que le même événement peut arriver plusieurs fois ([webhooks](https://docs.fedapay.com/fr/integration-api/webhooks)).
- Chez Kkiapay, le secret est statique (`x-kkiapay-secret`). Un rejeu est possible si le secret fuite : dédupliquer et revérifier le statut via l'API ([webhooks](https://docs.kkiapay.me/v1/tableau-de-bord/webhook)).
- Chez PayDunya, le hash est le SHA-512 de la MasterKey, pas une signature du corps. Vérifier le hash puis revérifier le statut par l'API ([HTTP/JSON](https://developers.paydunya.com/doc/FR/http_json)).
- CinetPay : **non vérifié**.

#### Réconciliation

Prévoir trois niveaux :

1. **Temps réel** : webhook + polling de secours toutes les 30 à 60 secondes pour les transactions `pending`.
2. **Quotidien** : job qui récupère toutes les transactions de la veille via l'API, les compare à la table `payments`, et alerte sur les écarts.
3. **Mensuel** : rapprochement entre les settlements reçus, les frais prélevés et la comptabilité.

Tables minimales :

- `payments` : commande, fournisseur, référence fournisseur, montant, devise, statut, moyen de paiement, frais, dates.
- `payment_events` : événements bruts du fournisseur, append-only, avec `event_id`, `type`, `payload`, `received_at`, `processed_at`.
- `settlements` : lot de reversement, période, montant brut, frais, montant net, référence bancaire.
- `ledger_entries` : écritures comptables en partie double si le volume le justifie.

#### Remboursements

- FedaPay ne rembourse que via MTN Mobile Money ([remboursements](https://docs.fedapay.com/fr/dashboard/refunds)).
- Pour Moov, Celtiis et carte, prévoir un payout manuel ou un avoir, avec validation par un humain et journalisation.
- Kkiapay et PayDunya : **non vérifié**. Ne pas promettre de remboursement automatisé avant confirmation écrite.
- Afficher un délai de remboursement réaliste, par exemple 3 à 10 jours ouvrés, et le faire valider par le support.

#### Échecs et timeouts

- Les statuts `canceled` et `declined` ne sont pas finaux chez FedaPay ([gestion des collectes](https://docs.fedapay.com/fr/integration-api/collects-management)).
- Une transaction `pending` expire après 24 heures chez FedaPay, et devient `cancelled` après 24 heures chez PayDunya ([PayDunya](https://developers.paydunya.com/doc/FR/http_json)).
- Le client peut approuver le paiement sur son téléphone avec du retard. Le webhook peut arriver après le retour navigateur. Toujours se fier au webhook ou à l'API, jamais au retour utilisateur.
- Prévoir un état `payment_pending` distinct de `order_pending`, et une expiration avec relance.

#### Frais

- Décider qui supporte les frais : marchand ou client. Chez FedaPay, la grille affichée est une commission sur la collecte, et le régime de prise en charge est à confirmer avec le support ([tarifs](https://www.fedapay.com/pricing)). Chez Kkiapay, les frais sont par défaut portés par le client, avec possibilité de les mettre à la charge du marchand ([frais Kkiapay](https://docs.kkiapay.me/v1/paiements/frais)).
- Afficher le montant total payé par le client, frais inclus, avant validation. Un changement de régime de frais doit être visible dans le tunnel.
- Comptabiliser les frais séparément du chiffre d'affaires, et rapprocher les frais réels des frais théoriques.

#### Settlement et trésorerie

- FedaPay : 72 heures avant la balance, puis retrait (minimum 1 000 XOF, maximum 500 000 XOF, banque à partir de 53 500 XOF) ([fonds](https://docs.fedapay.com/fr/dashboard/funds)).
- Kkiapay : Mobile Money le jour même, carte à 72 heures, reversement par période, palier ou instantané selon l'offre ([reversements](https://docs.kkiapay.me/v1/paiements/remboursements)).
- PayDunya : **non vérifié**.
- Prévoir un fonds de roulement pour les remboursements et les reversements aux restaurants, surtout si le modèle est marketplace.

#### Conformité

- Vérifier que l'agrégateur est autorisé à opérer au Bénin et qu'il est adossé à un établissement agréé par la BCEAO. Le statut exact de chaque prestataire est à demander par écrit, il n'a pas été vérifié ici.
- Ne jamais stocker de données de carte. Utiliser le checkout hébergé ou le widget du prestataire pour rester hors du périmètre PCI DSS ([PCI SSC](https://www.pcisecuritystandards.org/)). Le niveau exact de conformité (SAQ A ou autre) est à valider avec le prestataire.
- Collecter le consentement du client pour le paiement et conserver une preuve de la transaction.
- Pour les données personnelles, vérifier les obligations applicables au Bénin (APDP) et les clauses de traitement des sous-traitants. Le détail juridique n'a pas été vérifié ici.
- Pour un modèle marketplace, formaliser le mandat de collecte et de reversement avec chaque restaurant.

## 2. Hébergement

### 2.1 Contraintes du projet

Le monorepo contient :

- **Next.js 15.5** pour le web, avec PWA, images optimisées et routes serveur.
- **Laravel 12** pour l'API JSON, avec queues, cron, workers et paiements.
- **Postgres 16 + PostGIS** pour les restaurants et la géolocalisation.
- **Redis 7** pour le cache et les queues.
- **Monorepo Turborepo + pnpm**, avec preview deployments souhaités.
- **Région proche du Bénin** : les listes de régions consultées ne mentionnent aucune région au Bénin. Les régions EU proposées sont Paris, Francfort et Amsterdam ([Vercel](https://vercel.com/docs/regions), [Render](https://render.com/docs/regions), [Railway](https://docs.railway.com/reference/regions), [Fly.io](https://docs.fly.io/about/pricing/)). La latence exacte vers Cotonou est à mesurer.

Points bloquants à vérifier pour chaque option : support de PostGIS, Redis managé, workers, cron, sauvegardes, TLS, domaines, logs, et facilité de déploiement d'un monorepo avec deux applications.

### 2.2 Comparatif

Les coûts sont des ordres de grandeur pour le pilote : 1 application Next.js, 1 API Laravel, 1 worker, 1 Postgres 1 Go, 1 Redis 256 Mo, trafic faible. Hors taxes, hors support, à la date du 20 novembre 2026.

| Option | Rôle | Coût pilote estimé | Région EU | PostGIS | Redis | Preview | Cron et workers | Sauvegardes | Logs | Charge ops |
|---|---|---|---|---|---|---|---|---|---|---|
| **Vercel Pro + Render** | Next.js + Laravel + DB | 63 à 88 $ | Paris (cdg1) + Francfort | Oui (Render) | Oui (Render Key Value) | Oui | Oui | PITR 3 j Hobby, 7 j Pro | 1 j Vercel, 7 à 14 j Render | Faible |
| **Railway** | Tout | 55 à 80 $ | Amsterdam | Via template PostGIS | Oui | PR environments | Oui | Optionnel, à configurer | 7 j Hobby, 30 j Pro | Faible à moyenne |
| **Fly.io** | Tout | 50 à 65 $ | Paris, Francfort | Oui sur Managed Postgres | Upstash | Non intégré, à vérifier | Oui | Inclus sur Managed Postgres | Non vérifié | Moyenne |
| **Hetzner + Coolify** | Tout | 18 à 25 € | Allemagne, Finlande | Auto-géré | Auto-géré | À construire | Oui | Add-on Hetzner + scripts | Auto-géré | Élevée |
| **Clever Cloud** | Tout | 20 à 40 € (est.) | Paris | Oui | Oui | Non vérifié | Oui | 7 j, PITR sur demande | Oui | Faible |
| **Scalingo** | Tout | 25 à 40 € | Paris | Oui | Oui | Review apps à vérifier | Oui | Quotidien + PITR | Oui | Faible |
| **AWS ou GCP** | Tout | 80 à 150 $ et plus (est.) | Paris, Francfort | Oui (RDS ou Cloud SQL) | Oui (ElastiCache ou Memorystore) | À construire | Oui | Oui | Oui | Élevée |

Sources : [Vercel, tarifs](https://vercel.com/pricing), [Vercel, régions](https://vercel.com/docs/regions), [Render, tarifs](https://render.com/pricing), [Render, régions](https://render.com/docs/regions), [Render, extensions Postgres](https://render.com/docs/postgresql-extensions), [Railway, tarifs](https://railway.com/pricing), [Railway, régions](https://docs.railway.com/reference/regions), [Railway, Postgres](https://docs.railway.com/guides/postgresql), [Fly.io, tarifs](https://docs.fly.io/about/pricing/), [Fly.io, Managed Postgres](https://docs.fly.io/postgres), [Hetzner, tarifs](https://www.hetzner.com/cloud/regular-performance/), [Coolify, auto-hébergement](https://coolify.io/docs/start-with-self-hosted), [Coolify, tarifs](https://coolify.io/pricing), [Clever Cloud, tarifs](https://www.clever.cloud/pricing/), [Clever Cloud, PostgreSQL](https://www.clever.cloud/developers/doc/deploy/databases/postgresql/), [Scalingo, tarifs](https://scalingo.com/pricing), [Scalingo, PostgreSQL](https://scalingo.com/databases/postgresql).

**Critères transverses** :

- **TLS et domaines** : Vercel, Render et Fly.io documentent les certificats TLS et les domaines personnalisés dans leurs pages tarifaires ([Vercel](https://vercel.com/pricing), [Render](https://render.com/pricing), [Fly.io](https://docs.fly.io/about/pricing/)). Pour Clever Cloud et Scalingo, à confirmer dans la console.
- **Monorepo** : Vercel et Render indiquent le support des monorepos dans leurs pages tarifaires ([Vercel](https://vercel.com/pricing), [Render](https://render.com/pricing)). Railway documente les environnements de PR et les watch paths, utiles pour un monorepo ([environnements](https://docs.railway.com/guides/environments)).
- **Logs** : la colonne « Logs » du tableau donne la rétention native. Elle est courte chez Vercel (1 jour en Pro), ce qui justifie un export vers Axiom ou Better Stack.

### 2.3 Analyse par option

#### Vercel + Render

**Vercel** héberge Next.js, avec les régions `cdg1` (Paris) et `fra1` (Francfort), le CDN, les preview deployments et les cron jobs ([déploiements](https://vercel.com/docs/deployments)). Le plan Pro coûte 20 $ par mois et par développeur, avec un crédit d'usage de 20 $ inclus selon la FAQ ([tarifs](https://vercel.com/pricing), [régions](https://vercel.com/docs/regions)). Les cron jobs sont inclus, mais le plan Hobby limite à une exécution par jour ; le plan Pro permet une exécution par minute ([cron](https://vercel.com/docs/cron-jobs/usage-and-pricing)). Les logs runtime sont conservés 1 jour en Pro, ou 30 jours avec l'option Observability Plus ([tarifs](https://vercel.com/pricing)).

**Point d'implémentation** : les fonctions Vercel s'exécutent par défaut dans `iad1` (Washington), pas à Paris. Il faut configurer explicitement la région `cdg1` pour les fonctions qui appellent l'API Laravel, sinon chaque appel traverse l'Atlantique ([régions](https://vercel.com/docs/regions)).

**Render** héberge Laravel, le worker, Postgres et Redis. Les services web commencent à 7 $ par mois pour 512 Mo, Postgres à 6 $ pour 256 Mo, Redis à 10 $ pour 256 Mo ([tarifs](https://render.com/pricing)). Le workspace Hobby est gratuit, le workspace Pro coûte 25 $ par mois et débloque les previews full-stack, l'autoscaling et 25 Go de bande passante ([tarifs](https://render.com/pricing)). Render propose la région de Francfort ([régions](https://render.com/docs/regions)) et PostGIS est disponible via `CREATE EXTENSION postgis` ([extensions](https://render.com/docs/postgresql-extensions)). Placer l'API, le worker, Postgres et Redis dans la même région, car les services de régions différentes ne communiquent pas par le réseau privé ([régions](https://render.com/docs/regions)).

**Avantages** : aucune administration de serveur, PostGIS et Redis managés, workers et cron natifs, previews, TLS et domaines inclus, documentation claire.

**Inconvénients** : deux fournisseurs à surveiller, deux factures, logs Vercel très courts sans option payante, et dépendance à la latence entre Paris et Francfort pour les appels serveur à serveur. Les services Render gratuits ne conviennent pas à la production.

**Coût pilote** :

- Option économique, pour un développeur : Vercel Pro 20 $ + Render workspace Hobby 0 $ + web 7 $ + worker 7 $ + Postgres 1 Go 19 $ + Redis 256 Mo 10 $ = **63 $**.
- Option recommandée, pour un développeur : Vercel Pro 20 $ + Render Pro 25 $ + les mêmes services 43 $ = **88 $**. Ajouter 20 $ par développeur supplémentaire sur Vercel.

#### Railway

Railway facture à l'usage : 5 $ par mois pour Hobby, 20 $ pour Pro, puis 20 $ par vCPU et 10 $ par Go de RAM par mois, volumes à 0,15 $ par Go ([tarifs](https://railway.com/pricing)). La région EU West est à Amsterdam ([régions](https://docs.railway.com/reference/regions)). Les environnements de PR existent et peuvent être limités aux services affectés dans un monorepo ([environnements](https://docs.railway.com/guides/environments)).

Postgres est déployé comme un template single-node. PostGIS n'est pas inclus par défaut : il faut utiliser le template PostGIS du marketplace ([Postgres](https://docs.railway.com/guides/postgresql)). Les sauvegardes et le PITR sont des fonctions optionnelles à activer sur les volumes ([Postgres](https://docs.railway.com/guides/postgresql)).

**Avantages** : simplicité, PR environments, bon pour un monorepo, tarification à la seconde.

**Inconvénients** : Postgres et PostGIS demandent une configuration supplémentaire, les sauvegardes ne sont pas activées par défaut, et le coût devient moins prévisible à mesure que l'usage monte. Les logs sont conservés 7 jours en Hobby et 30 jours en Pro ([tarifs](https://railway.com/pricing)).

#### Fly.io

Fly.io n'a pas de free tier. La plus petite machine always-on coûte 2,19 $ par mois, une machine 512 Mo coûte 3,69 $, et Managed Postgres démarre à 38 $ par mois pour le plan Basic ([tarifs](https://docs.fly.io/about/pricing/)). Managed Postgres inclut les sauvegardes, le failover, le chiffrement et PostGIS si l'extension est activée au provisioning ([Managed Postgres](https://docs.fly.io/postgres)). Les régions incluent Paris (`cdg`) et Francfort (`fra`) ([tarifs](https://docs.fly.io/about/pricing/)).

**Avantages** : bon contrôle, machines légères, Postgres HA managé, PostGIS, prix correct pour un petit service.

**Inconvénients** : pas de mécanisme de preview deployments équivalent à Vercel ou Render documenté dans les pages consultées, opérations plus manuelles, Redis via Upstash facturé séparément, et le coût du Managed Postgres domine rapidement. Pour un pilote, l'ensemble application + worker + Postgres + Redis tourne autour de 50 à 65 $.

#### Hetzner + Coolify

Hetzner propose des serveurs CPX22 à 16,99 € par mois en Finlande ou 19,99 € en Allemagne, avec 2 vCPU, 4 Go de RAM et 80 Go de NVMe, prix incluant IPv4 ([Hetzner](https://www.hetzner.com/cloud/regular-performance/)). Les sauvegardes commencent à 1,10 € par mois et offrent 7 slots ([Hetzner](https://www.hetzner.com/cloud/regular-performance/)). Coolify s'auto-héberge gratuitement et demande au minimum 2 vCPU, 2 Go de RAM et 10 Go de disque ([Coolify, installation](https://coolify.io/docs/start-with-self-hosted), [Coolify, tarifs](https://coolify.io/pricing)).

**Avantages** : coût très bas, contrôle total, pas de limite de sièges, bonne souveraineté des données en Europe.

**Inconvénients** : vous exploitez Postgres, Redis, les sauvegardes, les mises à jour de sécurité, le TLS, la supervision et le failover. Un seul serveur est un point de défaillance unique. Les sauvegardes Hetzner sont des copies du disque, pas un PITR Postgres. Pour un service qui encaisse des paiements, il faut au minimum une sauvegarde externalisée testée et une procédure de restauration.

**Coût** : environ 17 à 20 € de serveur, plus 1 à 4 € de sauvegarde, soit 18 à 24 € par mois, hors temps d'exploitation.

#### Clever Cloud

Clever Cloud est un PaaS français avec des applications PHP et Laravel, PostgreSQL, Redis et des régions en France ([tarifs](https://www.clever.cloud/pricing/)). PostgreSQL est disponible dès 4,90 € par mois pour une instance XXS 512 Mo, avec sauvegarde quotidienne gratuite et 7 jours de rétention ; le PITR est disponible sur demande via le support ([PostgreSQL](https://www.clever.cloud/developers/doc/deploy/databases/postgresql/)). PostGIS fait partie des extensions par défaut ([PostgreSQL](https://www.clever.cloud/developers/doc/deploy/databases/postgresql/)).

**Avantages** : souveraineté française, PostGIS inclus, sauvegardes et PITR, support humain, déploiement Git simple.

**Inconvénients** : le prix exact d'une application PHP dépend de la taille des instances et n'est pas visible sans le calculateur ; les preview deployments ne sont pas documentés dans les pages consultées : **non vérifié**. Le coût pilote est estimé entre 20 et 40 € par mois.

#### Scalingo

Scalingo est un PaaS français basé à Paris, avec des conteneurs à partir de 7,20 € par mois pour 512 Mo, et des bases PostgreSQL avec sauvegardes quotidiennes, PITR et extensions dont PostGIS ([tarifs](https://scalingo.com/pricing), [PostgreSQL](https://scalingo.com/databases/postgresql)). Les plans Starter ont un SLA de 98 %, les plans Business 99,96 % ([PostgreSQL](https://scalingo.com/databases/postgresql)).

**Avantages** : Paris, PostGIS, PITR, bonne intégration Laravel, support francophone.

**Inconvénients** : les prix des bases et des conteneurs sont moins lisibles sans le calculateur, et les review apps ne sont pas détaillées dans les pages consultées : **non vérifié**. Coût pilote estimé entre 25 et 40 € par mois.

#### AWS et GCP

AWS et GCP offrent Postgres managé (RDS ou Cloud SQL), Redis (ElastiCache ou Memorystore), CDN, workers et régions à Paris ou Francfort ([AWS RDS](https://aws.amazon.com/rds/pricing/), [GCP Cloud SQL](https://cloud.google.com/sql/pricing)). Ce sont les options les plus flexibles, mais aussi les plus complexes : réseau, IAM, security groups, sauvegardes, coûts de sortie et multiplicité des services.

Pour un pilote de 10 à 50 restaurants, le coût se situe généralement entre 80 et 150 $ par mois à périmètre égal, et l'équipe passe du temps sur l'infrastructure plutôt que sur le produit. Ce chiffre est une estimation, pas un devis : **non vérifié**. AWS et GCP deviennent pertinents à partir d'un volume ou de contraintes de conformité qui justifient l'effort.

### 2.4 Recommandation

#### Pilote de 10 à 50 restaurants

**Recommandation : Vercel Pro + Render, avec le workspace Render Pro pour les previews full-stack.**

- Next.js sur Vercel, région `cdg1` (Paris).
- Laravel, worker et cron sur Render, région Francfort.
- Postgres 1 Go avec PostGIS sur Render.
- Redis 256 Mo sur Render.
- Preview deployments pour les branches, avec une base de preview séparée ou une base de staging.
- Coût cible : **88 $ par mois** hors taxes, hors observabilité.

Si le budget est serré, le workspace Render Hobby suffit pour démarrer et fait tomber le coût à **63 $ par mois**, mais les previews full-stack ne sont pas disponibles et l'autoscaling manque. Pour une équipe de deux développeurs, les 25 $ supplémentaires du workspace Pro sont généralement rentabilisés par les previews.

**Pourquoi ce choix** :

- C'est le moins d'exploitation pour une petite équipe.
- PostGIS et Redis sont managés.
- Les workers et le cron sont natifs, ce qui couvre les webhooks, les relances et les rappels de commande.
- Les previews et les rollbacks sont intégrés.
- Le coût reste sous la barre des 100 $ par mois, ce qui est négligeable face au risque d'un serveur mal sauvegardé.

**Alternative la moins chère** : Hetzner CPX22 + Coolify à 18 à 25 € par mois. À ne retenir que si quelqu'un assume explicitement l'exploitation, les sauvegardes testées et la supervision. Pour un service de paiement, ce n'est pas un choix par défaut.

**Alternative souveraine** : Clever Cloud ou Scalingo, autour de 25 à 40 € par mois, si la localisation française et le support francophone sont des critères prioritaires. Vérifier les previews et le coût exact avant de s'engager.

#### Montée en charge

À partir de 5 000 à 10 000 commandes par mois, ou si le worker prend du retard, passer à :

- Render Pro ou Scale, avec au moins 2 instances web et 2 workers.
- Postgres 4 Go avec PITR 7 jours, puis HA si le budget le permet.
- Redis 1 Go dédié aux queues et au cache.
- Vercel Pro avec surveillance de l'usage, voire Enterprise si les besoins de sécurité augmentent.
- Ou AWS/GCP si l'équipe a déjà l'expertise ou si un client l'exige.

À partir de 50 000 commandes par mois, le sujet n'est plus l'hébergement mais l'architecture : files d'attente, idempotence, base de données, partitionnement des événements, CDN, et astreinte. Un Postgres unique et un worker unique ne suffisent plus.

### 2.5 Incertitudes

- Les prix Vercel, Render, Railway, Fly, Hetzner, Clever Cloud et Scalingo changent régulièrement. Les montants ci-dessus doivent être recalculés avec les calculateurs officiels avant achat.
- Les coûts de bande passante, de build et de logs peuvent dépasser les inclusions. Vercel facture la bande passante au-delà de 1 To en Pro, Render au-delà de 25 Go en Pro, Railway à 0,05 $ par Go ([Vercel](https://vercel.com/pricing), [Render](https://render.com/pricing), [Railway](https://railway.com/pricing)).
- Les prix sont hors taxes. La TVA et les taxes locales s'ajoutent.
- La latence Paris ou Francfort vers Cotonou n'a pas été mesurée. Elle doit être testée avec un vrai trafic avant de figer la région.
- Les previews Render, Clever Cloud et Scalingo n'ont pas toutes été vérifiées dans la documentation. À confirmer avec chaque fournisseur.
- Le support de PostGIS sur Railway passe par un template communautaire, pas par le template Postgres par défaut. Il faut le tester avant de s'engager.

## 3. Monitoring, logs et alerting

### 3.1 Ce que fait Sentry, et ce qu'il ne fait pas

**Sentry** est une plateforme de suivi des erreurs et des performances. Ses briques principales sont ([Sentry](https://sentry.io/)) :

- **Error Monitoring** : capture les exceptions, les regroupe en *issues*, et ajoute le contexte (stack trace, release, utilisateur, requête).
- **Tracing** : suit une requête à travers le front, l'API et la base, avec des spans et des durées.
- **Logs** : centralise des logs applicatifs et les corrèle aux erreurs.
- **Application Metrics** : compteurs, jauges et distributions.
- **Session Replay** : reproduction vidéo de la session utilisateur.
- **Cron Monitoring** et **Uptime Monitoring** : vérifie que les jobs et les endpoints répondent.
- **Profiling** : analyse les fonctions lentes.

Sentry s'intègre officiellement à Laravel via `sentry/sentry-laravel` ([docs Laravel](https://docs.sentry.io/platforms/php/guides/laravel/)) et à Next.js via `@sentry/nextjs` ([docs Next.js](https://docs.sentry.io/platforms/javascript/guides/nextjs/)).

**Ce que Sentry ne fait pas** :

- Ce n'est pas un historique complet de tous les événements métier. Il regroupe les erreurs en issues, applique des quotas et de la rétention, et peut échantillonner les traces ([tarifs](https://sentry.io/pricing/)).
- Ce n'est pas un journal d'audit comptable ou réglementaire. Il ne remplace pas une table `order_events` avec acteur, avant/après et horodatage.
- Ce n'est pas un entrepôt de données. Les requêtes analytiques sur des mois de commandes ne sont pas son usage principal.
- Ce n'est pas un SIEM. Il ne corrèle pas les événements de sécurité sur toute l'infrastructure.
- Ce n'est pas un outil de réconciliation financière. Il ne connaît pas les settlements, les frais ou les écarts de caisse.

Pour Nùdutin, Sentry doit répondre à la question « pourquoi cette requête a échoué ? », pas à la question « qu'est-il arrivé à la commande 123 ? ». La seconde question se traite en base.

### 3.2 Comparatif

| Outil | Erreurs | Logs structurés | Uptime | Rétention | Offre gratuite | Laravel | Next.js | Prix indicatif |
|---|---|---|---|---|---|---|---|---|
| **Sentry** | Oui, regroupement en issues | Oui, 5 Go inclus | Oui, 1 moniteur | 30 j en gratuit, jusqu'à 90 j en Team | 5 000 erreurs, 5 Go logs, 1 utilisateur | SDK officiel | SDK officiel | 26 $/mois en Team, facturé annuellement |
| **Better Stack** | Oui, compatible SDK Sentry | Oui | Oui | 90 j pour les erreurs, 30 j pour les logs en Nano | 100 000 exceptions, 3 Go logs 3 j, 10 moniteurs | Via SDK Sentry ou OTel | Via OTel ou HTTP | 30 $/mois en Nano EU |
| **Axiom** | Partiel, pas d'error tracker dédié | Oui | Non | 30 j en gratuit, configurable en Cloud | 25 Go stockage, 30 j | Via OTel ou HTTP | SDK officiel | 25 $/mois + usage |
| **Grafana Cloud** | Partiel, APM via OTel | Oui | Oui, Synthetic Monitoring | 14 j en gratuit, 30 j en Pro | 50 Go logs, 14 j | Via OTel | Via OTel | 19 $/mois + usage |
| **UptimeRobot** | Non | Non | Oui | 3 mois en gratuit, 12 à 24 mois en payant | 50 moniteurs, 5 min | N/A | N/A | 9 à 10 €/mois en Solo |

Sources : [Sentry, tarifs](https://sentry.io/pricing/), [Better Stack, tarifs](https://betterstack.com/pricing), [Axiom, tarifs](https://axiom.co/pricing), [Axiom, Next.js](https://axiom.co/docs/send-data/nextjs), [Axiom, OpenTelemetry](https://axiom.co/docs/send-data/opentelemetry), [Grafana Cloud, tarifs](https://grafana.com/pricing/), [UptimeRobot, tarifs](https://uptimerobot.com/pricing/).

Précisions :

- **Sentry** : le plan Team inclut 50 000 erreurs, 5 Go de logs, 5 millions de spans et 1 moniteur d'uptime, avec une rétention de 90 jours ([tarifs](https://sentry.io/pricing/)). Le plan gratuit est limité à un utilisateur et 5 000 erreurs.
- **Better Stack** : l'offre gratuite inclut 100 000 exceptions, 3 Go de logs conservés 3 jours, 10 moniteurs et 1 status page ([tarifs](https://betterstack.com/pricing)). Le bundle Nano Europe coûte 30 $ par mois pour 40 Go de logs, traces et métriques, avec 30 jours de rétention. L'ingestion au-delà coûte 0,10 $ par Go en Europe, et la rétention 0,05 $ par Go par mois ([tarifs](https://betterstack.com/pricing)).
- **Axiom** : le plan Personal est gratuit et inclut 25 Go de stockage, 500 Go de compute d'ingestion et 30 jours de rétention. Le plan Cloud coûte 25 $ par mois plus l'usage, avec 100 Go de stockage inclus ([tarifs](https://axiom.co/pricing)). Axiom n'est pas un error tracker au sens de Sentry : il excelle sur les logs et les traces, pas sur le regroupement d'issues.
- **Grafana Cloud** : le plan gratuit inclut 50 Go de logs par mois avec 14 jours de rétention. Le plan Pro coûte 19 $ par mois plus l'usage, avec 30 jours de rétention pour les logs ([tarifs](https://grafana.com/pricing/)). C'est puissant mais plus orienté équipe SRE, avec une courbe d'apprentissage plus raide.
- **UptimeRobot** : le plan gratuit offre 50 moniteurs avec une vérification toutes les 5 minutes. Le plan Solo à 9 ou 10 € par mois passe à 60 secondes, 10 moniteurs et 12 mois de rétention ([tarifs](https://uptimerobot.com/pricing/)). C'est le moins cher pour l'uptime pur, mais il ne fait ni erreurs ni logs applicatifs.

### 3.3 Recommandation pour Nùdutin

**Combinaison recommandée au pilote** :

1. **Sentry Team** pour les erreurs, les traces et le contexte de release. Coût : 26 $ par mois facturé annuellement.
2. **Better Stack gratuit** pour les logs structurés et l'alerte de base, ou **Axiom Personal** si vous préférez une interface de requête plus puissante. Coût : 0 $.
3. **UptimeRobot gratuit** pour les monitors HTTP et la page de statut. Coût : 0 $.
4. **Journal d'audit métier dans Postgres** pour les commandes, paiements, abonnements et remboursements.

Coût total : **26 $ par mois**, hors usage exceptionnel.

Si les 3 Go de logs sur 3 jours de Better Stack ne suffisent pas, passer à **Better Stack Nano EU à 30 $** ou **Axiom Cloud à 25 $ plus usage**. Le choix entre les deux dépend de la familiarité de l'équipe avec SQL et APL. Axiom est plus agréable pour requêter, Better Stack est plus intégré (logs, erreurs, uptime, incidents).

**Si l'équipe veut un seul fournisseur** : Better Stack peut remplacer Sentry, UptimeRobot et le stockage de logs, avec 100 000 exceptions gratuites et une compatibilité SDK Sentry ([tarifs](https://betterstack.com/pricing)). C'est séduisant pour la simplicité, mais le regroupement d'erreurs et l'écosystème Sentry restent plus matures. Pour un pilote, Sentry plus les offres gratuites est un meilleur compromis.

**Ce qu'il faut alerter** :

- Taux d'erreur 5xx de l'API au-dessus d'un seuil, par exemple 1 % sur 5 minutes.
- Échec de webhook de paiement, ou webhook non traité depuis plus de 5 minutes.
- Commande payée mais non confirmée, ou paiement approuvé sans commande.
- Job de réconciliation en échec ou en retard.
- Cron de rappel de commande non exécuté.
- Certificat TLS expiré ou endpoint qui ne répond plus.
- Pic de latence p95 de l'API.

### 3.4 Journal d'audit métier

Le journal d'audit est la mémoire du produit. Il doit être indépendant de Sentry et survivre à une purge de logs.

Événements à journaliser :

- `order.created`, `order.confirmed`, `order.cancelled`, `order.refunded`.
- `payment.initiated`, `payment.approved`, `payment.declined`, `payment.expired`, `payment.refunded`.
- `subscription.started`, `subscription.renewed`, `subscription.suspended`, `subscription.cancelled`.
- `restaurant.verified`, `restaurant.suspended`.
- `payout.created`, `payout.sent`, `payout.failed`.

Colonnes minimales :

- `id`, `occurred_at`, `actor_type`, `actor_id`.
- `entity_type`, `entity_id`.
- `event_type`.
- `before` et `after` en JSONB, ou `payload` pour les événements immuables.
- `request_id`, `trace_id`, `ip`, `user_agent`.
- `source` (`api`, `webhook`, `admin`, `cron`).

Contraintes :

- Table append-only : pas de `UPDATE`, pas de `DELETE`.
- Index sur `(entity_type, entity_id, occurred_at)` et sur `event_type`.
- Partitionnement par mois si le volume dépasse quelques millions de lignes.
- Export mensuel vers un stockage objet pour l'archivage.
- Durée de conservation à fixer avec le comptable et le juriste. Ne pas inventer un chiffre réglementaire.

Ce journal permet de répondre à « qui a annulé cette commande, quand, et pourquoi » sans dépendre de Sentry, et de rapprocher les paiements des commandes.

### 3.5 Ordres de prix

| Poste | Pilote | Montée en charge |
|---|---:|---:|
| Sentry Team | 26 $/mois | 80 $/mois en Business, ou plus selon le volume |
| Better Stack | 0 $ en gratuit, 30 $ en Nano EU | 120 $ en Micro EU |
| Axiom | 0 $ en Personal, 25 $ + usage en Cloud | 100 $ + usage |
| Grafana Cloud | 0 $ en gratuit, 19 $ + usage en Pro | 100 $ + usage |
| UptimeRobot | 0 $ en gratuit, 9 à 10 € en Solo | 30 à 35 € en Team |
| Total recommandé | 26 $/mois | 150 à 250 $/mois |

Les prix sont ceux affichés le 20 novembre 2026 et peuvent changer. Les montants de montée en charge sont des estimations, pas des devis.

## 4. Recommandation finale

### 4.1 Paiements

- **Principal** : FedaPay, compte Business ou Marketplace selon le modèle de reversement aux restaurants.
- **Second candidat** : Kkiapay, à benchmarker dès que le volume dépasse quelques millions de XOF par mois, ou si le settlement rapide est critique.
- **À évaluer plus tard** : PayDunya pour les paiements récurrents, CinetPay si expansion multi-pays, intégrations directes si le volume justifie une négociation de frais.
- **Architecture** : interface `PaymentProvider`, `payments`, `payment_events`, `settlements`, `ledger_entries`, réconciliation quotidienne, webhooks idempotents, aucun stockage de données de carte.
- **À documenter avant le code** : politique de remboursement, qui paie les frais, délai de reversement, traitement des commandes payées mais non confirmées.

### 4.2 Hébergement

- **Pilote** : Vercel Pro + Render Pro, environ 88 $ par mois, ou Render Hobby pour 63 $ si les previews full-stack ne sont pas nécessaires.
- **Alternative économique** : Hetzner + Coolify, 18 à 25 € par mois, uniquement avec une personne responsable de l'exploitation et des sauvegardes testées.
- **Alternative souveraine** : Clever Cloud ou Scalingo, 25 à 40 € par mois, si la localisation française est un critère.
- **Montée en charge** : Render Pro/Scale ou AWS/GCP, avec Postgres HA, Redis dédié, workers séparés et PITR.

### 4.3 Monitoring

- Sentry Team pour les erreurs et les traces.
- Better Stack gratuit ou Axiom Personal pour les logs.
- UptimeRobot gratuit pour l'uptime.
- Journal d'audit métier dans Postgres, append-only.
- Alertes sur les webhooks de paiement, la réconciliation, les crons et le taux d'erreur.

### 4.4 Coût total pilote

| Poste | Coût mensuel |
|---|---:|
| Hébergement Vercel + Render | 63 à 88 $ |
| Sentry Team | 26 $ |
| Logs Better Stack ou Axiom | 0 $ |
| UptimeRobot | 0 $ |
| Total | 89 à 114 $ |

À comparer au coût d'un incident de paiement non détecté ou d'une base non sauvegardée. Le pilote peut absorber ce budget sans difficulté.

## 5. Questions ouvertes

1. **Entité et KYC** : Nùdutin encaisse-t-il en son nom (compte Business) ou pour le compte des restaurants (compte Marketplace avec sous-comptes) ? La réponse change le contrat, les documents et le flux de reversement.
2. **Qui paie les frais** : le client, le restaurant ou la plateforme ? Chez Kkiapay, le régime par défaut est différent de FedaPay, et cela change le prix affiché et la conversion.
3. **Remboursements hors MTN** : quel processus pour Moov, Celtiis et carte ? FedaPay ne documente que MTN. Un payout manuel est-il acceptable, ou faut-il un second prestataire ?
4. **Abonnement restaurateur** : prélèvement automatique ou facture mensuelle avec relance ? Aucune API de récurrence n'a été trouvée dans la documentation consultée de FedaPay et de Kkiapay. PayDunya Collect est à évaluer.
5. **Fréquence de reversement** : quotidienne, hebdomadaire ou mensuelle ? Quel fonds de roulement pour absorber les 72 heures de FedaPay et les remboursements ?
6. **Volume et panier moyen** : les hypothèses de 1 000 commandes par mois à 5 000 XOF sont-elles réalistes ? Le choix FedaPay/Kkiapay dépend du volume.
7. **Expansion géographique** : le Bénin seul pendant 12 mois, ou Côte d'Ivoire et Togo dès la première année ? FedaPay couvre 5 pays ; la couverture CinetPay reste à vérifier.
8. **Souveraineté et conformité** : existe-t-il une exigence de données en France, au Bénin, ou dans l'UEMOA ? Cela peut écarter Vercel/Render au profit de Clever Cloud ou Scalingo.
9. **Astreinte** : qui répond à une alerte à 22 heures ? Sans réponse, un monitoring sophistiqué ne sert à rien.
10. **Paiement des restaurants** : virement manuel, payout Mobile Money ou split automatique ? Le compte Marketplace FedaPay est la seule option documentée ici, mais il faut vérifier les frais et les délais.

## Sources

Toutes les sources ont été consultées le 20 novembre 2026.

### Paiements

- FedaPay, page d'accueil : https://www.fedapay.com/
- FedaPay, tarifs : https://www.fedapay.com/pricing
- FedaPay, documentation : https://docs.fedapay.com/
- FedaPay, moyens de paiement : https://docs.fedapay.com/fr/payment-methods
- FedaPay, création de compte : https://docs.fedapay.com/fr/introduction/createaccount
- FedaPay, types de comptes : https://docs.fedapay.com/fr/introduction/compte
- FedaPay, gestion des collectes : https://docs.fedapay.com/fr/integration-api/collects-management
- FedaPay, webhooks : https://docs.fedapay.com/fr/integration-api/webhooks
- FedaPay, récupération des fonds : https://docs.fedapay.com/fr/dashboard/funds
- FedaPay, remboursements : https://docs.fedapay.com/fr/dashboard/refunds
- FedaPay, SDK : https://docs.fedapay.com/fr/sdks/overview
- Kkiapay, documentation : https://docs.kkiapay.me/v1/master.md
- Kkiapay, tarifs : https://kkiapay.me/tarifs/
- Kkiapay, frais : https://docs.kkiapay.me/v1/paiements/frais
- Kkiapay, méthodes de paiement : https://docs.kkiapay.me/v1/paiements/methodes-de-paiement
- Kkiapay, reversements : https://docs.kkiapay.me/v1/paiements/remboursements
- Kkiapay, activation : https://docs.kkiapay.me/v1/compte/activation-de-compte
- Kkiapay, sandbox : https://docs.kkiapay.me/v1/compte/kkiapay-sandbox-guide-de-test
- Kkiapay, webhooks : https://docs.kkiapay.me/v1/tableau-de-bord/webhook
- CinetPay, tarifs : https://cinetpay.com/tarifs (inaccessible, HTTP 403)
- CinetPay, site : https://cinetpay.com/ (inaccessible, HTTP 403)
- PayDunya, tarifs : https://paydunya.com/service-fees
- PayDunya, documentation : https://developers.paydunya.com/doc/FR/introduction
- PayDunya, HTTP/JSON et IPN : https://developers.paydunya.com/doc/FR/http_json
- PayDunya, Collect : https://paydunya.com/collect
- MTN MoMo, portail : https://momodeveloper.mtn.com/
- MTN MoMo, documentation API : https://momodeveloper.mtn.com/api-documentation/api-description
- MTN MoMo, configuration production : https://momodevelopercommunity.mtn.com/how-to-59/momo-api-production-configuration-v2-542
- Moov Africa Bénin, Moov Money : https://www.moov-africa.bj/moov-money/
- Moov Africa Bénin, devenir marchand : https://www.moov-africa.bj/devenir-marchand/
- Celtiis Cash, intégration API : https://www.celtiis.bj/particuliers/celtiis-cash/integration-api/
- PCI SSC : https://www.pcisecuritystandards.org/

### Hébergement

- Vercel, tarifs : https://vercel.com/pricing
- Vercel, régions : https://vercel.com/docs/regions
- Vercel, déploiements : https://vercel.com/docs/deployments
- Vercel, cron : https://vercel.com/docs/cron-jobs/usage-and-pricing
- Vercel, plan Hobby : https://vercel.com/docs/plans/hobby
- Render, tarifs : https://render.com/pricing
- Render, régions : https://render.com/docs/regions
- Render, extensions Postgres : https://render.com/docs/postgresql-extensions
- Railway, tarifs : https://railway.com/pricing
- Railway, régions : https://docs.railway.com/reference/regions
- Railway, Postgres : https://docs.railway.com/guides/postgresql
- Railway, environnements : https://docs.railway.com/guides/environments
- Fly.io, tarifs : https://docs.fly.io/about/pricing/
- Fly.io, Managed Postgres : https://docs.fly.io/postgres
- Hetzner, cloud : https://www.hetzner.com/cloud/
- Hetzner, regular performance : https://www.hetzner.com/cloud/regular-performance/
- Coolify, auto-hébergement : https://coolify.io/docs/start-with-self-hosted
- Coolify, tarifs : https://coolify.io/pricing
- Clever Cloud, tarifs : https://www.clever.cloud/pricing/
- Clever Cloud, PostgreSQL : https://www.clever.cloud/developers/doc/deploy/databases/postgresql/
- Scalingo, tarifs : https://scalingo.com/pricing
- Scalingo, PostgreSQL : https://scalingo.com/databases/postgresql
- AWS, RDS : https://aws.amazon.com/rds/pricing/
- GCP, Cloud SQL : https://cloud.google.com/sql/pricing

### Monitoring

- Sentry, tarifs : https://sentry.io/pricing/
- Sentry, Laravel : https://docs.sentry.io/platforms/php/guides/laravel/
- Sentry, Next.js : https://docs.sentry.io/platforms/javascript/guides/nextjs/
- Better Stack, tarifs : https://betterstack.com/pricing
- Better Stack, documentation logs : https://betterstack.com/docs/logs/start/
- Axiom, tarifs : https://axiom.co/pricing
- Axiom, Next.js : https://axiom.co/docs/send-data/nextjs
- Axiom, OpenTelemetry : https://axiom.co/docs/send-data/opentelemetry
- Grafana Cloud, tarifs : https://grafana.com/pricing/
- UptimeRobot, tarifs : https://uptimerobot.com/pricing/

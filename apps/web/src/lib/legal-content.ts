/**
 * Contenu des pages légales publiques (#52), en français uniquement.
 *
 * Les textes sont des brouillons : aucune entité, adresse, immatriculation,
 * hébergeur ni responsable de traitement n'est inventé. Chaque information
 * inconnue est un champ `field`, affiché « À compléter » par la page.
 * La date de révision est la source unique du sitemap et de l'affichage.
 */

export const LEGAL_REVISION_DATE = "2026-11-23";

export const legalSlugs = [
  "mentions-legales",
  "confidentialite",
  "cookies",
  "conditions-utilisation",
] as const;

export type LegalSlug = (typeof legalSlugs)[number];

export type LegalBlock =
  | { readonly kind: "paragraph"; readonly text: string }
  | { readonly kind: "list"; readonly items: readonly string[] }
  | { readonly kind: "field"; readonly label: string };

export interface LegalSection {
  readonly id: string;
  readonly heading: string;
  readonly blocks: readonly LegalBlock[];
}

export interface LegalDocument {
  readonly slug: LegalSlug;
  readonly title: string;
  readonly description: string;
  readonly intro: readonly string[];
  readonly sections: readonly LegalSection[];
}

export const LEGAL_DOCUMENTS: Record<LegalSlug, LegalDocument> = {
  "mentions-legales": {
    slug: "mentions-legales",
    title: "Mentions légales",
    description:
      "Éditeur, responsable de la publication, hébergeur et propriété intellectuelle du site Nùdutin.",
    intro: [
      "Nùdutin est un service de découverte de restaurants à Cotonou. Ce document identifie l'éditeur du site et les responsabilités qui s'y attachent.",
      "Il s'agit d'un texte de travail : aucune entité juridique n'est encore renseignée et ce document n'a pas été validé par un professionnel du droit.",
    ],
    sections: [
      {
        id: "editeur",
        heading: "Éditeur du site",
        blocks: [
          {
            kind: "paragraph",
            text: "Le site est édité par :",
          },
          {
            kind: "field",
            label: "Nom ou raison sociale de l'éditeur",
          },
          {
            kind: "field",
            label: "Forme juridique et capital social, si applicable",
          },
          {
            kind: "field",
            label: "Numéro d'immatriculation au RCCM",
          },
          {
            kind: "field",
            label: "Numéro d'identification fiscale (IFU)",
          },
          {
            kind: "field",
            label: "Adresse du siège social",
          },
          {
            kind: "field",
            label: "Adresse e-mail de contact",
          },
          {
            kind: "field",
            label: "Numéro de téléphone",
          },
          {
            kind: "paragraph",
            text: "Ces informations restent volontairement absentes tant qu'elles ne sont pas connues. Elles doivent être complétées avant toute ouverture publique.",
          },
        ],
      },
      {
        id: "publication",
        heading: "Responsable de la publication",
        blocks: [
          {
            kind: "field",
            label:
              "Nom et coordonnées du responsable de la publication",
          },
        ],
      },
      {
        id: "hebergement",
        heading: "Hébergement",
        blocks: [
          {
            kind: "field",
            label: "Nom, adresse et contact de l'hébergeur",
          },
          {
            kind: "paragraph",
            text: "L'hébergement du site n'est pas encore choisi. Cette information sera ajoutée dès que le prestataire sera retenu.",
          },
        ],
      },
      {
        id: "propriete",
        heading: "Propriété intellectuelle",
        blocks: [
          {
            kind: "paragraph",
            text: "Les textes, éléments graphiques, marques et photographies affichés sur le site appartiennent à leurs titulaires respectifs. Toute reproduction ou réutilisation non autorisée est interdite.",
          },
          {
            kind: "paragraph",
            text: "Les photographies de démonstration utilisées pour le pilote portent leurs crédits dans le projet. Elles doivent être remplacées par des photos réelles avant l'ouverture publique.",
          },
        ],
      },
      {
        id: "liens",
        heading: "Liens et responsabilité",
        blocks: [
          {
            kind: "paragraph",
            text: "Les informations des fiches restaurant sont fournies par les restaurateurs. Nùdutin les affiche de bonne foi, avec la date de dernière vérification du menu, sans garantir l'exactitude permanente des prix, horaires ou disponibilités.",
          },
          {
            kind: "paragraph",
            text: "Le site peut contenir des liens vers des services tiers. Nùdutin ne contrôle pas ces services et décline toute responsabilité quant à leur contenu.",
          },
        ],
      },
      {
        id: "droit",
        heading: "Droit applicable et juridiction",
        blocks: [
          {
            kind: "field",
            label: "Droit applicable et juridiction compétente",
          },
          {
            kind: "paragraph",
            text: "Ce choix doit être validé juridiquement avant l'ouverture publique.",
          },
        ],
      },
      {
        id: "contact",
        heading: "Contact",
        blocks: [
          {
            kind: "field",
            label: "Adresse de contact pour les demandes légales",
          },
        ],
      },
    ],
  },

  confidentialite: {
    slug: "confidentialite",
    title: "Politique de confidentialité",
    description:
      "Données personnelles traitées par Nùdutin, finalités, durées de conservation et droits des personnes.",
    intro: [
      "Cette politique décrit les données personnelles que Nùdutin traite aujourd'hui sur son site public et celles qui seront ajoutées avec les comptes et les commandes.",
      "Texte de travail, non validé juridiquement. Les traitements décrits ici ne sont pas encore tous en service.",
    ],
    sections: [
      {
        id: "responsable",
        heading: "Responsable du traitement",
        blocks: [
          {
            kind: "field",
            label: "Identité et coordonnées du responsable du traitement",
          },
          {
            kind: "paragraph",
            text: "Le responsable du traitement n'est pas encore désigné. Cette information doit être complétée avant l'ouverture publique.",
          },
        ],
      },
      {
        id: "donnees",
        heading: "Données traitées aujourd'hui",
        blocks: [
          {
            kind: "paragraph",
            text: "Le site public ne crée pas de compte et ne permet pas encore de commander.",
          },
          {
            kind: "list",
            items: [
              "Recherche géolocalisée : la position choisie dans le navigateur sert uniquement à calculer les distances pendant la requête. Elle n'est jamais enregistrée par Nùdutin (ADR-002).",
              "Événements d'analyse : les vues de fiche et les clics vers le contact sont enregistrés sans nom, sans adresse e-mail, sans numéro de téléphone, sans adresse IP, sans user agent et sans identifiant de visiteur.",
              "Journaux applicatifs : ils servent à diagnostiquer les erreurs. L'application n'y ajoute ni adresse IP, ni user agent, ni corps de requête.",
              "Journaux de sécurité : les actions du restaurateur (lien magique, vérification du menu, disponibilité) sont tracées pour la sécurité. Ces journaux conservent l'adresse IP et le user agent pendant 12 mois (ADR-021) ; les jobs d'audit en échec sont purgés après 48 heures. Leur base légale reste à valider.",
              "Sessions techniques : aucune session n'est créée pour les visiteurs non connectés. À l'ouverture des comptes, une session de connexion de 2 heures pourra être créée ; elle sera strictement nécessaire.",
              "Journaux d'accès de l'hébergeur : lorsque l'hébergement sera retenu, ses journaux pourront contenir l'adresse IP et le user agent pour la sécurité et le diagnostic ; leur durée sera ajoutée ici.",
            ],
          },
          {
            kind: "paragraph",
            text: "Aucune donnée de carte bancaire n'est demandée ni stockée sur le site.",
          },
        ],
      },
      {
        id: "finalites",
        heading: "Finalités et bases légales",
        blocks: [
          {
            kind: "list",
            items: [
              "Afficher les restaurants et les menus à proximité.",
              "Mesurer l'usage du service de façon agrégée pour améliorer les fiches.",
              "Répondre aux demandes envoyées au contact public.",
            ],
          },
          {
            kind: "field",
            label: "Bases légales retenues pour chaque traitement",
          },
        ],
      },
      {
        id: "destinataires",
        heading: "Destinataires",
        blocks: [
          {
            kind: "paragraph",
            text: "Les données sont accessibles à l'équipe du projet et, le cas échéant, aux prestataires techniques qui hébergent ou maintiennent le service. Elles ne sont pas vendues.",
          },
          {
            kind: "paragraph",
            text: "Les restaurants recevront uniquement les informations nécessaires au traitement d'une commande, lorsque la commande sera ouverte.",
          },
          {
            kind: "field",
            label: "Liste nominative des sous-traitants et prestataires",
          },
        ],
      },
      {
        id: "durees",
        heading: "Durées de conservation",
        blocks: [
          {
            kind: "list",
            items: [
              "Événements d'analyse bruts : 90 jours, avec purge quotidienne.",
              "Agrégats quotidiens : conservés sans limite, sans donnée personnelle.",
              "Journal d'audit (adresse IP, user agent, avant/après) : 12 mois (ADR-021).",
              "Jobs d'audit en échec : 48 heures.",
              "Sessions de connexion : 2 heures, à l'ouverture des comptes.",
            ],
          },
          {
            kind: "field",
            label:
              "Durée de conservation des journaux applicatifs et des journaux d'accès de l'hébergeur",
          },
        ],
      },
      {
        id: "droits",
        heading: "Vos droits",
        blocks: [
          {
            kind: "paragraph",
            text: "Vous pouvez demander à consulter, corriger ou supprimer les données qui vous concernent, et vous opposer à un traitement.",
          },
          {
            kind: "field",
            label: "Adresse e-mail pour exercer vos droits",
          },
          {
            kind: "field",
            label:
              "Statut des démarches auprès de l'APDP, autorité de protection des données",
          },
          {
            kind: "paragraph",
            text: "Au Bénin, l'autorité de protection des données est l'APDP. Les démarches auprès de l'APDP ne sont pas encore engagées : elles restent à compléter avant l'ouverture publique.",
          },
        ],
      },
      {
        id: "cookies",
        heading: "Cookies",
        blocks: [
          {
            kind: "paragraph",
            text: "Le site public ne dépose aucun cookie. Le détail de l'audit figure sur la page Cookies, liée en pied de page.",
          },
        ],
      },
      {
        id: "modifications",
        heading: "Modifications",
        blocks: [
          {
            kind: "paragraph",
            text: "Cette politique sera mise à jour avant chaque nouveau traitement de données, en particulier à l'ouverture des comptes et des commandes.",
          },
        ],
      },
    ],
  },

  cookies: {
    slug: "cookies",
    title: "Cookies",
    description:
      "Audit des cookies et traceurs déposés par Nùdutin, résultat au 23 novembre 2026 et gestion dans le navigateur.",
    intro: [
      "Cette page décrit les cookies et traceurs utilisés par le site public Nùdutin. Elle est issue d'un audit réalisé le 23 novembre 2026.",
    ],
    sections: [
      {
        id: "resultat",
        heading: "Résultat de l'audit",
        blocks: [
          {
            kind: "paragraph",
            text: "L'audit des pages publiques, de l'accueil aux fiches et aux pages légales, n'a trouvé aucun cookie déposé par Nùdutin et aucun traceur publicitaire ou d'analyse tiers. Il couvre aussi l'appel public de clic vers l'API ; les routes authentifiées ne sont pas encore ouvertes.",
          },
          {
            kind: "paragraph",
            text: "Aucune bannière de consentement n'est donc nécessaire aujourd'hui : il n'y a aucun cookie non essentiel à consentir. Si un cookie non essentiel est ajouté un jour, il restera bloqué jusqu'au consentement et cette page sera mise à jour.",
          },
        ],
      },
      {
        id: "techniques",
        heading: "Cookies strictement nécessaires",
        blocks: [
          {
            kind: "paragraph",
            text: "Aucun cookie strictement nécessaire n'est déposé aujourd'hui : le site public ne propose ni compte ni session, et les routes publiques de l'API sont sans session. Les en-têtes de session ne concernent que les futures routes authentifiées, qui ne sont pas ouvertes.",
          },
          {
            kind: "field",
            label:
              "Cookies techniques et durée de conservation, lors de l'ouverture des comptes",
          },
          {
            kind: "paragraph",
            text: "Lorsqu'une connexion sera ouverte, un cookie de session technique pourra être nécessaire pour maintenir la connexion. Il ne servira qu'à cette fonction et ne sera pas utilisé pour la mesure d'audience ou la publicité.",
          },
        ],
      },
      {
        id: "mesure",
        heading: "Mesure d'audience",
        blocks: [
          {
            kind: "paragraph",
            text: "La mesure d'audience est réalisée côté serveur. Les événements ne contiennent ni adresse IP, ni user agent, ni identifiant de visiteur. Aucun script d'analyse tiers n'est chargé et aucun cookie de mesure n'est déposé.",
          },
        ],
      },
      {
        id: "gestion",
        heading: "Gérer les cookies dans votre navigateur",
        blocks: [
          {
            kind: "paragraph",
            text: "Vous pouvez supprimer ou bloquer les cookies depuis les réglages de votre navigateur. Bloquer tous les cookies n'empêche pas la consultation des pages publiques actuelles.",
          },
          {
            kind: "list",
            items: [
              "Sur ordinateur : réglages du navigateur, section Confidentialité.",
              "Sur téléphone : réglages du navigateur ou du système, section Confidentialité.",
            ],
          },
        ],
      },
      {
        id: "contact",
        heading: "Contact",
        blocks: [
          {
            kind: "field",
            label:
              "Adresse de contact pour toute question sur les cookies",
          },
        ],
      },
      {
        id: "revision",
        heading: "Révision",
        blocks: [
          {
            kind: "paragraph",
            text: "Cet audit sera rejoué à chaque ajout de service tiers, de script ou de fonctionnalité qui pourrait déposer un cookie.",
          },
        ],
      },
    ],
  },

  "conditions-utilisation": {
    slug: "conditions-utilisation",
    title: "Conditions d'utilisation",
    description:
      "Conditions d'accès et d'utilisation du site public Nùdutin.",
    intro: [
      "Ces conditions encadrent l'accès au site public Nùdutin et l'utilisation des informations qu'il présente.",
      "Texte de travail, non validé juridiquement. Les conditions commerciales de commande et de paiement seront ajoutées avec le lot paiement.",
    ],
    sections: [
      {
        id: "objet",
        heading: "Objet",
        blocks: [
          {
            kind: "paragraph",
            text: "Nùdutin présente des restaurants de Cotonou, leurs menus et la date de dernière vérification. Le site public ne permet pas encore de commander ni de payer.",
          },
        ],
      },
      {
        id: "acces",
        heading: "Accès au service",
        blocks: [
          {
            kind: "paragraph",
            text: "L'accès est gratuit et ne demande pas de compte. Le service peut être interrompu pour maintenance ou évoluer sans préavis, dans la limite des obligations applicables.",
          },
        ],
      },
      {
        id: "contenus",
        heading: "Contenus des restaurants",
        blocks: [
          {
            kind: "paragraph",
            text: "Les restaurateurs fournissent les noms, plats, prix, horaires et coordonnées. Nùdutin les publie de bonne foi et affiche la date de vérification, sans garantir qu'une information reste exacte à tout moment.",
          },
          {
            kind: "paragraph",
            text: "Une erreur peut être signalée à l'adresse de contact indiquée en pied de page.",
          },
        ],
      },
      {
        id: "usage",
        heading: "Utilisation interdite",
        blocks: [
          {
            kind: "list",
            items: [
              "Porter atteinte à la sécurité du site ou tenter d'accéder à une zone non publique.",
              "Collecter massivement les données affichées ou perturber le service.",
              "Usurper l'identité d'un restaurant ou d'un tiers.",
            ],
          },
        ],
      },
      {
        id: "comptes",
        heading: "Comptes, commandes et paiements",
        blocks: [
          {
            kind: "paragraph",
            text: "Les comptes, le panier, les commandes et les paiements ne sont pas encore ouverts.",
          },
          {
            kind: "field",
            label:
              "Conditions de commande, de paiement, d'annulation et de remboursement, à ajouter avant l'ouverture",
          },
        ],
      },
      {
        id: "responsabilite",
        heading: "Responsabilité",
        blocks: [
          {
            kind: "paragraph",
            text: "Nùdutin met le service à disposition de bonne foi, sans garantir une disponibilité continue ni l'exactitude de chaque information. Les liens externes restent sous la responsabilité de leurs éditeurs.",
          },
        ],
      },
      {
        id: "propriete",
        heading: "Propriété intellectuelle",
        blocks: [
          {
            kind: "paragraph",
            text: "Les contenus du site sont protégés par le droit applicable. Toute reproduction non autorisée est interdite.",
          },
        ],
      },
      {
        id: "droit",
        heading: "Droit applicable et litiges",
        blocks: [
          {
            kind: "field",
            label: "Droit applicable et juridiction compétente",
          },
          {
            kind: "paragraph",
            text: "Ce choix reste à valider juridiquement avant l'ouverture publique.",
          },
        ],
      },
      {
        id: "contact",
        heading: "Contact",
        blocks: [
          {
            kind: "field",
            label:
              "Adresse de contact pour les questions relatives aux conditions d'utilisation",
          },
        ],
      },
    ],
  },
};

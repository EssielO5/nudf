import { z } from "zod";

/**
 * Contrat des 3 endpoints publics v1 (cf. docs/annexes/endpoints-v1.md §2).
 * Source unique côté front : toute réponse API est validée par ces schémas.
 */

export const OpeningHoursSchema = z.record(
  z.string(),
  z.object({
    open: z.string().nullable(),
    close: z.string().nullable(),
  }),
);
export type OpeningHours = z.infer<typeof OpeningHoursSchema>;

/**
 * Charge utile d'écriture des horaires (ticket #61, ADR-004 §4).
 *
 * Le formulaire valide avant l'API : sept jours exacts, heures `HH:MM`,
 * fermeture complète avec deux bornes nulles, et bornes identiques refusées.
 * Le serveur reste l'autorité ; ce schéma évite un aller-retour inutile.
 */
const OpeningHoursTimeSchema = z
  .string()
  .regex(/^([01]\d|2[0-3]):[0-5]\d$/, "Heure au format HH:MM.");

const OpeningHoursDayPayloadSchema = z
  .object({
    open: OpeningHoursTimeSchema.nullable(),
    close: OpeningHoursTimeSchema.nullable(),
  })
  .strict()
  .superRefine((value, context) => {
    if ((value.open === null) !== (value.close === null)) {
      context.addIssue({
        code: "custom",
        path: ["close"],
        message: "Indiquez les deux heures, ou aucune pour une journée fermée.",
      });

      return;
    }

    if (value.open !== null && value.open === value.close) {
      context.addIssue({
        code: "custom",
        path: ["close"],
        message: "L'heure de fermeture doit être différente de l'ouverture.",
      });
    }
  });

export const OpeningHoursPayloadSchema = z
  .object({
    lundi: OpeningHoursDayPayloadSchema,
    mardi: OpeningHoursDayPayloadSchema,
    mercredi: OpeningHoursDayPayloadSchema,
    jeudi: OpeningHoursDayPayloadSchema,
    vendredi: OpeningHoursDayPayloadSchema,
    samedi: OpeningHoursDayPayloadSchema,
    dimanche: OpeningHoursDayPayloadSchema,
  })
  .strict();
export type OpeningHoursPayload = z.infer<typeof OpeningHoursPayloadSchema>;

/** Variante de fiche de la liste publique (#50). Liste fermée côté API. */
export const RestaurantCardVariantSchema = z.enum([
  "standard",
  "featured",
  "compact",
]);
export type RestaurantCardVariant = z.infer<
  typeof RestaurantCardVariantSchema
>;

/** Variante de menu de la fiche publique (#50). Liste fermée côté API. */
export const RestaurantMenuVariantSchema = z.enum([
  "sections",
  "columns",
  "accordion",
]);
export type RestaurantMenuVariant = z.infer<
  typeof RestaurantMenuVariantSchema
>;

export const RestaurantSchema = z.object({
  id: z.number(),
  name: z.string(),
  slug: z.string(),
  description: z.string().nullable(),
  phone: z.string().nullable(),
  email: z.string().nullable(),
  address: z.string().nullable(),
  city: z.string().nullable(),
  country: z.string(),
  cuisine_type: z.string().nullable(),
  price_range: z.string().nullable(),
  /** Frais de livraison restaurant en centimes XOF (ADR-028). */
  delivery_fee: z.number().int().nonnegative().default(0),
  cover_image: z.string().nullable(),
  logo: z.string().nullable(),
  opening_hours: OpeningHoursSchema.nullable(),
  rating_average: z.number(),
  rating_count: z.number(),
  views_count: z.number(),
  clicks_count: z.number(),
  is_verified: z.boolean(),
  is_active: z.boolean(),
  /** Fiche du jeu de démonstration : notes et contacts fictifs (#49). */
  is_demo: z.boolean(),
  /** Défauts sûrs : une API antérieure à #50 reste lisible par le web. */
  card_variant: RestaurantCardVariantSchema.default("standard"),
  menu_variant: RestaurantMenuVariantSchema.default("sections"),
  menu_updated_at: z.string().nullable(),
  freshness_days: z.number().nullable(),
  distance_m: z.number().optional(),
});
export type Restaurant = z.infer<typeof RestaurantSchema>;

export const PaginationMetaSchema = z.object({
  current_page: z.number(),
  total: z.number(),
  per_page: z.number(),
  last_page: z.number(),
  /** URL API de la page précédente, `null` en première page (#46). */
  prev: z.string().nullable(),
  /** URL API de la page suivante, `null` en dernière page (#46). */
  next: z.string().nullable(),
});
export type PaginationMeta = z.infer<typeof PaginationMetaSchema>;

export const RestaurantListResponseSchema = z.object({
  data: z.array(RestaurantSchema),
  meta: PaginationMetaSchema,
});
export type RestaurantListResponse = z.infer<typeof RestaurantListResponseSchema>;

export const RestaurantDetailResponseSchema = z.object({
  restaurant: RestaurantSchema,
});
export type RestaurantDetailResponse = z.infer<typeof RestaurantDetailResponseSchema>;

/**
 * Onboarding restaurateur (ticket #60, ADR-027). Le statut et le motif sont
 * privés : ils n'entrent jamais dans le schéma public `RestaurantSchema`.
 */
export const RestaurantOnboardingStatusSchema = z.enum([
  "pending",
  "approved",
  "rejected",
  "suspended",
]);
export type RestaurantOnboardingStatus = z.infer<
  typeof RestaurantOnboardingStatusSchema
>;

export const RestaurantOnboardingSchema = z.object({
  id: z.number(),
  name: z.string(),
  slug: z.string(),
  description: z.string().nullable(),
  phone: z.string().nullable(),
  email: z.string().nullable(),
  address: z.string().nullable(),
  city: z.string().nullable(),
  country: z.string(),
  cuisine_type: z.string().nullable(),
  price_range: z.string().nullable(),
  is_active: z.boolean(),
  onboarding_status: RestaurantOnboardingStatusSchema,
  onboarding_reason: z.string().nullable(),
  onboarding_reviewed_at: z.string().nullable(),
  created_at: z.string().nullable(),
  updated_at: z.string().nullable(),
});
export type RestaurantOnboarding = z.infer<typeof RestaurantOnboardingSchema>;

/** Réponse de `GET /api/v1/restaurant/onboarding` : `null` sans fiche. */
export const RestaurantOnboardingStateSchema = z.object({
  restaurant: RestaurantOnboardingSchema.nullable(),
});
export type RestaurantOnboardingState = z.infer<
  typeof RestaurantOnboardingStateSchema
>;

/** Réponse de `POST /api/v1/restaurant/onboarding`. */
export const RestaurantOnboardingResponseSchema = z.object({
  restaurant: RestaurantOnboardingSchema,
});
export type RestaurantOnboardingResponse = z.infer<
  typeof RestaurantOnboardingResponseSchema
>;

/**
 * Fiche et horaires privés du restaurateur (ticket #61).
 *
 * Contrat de `GET` et `PUT /api/v1/restaurant/profile`. Il ne porte jamais le
 * propriétaire ni le réviseur admin. La position du restaurant (`lat`, `lng`,
 * ticket #67) est une donnée publique de la fiche, jamais celle du visiteur.
 */
export const RestaurantProfileSchema = z.object({
  id: z.number(),
  name: z.string(),
  slug: z.string(),
  description: z.string().nullable(),
  phone: z.string().nullable(),
  email: z.string().nullable(),
  address: z.string().nullable(),
  city: z.string().nullable(),
  country: z.string(),
  lat: z.number().min(-90).max(90).nullable(),
  lng: z.number().min(-180).max(180).nullable(),
  cuisine_type: z.string().nullable(),
  price_range: z.string().nullable(),
  /** Frais de livraison restaurant en centimes XOF (ADR-028). */
  delivery_fee: z.number().int().nonnegative().default(0),
  /** URL signée de la couverture et du logo (ticket #63), null sans photo. */
  cover_image: z.string().nullable(),
  logo: z.string().nullable(),
  opening_hours: OpeningHoursSchema,
  onboarding_status: RestaurantOnboardingStatusSchema,
  is_active: z.boolean(),
  /** Visibilité publique calculée par le serveur (approved + actif). */
  is_public: z.boolean(),
  updated_at: z.string().nullable(),
});
export type RestaurantProfile = z.infer<typeof RestaurantProfileSchema>;

export const RestaurantProfileResponseSchema = z.object({
  restaurant: RestaurantProfileSchema,
});
export type RestaurantProfileResponse = z.infer<
  typeof RestaurantProfileResponseSchema
>;

/** Fiche vue par un admin : le propriétaire permet de vérifier la demande. */
export const AdminRestaurantSchema = RestaurantOnboardingSchema.extend({
  is_verified: z.boolean(),
  is_demo: z.boolean(),
  owner: z
    .object({
      id: z.number(),
      name: z.string(),
      email: z.string().nullable(),
      phone: z.string().nullable(),
    })
    .nullable(),
  /**
   * Plan actif courant (ticket #85). `null` signifie qu'aucune ligne
   * d'abonnement n'existe : le plan gratuit s'applique par défaut.
   */
  plan: z
    .object({
      code: z.string(),
      name: z.string(),
      is_free: z.boolean(),
    })
    .nullable()
    .optional(),
});
export type AdminRestaurant = z.infer<typeof AdminRestaurantSchema>;

export const AdminRestaurantListResponseSchema = z.object({
  data: z.array(AdminRestaurantSchema),
  meta: PaginationMetaSchema,
});
export type AdminRestaurantListResponse = z.infer<
  typeof AdminRestaurantListResponseSchema
>;

export const AdminRestaurantResponseSchema = z.object({
  restaurant: AdminRestaurantSchema,
});
export type AdminRestaurantResponse = z.infer<
  typeof AdminRestaurantResponseSchema
>;

export const CategorySchema = z.object({
  id: z.number(),
  name: z.string(),
  description: z.string().nullable(),
  display_order: z.number(),
});
export type Category = z.infer<typeof CategorySchema>;

export const DishSchema = z.object({
  id: z.number(),
  name: z.string(),
  description: z.string().nullable(),
  /** Centimes XOF (ADR-004). */
  price: z.number().int(),
  image: z.string().nullable(),
  ingredients: z.array(z.string()),
  allergens: z.array(z.string()),
  is_available: z.boolean(),
  is_featured: z.boolean(),
  preparation_time: z.number().nullable(),
});
export type Dish = z.infer<typeof DishSchema>;

export const MenuResponseSchema = z.object({
  categories: z.array(
    z.object({
      category: CategorySchema,
      dishes: z.array(DishSchema),
    }),
  ),
});
export type MenuResponse = z.infer<typeof MenuResponseSchema>;

/**
 * Menu privé du restaurateur connecté (ticket #62).
 *
 * Même forme que le menu public, avec les plats indisponibles, les plats sans
 * catégorie et l'identifiant de catégorie nécessaire à l'éditeur. La fraîcheur
 * est celle du serveur : le web ne la recalcule pas.
 */
export const RestaurantDishSchema = DishSchema.extend({
  category_id: z.number().nullable(),
});
export type RestaurantDish = z.infer<typeof RestaurantDishSchema>;

export const RestaurantMenuCategorySchema = z.object({
  category: CategorySchema.nullable(),
  dishes: z.array(RestaurantDishSchema),
});
export type RestaurantMenuCategory = z.infer<
  typeof RestaurantMenuCategorySchema
>;

export const RestaurantMenuResponseSchema = z.object({
  restaurant: z.object({
    id: z.number(),
    name: z.string(),
    slug: z.string(),
  }),
  menu_updated_at: z.string().nullable(),
  freshness_days: z.number().nullable(),
  categories: z.array(RestaurantMenuCategorySchema),
});
export type RestaurantMenuResponse = z.infer<
  typeof RestaurantMenuResponseSchema
>;

export const RestaurantMenuVerifyResponseSchema = z.object({
  menu_updated_at: z.string().nullable(),
  freshness_days: z.number().nullable(),
});
export type RestaurantMenuVerifyResponse = z.infer<
  typeof RestaurantMenuVerifyResponseSchema
>;

export const CategoryResponseSchema = z.object({
  category: CategorySchema,
});
export type CategoryResponse = z.infer<typeof CategoryResponseSchema>;

export const CategoryListResponseSchema = z.object({
  data: z.array(CategorySchema),
});
export type CategoryListResponse = z.infer<typeof CategoryListResponseSchema>;

export const DishResponseSchema = z.object({
  dish: RestaurantDishSchema,
});
export type DishResponse = z.infer<typeof DishResponseSchema>;

/**
 * Charge utile d'écriture d'une catégorie (ticket #62).
 * Le formulaire valide avant l'API ; le serveur reste l'autorité.
 */
export const MenuCategoryPayloadSchema = z
  .object({
    name: z.string().trim().min(2).max(120),
    description: z.string().trim().max(2000).nullable(),
  })
  .strict();
export type MenuCategoryPayload = z.infer<typeof MenuCategoryPayloadSchema>;

const MenuTagSchema = z.string().trim().min(1).max(80);

/**
 * Codes d'allergènes acceptés (ADR-004 §4). La liste est alignée sur
 * `App\Support\Allergens` côté API : un libellé libre est refusé avant l'envoi.
 */
export const ALLERGEN_CODES = [
  "arachide",
  "crustacé",
  "fruits à coque",
  "gluten",
  "lactose",
  "mollusque",
  "poisson",
  "sésame",
  "soja",
  "œuf",
] as const;

export const AllergenCodeSchema = z.enum(ALLERGEN_CODES);
export type AllergenCode = z.infer<typeof AllergenCodeSchema>;

/**
 * Charge utile d'écriture d'un plat (ticket #62). Le prix est en centimes
 * XOF, comme la base et le contrat public (ADR-004).
 */
export const MenuDishPayloadSchema = z
  .object({
    category_id: z.number().int().positive(),
    name: z.string().trim().min(2).max(180),
    description: z.string().trim().max(2000).nullable(),
    price: z.number().int().min(1).max(100_000_000),
    ingredients: z.array(MenuTagSchema).max(30),
    allergens: z.array(AllergenCodeSchema).max(15),
    is_available: z.boolean(),
    is_featured: z.boolean(),
    preparation_time: z.number().int().min(1).max(240).nullable(),
  })
  .strict();
export type MenuDishPayload = z.infer<typeof MenuDishPayloadSchema>;

export const MenuDishAvailabilityPayloadSchema = z
  .object({
    is_available: z.boolean(),
  })
  .strict();
export type MenuDishAvailabilityPayload = z.infer<
  typeof MenuDishAvailabilityPayloadSchema
>;

export const MenuCategoryOrderPayloadSchema = z
  .object({
    ids: z.array(z.number().int().positive()).min(1),
  })
  .strict();
export type MenuCategoryOrderPayload = z.infer<
  typeof MenuCategoryOrderPayloadSchema
>;

/**
 * Écran restaurateur (lien magique signé, ADR-010). La route de lecture renvoie
 * le menu complet et les URLs d'action signées ; `category` vaut `null` pour le
 * bucket final des plats sans catégorie existante.
 */
export const RestaurateurDishSchema = DishSchema.extend({
  toggle_url: z.string(),
});
export type RestaurateurDish = z.infer<typeof RestaurateurDishSchema>;

export const RestaurateurMenuCategorySchema = z.object({
  category: CategorySchema.nullable(),
  dishes: z.array(RestaurateurDishSchema),
});
export type RestaurateurMenuCategory = z.infer<
  typeof RestaurateurMenuCategorySchema
>;

export const RestaurateurScreenResponseSchema = z.object({
  restaurant: RestaurantSchema,
  categories: z.array(RestaurateurMenuCategorySchema),
  verify_url: z.string(),
});
export type RestaurateurScreenResponse = z.infer<
  typeof RestaurateurScreenResponseSchema
>;

export const RestaurateurVerifyResponseSchema = z.object({
  restaurant: RestaurantSchema,
});
export type RestaurateurVerifyResponse = z.infer<
  typeof RestaurateurVerifyResponseSchema
>;

export const RestaurateurDishResponseSchema = z.object({
  dish: DishSchema,
});
export type RestaurateurDishResponse = z.infer<
  typeof RestaurateurDishResponseSchema
>;

/**
 * Statistiques privées du restaurateur (#48, tableau de bord #64).
 * Montants en centimes XOF. Le contrat est aligné sur
 * `GET /api/v1/restaurant/dashboard/stats`.
 */
export const RestaurantDailyStatSchema = z.object({
  date: z.string(),
  views: z.number().int().nonnegative(),
  clicks: z.number().int().nonnegative(),
  orders: z.number().int().nonnegative(),
  revenue: z.number().int().nonnegative(),
});
export type RestaurantDailyStat = z.infer<typeof RestaurantDailyStatSchema>;

/**
 * Statut d'abonnement (ADR-020, ADR-033). Liste fermée : aucune valeur hors
 * contrat ne peut être affichée comme un statut valide.
 */
export const SubscriptionStatusSchema = z.enum([
  "trialing",
  "active",
  "past_due",
  "cancelled",
  "expired",
]);
export type SubscriptionStatus = z.infer<typeof SubscriptionStatusSchema>;

/** Période commerciale d'un plan. `none` pour le plan gratuit du pilote. */
export const PlanPeriodSchema = z.enum(["none", "month", "year"]);
export type PlanPeriod = z.infer<typeof PlanPeriodSchema>;

/**
 * Résumé d'un plan renvoyé au restaurateur (ADR-033).
 *
 * Le prix vient toujours du serveur, en centimes XOF. Aucun identifiant de
 * paiement ni aucune donnée carte ne fait partie de ce contrat.
 */
export const PlanSummarySchema = z.object({
  code: z.string().min(1),
  name: z.string().min(1),
  price: z.number().int().nonnegative(),
  currency: z.string().length(3),
  period: PlanPeriodSchema,
  is_free: z.boolean(),
});
export type PlanSummary = z.infer<typeof PlanSummarySchema>;

/**
 * Plan du tableau de bord restaurateur (ticket #85). `billing: "none"`
 * interdit toute facturation automatique dans ce contrat, et le statut vient
 * de l'abonnement courant.
 */
export const RestaurantStatsPlanSchema = PlanSummarySchema.extend({
  billing: z.literal("none"),
  status: SubscriptionStatusSchema,
});
export type RestaurantStatsPlan = z.infer<typeof RestaurantStatsPlanSchema>;

/** Abonnement courant du restaurateur, strictement en lecture. */
export const RestaurantSubscriptionSchema = z.object({
  plan: PlanSummarySchema,
  status: SubscriptionStatusSchema,
  is_active: z.boolean(),
  /** Aucune facturation automatique dans le contrat du pilote (ADR-033). */
  billing: z.literal("none"),
  starts_at: z.string().nullable(),
  ends_at: z.string().nullable(),
});
export type RestaurantSubscription = z.infer<
  typeof RestaurantSubscriptionSchema
>;

export const RestaurantSubscriptionResponseSchema = z.object({
  subscription: RestaurantSubscriptionSchema,
});
export type RestaurantSubscriptionResponse = z.infer<
  typeof RestaurantSubscriptionResponseSchema
>;

/** Offres actives proposées au restaurateur (ADR-035). */
export const RestaurantPlansResponseSchema = z.object({
  plans: z.array(PlanSummarySchema),
  demo_mode: z.boolean(),
});
export type RestaurantPlansResponse = z.infer<
  typeof RestaurantPlansResponseSchema
>;

/**
 * Souscription payée en mode démo (ADR-035). `method` vaut `demo` : aucun
 * argent n'est prélevé et aucune donnée carte ne circule.
 */
export const SubscriptionCheckoutResponseSchema = z.object({
  subscription: RestaurantSubscriptionSchema,
  payment: z.object({
    reference: z.string(),
    status: z.enum(["pending", "approved", "declined"]),
    method: z.string().nullable(),
    amount: z.number().int().positive(),
    currency: z.literal("XOF"),
    paid_at: z.string().nullable(),
  }),
});
export type SubscriptionCheckoutResponse = z.infer<
  typeof SubscriptionCheckoutResponseSchema
>;

/** Plan exposé au catalogue admin, avec ses limites informatives. */
export const AdminPlanSchema = PlanSummarySchema.extend({
  id: z.number(),
  limits: z.record(z.string(), z.unknown()),
  is_active: z.boolean(),
  created_at: z.string().nullable(),
  updated_at: z.string().nullable(),
});
export type AdminPlan = z.infer<typeof AdminPlanSchema>;

export const AdminPlanListResponseSchema = z.object({
  data: z.array(AdminPlanSchema),
});
export type AdminPlanListResponse = z.infer<typeof AdminPlanListResponseSchema>;

/**
 * Assignation d'un plan : le client ne fournit qu'un code. Le prix, la
 * devise et le nom restent en base et ne sont jamais acceptés du client.
 */
export const AssignRestaurantPlanPayloadSchema = z
  .object({
    plan: z.string().trim().min(1).max(40),
  })
  .strict();
export type AssignRestaurantPlanPayload = z.infer<
  typeof AssignRestaurantPlanPayloadSchema
>;

export const RestaurantStatsResponseSchema = z.object({
  restaurant: z.object({
    id: z.number(),
    name: z.string(),
    slug: z.string(),
    onboarding_status: RestaurantOnboardingStatusSchema,
    is_active: z.boolean(),
    is_public: z.boolean(),
    menu_updated_at: z.string().nullable(),
    freshness_days: z.number().int().nonnegative().nullable(),
  }),
  period: z.enum(["today", "7d", "30d"]),
  from: z.string(),
  to: z.string(),
  currency: z.literal("XOF"),
  plan: RestaurantStatsPlanSchema,
  totals: z.object({
    views: z.number().int().nonnegative(),
    clicks: z.number().int().nonnegative(),
    orders: z.number().int().nonnegative(),
    revenue: z.number().int().nonnegative(),
  }),
  daily: z.array(RestaurantDailyStatSchema),
});
export type RestaurantStatsResponse = z.infer<
  typeof RestaurantStatsResponseSchema
>;

export const ApiErrorSchema = z.object({
  error: z.object({
    code: z.string(),
    message: z.string(),
    details: z.unknown(),
  }),
});
export type ApiError = z.infer<typeof ApiErrorSchema>;

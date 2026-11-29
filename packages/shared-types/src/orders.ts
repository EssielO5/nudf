import { z } from "zod";
import { PaginationMetaSchema } from "./restaurants";

/**
 * Contrat des commandes invitées (ticket #72, ADR-028).
 *
 * Le panier vit côté navigateur ; seuls la création et le suivi traversent
 * l'API. Les montants sont en centimes XOF et restent recalculés par le
 * serveur : le client n'envoie jamais un total faisant autorité.
 */

export const OrderFulfillmentTypeSchema = z.enum([
  "pickup",
  "restaurant_delivery",
]);
export type OrderFulfillmentType = z.infer<
  typeof OrderFulfillmentTypeSchema
>;

/**
 * Statuts stockés en base au lot 4. Le mapping fonctionnel d'ADR-028 garde
 * `pending` pour une commande cash en attente d'acceptation restaurant.
 */
export const OrderStatusSchema = z.enum([
  "pending",
  "confirmed",
  "preparing",
  "ready",
  "delivered",
  "cancelled",
]);
export type OrderStatus = z.infer<typeof OrderStatusSchema>;

export const OrderItemSchema = z.object({
  dish_id: z.number().int().positive(),
  dish_name: z.string(),
  quantity: z.number().int().positive(),
  unit_price: z.number().int().nonnegative(),
  total_price: z.number().int().nonnegative(),
});
export type OrderItem = z.infer<typeof OrderItemSchema>;

export const OrderRestaurantSchema = z.object({
  id: z.number().int().positive(),
  name: z.string(),
  slug: z.string(),
  phone: z.string().nullable(),
  address: z.string().nullable(),
  city: z.string().nullable(),
  delivery_fee: z.number().int().nonnegative(),
});
export type OrderRestaurant = z.infer<typeof OrderRestaurantSchema>;

/**
 * Action métier d'une transition (ticket #73). Le statut stocké garde le
 * mapping ADR-028 ; l'action distingue un refus d'une annulation client.
 */
export const OrderStatusActionSchema = z.enum([
  "created",
  "accepted",
  "preparing",
  "ready",
  "completed",
  "rejected",
  "cancelled",
  "expired",
]);
export type OrderStatusAction = z.infer<typeof OrderStatusActionSchema>;

export const OrderTimelineEntrySchema = z.object({
  status: OrderStatusSchema,
  action: OrderStatusActionSchema.optional(),
  at: z.string(),
});
export type OrderTimelineEntry = z.infer<typeof OrderTimelineEntrySchema>;

/**
 * Statuts normalisés du paiement en ligne (ticket #82, ADR-032). Distincts de
 * `orders.payment_status`, qui reste l'ENUM historique de la commande.
 */
export const PaymentStatusSchema = z.enum([
  "pending",
  "approved",
  "declined",
  "cancelled",
  "expired",
  "refunded",
]);
export type PaymentStatus = z.infer<typeof PaymentStatusSchema>;

export const PaymentSummarySchema = z.object({
  reference: z.string(),
  status: PaymentStatusSchema,
  amount: z.number().int().nonnegative(),
  currency: z.literal("XOF"),
  expires_at: z.string().nullable(),
  paid_at: z.string().nullable(),
  refund_required: z.boolean(),
});
export type PaymentSummary = z.infer<typeof PaymentSummarySchema>;

export const PaymentSchema = PaymentSummarySchema.extend({
  checkout_url: z.string().nullable(),
  status_url: z.string(),
  retry_url: z.string(),
});
export type Payment = z.infer<typeof PaymentSchema>;

export const OrderSchema = z.object({
  reference: z.string(),
  status: OrderStatusSchema,
  fulfillment_type: OrderFulfillmentTypeSchema,
  payment_method: z.string(),
  payment_status: z.string(),
  paid_at: z.string().nullable(),
  payment: PaymentSummarySchema.nullable(),
  /** URL signée de démarrage, présente pour une commande en ligne à payer. */
  payment_start_url: z.string().nullable(),
  is_guest: z.boolean(),
  /** Nul après anonymisation au-delà de la rétention (ADR-028). */
  customer_name: z.string().nullable(),
  /** Numéro masqué : la saisie locale reste la seule forme complète. */
  customer_phone: z.string().nullable(),
  delivery_address: z.string().nullable(),
  delivery_notes: z.string().nullable(),
  cancellation_reason: z.string().nullable(),
  subtotal: z.number().int().nonnegative(),
  delivery_fee: z.number().int().nonnegative(),
  total: z.number().int().nonnegative(),
  currency: z.literal("XOF"),
  restaurant: OrderRestaurantSchema,
  items: z.array(OrderItemSchema),
  timeline: z.array(OrderTimelineEntrySchema),
  created_at: z.string().nullable(),
});
export type Order = z.infer<typeof OrderSchema>;

export const OrderResponseSchema = z.object({
  order: OrderSchema,
});
export type OrderResponse = z.infer<typeof OrderResponseSchema>;

/**
 * Réponse d'initiation ou de statut de paiement (ticket #82). Les URLs
 * signées permettent au navigateur de suivre et de relancer le paiement sans
 * renvoyer le téléphone ni exposer une référence interne.
 */
export const PaymentIntentResponseSchema = z.object({
  order: OrderSchema,
  payment: PaymentSchema,
});
export type PaymentIntentResponse = z.infer<
  typeof PaymentIntentResponseSchema
>;

/**
 * Réponse minimale de statut ou de relance (revue sécurité #83).
 *
 * La page de retour n'a besoin ni du nom, ni de l'adresse, ni des lignes de la
 * commande : une URL signée fuit plus facilement qu'un cookie et ne doit pas
 * transporter de PII. Le statut ne re-signe pas les liens ; seule une nouvelle
 * tentative renvoie ses propres URLs.
 */
export const PaymentStatusOrderSchema = z.object({
  reference: z.string(),
  status: OrderStatusSchema,
  is_guest: z.boolean(),
  payment_status: z.string(),
  paid_at: z.string().nullable(),
});
export type PaymentStatusOrder = z.infer<typeof PaymentStatusOrderSchema>;

export const PaymentStatusPaymentSchema = PaymentSummarySchema.extend({
  checkout_url: z.string().nullable(),
  status_url: z.string().nullable(),
  retry_url: z.string().nullable(),
});
export type PaymentStatusPayment = z.infer<
  typeof PaymentStatusPaymentSchema
>;

export const PaymentStatusResponseSchema = z.object({
  order: PaymentStatusOrderSchema,
  payment: PaymentStatusPaymentSchema,
});
export type PaymentStatusResponse = z.infer<
  typeof PaymentStatusResponseSchema
>;

/**
 * Historique du compte client (ticket #74). La liste ne porte que les
 * commandes du compte connecté ; aucune référence d'un autre client.
 */
export const ClientOrderListResponseSchema = z.object({
  data: z.array(OrderSchema),
  meta: PaginationMetaSchema,
});
export type ClientOrderListResponse = z.infer<
  typeof ClientOrderListResponseSchema
>;

const PhoneSchema = z
  .string()
  .trim()
  .regex(
    /^\+[1-9]\d{7,14}$/,
    "Téléphone au format international, par exemple +229 01 23 45 67 89.",
  );

/**
 * Charge de création. Le schéma refuse un champ inconnu (strict) pour que le
 * formulaire n'envoie jamais un total ou une référence au serveur.
 */
export const PlaceOrderPayloadSchema = z
  .object({
    restaurant_id: z.number().int().positive(),
    fulfillment_type: OrderFulfillmentTypeSchema,
    customer_name: z.string().trim().min(2).max(120),
    customer_phone: PhoneSchema,
    delivery_address: z.string().trim().min(5).max(255).nullable(),
    delivery_notes: z.string().trim().max(500).nullable(),
    payment_method: z.enum(["cash", "mobile_money"]),
    idempotency_key: z
      .string()
      .min(16)
      .max(64)
      .regex(/^[A-Za-z0-9._-]+$/),
    items: z
      .array(
        z
          .object({
            dish_id: z.number().int().positive(),
            quantity: z.number().int().min(1).max(20),
            unit_price: z.number().int().nonnegative().max(100_000_000).optional(),
          })
          .strict(),
      )
      .min(1)
      .max(50),
  })
  .strict()
  .superRefine((value, context) => {
    if (
      value.fulfillment_type === "restaurant_delivery" &&
      (value.delivery_address === null || value.delivery_address === "")
    ) {
      context.addIssue({
        code: "custom",
        path: ["delivery_address"],
        message: "L'adresse est obligatoire pour une livraison.",
      });
    }

    const dishIds = value.items.map((item) => item.dish_id);

    if (new Set(dishIds).size !== dishIds.length) {
      context.addIssue({
        code: "custom",
        path: ["items"],
        message: "Un plat ne peut apparaître qu'une fois dans la commande.",
      });
    }
  });

export type PlaceOrderPayload = z.infer<typeof PlaceOrderPayloadSchema>;

export const TrackOrderPayloadSchema = z
  .object({
    reference: z
      .string()
      .trim()
      .min(6)
      .max(40)
      .regex(/^[A-Za-z0-9-]+$/),
    phone: PhoneSchema,
  })
  .strict();
export type TrackOrderPayload = z.infer<typeof TrackOrderPayloadSchema>;

/**
 * Annulation invitée avant acceptation (ticket #73). Le motif est facultatif
 * côté client ; le serveur en pose un par défaut.
 */
export const CancelGuestOrderPayloadSchema = z
  .object({
    reference: z
      .string()
      .trim()
      .min(6)
      .max(40)
      .regex(/^[A-Za-z0-9-]+$/),
    phone: PhoneSchema,
    reason: z.string().trim().min(3).max(500).nullable().optional(),
  })
  .strict();
export type CancelGuestOrderPayload = z.infer<
  typeof CancelGuestOrderPayloadSchema
>;

/**
 * Commande vue par son restaurant (ticket #73). L'identifiant interne et le
 * téléphone complet ne sortent jamais d'une route privée.
 */
export const RestaurantOrderSchema = OrderSchema.extend({
  id: z.number().int().positive(),
  updated_at: z.string().nullable(),
});
export type RestaurantOrder = z.infer<typeof RestaurantOrderSchema>;

export const RestaurantOrderResponseSchema = z.object({
  order: RestaurantOrderSchema,
});
export type RestaurantOrderResponse = z.infer<
  typeof RestaurantOrderResponseSchema
>;

export const RestaurantOrderListResponseSchema = z.object({
  data: z.array(RestaurantOrderSchema),
  meta: PaginationMetaSchema,
});
export type RestaurantOrderListResponse = z.infer<
  typeof RestaurantOrderListResponseSchema
>;

export const RejectOrderPayloadSchema = z
  .object({
    reason: z.string().trim().min(3).max(500),
  })
  .strict();
export type RejectOrderPayload = z.infer<typeof RejectOrderPayloadSchema>;

/**
 * Back-office admin des commandes (ticket #75).
 *
 * La liste ne porte aucune coordonnée ni ligne de commande. Le détail expose
 * des champs personnels masqués par défaut : `personal_data.masked_fields`
 * nomme ceux qui existent mais restent cachés. La révélation explicite est une
 * action séparée, auditée côté API.
 */
export const AdminOrderMaskedFieldSchema = z.enum([
  "customer_phone",
  "delivery_address",
  "delivery_notes",
  "cancellation_reason",
]);
export type AdminOrderMaskedField = z.infer<
  typeof AdminOrderMaskedFieldSchema
>;

export const AdminOrderPersonalDataSchema = z.object({
  revealed: z.boolean(),
  masked_fields: z.array(AdminOrderMaskedFieldSchema),
});
export type AdminOrderPersonalData = z.infer<
  typeof AdminOrderPersonalDataSchema
>;

export const AdminOrderSummarySchema = z.object({
  id: z.number().int().positive(),
  reference: z.string(),
  status: OrderStatusSchema,
  fulfillment_type: OrderFulfillmentTypeSchema,
  payment_method: z.string(),
  payment_status: z.string(),
  is_guest: z.boolean(),
  total: z.number().int().nonnegative(),
  currency: z.literal("XOF"),
  restaurant: OrderRestaurantSchema,
  created_at: z.string().nullable(),
});
export type AdminOrderSummary = z.infer<typeof AdminOrderSummarySchema>;

export const AdminOrderSchema = AdminOrderSummarySchema.extend({
  customer_name: z.string().nullable(),
  customer_phone: z.string().nullable(),
  delivery_address: z.string().nullable(),
  delivery_notes: z.string().nullable(),
  cancellation_reason: z.string().nullable(),
  subtotal: z.number().int().nonnegative(),
  delivery_fee: z.number().int().nonnegative(),
  items: z.array(OrderItemSchema),
  timeline: z.array(OrderTimelineEntrySchema),
  personal_data: AdminOrderPersonalDataSchema,
  updated_at: z.string().nullable(),
});
export type AdminOrder = z.infer<typeof AdminOrderSchema>;

export const AdminOrderListResponseSchema = z.object({
  data: z.array(AdminOrderSummarySchema),
  meta: PaginationMetaSchema,
});
export type AdminOrderListResponse = z.infer<
  typeof AdminOrderListResponseSchema
>;

export const AdminOrderResponseSchema = z.object({
  order: AdminOrderSchema,
});
export type AdminOrderResponse = z.infer<typeof AdminOrderResponseSchema>;

/**
 * Options du filtre restaurant. Volontairement réduites à `id` et `name` :
 * l'écran de filtrage n'a besoin d'aucun contact ni d'aucune PII.
 */
export const AdminOrderRestaurantOptionSchema = z.object({
  id: z.number().int().positive(),
  name: z.string(),
});
export type AdminOrderRestaurantOption = z.infer<
  typeof AdminOrderRestaurantOptionSchema
>;

export const AdminOrderRestaurantOptionsResponseSchema = z.object({
  data: z.array(AdminOrderRestaurantOptionSchema),
});
export type AdminOrderRestaurantOptionsResponse = z.infer<
  typeof AdminOrderRestaurantOptionsResponseSchema
>;

export const TransitionOrderPayloadSchema = z
  .object({
    status: z.enum(["preparing", "ready", "delivered"]),
  })
  .strict();
export type TransitionOrderPayload = z.infer<
  typeof TransitionOrderPayloadSchema
>;

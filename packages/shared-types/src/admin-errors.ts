import { z } from "zod";
import { PaginationMetaSchema } from "./restaurants";

/**
 * Journal d'erreurs du back-office admin (ticket #58).
 *
 * Lecture seule. Tous les textes (`message`, `url`, `request`, `trace`) sont
 * non fiables : un attaquant peut les piloter via une requête qui échoue.
 * L'écran les rend comme du texte, jamais comme du HTML. `request` et `trace`
 * n'existent que dans le détail, et seulement après la révélation explicite et
 * journalisée.
 */
export const ErrorLevelSchema = z.enum(["warning", "error", "critical"]);
export type ErrorLevel = z.infer<typeof ErrorLevelSchema>;

export const AdminErrorEventSummarySchema = z.object({
  id: z.number().int().positive(),
  level: ErrorLevelSchema,
  type: z.string(),
  exception: z.string(),
  message: z.string(),
  file: z.string().nullable(),
  line: z.number().int().nullable(),
  url: z.string().nullable(),
  user_id: z.number().int().nullable(),
  request_id: z.string().nullable(),
  fingerprint: z.string(),
  occurred_at: z.string().nullable(),
  has_request: z.boolean(),
  has_trace: z.boolean(),
});
export type AdminErrorEventSummary = z.infer<
  typeof AdminErrorEventSummarySchema
>;

export const AdminErrorEventListResponseSchema = z.object({
  data: z.array(AdminErrorEventSummarySchema),
  meta: PaginationMetaSchema,
});
export type AdminErrorEventListResponse = z.infer<
  typeof AdminErrorEventListResponseSchema
>;

export const AdminErrorEventSchema = AdminErrorEventSummarySchema.extend({
  revealed: z.boolean(),
  request: z.record(z.string(), z.unknown()).nullable(),
  trace: z.string().nullable(),
}).refine(
  (event) => event.revealed || (event.request === null && event.trace === null),
  { message: "request et trace exigent une révélation explicite" },
);
export type AdminErrorEvent = z.infer<typeof AdminErrorEventSchema>;

export const AdminErrorEventResponseSchema = z.object({
  error_event: AdminErrorEventSchema,
});
export type AdminErrorEventResponse = z.infer<
  typeof AdminErrorEventResponseSchema
>;

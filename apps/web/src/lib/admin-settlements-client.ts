import {
  SettlementResponseSchema,
  type Settlement,
  type StoreSettlementPayload,
} from "@nudf/shared-types";
import { sessionWrite } from "@/lib/session-client";

/**
 * Enregistrement d'un reversement restaurant (ticket #84).
 *
 * Le serveur calcule le brut, les frais FedaPay et le net : l'écran n'envoie
 * que le restaurant et la période.
 */
export async function recordSettlement(
  payload: StoreSettlementPayload,
): Promise<Settlement> {
  return SettlementResponseSchema.parse(
    await sessionWrite("/api/v1/admin/settlements", "POST", payload),
  ).settlement;
}

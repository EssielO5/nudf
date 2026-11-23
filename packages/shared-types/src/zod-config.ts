import { z } from "zod";

/**
 * CSP stricte (#53, ADR-007a §4) : Zod 4 sonde `Function("")` pour activer son
 * parseur compilé. Un CSP sans `unsafe-eval` signale cette sonde comme une
 * violation `script-src eval`, même quand l'exception est rattrapée. Le
 * parseur interprété suffit aux schémas du contrat public.
 *
 * Ce module doit être évalué AVANT la création des schémas : la sonde est
 * appelée pendant la construction d'un objet Zod, pas à la première analyse.
 */
z.config({ jitless: true });

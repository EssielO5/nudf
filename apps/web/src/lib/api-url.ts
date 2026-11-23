/**
 * URL de l'API Laravel, source unique pour le client HTTP, le tracking de clic
 * et la directive CSP `connect-src` (#53).
 *
 * `NEXT_PUBLIC_API_URL` est une variable publique : Next l'inline dans le
 * bundle client et dans le middleware. Une valeur invalide échoue au chargement
 * du module plutôt que de laisser passer une CSP qui bloquerait les appels
 * réels.
 */
const DEFAULT_API_URL = "http://localhost:8000";

export const API_URL = process.env.NEXT_PUBLIC_API_URL ?? DEFAULT_API_URL;

/** Origine de l'API, sans chemin : seule forme admise par une directive CSP. */
export const API_ORIGIN = new URL(API_URL).origin;

/**
 * Une ligne de diff qui n'est que du commentaire ne change pas un critère.
 * Partagé par les garde-fous de seuils et de specs e2e : une seule définition
 * de ce qu'est un commentaire pour les deux analyseurs.
 */
export function isComment(line) {
  const trimmed = line.trimStart();
  return (
    trimmed.startsWith("//") ||
    trimmed.startsWith("*") ||
    trimmed.startsWith("/*") ||
    trimmed.startsWith("#")
  );
}

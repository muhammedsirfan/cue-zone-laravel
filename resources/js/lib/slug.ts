/** Characters that separate words once diacritics are stripped. */
const NON_ALPHANUMERIC = /[^a-z0-9]+/gu;
const EDGE_SEPARATORS = /^-+|-+$/gu;
const COMBINING_MARKS = /\p{Diacritic}/gu;

/**
 * A URL-safe slug: lowercase, ASCII, hyphen-separated.
 *
 * Normalises to NFD first so accented characters decompose into a base letter
 * plus a combining mark, which the mark strip then removes — "Crème Brûlée"
 * becomes "creme-brulee" rather than losing those letters entirely.
 *
 * This is deliberately not a full transliteration: scripts with no ASCII
 * decomposition (Cyrillic, CJK, Arabic) drop out, so a slug derived purely from
 * such a title comes back empty and the field stays for the user to fill.
 */
export function slugify(value: string): string {
  return value
    .normalize("NFD")
    .replace(COMBINING_MARKS, "")
    .toLowerCase()
    .replace(NON_ALPHANUMERIC, "-")
    .replace(EDGE_SEPARATORS, "");
}

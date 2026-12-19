const CLASSES = [
  "abcdefghjkmnpqrstuvwxyz",
  "ABCDEFGHJKMNPQRSTUVWXYZ",
  "23456789",
  "#$%&*+-=?@",
] as const;

const POOL = CLASSES.join("");
const UINT32_RANGE = 2 ** 32;

/** An unbiased integer in [0, max): values past the last whole multiple are redrawn. */
function randomIndex(max: number): number {
  const limit = UINT32_RANGE - (UINT32_RANGE % max);
  const buffer = new Uint32Array(1);

  do {
    crypto.getRandomValues(buffer);
  } while (buffer[0] >= limit);

  return buffer[0] % max;
}

/**
 * A password with every character class `Password::default()` asks for in
 * production, and no look-alike characters (0/O, 1/l/I).
 */
export function generatePassword(length = 16): string {
  if (length < CLASSES.length) {
    throw new RangeError(
      `A password needs at least ${CLASSES.length} characters.`
    );
  }

  const characters = CLASSES.map((set) => set[randomIndex(set.length)]);

  while (characters.length < length) {
    characters.push(POOL[randomIndex(POOL.length)]);
  }

  for (let index = characters.length - 1; index > 0; index -= 1) {
    const swap = randomIndex(index + 1);
    [characters[index], characters[swap]] = [
      characters[swap],
      characters[index],
    ];
  }

  return characters.join("");
}

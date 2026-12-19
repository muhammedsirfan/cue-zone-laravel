type Rgb = { r: number; g: number; b: number };

const HEX = /^#?(?<digits>[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/iu;

const SHORTHAND_LENGTHS = [3, 4];
const CHANNEL_MAX = 255;
const SRGB_LINEAR_CUTOFF = 0.040_45;
const SRGB_LINEAR_DIVISOR = 12.92;
const SRGB_GAMMA_OFFSET = 0.055;
const SRGB_GAMMA_SCALE = 1.055;
const SRGB_GAMMA_EXPONENT = 2.4;
const LUMINANCE_RED = 0.2126;
const LUMINANCE_GREEN = 0.7152;
const LUMINANCE_BLUE = 0.0722;
const CONTRAST_OFFSET = 0.05;

/**
 * The two neutrals `--primary-foreground` already carries in light and dark
 * mode, so a derived foreground stays on the palette instead of introducing a
 * third grey.
 */
const LIGHT_FOREGROUND = "#fafafa";
const DARK_FOREGROUND = "#1a1a1a";

function parseHex(color: string): Rgb | null {
  const digits = HEX.exec(color.trim())?.groups?.digits;

  if (!digits) {
    return null;
  }

  const expanded = SHORTHAND_LENGTHS.includes(digits.length)
    ? [...digits].map((digit) => digit + digit).join("")
    : digits;

  return {
    b: Number.parseInt(expanded.slice(4, 6), 16),
    g: Number.parseInt(expanded.slice(2, 4), 16),
    r: Number.parseInt(expanded.slice(0, 2), 16),
  };
}

function relativeLuminance({ r, g, b }: Rgb): number {
  const linear = [r, g, b].map((channel) => {
    const ratio = channel / CHANNEL_MAX;

    return ratio <= SRGB_LINEAR_CUTOFF
      ? ratio / SRGB_LINEAR_DIVISOR
      : ((ratio + SRGB_GAMMA_OFFSET) / SRGB_GAMMA_SCALE) ** SRGB_GAMMA_EXPONENT;
  });

  return (
    LUMINANCE_RED * linear[0] +
    LUMINANCE_GREEN * linear[1] +
    LUMINANCE_BLUE * linear[2]
  );
}

/** WCAG 2.1 contrast ratio, from 1 (identical) to 21 (black on white). */
export function contrastRatio(a: string, b: string): number {
  const first = parseHex(a);
  const second = parseHex(b);

  if (!(first && second)) {
    return 1;
  }

  const lighter = Math.max(relativeLuminance(first), relativeLuminance(second));
  const darker = Math.min(relativeLuminance(first), relativeLuminance(second));

  return (lighter + CONTRAST_OFFSET) / (darker + CONTRAST_OFFSET);
}

/**
 * Whichever palette neutral reads better on the brand colour. A mid-tone brand
 * keeps its white foreground only when white actually wins the contrast check.
 */
export function readableForeground(background: string): string {
  return contrastRatio(background, LIGHT_FOREGROUND) >=
    contrastRatio(background, DARK_FOREGROUND)
    ? LIGHT_FOREGROUND
    : DARK_FOREGROUND;
}

/**
 * The design tokens a brand colour drives. The sidebar carries its own copy of
 * the primary and ring tokens, which would otherwise keep the stock palette's
 * blue in dark mode. The foregrounds are only derived for colours this can
 * read; anything else (a named colour, `oklch()`, a `var()`) still tints the
 * brand tokens and leaves the pairings alone.
 */
export function themeTokens(color: string): Record<string, string> {
  const tokens: Record<string, string> = {
    "--primary": color,
    "--ring": color,
    "--sidebar-primary": color,
    "--sidebar-ring": color,
  };

  if (parseHex(color)) {
    const foreground = readableForeground(color);

    tokens["--primary-foreground"] = foreground;
    tokens["--sidebar-primary-foreground"] = foreground;
  }

  return tokens;
}

/**
 * `public/offline.html` is served by the service worker with no network and
 * loads no app code, so it reads the colour from here. Keep both keys in step
 * with the script in that file.
 */
function rememberForOfflinePage(tokens: Record<string, string>): void {
  const stored: Record<string, string | undefined> = {
    "theme-color": tokens["--primary"],
    "theme-foreground": tokens["--primary-foreground"],
  };

  for (const [key, value] of Object.entries(stored)) {
    if (value) {
      localStorage.setItem(key, value);
    } else {
      localStorage.removeItem(key);
    }
  }
}

/**
 * Applies the configured brand colour to the `--primary` design token, so
 * `bg-primary`, `text-primary`, `ring-primary`, etc. all pick it up in both
 * light and dark modes. Called once on boot with `AppSettings.themeColor`.
 */
export function applyThemeColor(color?: string): void {
  if (typeof document === "undefined" || !color) {
    return;
  }

  const tokens = themeTokens(color);

  for (const [token, value] of Object.entries(tokens)) {
    document.documentElement.style.setProperty(token, value);
  }

  rememberForOfflinePage(tokens);
}

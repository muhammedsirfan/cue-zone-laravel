/**
 * The one place dates are turned into text.
 *
 * Three rules hold everywhere:
 *  - Instants are stored and transported in UTC, and rendered in the viewer's
 *    own zone. The server sends ISO 8601 with an explicit `Z`, which is what
 *    makes `new Date()` convert correctly.
 *  - A calendar date (`yyyy-MM-dd`) has no zone and is never converted. Passing
 *    one to `new Date()` parses it as UTC midnight, which renders as the day
 *    before anywhere west of UTC — so those are parsed as local instead.
 *  - Times are shown on a 12-hour clock, with the zone alongside, because
 *    "6:30 PM" is still meaningless to a reader who does not know whose clock
 *    it is on.
 */

/** A bare calendar date: no time, no zone. */
const DATE_ONLY = /^\d{4}-\d{2}-\d{2}$/u;

/** Laravel's legacy UTC timestamp format, which carries no zone marker. */
const SERVER_DATE_TIME = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d+)?$/u;

export type DateInput = Date | string | number | null | undefined;

/** The viewer's IANA zone, e.g. "Asia/Kolkata". */
export function viewerTimeZone(): string {
  try {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC";
  } catch {
    return "UTC";
  }
}

/** Narrow/thin no-break spaces Intl inserts before a day period. */
const UNICODE_SPACES = /[\u202f\u00a0\u2009]/gu;

/**
 * Formats through parts so the day period can be upper-cased: en-GB and en-IN
 * render "pm", en-US "PM", and a mixed-locale UI reading both is untidy.
 *
 * Intl also separates the day period with U+202F (narrow no-break space), which
 * is invisible but is not a space to anything comparing strings — a CSV export
 * or an equality check. Normalised to a plain space.
 */
function formatParts(date: Date, options: Intl.DateTimeFormatOptions): string {
  return new Intl.DateTimeFormat("en-US", options)
    .formatToParts(date)
    .map((part) =>
      part.type === "dayPeriod" ? part.value.toUpperCase() : part.value
    )
    .join("")
    .replace(UNICODE_SPACES, " ");
}

function dateParts(date: Date): {
  day: string;
  month: string;
  year: string;
} {
  const parts = new Intl.DateTimeFormat("en-US", {
    day: "2-digit",
    month: "short",
    year: "numeric",
  }).formatToParts(date);
  const value = (type: Intl.DateTimeFormatPartTypes): string =>
    parts.find((part) => part.type === type)?.value ?? "";

  return {
    day: value("day"),
    month: value("month"),
    year: value("year"),
  };
}

/** Already an abbreviation or a numeric offset; nothing to shorten. */
const OFFSET_LABEL = /^(GMT|UTC)/iu;

/** Initials of a long zone name: "India Standard Time" -> "IST". */
const CAPITALS = /\b[A-Z]/gu;

/**
 * A zone abbreviation for display: "IST", "JST", "EDT", "CEST".
 *
 * Derived from the LONG zone name rather than Intl's own `short`, which only
 * yields an abbreviation where the *formatting locale* happens to define one —
 * `short` gives "GMT+5:30" for Asia/Kolkata under en-US and "GMT+9" for Tokyo
 * under every locale. Initialising the long name works for every zone ICU
 * names, and falls back to the offset when it has no name to initialise.
 *
 * Read from the date itself, so a summer timestamp is labelled with the summer
 * abbreviation (BST) and a winter one with the standard abbreviation (GMT).
 */
export function timeZoneLabel(value: DateInput = new Date()): string {
  const date = toDate(value);

  if (!date) {
    return "";
  }

  try {
    const long = new Intl.DateTimeFormat("en-US", { timeZoneName: "long" })
      .formatToParts(date)
      .find((part) => part.type === "timeZoneName")?.value;

    if (!long) {
      return "";
    }

    // ICU calls UTC "Coordinated Universal Time", which would initialise to the
    // nonexistent "CUT".
    if (long === "Coordinated Universal Time") {
      return "UTC";
    }

    if (OFFSET_LABEL.test(long)) {
      return long.replace(/\s+/gu, "");
    }

    const initials = long.match(CAPITALS);

    return initials && initials.length >= 2 ? initials.join("") : long;
  } catch {
    return "";
  }
}

/**
 * Parses any accepted input to a `Date`, treating a bare `yyyy-MM-dd` as a
 * local calendar date rather than UTC midnight.
 */
export function toDate(value: DateInput): Date | null {
  if (value === null || value === undefined || value === "") {
    return null;
  }

  if (value instanceof Date) {
    return Number.isNaN(value.getTime()) ? null : value;
  }

  if (typeof value === "string" && DATE_ONLY.test(value)) {
    const [year, month, day] = value.split("-").map(Number);

    return new Date(year, month - 1, day);
  }

  if (typeof value === "string" && SERVER_DATE_TIME.test(value)) {
    return new Date(`${value.replace(" ", "T")}Z`);
  }

  const parsed = new Date(value);

  return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/**
 * `07 Sep 2026` — a calendar date, with no time and no zone to report.
 */
export function formatDate(value: DateInput): string {
  const date = toDate(value);

  if (!date) {
    return "—";
  }

  const { day, month, year } = dateParts(date);

  return `${day} ${month} ${year}`;
}

/**
 * `07 Sep 2026 06:30 PM IST` — an instant in the viewer's zone, labelled with
 * it. Pass `withZone: false` only where the zone is already stated nearby.
 */
export function formatDateTime(
  value: DateInput,
  { withZone = true }: { withZone?: boolean } = {}
): string {
  const date = toDate(value);

  if (!date) {
    return "—";
  }

  const { day, month, year } = dateParts(date);
  const time = formatParts(date, {
    hour: "2-digit",
    hour12: true,
    minute: "2-digit",
  });
  const formatted = `${day} ${month} ${year} ${time}`;

  return withZone ? `${formatted} ${timeZoneLabel(date)}`.trim() : formatted;
}

/** `06:30 PM IST` — time alone, for when the date is already on screen. */
export function formatTime(value: DateInput): string {
  const date = toDate(value);

  if (!date) {
    return "—";
  }

  const formatted = formatParts(date, {
    hour: "2-digit",
    hour12: true,
    minute: "2-digit",
  });

  return `${formatted} ${timeZoneLabel(date)}`.trim();
}

/**
 * `yyyy-MM-dd` in the viewer's own zone. This is what a date picker submits:
 * a calendar date the server must take at face value, never an instant that
 * would shift a day across the date line.
 */
export function toDateString(value: Date | null | undefined): string | null {
  if (!value || Number.isNaN(value.getTime())) {
    return null;
  }

  const year = value.getFullYear();
  const month = String(value.getMonth() + 1).padStart(2, "0");
  const day = String(value.getDate()).padStart(2, "0");

  return `${year}-${month}-${day}`;
}

const SECONDS_PER_MINUTE = 60;
const SECONDS_PER_HOUR = 60 * SECONDS_PER_MINUTE;
const SECONDS_PER_DAY = 24 * SECONDS_PER_HOUR;

/** Phrases for `formatRelative`, each with a `:count` placeholder except `justNow`. */
export type RelativeTimeLabels = {
  justNow: string;
  minutes: string;
  hours: string;
  days: string;
};

const ENGLISH_RELATIVE: RelativeTimeLabels = {
  days: ":count d ago",
  hours: ":count h ago",
  justNow: "Just now",
  minutes: ":count min ago",
};

/**
 * `5 min ago`, `3 h ago`, `2 d ago`: an instant relative to `now`. Pass a ticking
 * `now` (see `useNow`) so the text keeps up, and translated `labels` in the UI;
 * the exact instant belongs in a title.
 */
export function formatRelative(
  value: DateInput,
  now: number = Date.now(),
  labels: RelativeTimeLabels = ENGLISH_RELATIVE
): string {
  const date = toDate(value);

  if (!date) {
    return "—";
  }

  const seconds = Math.max(0, Math.floor((now - date.getTime()) / 1000));
  const count = (phrase: string, unit: number) =>
    phrase.replace(":count", String(Math.floor(seconds / unit)));

  if (seconds < SECONDS_PER_MINUTE) {
    return labels.justNow;
  }

  if (seconds < SECONDS_PER_HOUR) {
    return count(labels.minutes, SECONDS_PER_MINUTE);
  }

  if (seconds < SECONDS_PER_DAY) {
    return count(labels.hours, SECONDS_PER_HOUR);
  }

  return count(labels.days, SECONDS_PER_DAY);
}

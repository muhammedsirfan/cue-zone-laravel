import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  formatDate,
  formatDateTime,
  formatRelative,
  formatTime,
  timeZoneLabel,
  toDate,
  toDateString,
  viewerTimeZone,
} from "../datetime";

/**
 * A zone well ahead of UTC, where the calendar-date and UTC-midnight traps both
 * bite: local midnight on the 7th is 18:30 UTC on the 6th.
 */
const AHEAD_OF_UTC = "Asia/Kolkata";

describe("toDate", () => {
  it("treats a bare calendar date as local, not UTC midnight", () => {
    // new Date("2026-09-07") parses as UTC midnight, which renders as the 6th
    // anywhere west of UTC. A calendar date has no zone and must not shift.
    const parsed = toDate("2026-09-07");

    expect(parsed?.getFullYear()).toBe(2026);
    expect(parsed?.getMonth()).toBe(8);
    expect(parsed?.getDate()).toBe(7);
  });

  it("parses an instant with an explicit zone", () => {
    expect(toDate("2026-09-07T12:00:00.000Z")?.toISOString()).toBe(
      "2026-09-07T12:00:00.000Z"
    );
  });

  it("treats a legacy Laravel timestamp as UTC", () => {
    expect(toDate("2026-09-07 12:00:00")?.toISOString()).toBe(
      "2026-09-07T12:00:00.000Z"
    );
  });

  it("returns null for empty and unparseable input", () => {
    for (const value of [null, undefined, "", "not a date"]) {
      expect(toDate(value)).toBeNull();
    }
  });

  it("rejects an invalid Date object", () => {
    expect(toDate(new Date("nonsense"))).toBeNull();
  });
});

describe("toDateString", () => {
  it("emits the local calendar date, not the UTC one", () => {
    // 00:30 on the 7th in a +05:30 zone is still the 6th in UTC. Submitting the
    // UTC date is what silently stored the wrong day.
    const localEarlyMorning = new Date(2026, 8, 7, 0, 30);

    expect(toDateString(localEarlyMorning)).toBe("2026-09-07");
  });

  it("zero-pads month and day", () => {
    expect(toDateString(new Date(2026, 0, 5))).toBe("2026-01-05");
  });

  it("returns null for a missing or invalid date", () => {
    expect(toDateString(null)).toBeNull();
    expect(toDateString(new Date("nonsense"))).toBeNull();
  });

  it("round-trips a calendar date unchanged", () => {
    expect(toDateString(toDate("2026-09-07"))).toBe("2026-09-07");
  });
});

describe("formatting", () => {
  beforeEach(() => {
    vi.stubEnv("TZ", AHEAD_OF_UTC);
  });

  afterEach(() => {
    vi.unstubAllEnvs();
  });

  it("renders an instant in the requested format and the viewer's zone", () => {
    expect(formatDateTime("2026-09-07T12:00:00.000Z")).toBe(
      "07 Sep 2026 05:30 PM IST"
    );
  });

  it("corrects a legacy UTC timestamp rather than treating it as local", () => {
    expect(formatDateTime("2026-09-07 12:00:00")).toBe(
      "07 Sep 2026 05:30 PM IST"
    );
  });

  it("never renders a lower-case day period", () => {
    // en-GB and en-IN render "pm" where en-US renders "PM"; the UI should not
    // change case with the viewer's locale.
    for (const value of [
      "2026-09-07T01:00:00.000Z",
      "2026-09-07T12:00:00.000Z",
    ]) {
      expect(formatDateTime(value)).not.toMatch(/\b(am|pm)\b/u);
      expect(formatTime(value)).not.toMatch(/\b(am|pm)\b/u);
      expect(formatDateTime(value)).toMatch(/\b(AM|PM)\b/u);
    }
  });

  it("uses a 12-hour clock, not 24-hour", () => {
    const evening = formatDateTime("2026-09-07T12:00:00.000Z");

    expect(evening).toMatch(/\bPM\b/u);
    expect(evening).not.toContain("17:30");

    // And the morning half, so the assertion is not just matching "PM".
    expect(formatDateTime("2026-09-07T01:00:00.000Z")).toMatch(/\bAM\b/u);
  });

  it("labels the zone with its abbreviation, not an offset", () => {
    // "5:30 PM" alone is meaningless without knowing whose clock it is on, and
    // "GMT+5:30" is what Intl's own `short` gives for this zone under en-US.
    expect(formatDateTime("2026-09-07T12:00:00.000Z")).toContain("IST");
  });

  it("omits the zone when asked", () => {
    expect(
      formatDateTime("2026-09-07T12:00:00.000Z", { withZone: false })
    ).not.toMatch(/GMT|UTC/u);
  });

  it("shows a calendar date without shifting it", () => {
    expect(formatDate("2026-09-07")).toBe("07 Sep 2026");
  });

  it("shows time alone with its zone", () => {
    expect(formatTime("2026-09-07T12:00:00.000Z")).toBe("05:30 PM IST");
  });

  it("renders an em dash rather than Invalid Date", () => {
    for (const format of [formatDate, formatDateTime, formatTime]) {
      expect(format(null)).toBe("—");
      expect(format("not a date")).toBe("—");
    }
  });
});

describe("viewerTimeZone", () => {
  it("reports an IANA zone", () => {
    expect(viewerTimeZone()).toMatch(/^[A-Za-z_]+(\/[A-Za-z_+-]+)*$/u);
  });

  it("falls back to UTC when the environment has no zone", () => {
    vi.spyOn(Intl, "DateTimeFormat").mockImplementation((() => {
      throw new Error("unavailable");
    }) as unknown as typeof Intl.DateTimeFormat);

    expect(viewerTimeZone()).toBe("UTC");
    vi.restoreAllMocks();
  });
});

describe("timeZoneLabel", () => {
  afterEach(() => {
    vi.unstubAllEnvs();
  });

  it.each([
    ["Asia/Kolkata", "IST"],
    ["Asia/Tokyo", "JST"],
    ["Europe/Paris", "CEST"],
    ["America/New_York", "EDT"],
  ])("abbreviates %s as %s", (zone, expected) => {
    vi.stubEnv("TZ", zone);

    expect(timeZoneLabel("2026-09-07T12:00:00.000Z")).toBe(expected);
  });

  it("reports UTC rather than initialising its long name", () => {
    // ICU calls it "Coordinated Universal Time", which would give "CUT".
    vi.stubEnv("TZ", "UTC");

    expect(timeZoneLabel("2026-09-07T12:00:00.000Z")).toBe("UTC");
  });

  it("tracks daylight saving, since the label changes with it", () => {
    vi.stubEnv("TZ", "Europe/London");

    expect(timeZoneLabel("2026-07-01T12:00:00.000Z")).toBe("BST");
    expect(timeZoneLabel("2026-01-01T12:00:00.000Z")).toBe("GMT");
  });

  it("falls back to the offset for a zone with no name", () => {
    vi.stubEnv("TZ", "Etc/GMT-14");

    expect(timeZoneLabel("2026-09-07T12:00:00.000Z")).toMatch(/^GMT/u);
  });
});

describe("formatRelative", () => {
  const now = Date.parse("2026-10-09T12:00:00Z");

  it.each([
    ["2026-10-09T11:59:30Z", "Just now"],
    ["2026-10-09T12:05:00Z", "Just now"],
    ["2026-10-09T11:55:00Z", "5 min ago"],
    ["2026-10-09T09:00:00Z", "3 h ago"],
    ["2026-10-07T12:00:00Z", "2 d ago"],
    ["2026-10-09 09:00:00", "3 h ago"],
    ["invalid", "—"],
  ])("formats %s as %s", (value, expected) => {
    expect(formatRelative(value, now)).toBe(expected);
  });

  it("falls back to the current time", () => {
    expect(formatRelative(new Date(Date.now() - 2 * 60_000))).toBe("2 min ago");
  });
});

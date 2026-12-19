import { afterEach, describe, expect, it } from "vitest";
import { AppSettings } from "@/config/app";
import {
  applyThemeColor,
  contrastRatio,
  readableForeground,
  themeTokens,
} from "../theme-color";

const BRAND = AppSettings.themeColor;
const AA_CONTRAST = 4.5;

afterEach(() => {
  document.documentElement.removeAttribute("style");
});

describe("contrastRatio", () => {
  it("returns the full range for black on white", () => {
    expect(contrastRatio("#000000", "#ffffff")).toBeCloseTo(21, 1);
  });

  it("expands shorthand hex", () => {
    expect(contrastRatio("#fff", "#ffffff")).toBeCloseTo(1, 5);
  });

  it("falls back to 1 for a colour it cannot read", () => {
    expect(contrastRatio("oklch(0.7 0.2 30)", "#ffffff")).toBe(1);
  });
});

describe("readableForeground", () => {
  it("pairs the configured red with the light neutral at AA contrast", () => {
    expect(readableForeground(BRAND)).toBe("#fafafa");
    expect(
      contrastRatio(BRAND, readableForeground(BRAND))
    ).toBeGreaterThanOrEqual(AA_CONTRAST);
  });

  it("keeps the light neutral on a dark brand", () => {
    expect(readableForeground("#111827")).toBe("#fafafa");
  });
});

describe("themeTokens", () => {
  it("tints the brand tokens and derives the pairing", () => {
    expect(themeTokens(BRAND)).toEqual({
      "--primary": BRAND,
      "--primary-foreground": "#fafafa",
      "--ring": BRAND,
      "--sidebar-primary": BRAND,
      "--sidebar-primary-foreground": "#fafafa",
      "--sidebar-ring": BRAND,
    });
  });

  it("leaves the pairing alone for a colour it cannot read", () => {
    const tokens = themeTokens("oklch(0.7 0.2 30)");

    expect(tokens["--primary"]).toBe("oklch(0.7 0.2 30)");
    expect(tokens["--sidebar-primary"]).toBe("oklch(0.7 0.2 30)");
    expect(tokens).not.toHaveProperty("--primary-foreground");
    expect(tokens).not.toHaveProperty("--sidebar-primary-foreground");
  });
});

describe("applyThemeColor", () => {
  it("writes every token to the document element", () => {
    applyThemeColor(BRAND);

    const { style } = document.documentElement;

    expect(style.getPropertyValue("--primary")).toBe(BRAND);
    expect(style.getPropertyValue("--ring")).toBe(BRAND);
    expect(style.getPropertyValue("--primary-foreground")).toBe("#fafafa");
  });

  it("does nothing without a colour", () => {
    applyThemeColor(undefined);

    expect(document.documentElement.getAttribute("style")).toBeNull();
  });
});

describe("applyThemeColor storage", () => {
  afterEach(() => {
    localStorage.clear();
  });

  it("records the brand colour and its foreground for the offline page", () => {
    applyThemeColor(BRAND);

    expect(localStorage.getItem("theme-color")).toBe(BRAND);
    expect(localStorage.getItem("theme-foreground")).toBe("#fafafa");
  });

  it("records no foreground for a colour it cannot read", () => {
    applyThemeColor("oklch(0.7 0.2 30)");

    expect(localStorage.getItem("theme-color")).toBe("oklch(0.7 0.2 30)");
    expect(localStorage.getItem("theme-foreground")).toBeNull();
  });
});

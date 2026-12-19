import { afterEach, describe, expect, it } from "vitest";
import html from "../../../../public/offline.html?raw";

// public/offline.html is static and self-contained, and the service worker
// serves it with no network, so it cannot ask the app for its colour. It reads
// the one `applyThemeColor` stored last time the app booted.

function runOfflineScript(): CSSStyleDeclaration {
  const script = new DOMParser()
    .parseFromString(html, "text/html")
    .querySelector("script")?.textContent;

  expect(script).toBeTruthy();

  new Function(script as string)();

  return document.documentElement.style;
}

afterEach(() => {
  localStorage.clear();
  document.documentElement.removeAttribute("style");
});

describe("public/offline.html", () => {
  it("takes its accent from the stored theme colour", () => {
    localStorage.setItem("theme-color", "#112233");
    localStorage.setItem("theme-foreground", "#fafafa");

    const style = runOfflineScript();

    expect(style.getPropertyValue("--accent")).toBe("#112233");
    expect(style.getPropertyValue("--accent-foreground")).toBe("#fafafa");
  });

  it("keeps its stylesheet default when no colour was stored", () => {
    const style = runOfflineScript();

    expect(style.getPropertyValue("--accent")).toBe("");
    expect(html).toContain("--accent: #f05340");
  });

  it("does not hard-code the accent anywhere else", () => {
    expect(html.match(/#f05340/giu)).toHaveLength(1);
  });

  it("survives storage that throws", () => {
    const original = Storage.prototype.getItem;

    Storage.prototype.getItem = () => {
      throw new Error("blocked");
    };

    try {
      expect(() => runOfflineScript()).not.toThrow();
    } finally {
      Storage.prototype.getItem = original;
    }
  });
});

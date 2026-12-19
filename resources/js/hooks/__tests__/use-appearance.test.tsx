import { renderHook } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

function clearAppearanceCookie() {
  Object.getOwnPropertyDescriptor(Document.prototype, "cookie")?.set?.call(
    document,
    "appearance=;path=/;max-age=0"
  );
}

function setDeviceDark(dark: boolean) {
  window.matchMedia = vi.fn().mockImplementation((query: string) => ({
    addEventListener: vi.fn(),
    matches: dark && query.includes("dark"),
    media: query,
    removeEventListener: vi.fn(),
  }));
}

async function loadHook() {
  vi.resetModules();

  return await import("../use-appearance");
}

beforeEach(() => {
  localStorage.clear();
  setDeviceDark(false);
});

afterEach(() => {
  clearAppearanceCookie();
  document.documentElement.removeAttribute("data-default-appearance");
  document.documentElement.classList.remove("dark");
  document.documentElement.style.colorScheme = "";
});

describe("initializeTheme", () => {
  it("keeps following the device when the document declares no default", async () => {
    const { initializeTheme } = await loadHook();

    initializeTheme();

    expect(localStorage.getItem("appearance")).toBe("system");
    expect(document.cookie).toContain("appearance=system");
    expect(document.documentElement.classList.contains("dark")).toBe(false);
  });

  it("starts dark when the server's default is dark, whatever the device prefers", async () => {
    document.documentElement.dataset.defaultAppearance = "dark";
    const { initializeTheme } = await loadHook();

    initializeTheme();

    expect(localStorage.getItem("appearance")).toBe("dark");
    expect(document.cookie).toContain("appearance=dark");
    expect(document.documentElement.classList.contains("dark")).toBe(true);
    expect(document.documentElement.style.colorScheme).toBe("dark");
  });

  it("starts light on a dark device when the default is light", async () => {
    setDeviceDark(true);
    document.documentElement.dataset.defaultAppearance = "light";
    const { initializeTheme } = await loadHook();

    initializeTheme();

    expect(localStorage.getItem("appearance")).toBe("light");
    expect(document.documentElement.classList.contains("dark")).toBe(false);
  });

  it("lets a stored choice win over the default", async () => {
    localStorage.setItem("appearance", "light");
    document.documentElement.dataset.defaultAppearance = "dark";
    const { initializeTheme } = await loadHook();

    initializeTheme();

    expect(localStorage.getItem("appearance")).toBe("light");
    expect(document.documentElement.classList.contains("dark")).toBe(false);
  });

  it("reads a value that is not an appearance as system", async () => {
    document.documentElement.dataset.defaultAppearance = "sepia";
    const { initializeTheme } = await loadHook();

    initializeTheme();

    expect(localStorage.getItem("appearance")).toBe("system");
  });
});

describe("useAppearance", () => {
  it("reports the default before a choice is stored", async () => {
    document.documentElement.dataset.defaultAppearance = "dark";
    const { initializeTheme, useAppearance } = await loadHook();

    initializeTheme();
    const { result } = renderHook(() => useAppearance());

    expect(result.current.appearance).toBe("dark");
    expect(result.current.resolvedAppearance).toBe("dark");
  });
});

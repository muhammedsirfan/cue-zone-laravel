import type { InertiaLinkProps } from "@inertiajs/react";

export function isWebMcpEnabled(): boolean {
  return import.meta.env.VITE_WEBMCP_ENABLED === "true";
}

/**
 * Chromium 146–149 expose the API as `navigator.modelContext`; the spec and
 * `use-webmcp-tool` only read `document.modelContext`.
 */
export function installModelContextShim(): void {
  if (typeof document === "undefined" || document.modelContext) {
    return;
  }

  const legacy = (navigator as { modelContext?: Document["modelContext"] })
    .modelContext;

  if (legacy) {
    Object.defineProperty(document, "modelContext", {
      configurable: true,
      value: legacy,
    });
  }
}

export function hrefToUrl(href: NonNullable<InertiaLinkProps["href"]>): string {
  return typeof href === "string" ? href : href.url;
}

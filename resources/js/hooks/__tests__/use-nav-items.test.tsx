import { renderHook } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";

let currentPermissions: string[] = [];
let currentPanel = "admin";
let currentVendorAccess: Record<string, string> | null = null;

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    usePage: () => ({
      props: {
        auth: {
          panel: currentPanel,
          permissions: currentPermissions,
          vendorAccess: currentVendorAccess,
        },
        translations: englishTranslations,
      },
    }),
  };
});

const { useNavItems } = await import("../use-nav-items");
const { AbilityProvider } = await import("@/provider/ability");

function wrapper({ children }: { children: ReactNode }) {
  return <AbilityProvider>{children}</AbilityProvider>;
}

function navTitlesFor(permissions: string[]): string[] {
  currentPermissions = permissions;

  return renderHook(() => useNavItems(), { wrapper }).result.current.map(
    (item) => item.title
  );
}

describe("useNavItems", () => {
  it("shows nothing at all to a user who holds no permissions", () => {
    // Fail-closed: an item is visible only because a permission says so, never
    // because nobody remembered to gate it. Settings used to survive this,
    // purely for want of a `permission` key.
    expect(navTitlesFor([])).toEqual([]);
  });

  it("gates Settings on access.settings", () => {
    // The section is not the same surface for everyone — Backups only appears
    // for `read.backups` — so its entry is granted per role like any other.
    expect(navTitlesFor(["read.roles"])).not.toContain("Settings");
    expect(navTitlesFor(["access.settings"])).toContain("Settings");
  });

  it("checks access, not read, for entities that define no read action", () => {
    // Dashboard and Settings only ever seed `access.*`. Falling back to the
    // default `read` meant checking `read.dashboard` — a permission that does
    // not exist — so the Dashboard entry was hidden from every single user.
    expect(navTitlesFor(["access.dashboard"])).toContain("Dashboard");
    expect(navTitlesFor(["read.dashboard"])).not.toContain("Dashboard");
  });

  it("hides a vendor item the staff member's job role grants no access to", () => {
    currentPanel = "vendor";
    currentVendorAccess = { customers: "none", "tickets.view": "assigned" };
    const titles = navTitlesFor(["access.tickets"]);
    currentPanel = "admin";
    currentVendorAccess = null;

    expect(titles).toContain("Tickets");
    expect(titles).not.toContain("Customers");
  });

  it("shows an item the user can read", () => {
    expect(navTitlesFor(["read.roles"])).toContain("Roles and Permissions");
  });

  it("does not reveal Users to someone who only holds impersonate.users", () => {
    // `impersonate.users` is delegatable to sub-roles, and suffix matching on
    // ".users" used to surface the whole Users management item — whose routes
    // then 403 behind the `main` middleware.
    expect(navTitlesFor(["impersonate.users"])).not.toContain("Users");
  });

  it("requires read specifically, not merely some action on the entity", () => {
    expect(navTitlesFor(["delete.roles"])).not.toContain(
      "Roles and Permissions"
    );
    expect(navTitlesFor(["read.roles"])).toContain("Roles and Permissions");
  });

  it("resolves titles and group headings to display text", () => {
    currentPermissions = ["read.audits", "read.devices"];
    const items = renderHook(() => useNavItems(), { wrapper }).result.current;

    expect(items.map((item) => [item.group, item.title])).toEqual([
      ["Engagement", "Devices"],
      ["Access Control", "Audit Log"],
    ]);
  });

  it("gates the audit log behind read.audits", () => {
    expect(navTitlesFor(["read.users"])).not.toContain("Audit Log");
    expect(navTitlesFor(["read.audits"])).toContain("Audit Log");
  });
});

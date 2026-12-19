import { describe, expect, it } from "vitest";
import { findActiveNavItem, isNavItemActive } from "@/lib/nav-active";
import type { NavItem } from "@/types/navigation";

const items: NavItem[] = [
  { href: "/admin/orders", title: "All orders" },
  { href: "/admin/orders/refunds", title: "Refunds" },
  { href: "/admin/payouts", title: "Payouts" },
  { href: "/admin/payouts-due", title: "Payouts due" },
  {
    children: [{ href: "/admin/teams/renewals", title: "Renewals" }],
    href: "/admin/teams",
    title: "Teams",
  },
];

const titleFor = (url: string) => findActiveNavItem(items, url)?.title ?? null;

describe("findActiveNavItem", () => {
  it("prefers the longest matching prefix", () => {
    expect(titleFor("/admin/orders/refunds")).toBe("Refunds");
    expect(titleFor("/admin/orders/refunds/abc-123")).toBe("Refunds");
    expect(titleFor("/admin/orders/abc-123")).toBe("All orders");
  });

  it("does not match a sibling that merely shares a string prefix", () => {
    expect(titleFor("/admin/payouts-due")).toBe("Payouts due");
    expect(titleFor("/admin/payouts/xyz")).toBe("Payouts");
  });

  it("ignores query strings and returns null when nothing matches", () => {
    expect(titleFor("/admin/orders/refunds?page=2")).toBe("Refunds");
    expect(titleFor("/admin/settings")).toBeNull();
  });

  it("marks a parent active when a child owns the URL", () => {
    const active = findActiveNavItem(items, "/admin/teams/renewals");
    expect(active?.title).toBe("Renewals");
    expect(isNavItemActive(items[4], active)).toBe(true);
    expect(isNavItemActive(items[0], active)).toBe(false);
  });
});

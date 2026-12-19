import type { InertiaLinkProps } from "@inertiajs/react";
import type { LucideIcon } from "lucide-react";
import type { dashboard as adminDashboard } from "@/generated/routes/admin";
import type adminRoles from "@/generated/routes/admin/roles";
import type adminUsers from "@/generated/routes/admin/users";
import type { Action, Entity } from "@/lib/permissions";

export type BreadcrumbItem = {
  title: string;
  href: NonNullable<InertiaLinkProps["href"]>;
};

/**
 * `title`, `group` and `createLabel` are translation keys; `useNavItems`
 * resolves them, so consumers of that hook receive display text.
 */
export type NavItem = {
  title: string;
  href: NonNullable<InertiaLinkProps["href"]>;
  icon?: LucideIcon | null;
  isActive?: boolean;
  /** Key of the item's work count in the shared `navBadges` prop; no count, no badge. */
  badge?: string;
  /** Section heading the item is listed under (sidebar + command palette). */
  group?: string;
  /**
   * Entity the item is gated on. Required in practice: `useNavItems` fails
   * CLOSED, so an item that declares nothing is shown to nobody rather than to
   * everybody. Typed as `Entity` so a typo fails the build rather than silently
   * hiding (or worse, revealing) the item.
   *
   * Optional only so a nested `children` entry can inherit its parent's gate.
   */
  permission?: Entity;
  /**
   * Action required on {@link permission}; defaults to `read`.
   *
   * Not every entity HAS a read action — Dashboard and Settings only define
   * `access` — so an item over one of those must say so. Defaulting silently
   * meant `read.dashboard`, a permission that is never seeded, so the Dashboard
   * entry was filtered out of the sidebar and the ⌘K palette for every user.
   */
  action?: Action;
  /**
   * Vendor job-role permission (e.g. `customers`) the item also needs; hidden when the role grants `none`.
   */
  vendorPermission?: string;
  /**
   * Where "New {title}" in the ⌘K palette goes. Only for entities with a create
   * page of their own; the palette also requires `create` on {@link permission}.
   */
  create?: NonNullable<InertiaLinkProps["href"]>;
  /** Singular noun for "New {createLabel}" when {@link title} is a plural or a longer name. */
  createLabel?: string;
  children?: NavItem[];
};

/** Work counts keyed by `NavItem.badge`; `true` is a dot, and an item with nothing to do is left out. */
export type NavBadges = Record<string, number | true>;

export type NavGroup = {
  title: string;
  items: NavItem[];
};

/**
 * The routes every panel must expose for the pages shared across panels.
 *
 * Derived from the admin modules because admin is the panel the foundation
 * guarantees: a new panel that misses one of these fails to typecheck in
 * `@/config/panels` rather than at runtime.
 */
export type PanelRoutes = {
  dashboard: typeof adminDashboard;
  roles: typeof adminRoles;
  users: typeof adminUsers;
};

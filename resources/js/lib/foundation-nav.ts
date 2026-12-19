import {
  BellRing,
  LayoutGrid,
  ScrollText,
  Settings,
  ShieldCheck,
  Smartphone,
  Users,
} from "lucide-react";
import { dashboard as adminDashboard } from "@/generated/routes/admin";
import adminAudits from "@/generated/routes/admin/audits";
import adminDevices from "@/generated/routes/admin/devices";
import adminNotifications from "@/generated/routes/admin/notifications";
import adminRoles from "@/generated/routes/admin/roles";
import adminUsers from "@/generated/routes/admin/users";
import { Action, Entity } from "@/lib/permissions";
import type { NavItem } from "@/types/navigation";

/**
 * The navigation the foundation's own admin screens need.
 *
 * Exported as groups rather than one array so a project can interleave its own
 * items in `@/config/nav` without copying these.
 */
export const foundationAdminNav = {
  accessControl: [
    {
      create: adminRoles.create(),
      createLabel: "ui.nav.role",
      group: "ui.nav.access_control",
      href: adminRoles.index(),
      icon: ShieldCheck,
      permission: Entity.Roles,
      title: "ui.nav.roles_permissions",
    },
    {
      group: "ui.nav.access_control",
      href: adminUsers.index(),
      icon: Users,
      permission: Entity.Users,
      title: "ui.nav.users",
    },
    {
      group: "ui.nav.access_control",
      href: adminAudits.index(),
      icon: ScrollText,
      permission: Entity.Audits,
      title: "ui.nav.audit_log",
    },
  ] satisfies NavItem[],
  dashboard: {
    // `access`, not the default `read`: the Dashboard entity defines only an
    // access action, so `read.dashboard` is a permission nothing ever seeds.
    action: Action.Access,
    href: adminDashboard(),
    icon: LayoutGrid,
    permission: Entity.Dashboard,
    title: "ui.nav.dashboard",
  } satisfies NavItem,

  engagement: [
    {
      group: "ui.nav.engagement",
      href: adminNotifications.index(),
      icon: BellRing,
      permission: Entity.Notifications,
      title: "ui.nav.push_notifications",
    },
    {
      group: "ui.nav.engagement",
      href: adminDevices.index(),
      icon: Smartphone,
      permission: Entity.Devices,
      title: "ui.nav.devices",
    },
  ] satisfies NavItem[],

  settings: {
    // Granted per role rather than assumed: the section is not the same surface
    // for everyone (Backups appears only for `read.backups`). Revoking it hides
    // the entry only — the self-service pages behind it stay reachable, so no
    // one can be locked out of changing their own password.
    action: Action.Access,
    group: "ui.nav.access_control",
    href: "/settings/",
    icon: Settings,
    permission: Entity.Settings,
    title: "ui.nav.settings",
  } satisfies NavItem,
};

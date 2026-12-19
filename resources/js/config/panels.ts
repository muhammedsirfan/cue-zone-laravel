import { dashboard as adminDashboard } from "@/generated/routes/admin";
import adminRoles from "@/generated/routes/admin/roles";
import adminUsers from "@/generated/routes/admin/users";
import { dashboard as vendorDashboard } from "@/generated/routes/vendor";
import type { Panel } from "@/lib/permissions";
import type { PanelRoutes } from "@/types/navigation";

/**
 * Which Wayfinder route module serves each panel.
 *
 * Pages shared across panels (roles, users, the dashboard) render one component
 * and pick their routes from here at runtime, so adding a panel is an entry in
 * this file rather than a branch inside a hook.
 */
export const panelRoutes: Record<Panel, PanelRoutes> = {
  admin: {
    dashboard: adminDashboard,
    roles: adminRoles,
    users: adminUsers,
  },
  vendor: {
    dashboard: vendorDashboard,
    // Vendor staff roles and users arrive in Phase 3 (FR-VN-5/6); no vendor page
    // reaches these until then.
    roles: adminRoles,
    users: adminUsers,
  },
};

/** Where `usePanelRoutes()` falls back when a user has no panel yet. */
export const defaultPanel: Panel = "admin";

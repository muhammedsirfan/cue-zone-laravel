import { usePage } from "@inertiajs/react";
import { defaultPanel, panelRoutes } from "@/config/panels";
import type { Panel } from "@/lib/permissions";
import type { PanelRoutes } from "@/types/navigation";

/**
 * The Wayfinder routes for the current user's panel.
 *
 * Pages shared across panels use this to pick the correctly prefixed routes
 * (`admin.*` vs `staff.*`) so one component serves every panel. The mapping
 * itself lives in `@/config/panels`, which the project owns.
 *
 * There is deliberately no unprefixed `/dashboard` route, so never hardcode one.
 */
export function usePanelRoutes(): PanelRoutes {
  const { panel } = usePage().props.auth as { panel: Panel | null };

  return (panel && panelRoutes[panel]) || panelRoutes[defaultPanel];
}

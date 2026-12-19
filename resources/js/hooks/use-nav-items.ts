import { usePage } from "@inertiajs/react";
import { useMemo } from "react";
import { Configs } from "@/config/nav";
import { useT } from "@/lib/i18n";
import { Action, type Entity, type Panel } from "@/lib/permissions";
import { useAppAbility } from "@/provider/ability";
import type { NavItem } from "@/types/navigation";

function translateItem(item: NavItem, t: ReturnType<typeof useT>): NavItem {
  return {
    ...item,
    children: item.children?.map((child) => translateItem(child, t)),
    createLabel: item.createLabel && t(item.createLabel),
    group: item.group && t(item.group),
    title: t(item.title),
  };
}

/**
 * The current panel's navigation, filtered to what the user may actually reach.
 *
 * Single source of truth for both the sidebar and the ⌘K command palette — the
 * palette previously listed every destination regardless of permission, so an
 * item hidden from the sidebar was still one keystroke away. Gating goes through
 * the CASL ability, matching `action.entity` exactly; matching on the entity
 * suffix alone meant any action on an entity revealed it (holding only
 * `impersonate.users`, which IS delegatable, surfaced the Users management item).
 *
 * Titles, group headings and create labels in `@/config/nav` are translation
 * keys, resolved here so every consumer, and the palette's search, sees the
 * displayed text. A plain string with no key behind it shows as written.
 */
export function useNavItems(): NavItem[] {
  const ability = useAppAbility();
  const t = useT();
  const { panel, vendorAccess } = usePage().props.auth as {
    panel: Panel | null;
    vendorAccess?: Record<string, string> | null;
  };

  return useMemo(() => {
    const items = panel ? (Configs.navByPanel[panel] ?? []) : [];

    // Fail CLOSED. Gating used to be opt-in — an item that declared no
    // `permission` was shown to everyone — which made forgetting to declare one
    // the single most dangerous typo in `@/config/nav`, silently publishing a
    // destination instead of hiding it. Settings is the case that proved it:
    // it carries no read action, was therefore left ungated, and so appeared for
    // every account even though what is inside it differs per role.
    //
    // `action` defaults to `read` because most entities are CRUD; the ones that
    // are not (Dashboard, Settings) declare `access` explicitly.
    return items
      .filter(
        (item) =>
          Boolean(item.permission) &&
          ability.can(item.action ?? Action.Read, item.permission as Entity) &&
          (!item.vendorPermission ||
            (vendorAccess?.[item.vendorPermission] ?? "none") !== "none")
      )
      .map((item) => translateItem(item, t));
  }, [ability, panel, t, vendorAccess]);
}

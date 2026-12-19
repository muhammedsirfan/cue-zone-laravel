import { router, usePage } from "@inertiajs/react";
import { useEffect, useMemo } from "react";
import { SidebarMenuBadge } from "@/components/shadcn/ui/sidebar";
import {
  ENTITY_EVENTS,
  EntityChannelListener,
} from "@/components/x/realtime/entity-channel-listener";
import { useAbility } from "@/hooks/use-ability";
import { useT } from "@/lib/i18n";
import { Action, type Entity } from "@/lib/permissions";
import type { NavBadges } from "@/types/navigation";

const CAP = 99;
const RELOAD_DEBOUNCE_MS = 400;

/** "12", "99+" for anything larger, or null for a dot. */
export function badgeText(value: number | true): string | null {
  if (value === true) {
    return null;
  }

  return value > CAP ? `${CAP}+` : String(value);
}

export function useNavBadges(): NavBadges {
  return (usePage().props.navBadges as NavBadges | undefined) ?? {};
}

/**
 * An item's work count: a pill when the sidebar is open, a dot when it is collapsed to icons, and words for screen
 * readers.
 */
export function NavBadge({
  title,
  value,
}: {
  title: string;
  value: number | true | undefined;
}) {
  const t = useT();

  if (value === undefined) {
    return null;
  }

  const text = badgeText(value);

  return (
    <>
      <span className="sr-only">
        {text === null
          ? t("ui.nav.badge_attention", { item: title })
          : t("ui.nav.badge_count", { count: text, item: title })}
      </span>
      <SidebarMenuBadge
        aria-hidden
        className="bg-sidebar-primary text-sidebar-primary-foreground peer-hover/menu-button:text-sidebar-primary-foreground peer-data-active/menu-button:text-sidebar-primary-foreground inset-x-auto end-1 rounded-full"
        data-badge={text ?? "dot"}
      >
        {text ?? (
          <span className="bg-sidebar-primary-foreground size-2 rounded-full" />
        )}
      </SidebarMenuBadge>
      <span
        aria-hidden
        className="bg-sidebar-primary pointer-events-none absolute end-1 top-1 hidden size-2 rounded-full group-data-[collapsible=icon]:block"
      />
    </>
  );
}

/**
 * Reloads `navBadges` when one of `entities` broadcasts a change; renders nothing.
 *
 * A project passes the entities that feed its badges. The default is none, so a project that shares no `navBadges`
 * opens no channels.
 */
export function NavBadgesLive({
  entities = [],
  events = ENTITY_EVENTS,
}: {
  entities?: readonly Entity[];
  events?: readonly string[];
}) {
  const { can } = useAbility();
  const readable = useMemo(
    () => entities.filter((entity) => can(Action.Read, entity)),
    [can, entities]
  );
  const reload = useMemo(() => {
    let timer: ReturnType<typeof setTimeout> | undefined;

    return {
      cancel: () => clearTimeout(timer),
      run: () => {
        clearTimeout(timer);
        timer = setTimeout(
          () => router.reload({ only: ["navBadges"] }),
          RELOAD_DEBOUNCE_MS
        );
      },
    };
  }, []);

  useEffect(() => reload.cancel, [reload]);

  return readable.map((entity) => (
    <EntityChannelListener
      entity={entity}
      events={events}
      key={entity}
      onEvent={reload.run}
    />
  ));
}

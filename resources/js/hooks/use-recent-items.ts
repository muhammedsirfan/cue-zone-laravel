import { usePage } from "@inertiajs/react";
import { useEffect } from "react";
import { pathOf } from "@/lib/navigation-trail";
import {
  isRecentList,
  kindOfPath,
  NO_RECENTS,
  type RecentItem,
  recentKey,
  recordRecent,
} from "@/lib/recent-items";
import { usePref } from "@/lib/table-prefs";
import type { SharedData } from "@/types";

function useRecentScope() {
  const { panel, user } = usePage<SharedData>().props.auth;

  return panel && user ? { panel, userId: user.id } : null;
}

/** The signed-in user's recent pages and records in the current panel, newest first. */
export function useRecentItems(): RecentItem[] {
  const scope = useRecentScope();

  return usePref(
    scope ? recentKey(scope) : "x:recent:signed-out",
    NO_RECENTS,
    isRecentList
  );
}

/** Records this page once its heading is known. */
export function useRecordRecent(
  title: string | undefined,
  url: string,
  kind?: RecentItem["kind"]
): void {
  const scope = useRecentScope();
  const panel = scope?.panel;
  const userId = scope?.userId;

  useEffect(() => {
    if (!(title && panel && userId)) {
      return;
    }

    recordRecent(
      { panel, userId },
      { kind: kind ?? kindOfPath(pathOf(url)), title, url }
    );
  }, [title, url, kind, panel, userId]);
}

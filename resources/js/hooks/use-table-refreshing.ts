"use client";

import { router } from "@inertiajs/react";
import { useEffect, useState } from "react";

/**
 * Tracks whether a partial Inertia reload targeting the given table prop key is
 * currently in flight, so the data-table can show a "refreshing" indicator for
 * search / filter / sort / pagination / manual refresh visits.
 */
export function useTableRefreshing(propKey?: string): boolean {
  const [refreshing, setRefreshing] = useState(false);

  useEffect(() => {
    if (!propKey) {
      return;
    }

    const targetsTable = (event: {
      detail: { visit: { only?: string[] } };
    }): boolean => Boolean(event.detail.visit.only?.includes(propKey));

    const stopStart = router.on("start", (event) => {
      if (targetsTable(event)) {
        setRefreshing(true);
      }
    });
    const stopFinish = router.on("finish", (event) => {
      if (targetsTable(event)) {
        setRefreshing(false);
      }
    });

    return () => {
      stopStart();
      stopFinish();
    };
  }, [propKey]);

  return refreshing;
}

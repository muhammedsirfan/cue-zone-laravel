import { router } from "@inertiajs/react";
import { useCallback, useMemo } from "react";
import type { XDataTablePanel, XDataTableTab } from "./x-data-table-type";

const TAB_KEY_REGEX = /^tab\[.+\]$/u;

/** Appends the filter-less "All" tab when a non-empty tab list lacks one. */
export function withAllTab(tabs: XDataTableTab[]): XDataTableTab[] {
  return tabs.some((tab) => !tab.filter) ? tabs : [{ label: "All" }, ...tabs];
}

function currentParams(url: string): URLSearchParams {
  return new URLSearchParams(url.split("?")[1] ?? "");
}

function buildUrl(url: string, params: URLSearchParams): string {
  const query = params.toString();
  const [path] = url.split("?");

  return query === "" ? path : `${path}?${query}`;
}

type UseTablePanelsOptions = {
  only: string[];
  routeUrl?: string;
  panels: XDataTablePanel[];
  tabs: XDataTableTab[];
  url: string;
};

/**
 * Appends one tab per panel after the filter tabs and tracks the open panel in
 * `?view=`. Opening a panel is a client-only URL change; leaving one for a
 * filter tab is a real visit that reloads the table's partial prop.
 * `onTabChange` takes the filter-tab handler to fall back on.
 */
export function useTablePanels({
  only,
  routeUrl,
  panels,
  tabs,
  url,
}: UseTablePanelsOptions) {
  const filterTabCount = withAllTab(tabs).length;

  const allTabs = useMemo<XDataTableTab[]>(() => {
    if (panels.length === 0) {
      return tabs;
    }

    return [
      ...withAllTab(tabs),
      ...panels.map(({ label, icon, count }) => ({ count, icon, label })),
    ];
  }, [panels, tabs]);

  const view = currentParams(url).get("view");
  const activePanelIndex = panels.findIndex((panel) => panel.value === view);
  const activePanel = panels[activePanelIndex];

  const onTabChange = useCallback(
    (value: string, applyFilterTab: (value: string) => void) => {
      const index = Number(value);
      const panel = panels[index - filterTabCount];

      if (panel) {
        const params = currentParams(url);
        params.set("view", panel.value);
        router.replace({
          preserveScroll: true,
          preserveState: true,
          url: buildUrl(url, params),
        });
        return;
      }

      if (!activePanel) {
        applyFilterTab(value);
        return;
      }

      const params = currentParams(url);
      params.delete("view");
      params.delete("page");
      for (const key of [...params.keys()]) {
        if (TAB_KEY_REGEX.test(key)) {
          params.delete(key);
        }
      }
      const filter = tabs[index]?.filter;
      if (filter) {
        params.set(
          `tab[${filter.id}]`,
          Array.isArray(filter.value) ? filter.value.join(",") : filter.value
        );
      }
      router.get(routeUrl ?? url.split("?")[0], Object.fromEntries(params), {
        only,
        preserveScroll: true,
        preserveState: true,
        replace: true,
      });
    },
    [activePanel, filterTabCount, only, panels, routeUrl, tabs, url]
  );

  return {
    activePanel,
    activeTabValue:
      activePanelIndex === -1
        ? null
        : String(filterTabCount + activePanelIndex),
    onTabChange,
    tabs: allTabs,
  };
}

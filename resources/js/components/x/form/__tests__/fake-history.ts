import { vi } from "vitest";

type Entry = { key: string; state: { page: string } | null; url: string };

let installedAt: string | null = null;

export function removeFakeHistory() {
  if (installedAt !== null) {
    Reflect.deleteProperty(window.history, "state");
    Reflect.deleteProperty(window, "navigation");
    History.prototype.replaceState.call(window.history, null, "", installedAt);
    installedAt = null;
  }
  vi.restoreAllMocks();
}

export function installFakeHistory({
  navigation = false,
  pages = ["A", "B"],
}: {
  navigation?: boolean;
  pages?: (string | { page: string; url: string })[];
} = {}) {
  const here = window.location.href;
  installedAt = here;
  const entries: Entry[] = pages.map((page, index) => ({
    key: `k${index}`,
    state: { page: typeof page === "string" ? page : page.page },
    url: typeof page === "string" ? here : new URL(page.url, here).href,
  }));
  let keys = entries.length;
  const position = { index: entries.length - 1 };
  const setUrl = (url: string) => {
    if (url !== window.location.href) {
      History.prototype.replaceState.call(window.history, null, "", url);
    }
  };
  setUrl(entries[position.index].url);
  const land = (index: number) => {
    if (index < 0 || index >= entries.length) {
      return;
    }
    position.index = index;
    setUrl(entries[index].url);
    window.dispatchEvent(
      new PopStateEvent("popstate", { state: entries[index].state })
    );
  };
  const push = (state: Entry["state"], url: string) => {
    entries.splice(position.index + 1);
    entries.push({ key: `k${keys}`, state, url });
    keys += 1;
    position.index = entries.length - 1;
    setUrl(url);
  };

  Object.defineProperty(window.history, "state", {
    configurable: true,
    get: () => entries[position.index].state,
  });
  if (navigation) {
    Object.defineProperty(window, "navigation", {
      configurable: true,
      value: {
        get currentEntry() {
          return { index: position.index, key: entries[position.index].key };
        },
        entries: () => entries.map(({ key }, index) => ({ index, key })),
      },
    });
  }
  vi.spyOn(window.history, "pushState").mockImplementation((state, _, url) =>
    push(
      state as Entry["state"],
      new URL(String(url ?? window.location.href), window.location.href).href
    )
  );
  vi.spyOn(window.history, "replaceState").mockImplementation((state) => {
    entries[position.index] = {
      ...entries[position.index],
      state: state as Entry["state"],
    };
  });
  vi.spyOn(window.history, "back").mockImplementation(() =>
    land(position.index - 1)
  );
  vi.spyOn(window.history, "forward").mockImplementation(() =>
    land(position.index + 1)
  );

  vi.spyOn(window.history, "go").mockImplementation((delta) =>
    land(position.index + (delta ?? 0))
  );

  return {
    /**
     * An in-page anchor: the browser pushes a stateless `#hash` entry, then
     * Inertia's popstate handler writes its page into it.
     */
    followHash: (hash: string) => {
      const url = new URL(window.location.href);
      url.hash = hash;
      push(null, url.href);
      window.dispatchEvent(new PopStateEvent("popstate", { state: null }));
      entries[position.index].state = { page: `#${hash}` };
    },
    pages: () => entries.map((entry) => entry.state?.page),
    position,
  };
}

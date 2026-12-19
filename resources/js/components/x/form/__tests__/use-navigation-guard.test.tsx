import { act, cleanup, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { defaultXFormLabels } from "../use-x-form-labels";
import { installFakeHistory, removeFakeHistory } from "./fake-history";

type Visit = {
  method: string;
  url: URL;
  data: object;
  preserveScroll: boolean;
  preserveState: boolean;
  only: string[];
  except: string[];
  prefetch: boolean;
  headers: Record<string, string>;
};
type BeforeHandler = (event: {
  detail: { visit: Visit };
  preventDefault: () => void;
}) => void;
let beforeHandlers: BeforeHandler[] = [];
const visit = vi.fn();
vi.mock("@inertiajs/react", () => ({
  router: {
    on: (name: string, handler: BeforeHandler) => {
      if (name === "before") {
        beforeHandlers.push(handler);
      }
      return () => undefined;
    },
    visit: (...args: unknown[]) => visit(...args),
  },
}));

const { useNavigationGuard } = await import("../use-navigation-guard");
const { isSentinelCurrent, resetHistoryBlocker } = await import(
  "../use-history-blocker"
);
const trail = await import("@/lib/navigation-trail");

function Probe({ dirty }: { dirty: boolean }) {
  return (
    <>
      {useNavigationGuard(dirty, { enabled: true, labels: defaultXFormLabels })}
    </>
  );
}

function fireVisit(method = "get", overrides: Partial<Visit> = {}) {
  const preventDefault = vi.fn();
  const event = {
    detail: {
      visit: {
        data: {},
        except: [],
        headers: { "X-Custom": "1" },
        method,
        only: [],
        prefetch: false,
        preserveScroll: false,
        preserveState: false,
        url: new URL("http://x.test/admin/users/roles"),
        ...overrides,
      },
    },
    preventDefault,
  };
  act(() => {
    for (const handler of beforeHandlers) {
      handler(event);
    }
  });
  return preventDefault;
}

beforeEach(() => {
  beforeHandlers = [];
});

afterEach(() => {
  cleanup();
  resetHistoryBlocker();
  removeFakeHistory();
});

function TwoProbes() {
  return (
    <>
      <Probe dirty />
      <Probe dirty />
    </>
  );
}

describe("useNavigationGuard", () => {
  it("asks once for two dirty guards, and one Leave completes the visit", async () => {
    visit.mockClear();
    render(<TwoProbes />);
    fireVisit();

    expect(screen.getAllByRole("alertdialog")).toHaveLength(1);

    await userEvent.click(screen.getByRole("button", { name: "Leave page" }));

    expect(visit).toHaveBeenCalledTimes(1);
    expect(screen.queryByRole("alertdialog")).toBeNull();
  });

  it("holds one history sentinel for two dirty guards, and Leave replaces it", async () => {
    const history = installFakeHistory({ navigation: true });
    visit.mockClear();
    render(<TwoProbes />);

    expect(history.pages()).toEqual(["A", "B", "B"]);

    fireVisit();
    await userEvent.click(screen.getByRole("button", { name: "Leave page" }));

    expect(history.pages()).toEqual(["A", "B", "B"]);
    expect(visit).toHaveBeenCalledWith(
      "http://x.test/admin/users/roles",
      expect.objectContaining({ replace: true })
    );
  });

  it("lets the confirmed visit through every guard after the leader turns clean", async () => {
    visit.mockClear();
    const { rerender } = render(
      <>
        <Probe dirty />
        <Probe dirty />
      </>
    );
    fireVisit();
    rerender(
      <>
        <Probe dirty={false} />
        <Probe dirty />
      </>
    );
    await userEvent.click(screen.getByRole("button", { name: "Leave page" }));

    expect(visit).toHaveBeenCalledTimes(1);
    expect(fireVisit()).not.toHaveBeenCalled();
    expect(screen.queryByRole("alertdialog")).toBeNull();
  });

  it("hands the guard to the next dirty form when the first turns clean", () => {
    const history = installFakeHistory({ navigation: true });
    const { rerender } = render(
      <>
        <Probe dirty />
        <Probe dirty />
      </>
    );
    rerender(
      <>
        <Probe dirty={false} />
        <Probe dirty />
      </>
    );

    expect(history.pages()).toEqual(["A", "B", "B"]);
    expect(fireVisit()).toHaveBeenCalled();
    expect(screen.getAllByRole("alertdialog")).toHaveLength(1);
  });

  it("cancels a GET visit from a dirty form and asks", () => {
    render(<Probe dirty />);
    expect(fireVisit()).toHaveBeenCalled();
    expect(screen.getByRole("alertdialog")).toHaveTextContent(
      "Leave without saving?"
    );
  });

  it("completes the visit on Leave", async () => {
    render(<Probe dirty />);
    fireVisit();
    await userEvent.click(screen.getByRole("button", { name: "Leave page" }));
    expect(visit).toHaveBeenCalledWith(
      "http://x.test/admin/users/roles",
      expect.objectContaining({ method: "get" })
    );
  });

  it("drops the jump's trail reset when the user stays", async () => {
    sessionStorage.clear();
    trail.setPageMeta("/admin/users/roles", { crumbs: [], title: "Products" });
    trail.recordVisit("/admin/users/roles");
    render(<Probe dirty />);

    trail.resetTrail();
    fireVisit("get", { url: new URL("http://x.test/admin/users") });
    await userEvent.click(screen.getByRole("button", { name: "Keep editing" }));
    trail.recordVisit("/admin/users/roles/1");

    expect(trail.readTrail()).toHaveLength(2);
  });

  it("never guards a non-GET visit", () => {
    render(<Probe dirty />);
    expect(fireVisit("post")).not.toHaveBeenCalled();
  });

  it("does nothing while clean", () => {
    render(<Probe dirty={false} />);
    expect(fireVisit()).not.toHaveBeenCalled();
  });

  it("does not re-arm when the dialog closes after Leave", async () => {
    const push = vi.spyOn(window.history, "pushState");
    render(<Probe dirty />);
    act(() =>
      window.dispatchEvent(
        new PopStateEvent("popstate", { state: { page: {} } })
      )
    );
    const before = push.mock.calls.length;
    vi.spyOn(window.history, "back").mockImplementation(() => undefined);
    await userEvent.click(screen.getByRole("button", { name: "Leave page" }));
    expect(push.mock.calls.length).toBe(before);
  });

  it("asks on browser Back", () => {
    render(<Probe dirty />);
    act(() =>
      window.dispatchEvent(
        new PopStateEvent("popstate", { state: { page: {} } })
      )
    );
    expect(screen.getByRole("alertdialog")).toBeInTheDocument();
  });

  it("never guards prefetches", () => {
    render(<Probe dirty />);
    expect(fireVisit("get", { prefetch: true })).not.toHaveBeenCalled();
  });

  it("never guards partial reloads", () => {
    render(<Probe dirty />);
    expect(fireVisit("get", { only: ["rows"] })).not.toHaveBeenCalled();
    expect(fireVisit("get", { except: ["rows"] })).not.toHaveBeenCalled();
  });

  it("never guards a same-URL visit that keeps state", () => {
    render(<Probe dirty />);
    const same = new URL(window.location.href);
    expect(
      fireVisit("get", { preserveState: true, url: same })
    ).not.toHaveBeenCalled();
  });

  it("asks before a full visit to the current page, which would remount the form", () => {
    render(<Probe dirty />);
    const same = new URL(window.location.href);
    expect(fireVisit("get", { url: same })).toHaveBeenCalled();
    expect(screen.getByRole("alertdialog")).toBeInTheDocument();
  });

  it("releases the sentinel when a same-URL visit resets the form", () => {
    const history = installFakeHistory({ navigation: true });
    const { rerender } = render(<Probe dirty />);
    const same = new URL(window.location.href);
    expect(
      fireVisit("get", { preserveState: true, url: same })
    ).not.toHaveBeenCalled();
    rerender(<Probe dirty={false} />);

    expect(history.position.index).toBe(1);
    expect(isSentinelCurrent()).toBe(false);
  });

  it("re-issues the visit with its own options", async () => {
    visit.mockClear();
    render(<Probe dirty />);
    fireVisit("get", { headers: { "X-Custom": "1" } });
    await userEvent.click(screen.getByRole("button", { name: "Leave page" }));
    expect(visit).toHaveBeenCalledWith(
      "http://x.test/admin/users/roles",
      expect.objectContaining({ headers: { "X-Custom": "1" } })
    );
  });

  it("stays on the page after a second Back, then Leave goes back once", async () => {
    const history = installFakeHistory();
    const user = userEvent.setup();
    render(<Probe dirty />);
    act(() => window.history.back());
    act(() => window.history.back());

    expect(screen.getByRole("alertdialog")).toBeInTheDocument();
    expect(history.position.index).toBe(1);

    await user.click(screen.getByRole("button", { name: "Leave page" }));

    expect(history.pages()).toEqual(["A", "B", "B"]);
    expect(history.position.index).toBe(0);
  });

  it("keeps history intact through Back, Back, Stay", async () => {
    const history = installFakeHistory();
    const user = userEvent.setup();
    render(<Probe dirty />);
    act(() => window.history.back());
    act(() => window.history.back());
    await user.click(screen.getByRole("button", { name: "Keep editing" }));

    expect(history.pages()).toEqual(["A", "B", "B"]);
    expect(history.position.index).toBe(2);
  });

  it("still leaves after a Forward onto the sentinel while the prompt is open", async () => {
    const history = installFakeHistory();
    const user = userEvent.setup();
    render(<Probe dirty />);
    act(() => window.history.back());
    act(() => window.history.forward());
    await user.click(screen.getByRole("button", { name: "Leave page" }));

    expect(window.history.forward).toHaveBeenCalledOnce();
    expect(history.position.index).toBe(0);
  });

  it("knows the sentinel by its Navigation API key once Inertia drops the mark", async () => {
    const history = installFakeHistory({ navigation: true });
    const user = userEvent.setup();
    render(<Probe dirty />);
    window.history.replaceState({ page: "B" }, "", window.location.href);
    act(() => window.history.back());
    act(() => window.history.forward());
    await user.click(screen.getByRole("button", { name: "Leave page" }));

    expect(window.history.forward).toHaveBeenCalledOnce();
    expect(history.position.index).toBe(0);
  });

  it("falls back to a timeout when the mark is gone and there is no Navigation API", async () => {
    const history = installFakeHistory();
    const user = userEvent.setup();
    render(<Probe dirty />);
    window.history.replaceState({ page: "B" }, "", window.location.href);
    act(() => window.history.back());
    act(() => window.history.forward());
    await act(() => new Promise((resolve) => setTimeout(resolve, 300)));
    await user.click(screen.getByRole("button", { name: "Leave page" }));

    expect(history.position.index).toBe(0);
  });
});

describe("useNavigationGuard with in-page #hash entries", () => {
  function listenAsInertia() {
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    return inertia;
  }

  it("treats Back through #hash entries as staying, and asks once Back leaves the form", async () => {
    const history = installFakeHistory({ navigation: true });
    const user = userEvent.setup();
    render(<Probe dirty />);
    history.followHash("details");
    history.followHash("pricing");
    const inertia = listenAsInertia();
    act(() => window.history.back());
    act(() => window.history.back());

    expect(screen.queryByRole("alertdialog")).toBeNull();
    expect(inertia).not.toHaveBeenCalled();
    expect(history.position.index).toBe(2);

    act(() => window.history.back());
    expect(screen.getByRole("alertdialog")).toBeInTheDocument();
    await user.click(screen.getByRole("button", { name: "Leave page" }));

    expect(history.position.index).toBe(0);
    window.removeEventListener("popstate", inertia);
  });

  it("knows the sentinel by its mark without the Navigation API", () => {
    const history = installFakeHistory();
    render(<Probe dirty />);
    history.followHash("details");
    act(() => window.history.back());

    expect(screen.queryByRole("alertdialog")).toBeNull();
    expect(history.position.index).toBe(2);
  });

  it("returns to the sentinel before a link Leave replaces it, so the form is not left twice", async () => {
    const history = installFakeHistory({ navigation: true });
    const user = userEvent.setup();
    visit.mockClear();
    render(<Probe dirty />);
    history.followHash("details");
    const inertia = listenAsInertia();
    fireVisit("get", { url: new URL("http://x.test/admin/users") });
    await user.click(screen.getByRole("button", { name: "Leave page" }));

    expect(history.position.index).toBe(2);
    expect(inertia).not.toHaveBeenCalled();
    expect(visit).toHaveBeenCalledWith(
      "http://x.test/admin/users",
      expect.objectContaining({ replace: true })
    );
    window.removeEventListener("popstate", inertia);
  });

  it("keeps the sentinel when a Forward skips onto a #hash entry while the prompt is open", async () => {
    const history = installFakeHistory({ navigation: true });
    const user = userEvent.setup();
    render(<Probe dirty />);
    history.followHash("details");
    act(() => window.history.go(-2));
    expect(screen.getByRole("alertdialog")).toBeInTheDocument();
    act(() => window.history.go(2));
    await user.click(screen.getByRole("button", { name: "Keep editing" }));
    act(() => window.history.back());

    expect(screen.queryByRole("alertdialog")).toBeNull();
    expect(history.pages()).toEqual(["A", "B", "B", "#details"]);
    expect(history.position.index).toBe(2);
  });

  it("drops the sentinel and the #hash entries above it when the form turns clean", () => {
    const history = installFakeHistory({ navigation: true });
    const { rerender } = render(<Probe dirty />);
    history.followHash("details");
    rerender(<Probe dirty={false} />);

    expect(history.position.index).toBe(1);
  });
});

describe("useNavigationGuard on a multi-step Back", () => {
  const pages = [
    { page: "Z", url: "/z" },
    { page: "A", url: "/a" },
    { page: "B", url: "/form" },
  ];

  it("asks once, and Keep editing returns to the sentinel without drift", async () => {
    const history = installFakeHistory({ navigation: true, pages });
    const user = userEvent.setup();
    render(<Probe dirty />);
    act(() => window.history.go(-3));

    expect(screen.getAllByRole("alertdialog")).toHaveLength(1);
    await user.click(screen.getByRole("button", { name: "Keep editing" }));

    expect(history.pages()).toEqual(["Z", "A", "B", "B"]);
    expect(history.position.index).toBe(3);
    expect(window.location.pathname).toBe("/form");
    expect(isSentinelCurrent()).toBe(true);

    act(() => window.history.back());
    await user.click(screen.getByRole("button", { name: "Leave page" }));

    expect(history.position.index).toBe(1);
  });

  it("undoes a Forward pressed while the prompt is open", async () => {
    const history = installFakeHistory({ navigation: true, pages });
    const user = userEvent.setup();
    render(<Probe dirty />);
    act(() => window.history.go(-3));
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    act(() => window.history.forward());

    expect(history.position.index).toBe(0);
    expect(inertia).not.toHaveBeenCalled();
    window.removeEventListener("popstate", inertia);

    await user.click(screen.getByRole("button", { name: "Keep editing" }));

    expect(history.pages()).toEqual(["Z", "A", "B", "B"]);
    expect(history.position.index).toBe(3);
  });

  it("Leave stays on the entry the user picked and hands it to Inertia", async () => {
    const history = installFakeHistory({ navigation: true, pages });
    const user = userEvent.setup();
    render(<Probe dirty />);
    act(() => window.history.go(-2));
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    await user.click(screen.getByRole("button", { name: "Leave page" }));

    expect(history.position.index).toBe(1);
    expect(inertia).toHaveBeenCalledOnce();
    expect(inertia.mock.calls[0][0].state).toEqual({ page: "A" });
    window.removeEventListener("popstate", inertia);
  });

  it("Leave lands on a picked entry of another page without the Navigation API", async () => {
    const history = installFakeHistory({ pages });
    const user = userEvent.setup();
    render(<Probe dirty />);
    act(() => window.history.go(-2));
    await user.click(screen.getByRole("button", { name: "Leave page" }));

    expect(history.position.index).toBe(1);
    expect(window.location.pathname).toBe("/a");
  });
});

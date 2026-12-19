import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";

const abilities = vi.hoisted(() => ({ extra: [] as string[] }));

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    router: { visit: vi.fn() },
    usePage: () => ({
      props: {
        auth: {
          panel: "admin",
          permissions: [...ADMIN_PERMISSIONS, ...abilities.extra],
          user: { id: 1 },
        },
        translations: englishTranslations,
      },
    }),
  };
});

vi.mock("react-hotkeys-hook", () => ({ useHotkeys: vi.fn() }));

/** Every permission, so nav filtering is not what these tests are exercising. */
const ADMIN_PERMISSIONS = [
  "access.dashboard",
  "read.notifications",
  "read.devices",
  "read.roles",
  "read.users",
  "read.audits",
];

const { router } = await import("@inertiajs/react");
const { default: AppHeaderSearch } = await import("../app-header-search");
const { AbilityProvider } = await import("@/provider/ability");
const { recordRecent } = await import("@/lib/recent-items");

/** The palette reads the CASL ability, so it must render inside the provider. */
function renderSearch() {
  return render(
    <AbilityProvider>
      <AppHeaderSearch />
    </AbilityProvider>
  );
}

afterEach(() => {
  vi.unstubAllGlobals();
  vi.clearAllMocks();
  abilities.extra = [];
  localStorage.clear();
});

async function openPalette(user: ReturnType<typeof userEvent.setup>) {
  await user.click(screen.getByText("Search...").closest("button") as Element);
}

function stubPendingFetch() {
  vi.stubGlobal(
    "fetch",
    vi.fn(() => new Promise(() => undefined))
  );
}

function stubFetchResolvingWith(groups: unknown[]) {
  let resolveFetch: (value: unknown) => void = () => undefined;
  vi.stubGlobal(
    "fetch",
    vi.fn(
      () =>
        new Promise((resolve) => {
          resolveFetch = resolve;
        })
    )
  );

  return () => resolveFetch({ json: async () => ({ groups }), ok: true });
}

function recordsPayload(label: string, email: string, url: string) {
  return [
    {
      items: [{ description: email, label, url }],
      label: "Users",
    },
  ];
}

function skeletons() {
  return document.querySelectorAll('[data-slot="skeleton"]');
}

describe("AppHeaderSearch", () => {
  it("shows the ⌘K hint using the Kbd component, not hand-rolled markup", () => {
    renderSearch();

    const keys = document.querySelectorAll('[data-slot="kbd"]');

    expect(keys).toHaveLength(2);
    expect(keys[1]).toHaveTextContent("K");
    // The hint must inherit theme tokens; the old markup pinned
    // `bg-zinc-200 dark:bg-neutral-700`, which ignores the palette.
    for (const key of keys) {
      expect(key.className).not.toMatch(/bg-(zinc|neutral)-\d/u);
    }
  });

  it("opens the command palette from the search button", async () => {
    const user = userEvent.setup();
    renderSearch();

    // Two triggers exist (desktop + mobile); the labelled one is the desktop button.
    await user.click(
      screen.getByText("Search...").closest("button") as Element
    );

    expect(
      await screen.findByPlaceholderText("Search pages and records...")
    ).toBeInTheDocument();
  });

  it("closes and visits when a nav item is selected", async () => {
    const user = userEvent.setup();
    renderSearch();

    await openPalette(user);
    await user.click(await screen.findByText("Dashboard"));

    expect(router.visit).toHaveBeenCalled();
    expect(screen.queryByRole("dialog")).toBeNull();
  });

  it("shows record hits for a query and visits the selected one", async () => {
    const user = userEvent.setup();
    const resolveFetch = stubFetchResolvingWith(
      recordsPayload("Zelda Quark", "zelda@example.test", "/users/9")
    );
    renderSearch();

    await openPalette(user);
    await user.type(
      await screen.findByPlaceholderText("Search pages and records..."),
      "ze"
    );

    await waitFor(() => expect(fetch).toHaveBeenCalled());
    resolveFetch();

    expect(await screen.findByText("Users")).toBeInTheDocument();
    expect(await screen.findByText("Zelda Quark")).toBeInTheDocument();
    await user.click(screen.getByText("Zelda Quark"));

    expect(router.visit).toHaveBeenCalledWith("/users/9");
    expect(screen.queryByRole("dialog")).toBeNull();
  });

  it("shows a server hit the query does not appear in", async () => {
    const user = userEvent.setup();
    const resolveFetch = stubFetchResolvingWith(
      recordsPayload("Quark Person", "zelda@example.test", "/users/9")
    );
    renderSearch();

    await openPalette(user);
    await user.type(
      await screen.findByPlaceholderText("Search pages and records..."),
      "zelda"
    );

    await waitFor(() => expect(fetch).toHaveBeenCalled());
    resolveFetch();

    // Matched on the email the server searched, which the palette does not
    // render and cmdk's own filter would therefore hide.
    expect(await screen.findByText("Quark Person")).toBeInTheDocument();
  });

  it("filters nav items with a case-insensitive includes on the title", async () => {
    const user = userEvent.setup();
    stubPendingFetch();
    renderSearch();

    await openPalette(user);
    await user.type(
      await screen.findByPlaceholderText("Search pages and records..."),
      "DASH"
    );

    expect(await screen.findByText("Dashboard")).toBeInTheDocument();
    expect(screen.queryByText("Users")).toBeNull();
  });

  it("shows three skeleton rows in the records area while loading", async () => {
    const user = userEvent.setup();
    stubPendingFetch();
    renderSearch();

    await openPalette(user);
    await user.type(
      await screen.findByPlaceholderText("Search pages and records..."),
      "zz"
    );

    await waitFor(() => expect(skeletons()).toHaveLength(3));
    expect(screen.queryByText("No results found.")).toBeNull();

    expect(
      screen.getByRole("status", { name: "Searching records" }).className
    ).toContain("min-h-24");
  });

  it("shows the empty state only once the search settled with nothing to show", async () => {
    const user = userEvent.setup();
    const resolveFetch = stubFetchResolvingWith([]);
    renderSearch();

    await openPalette(user);
    await user.type(
      await screen.findByPlaceholderText("Search pages and records..."),
      "zz"
    );

    expect(screen.queryByText("No results found.")).toBeNull();

    await waitFor(() => expect(fetch).toHaveBeenCalled());
    resolveFetch();

    expect(await screen.findByText("No results found.")).toBeInTheDocument();
  });

  it("does not show the empty state while nav items match the query", async () => {
    const user = userEvent.setup();
    const resolveFetch = stubFetchResolvingWith([]);
    renderSearch();

    await openPalette(user);
    await user.type(
      await screen.findByPlaceholderText("Search pages and records..."),
      "dash"
    );

    await waitFor(() => expect(fetch).toHaveBeenCalled());
    resolveFetch();
    await waitFor(() => expect(skeletons()).toHaveLength(0));

    expect(screen.getByText("Dashboard")).toBeInTheDocument();
    expect(screen.queryByText("No results found.")).toBeNull();
  });

  it("labels the icon-only trigger", () => {
    renderSearch();

    expect(screen.getByLabelText("Search")).toBeInTheDocument();
  });

  it("reopens with an empty input", async () => {
    const user = userEvent.setup();
    stubPendingFetch();
    renderSearch();

    await openPalette(user);
    await user.type(
      await screen.findByPlaceholderText("Search pages and records..."),
      "ze"
    );
    await user.keyboard("{Escape}");
    await openPalette(user);

    expect(
      await screen.findByPlaceholderText("Search pages and records...")
    ).toHaveValue("");
  });

  describe("recents and quick actions", () => {
    const scope = { panel: "admin", userId: 1 } as const;

    function seedRecents() {
      recordRecent(scope, {
        kind: "page",
        title: "Audit Log",
        url: "/admin/audits",
      });
      recordRecent(scope, {
        kind: "record",
        title: "Ada Lovelace",
        url: "/admin/users/9f1c",
      });
    }

    it("shows Recent and Create groups for an empty query", async () => {
      const user = userEvent.setup();
      abilities.extra = ["create.roles"];
      seedRecents();
      renderSearch();

      await openPalette(user);

      expect(await screen.findByText("Recent")).toBeInTheDocument();
      expect(screen.getByText("Ada Lovelace")).toBeInTheDocument();
      expect(screen.getByText("Create")).toBeInTheDocument();
      expect(screen.getByText("New role")).toBeInTheDocument();
    });

    it("lists newest recents first", async () => {
      const user = userEvent.setup();
      seedRecents();
      renderSearch();

      await openPalette(user);
      await screen.findByText("Recent");

      const titles = screen
        .getAllByRole("option")
        .map((option) => option.textContent);

      expect(titles.indexOf("Ada Lovelace")).toBeLessThan(
        titles.indexOf("Audit Log")
      );
    });

    it("lists only the entities the user can create", async () => {
      const user = userEvent.setup();
      abilities.extra = ["read.products", "read.roles", "create.roles"];
      renderSearch();

      await openPalette(user);
      await screen.findByText("Create");

      expect(screen.getByText("New role")).toBeInTheDocument();
      expect(screen.queryByText("New Product")).toBeNull();
    });

    it("shows no Create group when nothing can be created", async () => {
      const user = userEvent.setup();
      renderSearch();

      await openPalette(user);
      await screen.findByText("Dashboard");

      expect(screen.queryByText("Create")).toBeNull();
    });

    it("filters recents and actions by title as the user types", async () => {
      const user = userEvent.setup();
      stubPendingFetch();
      abilities.extra = ["create.roles"];
      seedRecents();
      renderSearch();

      await openPalette(user);
      await user.type(
        await screen.findByPlaceholderText("Search pages and records..."),
        "new r"
      );

      expect(await screen.findByText("New role")).toBeInTheDocument();
      expect(screen.queryByText("Ada Lovelace")).toBeNull();
      expect(screen.queryByText("Recent")).toBeNull();
    });

    it("hides Recent and Create for a non-matching query", async () => {
      const user = userEvent.setup();
      stubPendingFetch();
      seedRecents();
      renderSearch();

      await openPalette(user);
      await user.type(
        await screen.findByPlaceholderText("Search pages and records..."),
        "lovel"
      );

      expect(await screen.findByText("Ada Lovelace")).toBeInTheDocument();
      expect(screen.queryByText("Audit Log")).toBeNull();
    });

    it("visits a recent's url and closes", async () => {
      const user = userEvent.setup();
      seedRecents();
      renderSearch();

      await openPalette(user);
      await user.click(await screen.findByText("Ada Lovelace"));

      expect(router.visit).toHaveBeenCalledWith("/admin/users/9f1c");
      expect(screen.queryByRole("dialog")).toBeNull();
    });

    it("visits the create route of a quick action", async () => {
      const user = userEvent.setup();
      abilities.extra = ["create.roles"];
      renderSearch();

      await openPalette(user);
      await user.click(await screen.findByText("New role"));

      expect(router.visit).toHaveBeenCalledWith(
        expect.objectContaining({ url: "/admin/roles/create" })
      );
      expect(screen.queryByRole("dialog")).toBeNull();
    });

    it("shows no Recent group when there are none", async () => {
      const user = userEvent.setup();
      renderSearch();

      await openPalette(user);
      await screen.findByText("Dashboard");

      expect(screen.queryByText("Recent")).toBeNull();
    });

    it("ignores recents that belong to another user", async () => {
      const user = userEvent.setup();
      recordRecent(
        { panel: "admin", userId: 2 },
        { kind: "record", title: "Someone Else", url: "/admin/users/x" }
      );
      renderSearch();

      await openPalette(user);
      await screen.findByText("Dashboard");

      expect(screen.queryByText("Someone Else")).toBeNull();
    });
  });
});

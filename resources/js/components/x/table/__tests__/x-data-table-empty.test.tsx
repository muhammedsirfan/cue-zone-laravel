import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import type { ServerTableState } from "@/hooks/use-server-table";

const mocks = vi.hoisted(() => ({
  get: vi.fn(),
  permissions: ["read.users"] as string[],
  phone: false,
  url: "/admin/resources",
}));

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => mocks.phone }));

vi.mock("@inertiajs/react", () => ({
  Head: () => null,
  Link: ({ children, href }: { children?: React.ReactNode; href: string }) => (
    <a href={href}>{children}</a>
  ),
  router: {
    delete: vi.fn(),
    get: mocks.get,
    on: () => () => undefined,
    post: vi.fn(),
    reload: vi.fn(),
    replace: vi.fn(),
    visit: vi.fn(),
  },
  useHttp: () => ({ post: vi.fn(), setData: vi.fn() }),
  usePage: () => ({
    props: {
      auth: { panel: "admin", permissions: mocks.permissions },
      datatable: { perPage: 10 },
    },
    url: mocks.url,
  }),
}));

const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { XDataTable, resolveEmptyKind } = await import("../x-data-table");

const META = {
  currentPage: 1,
  from: null,
  lastPage: 1,
  perPage: 10,
  perPageOptions: [10, 25, 50],
  to: null,
  total: 0,
};

type Props = Partial<React.ComponentProps<typeof XDataTable>>;

function renderTable(
  state: { filter?: Record<string, string>; tab?: Record<string, string> } = {},
  props: Props = {}
) {
  return render(
    <AbilityProvider>
      <XDataTable
        columns={[
          {
            accessorKey: "name",
            enableColumnFilter: true,
            header: "Name",
            id: "name",
          },
        ]}
        data={
          {
            meta: META,
            rows: [],
            state: {
              filter: {},
              page: 1,
              perPage: 10,
              sort: null,
              tab: {},
              ...state,
            },
          } as never
        }
        entity={Entity.Users}
        routeUrl="/admin/resources"
        title="Resources"
        titleButtons={[{ link: "/admin/resources/create", type: "create" }]}
        {...props}
      />
    </AbilityProvider>
  );
}

beforeEach(() => {
  mocks.get.mockClear();
  mocks.permissions = ["read.users"];
  mocks.phone = false;
  mocks.url = "/admin/resources";
});

describe("nothing yet", () => {
  it("shows Create when empty with no filters and the user can create", () => {
    mocks.permissions = ["read.users", "create.users"];
    renderTable();

    expect(screen.getByText("No resources yet")).toBeVisible();
    expect(
      screen.getAllByRole("link", { name: "Create" }).at(-1)
    ).toHaveAttribute("href", "/admin/resources/create");
  });

  it("hides Create without create permission", () => {
    renderTable();

    expect(screen.getByText("No resources yet")).toBeVisible();
    expect(
      screen.queryByRole("link", { name: "Create" })
    ).not.toBeInTheDocument();
  });

  it("has no Create when the table declares no create button", () => {
    mocks.permissions = ["read.users", "create.users"];
    renderTable({}, { titleButtons: [] });

    expect(screen.getByText("No resources yet")).toBeVisible();
    expect(
      screen.queryByRole("link", { name: "Create" })
    ).not.toBeInTheDocument();
  });

  it("lets the table override the title and help line", () => {
    renderTable(
      {},
      { emptyState: { description: "Import some.", title: "Nothing here" } }
    );

    expect(screen.getByText("Nothing here")).toBeVisible();
    expect(screen.getByText("Import some.")).toBeVisible();
  });

  it("has role=status", () => {
    renderTable();

    expect(screen.getByRole("status")).toHaveTextContent("No resources yet");
  });
});

describe("nothing matches", () => {
  it("shows Reset filters when a filter is active and clears it keeping other params", async () => {
    mocks.url = "/admin/resources?filter%5Bname%5D=zzz&section=history";
    renderTable({ filter: { name: "zzz" } });

    expect(screen.getByText("No resources match these filters")).toBeVisible();
    expect(screen.getByRole("group", { name: "Active filters" })).toBeVisible();

    await userEvent.click(
      within(screen.getByRole("status")).getByRole("button", {
        name: "Reset filters",
      })
    );

    await waitFor(() => expect(mocks.get).toHaveBeenCalledTimes(1));

    const params = mocks.get.mock.calls[0][1] as Record<string, string>;

    expect(params).not.toHaveProperty("filter[name]");
    expect(params).toMatchObject({ section: "history" });
  });

  it("shows Reset filters for a search and clears it", async () => {
    mocks.url = "/admin/resources?filter%5Bsearch%5D=zzz";
    renderTable({ filter: { search: "zzz" } });

    await userEvent.click(
      within(screen.getByRole("status")).getByRole("button", {
        name: "Reset filters",
      })
    );

    await waitFor(() => expect(mocks.get).toHaveBeenCalledTimes(1));
    expect(mocks.get.mock.calls[0][1]).not.toHaveProperty("filter[search]");
  });

  it("counts a non-All tab as filtered and Reset filters returns to All", async () => {
    mocks.url = "/admin/resources?tab%5Bstatus%5D=active";
    renderTable(
      { tab: { status: "active" } },
      {
        tabs: [{ filter: { id: "status", value: "active" }, label: "Active" }],
      }
    );

    expect(screen.getByText("No resources match these filters")).toBeVisible();

    await userEvent.click(
      within(screen.getByRole("status")).getByRole("button", {
        name: "Reset filters",
      })
    );

    await waitFor(() => expect(mocks.get).toHaveBeenCalledTimes(1));
    expect(mocks.get.mock.calls[0][1]).not.toHaveProperty("tab[status]");
  });
});

describe("trash", () => {
  it("says Trash is empty and offers no action", () => {
    mocks.permissions = ["read.users", "delete.users", "create.users"];
    mocks.url = "/admin/resources?tab%5Btrashed%5D=only";
    renderTable(
      { tab: { trashed: "only" } },
      { restoreUrl: () => "/restore/r1" }
    );

    expect(screen.getByText("Trash is empty")).toBeVisible();
    expect(
      screen.queryByRole("button", { name: "Reset filters" })
    ).not.toBeInTheDocument();
    expect(screen.getByRole("status").querySelector("a, button")).toBeNull();
  });
});

describe("card layout", () => {
  it("renders the same empty state", () => {
    mocks.phone = true;
    mocks.permissions = ["read.users", "create.users"];
    renderTable();

    expect(screen.getByRole("status")).toHaveTextContent("No resources yet");
    expect(screen.getByRole("status")).toContainElement(
      screen.getAllByRole("link", { name: "Create" }).at(-1) as HTMLElement
    );
  });
});

describe("resolveEmptyKind", () => {
  const base: ServerTableState = {
    filters: {},
    page: 1,
    perPage: 10,
    search: "",
    tab: {},
  };

  it("classifies by filters, search, tab and trash", () => {
    expect(resolveEmptyKind(base, false)).toBe("none");
    expect(resolveEmptyKind({ ...base, filters: { a: "1" } }, false)).toBe(
      "filtered"
    );
    expect(resolveEmptyKind({ ...base, filters: { a: [] } }, false)).toBe(
      "none"
    );
    expect(resolveEmptyKind({ ...base, search: "x" }, false)).toBe("filtered");
    expect(resolveEmptyKind({ ...base, tab: { s: "1" } }, false)).toBe(
      "filtered"
    );
    expect(resolveEmptyKind({ ...base, tab: { trashed: "only" } }, true)).toBe(
      "trash"
    );
    expect(resolveEmptyKind({ ...base, search: "x" }, true)).toBe("filtered");
  });
});

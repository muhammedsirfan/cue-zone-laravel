import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import type { AppTable } from "@/lib/table-features";

const mocks = vi.hoisted(() => ({
  get: vi.fn(),
  url: "/admin/resources",
}));

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => false }));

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
      auth: { panel: "admin", permissions: ["read.users"] },
      datatable: { perPage: 10 },
    },
    url: mocks.url,
  }),
}));

/* The real toolbar's select popover is not what is under test: this stand-in
 * sets the status column filter the same way the faceted filter does. */
vi.mock("@/components/vendor/data-table/data-table-toolbar", () => ({
  DataTableToolbar: ({ table }: { table: AppTable<{ status: string }> }) => (
    <button
      onClick={() => table.getColumn("status")?.setFilterValue(["all"])}
      type="button"
    >
      All statuses
    </button>
  ),
}));

const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { XDataTable } = await import("../x-data-table");

const DATA = {
  meta: {
    currentPage: 1,
    from: 1,
    lastPage: 1,
    perPage: 10,
    perPageOptions: [10, 25, 50],
    to: 1,
    total: 1,
  },
  rows: [{ status: "given", uuid: "r1" }],
  state: { filter: {}, page: 1, perPage: 10, sort: null, tab: {} },
};

function renderTable() {
  return render(
    <AbilityProvider>
      <XDataTable
        columns={[
          {
            accessorKey: "status",
            header: "Status",
            id: "status",
            meta: { label: "Status", options: [], variant: "select" },
          },
        ]}
        data={DATA as never}
        entity={Entity.Users}
        routeUrl="/admin/resources"
        tabs={[
          { label: "All" },
          { filter: { id: "status", value: "active" }, label: "Active" },
          { filter: { id: "status", value: "archived" }, label: "Archived" },
        ]}
      />
    </AbilityProvider>
  );
}

function lastParams(): Record<string, string> {
  return mocks.get.mock.calls.at(-1)?.[1] as Record<string, string>;
}

describe("tabs and column filters on the same column", () => {
  beforeEach(() => {
    mocks.get.mockClear();
    mocks.url = "/admin/resources";
  });

  it("drops the column filter when a tab is chosen, in one visit", async () => {
    mocks.url = "/admin/resources?filter%5Bstatus%5D=all";
    renderTable();

    await userEvent.click(screen.getByRole("tab", { name: "Archived" }));

    expect(mocks.get).toHaveBeenCalledTimes(1);
    expect(lastParams()).toMatchObject({ "tab[status]": "archived" });
    expect(lastParams()).not.toHaveProperty("filter[status]");
  });

  it("drops the tab when the column filter changes, in one visit", async () => {
    mocks.url = "/admin/resources?tab%5Bstatus%5D=active";
    renderTable();

    await userEvent.click(screen.getByRole("button", { name: "All statuses" }));

    expect(mocks.get).toHaveBeenCalledTimes(1);
    expect(lastParams()).toMatchObject({ "filter[status]": "all" });
    expect(lastParams()).not.toHaveProperty("tab[status]");
  });
});

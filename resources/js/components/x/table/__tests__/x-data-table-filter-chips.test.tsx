import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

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

const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { XDataTable } = await import("../x-data-table");

const META = {
  currentPage: 1,
  from: 1,
  lastPage: 1,
  perPage: 10,
  perPageOptions: [10, 25, 50],
  to: 1,
  total: 1,
};

function tableElement(state: {
  filter: Record<string, string>;
  tab: Record<string, string>;
}) {
  return (
    <AbilityProvider>
      <XDataTable
        columns={[
          {
            accessorKey: "status",
            enableColumnFilter: true,
            header: "Status",
            id: "status",
            meta: {
              label: "Status",
              options: [
                { label: "Active", value: "active" },
                { label: "Archived", value: "archived" },
              ],
              variant: "multiSelect",
            },
          },
        ]}
        data={
          {
            meta: META,
            rows: [{ status: "active", uuid: "r1" }],
            state: { page: 1, perPage: 10, sort: null, ...state },
          } as never
        }
        entity={Entity.Users}
        routeUrl="/admin/resources"
        tabs={[{ filter: { id: "status", value: "active" }, label: "Active" }]}
      />
    </AbilityProvider>
  );
}

function renderTable(state: Parameters<typeof tableElement>[0]) {
  return render(tableElement(state));
}

describe("filter chips in XDataTable", () => {
  beforeEach(() => {
    mocks.get.mockClear();
  });

  it("ignores tab filters", () => {
    mocks.url = "/admin/resources?tab%5Bstatus%5D=active";
    renderTable({ filter: {}, tab: { status: "active" } });

    expect(
      screen.queryByRole("group", { name: "Active filters" })
    ).not.toBeInTheDocument();
  });

  it("removes one chip in one visit and keeps unrelated params", async () => {
    mocks.url = "/admin/resources?filter%5Bstatus%5D=archived&section=history";
    renderTable({ filter: { status: "archived" }, tab: {} });

    await userEvent.click(
      screen.getByRole("button", { name: "Remove filter Status: Archived" })
    );

    await waitFor(() => expect(mocks.get).toHaveBeenCalledTimes(1));

    const params = mocks.get.mock.calls[0][1] as Record<string, string>;

    expect(params).not.toHaveProperty("filter[status]");
    expect(params).toMatchObject({ section: "history" });
  });

  it("drops a chip when browser Back restores an unfiltered URL", async () => {
    mocks.url = "/admin/resources?filter%5Bstatus%5D=archived";
    const filtered = { filter: { status: "archived" }, tab: {} };
    const view = renderTable(filtered);

    expect(
      screen.getByRole("button", { name: "Remove filter Status: Archived" })
    ).toBeInTheDocument();

    window.dispatchEvent(new PopStateEvent("popstate"));
    mocks.url = "/admin/resources";
    view.rerender(tableElement({ filter: {}, tab: {} }));

    await waitFor(() =>
      expect(
        screen.queryByRole("button", { name: "Remove filter Status: Archived" })
      ).not.toBeInTheDocument()
    );
  });
});

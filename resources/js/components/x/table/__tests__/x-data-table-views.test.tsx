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
    patch: vi.fn(),
    post: vi.fn(),
    reload: vi.fn(),
    replace: vi.fn(),
    visit: vi.fn(),
  },
  useForm: () => ({
    clearErrors: vi.fn(),
    data: {},
    errors: {},
    forgetError: vi.fn(),
    invalid: () => false,
    reset: vi.fn(),
    setData: vi.fn(),
    setDefaults: vi.fn(),
    setValidationTimeout: vi.fn(),
    touch: vi.fn(),
    touched: () => false,
    transform: vi.fn(),
    valid: () => false,
    validate: vi.fn(),
  }),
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

const VIEW = {
  mine: true,
  name: "Archived first",
  shared: false,
  state: {
    cardFields: ["name"],
    columns: { name: false },
    filter: { status: "archived" },
    perPage: 25,
    sort: "-name",
    tab: {},
  },
  uuid: "view-1",
};

function tableElement(extra: Record<string, unknown> = {}) {
  return (
    <AbilityProvider>
      <XDataTable
        columns={[
          {
            accessorKey: "name",
            enableSorting: true,
            header: "Name",
            id: "name",
          },
          {
            accessorKey: "status",
            enableColumnFilter: true,
            header: "Status",
            id: "status",
            meta: { label: "Status", variant: "text" },
          },
        ]}
        data={
          {
            meta: META,
            rows: [{ name: "Lamp", status: "active", uuid: "r1" }],
            state: { filter: {}, page: 1, perPage: 10, sort: null, tab: {} },
            ...extra,
          } as never
        }
        entity={Entity.Users}
        routeUrl="/admin/resources"
      />
    </AbilityProvider>
  );
}

function renderTable(extra: Record<string, unknown> = {}) {
  return render(tableElement(extra));
}

describe("saved views in XDataTable", () => {
  beforeEach(() => {
    mocks.get.mockReset();
    mocks.url = "/admin/resources?section=history&page=3";
    localStorage.clear();
  });

  it("applies a chosen view in one visit and restores its columns and card fields", async () => {
    renderTable({ views: [VIEW], viewsKey: "resources" });

    await userEvent.click(screen.getByRole("button", { name: "Views" }));
    await userEvent.click(
      screen.getByRole("button", { name: "Archived first" })
    );

    await waitFor(() => expect(mocks.get).toHaveBeenCalledTimes(1));
    expect(mocks.get.mock.calls[0][1]).toEqual({
      "filter[status]": "archived",
      perPage: "25",
      section: "history",
      sort: "-name",
    });
    expect(
      JSON.parse(localStorage.getItem("x:table:/admin/resources:columns") ?? "")
    ).toEqual({ name: false });
    expect(
      JSON.parse(localStorage.getItem("x:table:/admin/resources:cards") ?? "")
    ).toEqual(["name"]);
  });

  /* The table keeps its own filter state after mount, so a view applied from
     outside has to be pushed into it or the chips and facets show the old one. */
  it("shows the chips of an applied view once its visit lands", async () => {
    const views = { views: [VIEW], viewsKey: "resources" };
    const { rerender } = renderTable(views);

    mocks.get.mockImplementation(
      (_url: string, _params: unknown, options: { onFinish?: () => void }) => {
        rerender(
          tableElement({
            ...views,
            state: {
              filter: { status: "archived" },
              page: 1,
              perPage: 25,
              sort: "-name",
              tab: {},
            },
          })
        );
        options.onFinish?.();
      }
    );

    expect(screen.queryByRole("group", { name: "Active filters" })).toBeNull();

    await userEvent.click(screen.getByRole("button", { name: "Views" }));
    await userEvent.click(
      screen.getByRole("button", { name: "Archived first" })
    );

    expect(
      await screen.findByRole("button", {
        name: "Remove filter Status: archived",
      })
    ).toBeInTheDocument();
  });

  it("has no Views control when the payload carries no views", () => {
    renderTable();

    expect(screen.queryByRole("button", { name: "Views" })).toBeNull();
  });
});

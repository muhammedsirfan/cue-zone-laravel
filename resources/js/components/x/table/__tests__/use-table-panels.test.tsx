import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

const mocks = vi.hoisted(() => ({
  data: undefined as unknown,
  get: vi.fn(),
  replace: vi.fn(),
  url: "/admin/products",
}));

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => false }));

vi.mock("@inertiajs/react", () => ({
  Head: () => null,
  Link: ({
    children,
    href,
    ...rest
  }: {
    children?: React.ReactNode;
    href: string;
  }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: {
    delete: vi.fn(),
    get: mocks.get,
    on: () => () => undefined,
    post: vi.fn(),
    reload: vi.fn(),
    replace: mocks.replace,
    visit: vi.fn(),
  },
  useHttp: () => ({ post: vi.fn(), setData: vi.fn() }),
  usePage: () => ({
    props: {
      auth: { panel: "admin", permissions: ["read.users"] },
      datatable: { perPage: 10 },
      products: mocks.data,
    },
    url: mocks.url,
  }),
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
  rows: [{ name: "Ada", uuid: "u1" }],
  state: { filter: {}, page: 1, perPage: 10, sort: null, tab: {} },
};

function renderTable() {
  return render(
    <AbilityProvider>
      <XDataTable
        columns={[{ accessorKey: "name", header: "Name", id: "name" }]}
        data={DATA as never}
        entity={Entity.Users}
        panels={[
          { content: <p>Panel body</p>, label: "Notes", value: "notes" },
        ]}
      />
    </AbilityProvider>
  );
}

describe("table panels", () => {
  beforeEach(() => {
    mocks.replace.mockClear();
    mocks.url = "/admin/products";
  });

  it("adds All and the panel tab", () => {
    renderTable();

    expect(screen.getByRole("tab", { name: "All" })).toBeTruthy();
    expect(screen.getByRole("tab", { name: "Notes" })).toBeTruthy();
  });

  it("writes ?view= when a panel tab is selected", async () => {
    renderTable();

    await userEvent.click(screen.getByRole("tab", { name: "Notes" }));

    expect(mocks.replace).toHaveBeenCalledTimes(1);
    expect(mocks.replace.mock.calls[0][0].url).toContain("view=notes");
  });

  it("renders the panel in place of the rows and toolbar", () => {
    mocks.url = "/admin/products?view=notes";
    renderTable();

    expect(screen.getByText("Panel body")).toBeTruthy();
    expect(screen.queryByText("Ada")).toBeNull();
    expect(screen.queryByRole("table")).toBeNull();
    expect(screen.queryByRole("textbox")).toBeNull();
    expect(screen.getByRole("tab", { name: "Notes" })).toBeTruthy();
  });

  it("falls back to the rows for an unknown view", () => {
    mocks.url = "/admin/products?view=bogus";
    renderTable();

    expect(screen.getByText("Ada")).toBeTruthy();
    expect(screen.queryByText("Panel body")).toBeNull();
  });
});

describe("leaving a panel", () => {
  it("visits the table route with a partial reload and no view", async () => {
    mocks.get.mockClear();
    mocks.data = DATA;
    mocks.url = "/admin/products?view=notes&sort=position";
    render(
      <AbilityProvider>
        <XDataTable
          columns={[{ accessorKey: "name", header: "Name", id: "name" }]}
          data={DATA as never}
          entity={Entity.Users}
          panels={[
            { content: <p>Panel body</p>, label: "Notes", value: "notes" },
          ]}
          propKey="products"
          routeUrl="/admin/products"
        />
      </AbilityProvider>
    );

    await userEvent.click(screen.getByRole("tab", { name: "All" }));

    expect(mocks.get).toHaveBeenCalledWith(
      "/admin/products",
      { sort: "position" },
      expect.objectContaining({ only: ["products"], replace: true })
    );
    expect(mocks.replace).not.toHaveBeenCalled();
  });
});

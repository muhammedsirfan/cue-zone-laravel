import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

const mocks = vi.hoisted(() => ({
  patch: vi.fn(),
  url: "/admin/products",
}));

vi.mock("@/hooks/use-mobile", () => ({
  useIsMobile: (breakpoint = 1024) => window.innerWidth < breakpoint,
}));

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
    get: vi.fn(),
    on: () => () => undefined,
    patch: mocks.patch,
    post: vi.fn(),
    prefetch: vi.fn(),
    reload: vi.fn(),
    replace: vi.fn(),
    visit: vi.fn(),
  },
  useHttp: () => ({ post: vi.fn(), setData: vi.fn() }),
  usePage: () => ({
    props: {
      auth: {
        panel: "admin",
        permissions: ["read.users", "update.users", "delete.users"],
      },
      datatable: { perPage: 10 },
    },
    url: mocks.url,
  }),
}));

const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { XDataTable } = await import("../x-data-table");
const { rowIdentity } = await import("../row-identity");

const dataFor = (tab: Record<string, string>) => ({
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
  state: { filter: {}, page: 1, perPage: 10, sort: null, tab },
});

function renderTable(
  tab: Record<string, string> = {},
  props: Partial<React.ComponentProps<typeof XDataTable>> = {}
) {
  return render(
    <AbilityProvider>
      <XDataTable
        actionRoutes={{
          destroy: (row) => `/admin/products/${rowIdentity(row)}`,
        }}
        actions={[{ action: "view" }, { action: "delete" }]}
        bulkDestroyUrl="/admin/products/bulk"
        columns={[{ accessorKey: "name", header: "Name", id: "name" }]}
        data={dataFor(tab) as never}
        entity={Entity.Users}
        restoreUrl={(row) => `/admin/products/${rowIdentity(row)}/restore`}
        {...props}
      />
    </AbilityProvider>
  );
}

describe("trash and restore", () => {
  beforeEach(() => {
    window.innerWidth = 1280;
    mocks.patch.mockClear();
    mocks.url = "/admin/products";
    window.history.replaceState(null, "", "/admin/products");
  });

  it("adds a Trash tab", () => {
    renderTable();

    expect(screen.getByRole("tab", { name: /Trash/u })).toBeTruthy();
  });

  it("offers only Restore in Trash and patches the restore URL", async () => {
    mocks.url = "/admin/products?tab[trashed]=only";
    renderTable({ trashed: "only" });

    const row = screen.getByText("Ada").closest("tr") as HTMLElement;
    const buttons = within(row).getAllByRole("button");
    expect(buttons).toHaveLength(1);
    await userEvent.click(buttons[0]);

    expect(mocks.patch).toHaveBeenCalledWith(
      "/admin/products/u1/restore",
      {},
      { preserveScroll: true }
    );
  });

  it("has no row checkbox and no clickable row in Trash", () => {
    mocks.url = "/admin/products?tab[trashed]=only";
    renderTable({ trashed: "only" });

    expect(screen.queryByRole("checkbox")).toBeNull();
    const row = screen.getByText("Ada").closest("tr");
    expect(row?.className).not.toContain("cursor-pointer");
  });

  it("keeps the checkbox and clickable row outside Trash", () => {
    renderTable();

    expect(screen.getAllByRole("checkbox").length).toBeGreaterThan(0);
    expect(screen.getByText("Ada").closest("tr")?.className).toContain(
      "cursor-pointer"
    );
  });

  it("warns that a delete cannot be undone when there is no Trash", async () => {
    renderTable({}, { restoreUrl: undefined });

    const row = screen.getByText("Ada").closest("tr") as HTMLElement;
    await userEvent.click(
      within(row).getAllByRole("button").at(-1) as HTMLElement
    );

    expect(await screen.findByText(/cannot be undone/u)).toBeTruthy();
  });

  it("offers Restore and nothing else on a phone card in Trash", async () => {
    window.innerWidth = 375;
    mocks.url = "/admin/products?tab[trashed]=only";
    renderTable({ trashed: "only" });

    await userEvent.click(
      screen.getByRole("button", { name: "Actions for Ada" })
    );

    const items = await screen.findAllByRole("menuitem");
    expect(items).toHaveLength(1);
    expect(within(items[0]).getByText("Restore")).toBeTruthy();
  });
});

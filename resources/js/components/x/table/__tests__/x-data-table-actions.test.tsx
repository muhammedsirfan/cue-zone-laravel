import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => false }));

const inertia = vi.hoisted(() => ({
  optimisticDelete: vi.fn(),
  optimisticRecipes: [] as ((props: Record<string, unknown>) => unknown)[],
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
    optimistic: (recipe: (props: Record<string, unknown>) => unknown) => {
      inertia.optimisticRecipes.push(recipe);

      return { delete: inertia.optimisticDelete };
    },
    post: vi.fn(),
    reload: vi.fn(),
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
      users: DATA,
    },
    url: "/admin/users",
  }),
}));

const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { XDataTable } = await import("../x-data-table");
const { withoutRow } = await import("../without-row");
const { router } = await import("@inertiajs/react");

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
  rows: [{ id: 7, name: "Ada", uuid: "0b6f-ada" }],
  state: {
    filter: {},
    page: 1,
    perPage: 10,
    sort: null,
    tab: {},
  },
};

const COLUMNS = [{ accessorKey: "name", header: "Name", id: "name" }];

describe("a built-in row action without a route", () => {
  it("links to the row by uuid, not by numeric id", () => {
    window.history.replaceState(null, "", "/admin/users");

    render(
      <AbilityProvider>
        <XDataTable
          actions={[{ action: "edit" }]}
          columns={COLUMNS}
          data={DATA}
          entity={Entity.Users}
        />
      </AbilityProvider>
    );

    const hrefs = [...document.querySelectorAll("a[href]")].map((link) =>
      link.getAttribute("href")
    );

    expect(hrefs).toContain("/admin/users/0b6f-ada/edit");
    expect(hrefs.some((href) => href?.includes("/7/"))).toBe(false);
  });
});

describe("the actions column", () => {
  it("is pinned without enableColumnPinning", () => {
    render(
      <AbilityProvider>
        <XDataTable
          actions={[{ action: "edit" }]}
          columns={COLUMNS}
          data={DATA}
          entity={Entity.Users}
        />
      </AbilityProvider>
    );

    const cell = document
      .querySelector('a[href$="/edit"]')
      ?.closest("td") as HTMLElement | null;

    expect(cell?.style.position).toBe("sticky");
  });
});

describe("a custom row action without an icon", () => {
  it("never prints the action key as text", () => {
    const { container } = render(
      <AbilityProvider>
        <XDataTable
          actions={[{ action: "custom", name: "Hide", onClick: vi.fn() }]}
          columns={COLUMNS}
          data={DATA}
          entity={Entity.Users}
        />
      </AbilityProvider>
    );

    expect(container.textContent).not.toContain("custom");
    expect(container.textContent).toContain("Hide");
  });
});

describe("an icon-only row action", () => {
  it("is named after its action, not only through the tooltip", () => {
    window.history.replaceState(null, "", "/admin/users");

    render(
      <AbilityProvider>
        <XDataTable
          actions={[{ action: "edit" }]}
          columns={COLUMNS}
          data={DATA}
          entity={Entity.Users}
        />
      </AbilityProvider>
    );

    expect(screen.getByRole("button", { name: "Edit" })).toBeInTheDocument();
  });
});

describe("withoutRow", () => {
  it("drops the row and decrements total", () => {
    const next = withoutRow(
      {
        ...DATA,
        meta: { ...DATA.meta, total: 2 },
        rows: [...DATA.rows, { id: 8, name: "Grace", uuid: "1c7a-grace" }],
      },
      "0b6f-ada"
    );

    expect(next.rows).toEqual([{ id: 8, name: "Grace", uuid: "1c7a-grace" }]);
    expect(next.meta.total).toBe(1);
    expect(next.state).toBe(DATA.state);
  });

  it("matches a row by id when it has no uuid", () => {
    const next = withoutRow({ ...DATA, rows: [{ id: 7, name: "Ada" }] }, "7");

    expect(next.rows).toEqual([]);
  });

  it("leaves the data alone when the row is not on the page", () => {
    expect(withoutRow(DATA, "nope")).toEqual(DATA);
  });
});

describe("deleting a row", () => {
  const deleteAction = [
    { action: "delete" as const, url: () => "/admin/users/0b6f-ada" },
  ];

  afterEach(() => {
    inertia.optimisticDelete.mockClear();
    inertia.optimisticRecipes.length = 0;
    vi.mocked(router.visit).mockClear();
  });

  it("in a Trash table is optimistic and opens no dialog", async () => {
    const user = userEvent.setup();
    render(
      <AbilityProvider>
        <XDataTable
          actions={deleteAction}
          columns={COLUMNS}
          data={DATA}
          entity={Entity.Users}
          propKey="users"
          restoreUrl={(row) => `/admin/users/${row.uuid}/restore`}
        />
      </AbilityProvider>
    );

    await user.click(screen.getByRole("button", { name: "Delete" }));

    expect(inertia.optimisticDelete).toHaveBeenCalledWith(
      "/admin/users/0b6f-ada",
      expect.objectContaining({ preserveScroll: true, preserveState: true })
    );
    expect(screen.queryByRole("dialog")).toBeNull();
    expect(inertia.optimisticRecipes[0]({ users: DATA })).toEqual({
      users: withoutRow(DATA, "0b6f-ada"),
    });
  });

  it("in a table without Trash still asks for confirmation", async () => {
    const user = userEvent.setup();
    render(
      <AbilityProvider>
        <XDataTable
          actions={deleteAction}
          columns={COLUMNS}
          data={DATA}
          entity={Entity.Users}
          propKey="users"
        />
      </AbilityProvider>
    );

    await user.click(screen.getByRole("button", { name: "Delete" }));

    expect(
      await screen.findByRole("dialog", { name: "Confirm Deletion" })
    ).toBeInTheDocument();
    expect(inertia.optimisticDelete).not.toHaveBeenCalled();
  });

  it("in a Trash table bulk delete skips the confirm dialog", async () => {
    const user = userEvent.setup();
    render(
      <AbilityProvider>
        <XDataTable
          bulkDestroyUrl="/admin/users/bulk"
          columns={COLUMNS}
          data={DATA}
          entity={Entity.Users}
          propKey="users"
          restoreUrl={(row) => `/admin/users/${row.uuid}/restore`}
        />
      </AbilityProvider>
    );

    await user.click(screen.getByRole("checkbox", { name: "Select row" }));
    await user.click(await screen.findByRole("button", { name: /delete/iu }));

    expect(inertia.optimisticDelete).toHaveBeenCalledWith(
      "/admin/users/bulk",
      expect.objectContaining({ data: { ids: ["0b6f-ada"] } })
    );
    expect(screen.queryByRole("dialog")).toBeNull();
  });
});

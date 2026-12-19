import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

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
    post: vi.fn(),
    prefetch: vi.fn(),
    reload: vi.fn(),
    visit: vi.fn(),
  },
  useHttp: () => ({
    errors: {},
    patch: vi.fn(),
    post: vi.fn(),
    processing: false,
    setData: vi.fn(),
  }),
  usePage: () => ({
    props: {
      auth: { panel: "admin", permissions: ["read.users", "update.users"] },
      datatable: { perPage: 10 },
    },
    url: "/admin/users",
  }),
}));

const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { XDataTable } = await import("../x-data-table");
const { resolveMobileRoles } = await import(
  "@/components/vendor/data-table/data-table-cards"
);
const { EditableTextCell } = await import("../cells/editable-text-cell");
const { SelectCell } = await import("../cells/select-cell");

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
  rows: [
    {
      city: "Pune",
      email: "ada@x.test",
      name: "Ada",
      role: "Admin",
      status: "Active",
      uuid: "u1",
    },
  ],
  state: { filter: {}, page: 1, perPage: 10, sort: null, tab: {} },
};

const col = (id: string, label: string, mobile?: "hidden" | "subtitle") => ({
  accessorKey: id,
  header: label,
  id,
  ...(mobile ? { meta: { mobile } } : {}),
});

const COLUMNS = [
  col("name", "Name"),
  col("email", "Email"),
  col("role", "Role"),
  col("status", "Status"),
  col("city", "City"),
];

function renderTable(
  props: Partial<React.ComponentProps<typeof XDataTable>> = {}
) {
  return render(
    <AbilityProvider>
      <XDataTable
        actions={[{ action: "edit" }]}
        columns={COLUMNS}
        data={DATA as never}
        entity={Entity.Users}
        {...props}
      />
    </AbilityProvider>
  );
}

describe("the phone card layout", () => {
  beforeEach(() => {
    window.innerWidth = 375;
    window.history.replaceState(null, "", "/admin/users");
  });

  it("renders cards instead of a table", () => {
    renderTable();

    expect(screen.queryByRole("table")).toBeNull();
    const card = screen.getByRole("article");
    expect(within(card).getByRole("heading", { name: "Ada" })).toBeTruthy();
  });

  it("renders editable cells as plain values, even for a user who may update", () => {
    renderTable({
      columns: [
        col("name", "Name"),
        {
          cell: ({ row }: { row: { original: { role: string } } }) => (
            <SelectCell
              field="role"
              label="Status"
              options={[{ label: "Administrator", value: "Admin" }]}
              url="/cell"
              value={row.original.role}
            />
          ),
          header: "Role",
          id: "role",
          meta: { mobile: "field" },
        },
        {
          cell: ({ row }: { row: { original: { city: string } } }) => (
            <EditableTextCell
              field="city"
              url="/cell"
              value={row.original.city}
            />
          ),
          header: "City",
          id: "city",
          meta: { mobile: "field" },
        },
      ] as never,
    });

    const card = screen.getByRole("article");
    expect(within(card).getByText("Administrator")).toBeTruthy();
    expect(within(card).getByText("Pune")).toBeTruthy();
    expect(within(card).queryByRole("combobox")).toBeNull();
    expect(
      within(card).queryByRole("button", { name: "Edit city" })
    ).toBeNull();
  });

  it("shows the next three columns as label/value pairs", () => {
    renderTable();

    const card = screen.getByRole("article");
    for (const label of ["Email", "Role", "Status"]) {
      expect(within(card).getByText(label)).toBeTruthy();
    }
    expect(within(card).queryByText("City")).toBeNull();
  });

  it("honours meta.mobile hidden and subtitle", () => {
    renderTable({
      columns: [
        col("name", "Name"),
        col("email", "Email", "hidden"),
        col("role", "Role", "subtitle"),
      ],
    });

    const card = screen.getByRole("article");
    expect(within(card).queryByText("ada@x.test")).toBeNull();
    expect(within(card).getByText("Admin")).toBeTruthy();
  });

  it("opens a row-actions menu with a link to the edit page", async () => {
    renderTable();

    await userEvent.click(
      screen.getByRole("button", { name: "Actions for Ada" })
    );

    const item = await screen.findByRole("menuitem", { name: /Edit/u });
    expect(item.getAttribute("href")).toBe("/admin/users/u1/edit");
  });

  it("puts a select checkbox on the card when rows are selectable", () => {
    renderTable({ bulkDestroyUrl: "/admin/users/bulk" });

    expect(screen.getByRole("checkbox", { name: "Select Ada" })).toBeTruthy();
  });

  it("keeps the card checkbox at its normal size inside a padded label", () => {
    renderTable({ bulkDestroyUrl: "/admin/users/bulk" });

    const checkbox = screen.getByRole("checkbox", { name: "Select Ada" });
    expect(checkbox).not.toHaveAttribute("data-touch-target");
    expect(checkbox).toHaveClass("size-4");
    expect(checkbox.closest("label")).toHaveClass("pointer-coarse:p-3.5");
  });

  it("names a card from the row's name when the title column has no accessor", () => {
    renderTable({
      bulkDestroyUrl: "/admin/users/bulk",
      columns: [
        { cell: () => <strong>Rich</strong>, header: "Name", id: "display" },
        col("email", "Email"),
      ] as never,
    });

    expect(screen.getByRole("checkbox", { name: "Select Ada" })).toBeTruthy();
    expect(
      screen.getByRole("button", { name: "Actions for Ada" })
    ).toBeTruthy();
    expect(screen.getByRole("article").getAttribute("aria-label")).toBe("Ada");
  });

  it("prefers an explicit rowLabel", () => {
    renderTable({
      bulkDestroyUrl: "/admin/users/bulk",
      rowLabel: (row) =>
        `User ${String((row as Record<string, unknown>).email)}`,
    });

    expect(
      screen.getByRole("checkbox", { name: "Select User ada@x.test" })
    ).toBeTruthy();
  });

  it("keeps the table with mobileLayout scroll", () => {
    renderTable({ mobileLayout: "scroll" });

    expect(screen.getByRole("table")).toBeTruthy();
  });

  it("renders a table on a wide screen", () => {
    window.innerWidth = 1280;
    renderTable();

    expect(screen.getByRole("table")).toBeTruthy();
  });

  it("gives each card a drag handle when reorderable", () => {
    renderTable({ enableReorder: true });

    expect(
      screen.getAllByRole("button", { name: "Drag to reorder" })
    ).toHaveLength(1);
  });
});

const CARDS_KEY = "x:table:/admin/users:cards";
const COLUMNS_KEY = "x:table:/admin/users:columns";

async function openViewOptions(name: string) {
  await userEvent.click(screen.getByRole("combobox", { name }));
}

describe("card fields", () => {
  beforeEach(() => {
    localStorage.clear();
    window.history.replaceState(null, "", "/admin/users");
  });

  it("lists every data column except the title as Card fields on a phone", async () => {
    window.innerWidth = 375;
    renderTable();

    await openViewOptions("Toggle card fields");

    expect(screen.getByText("Card fields")).toBeTruthy();
    expect(screen.queryByRole("option", { name: /^name$/iu })).toBeNull();
    for (const label of ["email", "role", "status", "city"]) {
      expect(
        screen.getByRole("option", { name: new RegExp(label, "iu") })
      ).toBeTruthy();
    }
  });

  it("ticking a column adds a card line and persists it", async () => {
    window.innerWidth = 375;
    renderTable();
    const card = screen.getByRole("article");
    expect(within(card).queryByText("City")).toBeNull();

    await openViewOptions("Toggle card fields");
    await userEvent.click(screen.getByRole("option", { name: /city/iu }));

    expect(within(card).getByText("City")).toBeTruthy();
    expect(JSON.parse(localStorage.getItem(CARDS_KEY) as string)).toEqual([
      "email",
      "role",
      "status",
      "city",
    ]);
  });

  it("unticking removes the card line, and the choice survives a remount", async () => {
    window.innerWidth = 375;
    const first = renderTable();

    await openViewOptions("Toggle card fields");
    await userEvent.click(screen.getByRole("option", { name: /email/iu }));
    first.unmount();

    renderTable();
    const card = screen.getByRole("article");
    expect(within(card).queryByText("Email")).toBeNull();
    expect(within(card).getByText("Role")).toBeTruthy();
  });

  it("keeps Columns on desktop and remembers visibility per table key", async () => {
    window.innerWidth = 1280;
    const first = renderTable();

    await openViewOptions("Toggle columns");
    expect(screen.queryByText("Card fields")).toBeNull();
    await userEvent.click(screen.getByRole("option", { name: /city/iu }));

    expect(JSON.parse(localStorage.getItem(COLUMNS_KEY) as string)).toEqual({
      city: false,
    });
    expect(localStorage.getItem(CARDS_KEY)).toBeNull();
    first.unmount();

    renderTable();
    expect(screen.queryByRole("columnheader", { name: /city/iu })).toBeNull();
    expect(screen.getByRole("columnheader", { name: /email/iu })).toBeTruthy();
  });

  it("keeps a column hidden on desktop on the phone card", () => {
    localStorage.setItem(COLUMNS_KEY, JSON.stringify({ role: false }));
    window.innerWidth = 375;
    renderTable();

    expect(within(screen.getByRole("article")).getByText("Role")).toBeTruthy();
  });

  it("keeps a column off the phone card without hiding it on desktop", () => {
    localStorage.setItem(CARDS_KEY, JSON.stringify(["city"]));
    window.innerWidth = 1280;
    renderTable();

    for (const label of [/email/iu, /role/iu, /status/iu, /city/iu]) {
      expect(screen.getByRole("columnheader", { name: label })).toBeTruthy();
    }
  });

  it("keeps separate prefs for the same table in two panels", () => {
    localStorage.setItem(
      "x:table:/staff/users:columns",
      JSON.stringify({ email: false })
    );
    window.innerWidth = 1280;
    renderTable();

    expect(screen.getByRole("columnheader", { name: /email/iu })).toBeTruthy();
  });

  it("drops a column removed from the code out of stored prefs without error", async () => {
    localStorage.setItem(COLUMNS_KEY, JSON.stringify({ gone: false }));
    localStorage.setItem(CARDS_KEY, JSON.stringify(["gone", "city"]));
    window.innerWidth = 375;
    renderTable();

    const card = screen.getByRole("article");
    expect(within(card).getByText("City")).toBeTruthy();
    expect(within(card).queryByText("Email")).toBeNull();

    await openViewOptions("Toggle card fields");
    await userEvent.click(screen.getByRole("option", { name: /role/iu }));

    expect(JSON.parse(localStorage.getItem(CARDS_KEY) as string)).toEqual([
      "role",
      "city",
    ]);
  });

  it("falls back to the default roles when stored prefs are malformed", () => {
    localStorage.setItem(CARDS_KEY, "{oops");
    localStorage.setItem(COLUMNS_KEY, JSON.stringify(["not", "a", "map"]));
    window.innerWidth = 375;
    renderTable();

    expect(within(screen.getByRole("article")).getByText("Email")).toBeTruthy();
  });
});

describe("resolveMobileRoles with fieldIds", () => {
  const column = (id: string, mobile?: "hidden" | "subtitle" | "title") =>
    ({ columnDef: { meta: mobile ? { mobile } : {} }, id }) as never;
  const cols = [
    column("select"),
    column("name"),
    column("email"),
    column("role"),
    column("city"),
    column("actions"),
  ];

  it("uses fieldIds in column order and ignores unknown ids", () => {
    const roles = resolveMobileRoles(cols, ["city", "nope", "email"]);

    expect(roles.fields.map((c) => c.id)).toEqual(["email", "city"]);
    expect(roles.title?.id).toBe("name");
  });

  it("never lists the title as a field, even when its id is given", () => {
    const roles = resolveMobileRoles(cols, ["name", "role"]);

    expect(roles.fields.map((c) => c.id)).toEqual(["role"]);
  });

  it("keeps today's roles without fieldIds", () => {
    expect(resolveMobileRoles(cols).fields.map((c) => c.id)).toEqual([
      "email",
      "role",
      "city",
    ]);
    expect(resolveMobileRoles(cols, null).fields.map((c) => c.id)).toEqual([
      "email",
      "role",
      "city",
    ]);
  });

  it("accepts an empty list as no fields", () => {
    expect(resolveMobileRoles(cols, []).fields).toEqual([]);
  });
});

import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import { DirectionProvider } from "@/components/shadcn/ui/direction";
import { DataTable } from "@/components/vendor/data-table/data-table";
import { DataTableColumnHeader } from "@/components/vendor/data-table/data-table-column-header";
import { DataTableSliderFilter } from "@/components/vendor/data-table/data-table-slider-filter";
import { DataTableViewOptions } from "@/components/vendor/data-table/data-table-view-options";
import { useDataTable } from "@/hooks/use-data-table";
import type { AppColumnDef } from "@/lib/table-features";

vi.mock("@inertiajs/react", () => ({
  Link: ({ children }: { children?: React.ReactNode }) => <>{children}</>,
  router: { get: vi.fn(), post: vi.fn(), reload: vi.fn(), visit: vi.fn() },
  usePage: () => ({ props: { datatable: { perPage: 10 } } }),
}));

type Person = { id: number; name: string; email: string };

const ROWS: Person[] = [
  { email: "ada@example.com", id: 1, name: "Ada" },
  { email: "grace@example.com", id: 2, name: "Grace" },
  { email: "linus@example.com", id: 3, name: "Linus" },
];

const onPaginationChange = vi.fn();
const onSortingChange = vi.fn();
const onFilterChange = vi.fn();

const NEXT_PAGE_LABEL = /go to next page/iu;
const TOGGLE_COLUMNS_LABEL = /toggle columns/iu;
const ASC_MENU_ITEM = /asc/iu;
const PIN_END_MENU_ITEM = /pin to end/iu;

/**
 * Mirrors the `select` column that `XDataTable` builds, including the
 * indeterminate expression, so the checkbox semantics are covered here.
 */
const selectColumn: AppColumnDef<Person> = {
  cell: ({ row }) => (
    <Checkbox
      aria-label={`Select ${row.original.name}`}
      checked={row.getIsSelected()}
      onCheckedChange={(value) => row.toggleSelected(!!value)}
    />
  ),
  enableColumnFilter: false,
  enableHiding: false,
  enableSorting: false,
  header: ({ table }) => (
    <Checkbox
      aria-label="Select all"
      checked={table.getIsAllPageRowsSelected()}
      indeterminate={
        table.getIsSomePageRowsSelected() && !table.getIsAllPageRowsSelected()
      }
      onCheckedChange={(value) => table.toggleAllPageRowsSelected(!!value)}
    />
  ),
  id: "select",
  size: 20,
};

const columns: AppColumnDef<Person>[] = [
  selectColumn,
  {
    accessorKey: "name",
    enableSorting: true,
    // Mirrors XDataTable, which replaces string headers with this component.
    header: ({ column }) => (
      <DataTableColumnHeader column={column} title="Name" />
    ),
    id: "name",
  },
  { accessorKey: "email", header: "Email", id: "email" },
];

function Harness({
  pinSelect = false,
  withViewOptions = false,
}: {
  pinSelect?: boolean;
  withViewOptions?: boolean;
}) {
  const { table } = useDataTable<Person>({
    columns,
    data: ROWS,
    enableColumnPinning: pinSelect,
    getRowId: (row) => String(row.id),
    initialState: {
      pagination: { pageIndex: 0, pageSize: 10 },
      ...(pinSelect ? { columnPinning: { end: [], start: ["select"] } } : {}),
    },
    onFilterChange,
    onPaginationChange,
    onSortingChange,
    pageCount: 3,
  });

  return (
    <DataTable isSelectable table={table} totalCount={ROWS.length}>
      {withViewOptions ? <DataTableViewOptions table={table} /> : null}
    </DataTable>
  );
}

/** Renders the slider filter against a column that carries a `meta.range`. */
function SliderHarness() {
  const { table } = useDataTable<Person>({
    columns: [
      {
        accessorKey: "id",
        header: "Id",
        id: "id",
        meta: { label: "Id", range: [5, 25], variant: "range" },
      },
    ],
    data: ROWS,
    getRowId: (row) => String(row.id),
    pageCount: 1,
  });

  const column = table.getColumn("id");

  return column ? <DataTableSliderFilter column={column} title="Id" /> : null;
}

function headerCheckbox() {
  return screen.getByRole("checkbox", { name: "Select all" });
}

beforeEach(() => {
  vi.clearAllMocks();
});

describe("DataTable rendering", () => {
  it("renders one header per column and one row per record", () => {
    render(<Harness />);

    expect(screen.getAllByRole("columnheader")).toHaveLength(columns.length);
    // +1 for the header row
    expect(screen.getAllByRole("row")).toHaveLength(ROWS.length + 1);
    expect(screen.getByText("Ada")).toBeInTheDocument();
    expect(screen.getByText("linus@example.com")).toBeInTheDocument();
  });
});

describe("row selection", () => {
  it("select-all checks every row", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(headerCheckbox());

    for (const row of ROWS) {
      expect(
        screen.getByRole("checkbox", { name: `Select ${row.name}` })
      ).toBeChecked();
    }
  });

  it("is indeterminate when only some rows are selected", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("checkbox", { name: "Select Ada" }));

    expect(headerCheckbox()).toHaveAttribute("aria-checked", "mixed");
  });

  it("is NOT indeterminate once every row is selected", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    for (const row of ROWS) {
      await user.click(
        screen.getByRole("checkbox", { name: `Select ${row.name}` })
      );
    }

    // Guards the v9 change: v8 short-circuited getIsSomePageRowsSelected() to
    // false when all page rows were selected, v9 does not.
    expect(headerCheckbox()).toHaveAttribute("aria-checked", "true");
    expect(headerCheckbox()).not.toHaveAttribute("aria-checked", "mixed");
  });
});

describe("column pinning", () => {
  it("applies sticky positioning to a pinned column", () => {
    render(<Harness pinSelect />);

    const firstHeader = screen.getAllByRole("columnheader")[0];

    expect(firstHeader).toHaveStyle({ position: "sticky" });
    expect(firstHeader).toHaveStyle({ insetInlineStart: "0px" });
  });

  it("leaves unpinned columns relative", () => {
    render(<Harness pinSelect />);

    const nameHeader = screen.getAllByRole("columnheader")[1];

    expect(nameHeader).toHaveStyle({ position: "relative" });
  });
});

describe("server-side state round-trip", () => {
  it("maps the 0-based pageIndex to a 1-based page on next", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("button", { name: NEXT_PAGE_LABEL }));

    expect(onPaginationChange).toHaveBeenCalledTimes(1);
    const updater = onPaginationChange.mock.calls[0][0];
    const next =
      typeof updater === "function"
        ? updater({ pageIndex: 0, pageSize: 10 })
        : updater;
    expect(next.pageIndex).toBe(1);
  });

  it("emits a sorting payload when a sortable header is toggled", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    const nameHeader = screen.getAllByRole("columnheader")[1];
    await user.click(within(nameHeader).getByRole("button"));
    await user.click(
      await screen.findByRole("menuitem", { name: ASC_MENU_ITEM })
    );

    expect(onSortingChange).toHaveBeenCalledTimes(1);
    const updater = onSortingChange.mock.calls[0][0];
    const next = typeof updater === "function" ? updater([]) : updater;
    expect(next).toEqual([{ desc: false, id: "name" }]);
  });
});

describe("pinning via the column header menu", () => {
  it("pins a column to the end, making it sticky", async () => {
    const user = userEvent.setup();
    render(<Harness pinSelect />);

    const nameHeader = screen.getAllByRole("columnheader")[1];
    expect(nameHeader).toHaveStyle({ position: "relative" });

    await user.click(within(nameHeader).getByRole("button"));
    await user.click(
      await screen.findByRole("menuitem", { name: PIN_END_MENU_ITEM })
    );

    // Pinning reorders the header groups, so find the column by its label
    // rather than by index.
    const pinned = screen
      .getAllByRole("columnheader")
      .find((th) => th.textContent?.includes("Name"));

    expect(pinned).toHaveStyle({ position: "sticky" });
  });
});

describe("column visibility", () => {
  // Visibility is owned by the table itself (not mirrored into React state), so
  // this guards that toggling still re-renders the header row.
  it("hides a column when it is toggled off in the view options", async () => {
    const user = userEvent.setup();
    render(<Harness withViewOptions />);

    expect(screen.getByText("Ada")).toBeInTheDocument();

    await user.click(
      screen.getByRole("combobox", { name: TOGGLE_COLUMNS_LABEL })
    );
    await user.click(await screen.findByRole("option", { name: /name/iu }));

    expect(screen.queryByText("Ada")).not.toBeInTheDocument();
    expect(screen.getByText("ada@example.com")).toBeInTheDocument();
  });
});

describe("slider filter bounds", () => {
  // Faceting is not registered (server-paginated tables cannot facet on the
  // client), so the bounds must come from `columnDef.meta.range`.
  it("takes its min/max from the column meta range", async () => {
    const user = userEvent.setup();
    render(<SliderHarness />);

    await user.click(screen.getByRole("button", { name: /id/iu }));

    const [from, to] = await screen.findAllByRole("spinbutton");
    expect(from).toHaveValue(5);
    expect(to).toHaveValue(25);
  });
});

describe("getRowProps", () => {
  // The hook `XDataTable` uses to make rows clickable. It has to reach the
  // draggable rows too, or reorderable tables would silently lose the click.
  function RowPropsHarness({
    enableReorder = false,
  }: {
    enableReorder?: boolean;
  }) {
    const { table } = useDataTable<Person>({
      columns,
      data: ROWS,
      getRowId: (row) => String(row.id),
      pageCount: 1,
    });

    return (
      <DataTable
        enableReorder={enableReorder}
        getRowProps={(row) => ({
          className: "cursor-pointer",
          "data-href": `/people/${row.original.id}`,
        })}
        table={table}
        totalCount={ROWS.length}
      />
    );
  }

  it("spreads the returned props onto each body row", () => {
    render(<RowPropsHarness />);

    const row = screen.getByText("Ada").closest("tr");

    expect(row).toHaveClass("cursor-pointer");
    expect(row).toHaveAttribute("data-href", "/people/1");
  });

  it("spreads them onto draggable rows too", () => {
    render(<RowPropsHarness enableReorder />);

    const row = screen.getByText("Ada").closest("tr");

    expect(row).toHaveClass("cursor-pointer");
    expect(row).toHaveAttribute("data-href", "/people/1");
  });

  it("leaves rows untouched when no getRowProps is given", () => {
    render(<Harness />);

    expect(screen.getByText("Ada").closest("tr")).not.toHaveClass(
      "cursor-pointer"
    );
  });
});

describe("row state reaches the cells", () => {
  // Cells paint an opaque background inline, and a `<td>` paints above its
  // `<tr>` — so a background set on the row is invisible. Row state has to
  // travel down as `--row-bg`, which the cells read. This is what made the
  // hover and selected highlights disappear.
  it("reads --row-bg before falling back to the page background", () => {
    render(<Harness />);

    const cell = screen.getByText("Ada").closest("td");

    expect(cell?.style.background).toBe("var(--row-bg, var(--background))");
  });

  it("sets --row-bg on the row for hover and selection", () => {
    render(<Harness />);

    const row = screen.getByText("Ada").closest("tr");

    expect(row?.className).toContain("hover:[--row-bg:");
    expect(row?.className).toContain("data-[state=selected]:[--row-bg:");
  });

  it("sets it on draggable rows too", () => {
    function DragHarness() {
      const { table } = useDataTable<Person>({
        columns,
        data: ROWS,
        getRowId: (row) => String(row.id),
        pageCount: 1,
      });

      return <DataTable enableReorder table={table} totalCount={ROWS.length} />;
    }

    render(<DragHarness />);

    const row = screen.getByText("Ada").closest("tr");

    expect(row?.className).toContain("hover:[--row-bg:");
  });
});

describe("DataTable column alignment and pinning", () => {
  it("end-aligns a numeric column's header and cells", () => {
    function AlignHarness() {
      const { table } = useDataTable<Person>({
        columns: [
          { accessorKey: "name", header: "Name", id: "name" },
          {
            accessorKey: "id",
            header: "Amount",
            id: "id",
            meta: { align: "end" },
          },
        ],
        data: ROWS,
        getRowId: (row) => String(row.id),
        pageCount: 1,
      });

      return <DataTable table={table} totalCount={ROWS.length} />;
    }
    render(<AlignHarness />);

    const header = screen.getByRole("columnheader", { name: "Amount" });
    const cell = screen.getByRole("cell", { name: "1" });

    expect(header).toHaveClass("text-end");
    expect(cell).toHaveClass("text-end", "tabular-nums");
    expect(screen.getByRole("cell", { name: "Ada" })).not.toHaveClass(
      "text-end"
    );
  });

  it("pins by logical edge and resizes in the document direction", () => {
    let resizeDirection: string | undefined;
    function PinHarness() {
      const { table } = useDataTable<Person>({
        columns: [
          { accessorKey: "name", header: "Name", id: "name" },
          { accessorKey: "email", header: "Email", id: "email" },
        ],
        data: ROWS,
        getRowId: (row) => String(row.id),
        initialState: { columnPinning: { end: [], start: ["name"] } },
        pageCount: 1,
      });
      resizeDirection = table.options.columnResizeDirection;

      return <DataTable table={table} totalCount={ROWS.length} />;
    }
    render(
      <DirectionProvider direction="rtl">
        <PinHarness />
      </DirectionProvider>
    );

    const cell = screen.getByRole("cell", { name: "Ada" });

    expect(cell.style.insetInlineStart).toBe("0px");
    expect(cell.style.left).toBe("");
    expect(resizeDirection).toBe("rtl");
  });
});

import { act, fireEvent, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import { Switch } from "@/components/shadcn/ui/switch";
import { DataTable } from "@/components/vendor/data-table/data-table";
import { resolveRowHref, rowClickProps } from "@/components/x/table/row-click";
import { useDataTable } from "@/hooks/use-data-table";
import type { AppColumnDef } from "@/lib/table-features";

const visit = vi.fn();
const prefetch = vi.fn();

vi.mock("@inertiajs/react", () => ({
  Link: ({ children }: { children?: React.ReactNode }) => <>{children}</>,
  router: {
    get: vi.fn(),
    post: vi.fn(),
    prefetch: (...args: unknown[]) => prefetch(...args),
    reload: vi.fn(),
    visit: (...args: unknown[]) => visit(...args),
  },
  usePage: () => ({ props: { datatable: { perPage: 10 } } }),
}));

type Person = { uuid: string; name: string };

const ROWS: Person[] = [
  { name: "Ada", uuid: "aaa" },
  { name: "Grace", uuid: "bbb" },
];

const viewUrl = (row: Person) => `/people/${row.uuid}`;

/**
 * Mirrors what `XDataTable` renders around a clickable row: a selection
 * checkbox, an inline-editable cell, and a row-action button. Each of those
 * owns its own click and must not navigate.
 */
const columns: AppColumnDef<Person>[] = [
  {
    cell: ({ row }) => (
      <Checkbox
        aria-label={`Select ${row.original.name}`}
        checked={row.getIsSelected()}
        onCheckedChange={(value) => row.toggleSelected(!!value)}
      />
    ),
    enableHiding: false,
    enableSorting: false,
    id: "select",
  },
  { accessorKey: "name", header: "Name", id: "name" },
  {
    cell: ({ row }) => <Switch aria-label={`Toggle ${row.original.name}`} />,
    header: "Active",
    id: "active",
  },
  {
    cell: ({ row }) => (
      <button aria-label={`Edit ${row.original.name}`} type="button">
        Edit
      </button>
    ),
    header: "Actions",
    id: "actions",
  },
];

function Harness({ clickable = true }: { clickable?: boolean }) {
  const { table } = useDataTable<Person>({
    columns,
    data: ROWS,
    getRowId: (row) => row.uuid,
    pageCount: 1,
  });

  return (
    <DataTable
      getRowProps={(row) =>
        clickable ? rowClickProps(viewUrl(row.original)) : {}
      }
      isSelectable
      table={table}
      totalCount={ROWS.length}
    />
  );
}

/** The `<tr>` holding the given cell text. */
function rowFor(name: string): HTMLElement {
  const cell = screen.getByText(name);
  const row = cell.closest("tr");
  if (!row) {
    throw new Error(`No row found for ${name}`);
  }
  return row;
}

beforeEach(() => {
  vi.clearAllMocks();
  vi.unstubAllGlobals();
});

describe("rowClickProps", () => {
  it("marks the row as clickable", () => {
    expect(rowClickProps("/people/aaa").className).toContain("cursor-pointer");
  });

  it("navigates to the view route when the row is clicked", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(rowFor("Ada"));

    expect(visit).toHaveBeenCalledWith("/people/aaa");
  });

  it("navigates to the row that was actually clicked", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(rowFor("Grace"));

    expect(visit).toHaveBeenCalledWith("/people/bbb");
  });

  it("does not navigate when the selection checkbox is clicked", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("checkbox", { name: "Select Ada" }));

    expect(visit).not.toHaveBeenCalled();
  });

  it("does not navigate when an inline switch is toggled", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("switch", { name: "Toggle Ada" }));

    expect(visit).not.toHaveBeenCalled();
  });

  it("does not navigate when a row action button is clicked", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("button", { name: "Edit Ada" }));

    expect(visit).not.toHaveBeenCalled();
  });

  it("does not navigate when the click ends a text selection", async () => {
    const user = userEvent.setup();
    vi.stubGlobal("getSelection", () => ({ isCollapsed: false }));
    render(<Harness />);

    await user.click(rowFor("Ada"));

    expect(visit).not.toHaveBeenCalled();
  });

  it("opens a new tab on a meta-click instead of navigating", async () => {
    const user = userEvent.setup();
    const open = vi.fn();
    vi.stubGlobal("open", open);
    render(<Harness />);

    await user.keyboard("{Meta>}");
    await user.click(rowFor("Ada"));
    await user.keyboard("{/Meta}");

    expect(open).toHaveBeenCalledWith(
      "/people/aaa",
      "_blank",
      "noopener,noreferrer"
    );
    expect(visit).not.toHaveBeenCalled();
  });

  it("leaves the row inert when there is no view route", async () => {
    const user = userEvent.setup();
    render(<Harness clickable={false} />);

    expect(rowFor("Ada").className).not.toContain("cursor-pointer");

    await user.click(rowFor("Ada"));

    expect(visit).not.toHaveBeenCalled();
  });
});

describe("resolveRowHref", () => {
  const row: Person = { name: "Ada", uuid: "aaa" };

  it("prefers an explicit actionRoutes.view builder", () => {
    expect(
      resolveRowHref({
        actionRoutes: { view: viewUrl },
        actions: [{ action: "view" }],
        identity: "aaa",
        row,
      })
    ).toBe("/people/aaa");
  });

  it("prefers the action's own url builder over actionRoutes", () => {
    expect(
      resolveRowHref({
        actionRoutes: { view: viewUrl },
        actions: [{ action: "view", url: () => "/custom/aaa" }],
        identity: "aaa",
        row,
      })
    ).toBe("/custom/aaa");
  });

  it("falls back to the pathname and the route key", () => {
    expect(
      resolveRowHref({ actions: [{ action: "view" }], identity: "aaa", row })
    ).toBe(`${window.location.pathname}/aaa`);
  });

  it("is null when no view action or route is declared", () => {
    expect(
      resolveRowHref({
        actions: [{ action: "delete" }],
        identity: "aaa",
        row,
      })
    ).toBeNull();
  });

  it("falls back to the edit target for a user who may update", () => {
    expect(
      resolveRowHref({
        actionRoutes: { edit: () => "/people/aaa/edit" },
        actions: [{ action: "edit" }, { action: "delete" }],
        canUpdate: true,
        identity: "aaa",
        row,
      })
    ).toBe("/people/aaa/edit");
  });

  it("falls back to the pathname, the route key and /edit", () => {
    expect(
      resolveRowHref({
        actions: [{ action: "edit" }],
        canUpdate: true,
        identity: "aaa",
        row,
      })
    ).toBe(`${window.location.pathname}/aaa/edit`);
  });

  it("is null for an edit target the user may not open", () => {
    expect(
      resolveRowHref({
        actionRoutes: { edit: () => "/people/aaa/edit" },
        actions: [{ action: "edit" }],
        identity: "aaa",
        row,
      })
    ).toBeNull();
  });

  it("is null when the edit action opens a dialog", () => {
    expect(
      resolveRowHref({
        actions: [{ action: "edit", onClick: () => undefined }],
        canUpdate: true,
        identity: "aaa",
        row,
      })
    ).toBeNull();
  });

  it("is null when the view action is hidden for this row", () => {
    expect(
      resolveRowHref({
        actionRoutes: { view: viewUrl },
        actions: [{ action: "view", show: () => false }],
        identity: "aaa",
        row,
      })
    ).toBeNull();
  });

  it("is null when the view action runs its own click handler", () => {
    expect(
      resolveRowHref({
        actions: [{ action: "view", onClick: () => undefined }],
        identity: "aaa",
        row,
      })
    ).toBeNull();
  });

  it("is clickable from actionRoutes.view alone, with no declared action", () => {
    expect(
      resolveRowHref({
        actionRoutes: { view: viewUrl },
        identity: "aaa",
        row,
      })
    ).toBe("/people/aaa");
  });
});

describe("row hover prefetch", () => {
  const stubPointer = (coarse: boolean) =>
    vi.stubGlobal(
      "matchMedia",
      vi.fn(() => ({
        addEventListener: vi.fn(),
        matches: coarse,
        removeEventListener: vi.fn(),
      }))
    );

  beforeEach(() => {
    vi.useFakeTimers();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("prefetches the row href after a 75ms hover", () => {
    stubPointer(false);
    render(<Harness />);

    fireEvent.mouseEnter(rowFor("Ada"));
    act(() => {
      vi.advanceTimersByTime(75);
    });

    expect(prefetch).toHaveBeenCalledWith("/people/aaa", { method: "get" });
  });

  it("does not prefetch when the pointer leaves first", () => {
    stubPointer(false);
    render(<Harness />);

    fireEvent.mouseEnter(rowFor("Ada"));
    act(() => {
      vi.advanceTimersByTime(74);
    });
    fireEvent.mouseLeave(rowFor("Ada"));
    act(() => {
      vi.advanceTimersByTime(100);
    });

    expect(prefetch).not.toHaveBeenCalled();
  });

  it("does not prefetch on a coarse pointer", () => {
    stubPointer(true);
    render(<Harness />);

    fireEvent.mouseEnter(rowFor("Ada"));
    act(() => {
      vi.advanceTimersByTime(200);
    });

    expect(prefetch).not.toHaveBeenCalled();
  });
});

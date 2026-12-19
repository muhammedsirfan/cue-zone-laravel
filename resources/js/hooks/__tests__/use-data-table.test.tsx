import { act, renderHook } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", () => ({
  usePage: () => ({ props: { datatable: { perPage: 10 } } }),
}));

const { useDataTable } = await import("../use-data-table");

type Person = { id: number; name: string };

const ROWS: Person[] = [
  { id: 1, name: "Ada" },
  { id: 2, name: "Grace" },
];

const COLUMNS = [{ accessorKey: "name", header: "Name", id: "name" }];

function setup(
  pageIndex: number,
  sorting: { desc: boolean; id: keyof Person }[] = []
) {
  return renderHook(
    ({ index, sort }: { index: number; sort: typeof sorting }) =>
      useDataTable<Person>({
        columns: COLUMNS,
        data: ROWS,
        getRowId: (row) => String(row.id),
        initialState: {
          pagination: { pageIndex: index, pageSize: 10 },
          sorting: sort,
        },
        pageCount: 5,
      }),
    { initialProps: { index: pageIndex, sort: sorting } }
  );
}

beforeEach(() => {
  vi.clearAllMocks();
});

describe("useDataTable pager sync", () => {
  it("resets the pager to page 1 when sorting from page 3", () => {
    const { result } = setup(2);

    expect(result.current.table.state.pagination.pageIndex).toBe(2);

    act(() => {
      result.current.table.setSorting([{ desc: false, id: "name" }]);
    });

    expect(result.current.table.state.pagination.pageIndex).toBe(0);
    expect(result.current.table.state.sorting).toEqual([
      expect.objectContaining({ desc: false, id: "name" }),
    ]);
  });

  it("follows the server meta back to page 1", () => {
    const { result, rerender } = setup(2);

    expect(result.current.table.state.pagination.pageIndex).toBe(2);

    rerender({ index: 0, sort: [] });

    expect(result.current.table.state.pagination.pageIndex).toBe(0);
  });

  it("follows the server sort value", () => {
    const { result, rerender } = setup(0, []);

    expect(result.current.table.state.sorting).toEqual([]);

    rerender({ index: 0, sort: [{ desc: true, id: "name" }] });

    expect(result.current.table.state.sorting).toEqual([
      expect.objectContaining({ desc: true, id: "name" }),
    ]);
  });
});

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import { englishTranslations } from "@/test/translations";

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => false }));

const post = vi.hoisted(() => vi.fn());

const DATA = vi.hoisted(() => ({
  meta: {
    currentPage: 1,
    from: 1,
    lastPage: 1,
    perPage: 10,
    perPageOptions: [10],
    to: 1,
    total: 1,
  },
  rows: [{ id: 7, name: "Ada", uuid: "0b6f-ada" }],
  state: { filter: {}, page: 1, perPage: 10, sort: null, tab: {} },
}));

vi.mock("@inertiajs/react", () => ({
  Head: () => null,
  Link: ({ children, href }: { children?: React.ReactNode; href: string }) => (
    <a href={href}>{children}</a>
  ),
  router: {
    delete: vi.fn(),
    get: vi.fn(),
    on: () => () => undefined,
    optimistic: () => ({ delete: vi.fn() }),
    post,
    reload: vi.fn(),
    visit: vi.fn(),
  },
  useHttp: () => ({ post: vi.fn(), setData: vi.fn() }),
  usePage: () => ({
    props: {
      auth: { panel: "admin", permissions: ["read.audits"] },
      datatable: { perPage: 10 },
      rows: DATA,
      translations: englishTranslations,
    },
    url: "/admin/audits",
  }),
}));

const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { XDataTable } = await import("../x-data-table");

const COLUMNS = [{ accessorKey: "name", header: "Name", id: "name" }];

function renderTable(queuedExportKey?: string) {
  window.history.replaceState(
    null,
    "",
    "/admin/audits?filter[event]=created&sort=-created_at"
  );

  render(
    <AbilityProvider>
      <XDataTable
        columns={COLUMNS}
        data={DATA}
        entity={Entity.Audits}
        exportUrl="/admin/audits/export"
        queuedExportKey={queuedExportKey}
      />
    </AbilityProvider>
  );
}

describe("the Export menu", () => {
  afterEach(() => post.mockClear());

  it("offers background exports only for a table with a queued key", async () => {
    renderTable();
    await userEvent.click(screen.getByRole("button", { name: "Export" }));

    expect(await screen.findByText("Excel")).toBeTruthy();
    expect(screen.queryByText("Export CSV in background")).toBeNull();
  });

  it("queues the live query string in the background", async () => {
    renderTable("audits");
    await userEvent.click(screen.getByRole("button", { name: "Export" }));
    await userEvent.click(
      await screen.findByText("Export Excel in background")
    );

    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][0]).toBe("/settings/exports");
    expect(post.mock.calls[0][1]).toEqual({
      format: "xlsx",
      key: "audits",
      query: "filter[event]=created&sort=-created_at",
    });
  });
});

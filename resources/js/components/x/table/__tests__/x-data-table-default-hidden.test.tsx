import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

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
    get: vi.fn(),
    on: () => () => undefined,
    post: vi.fn(),
    reload: vi.fn(),
    visit: vi.fn(),
  },
  useHttp: () => ({ post: vi.fn(), setData: vi.fn() }),
  usePage: () => ({
    props: {
      auth: { panel: "admin", permissions: ["read.users", "create.users"] },
      datatable: { perPage: 10 },
    },
    url: "/admin/users",
  }),
}));

const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { XDataTable } = await import("../x-data-table");

type User = { id: number; uuid: string; name: string; email: string };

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
    { email: "ada@example.com", id: 1, name: "Ada", uuid: "aaa" },
  ] as User[],
  state: {
    filter: {},
    page: 1,
    perPage: 10,
    sort: null,
    tab: {},
  },
};

const COLUMNS = [
  { accessorKey: "name", header: "Name", id: "name" },
  {
    accessorKey: "email",
    enableColumnFilter: true,
    header: "Email",
    id: "email",
    meta: { defaultHidden: true, label: "Email", variant: "text" as const },
  },
];

function renderTable() {
  render(
    <AbilityProvider>
      <XDataTable columns={COLUMNS} data={DATA} entity={Entity.Users} />
    </AbilityProvider>
  );
}

describe("a column marked defaultHidden", () => {
  it("starts hidden while the other columns render", () => {
    renderTable();

    expect(screen.getByText("Ada")).toBeInTheDocument();
    expect(screen.queryByText("ada@example.com")).not.toBeInTheDocument();
  });

  it("keeps its filter in the toolbar", () => {
    renderTable();

    fireEvent.click(screen.getByRole("button", { name: /Filters/u }));

    expect(screen.getByPlaceholderText("Email")).toBeInTheDocument();
  });
});

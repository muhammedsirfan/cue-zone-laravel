import { act, render } from "@testing-library/react";
import { useContext } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

const routerReload = vi.hoisted(() => vi.fn());
const echoHandlers = vi.hoisted(() => [] as Array<(payload: unknown) => void>);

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
    reload: routerReload,
    visit: vi.fn(),
  },
  useHttp: () => ({ post: vi.fn(), setData: vi.fn() }),
  usePage: () => ({
    props: {
      auth: { panel: "admin", permissions: [] },
      datatable: { perPage: 10 },
      users: {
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
        state: { filter: {}, page: 1, perPage: 10, sort: null, tab: {} },
      },
    },
    url: "/admin/users",
  }),
}));

vi.mock("@laravel/echo-react", () => ({
  useEcho: (
    _channel: string,
    _events: string[],
    callback: (payload: unknown) => void
  ) => {
    echoHandlers.push(callback);
  },
}));

const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { CellSavedContext } = await import("../cells/use-cell-editable");
const { XDataTable } = await import("../x-data-table");

const COLUMNS = [{ accessorKey: "name", header: "Name", id: "name" }];

beforeEach(() => {
  vi.useFakeTimers();
  routerReload.mockClear();
  echoHandlers.length = 0;
});

afterEach(() => {
  vi.useRealTimers();
  vi.clearAllMocks();
});

describe("broadcast reload debounce", () => {
  it("coalesces a realtime table burst into one deferred reload", () => {
    window.history.replaceState(null, "", "/admin/users");

    render(
      <AbilityProvider>
        <XDataTable
          columns={COLUMNS}
          entity={Entity.Users}
          propKey="users"
          realtime
        />
      </AbilityProvider>
    );

    expect(echoHandlers.length).toBeGreaterThan(0);
    const handler = echoHandlers.at(-1) as (payload: unknown) => void;

    act(() => {
      for (let index = 0; index < 10; index += 1) {
        handler({ id: index });
      }
      vi.advanceTimersByTime(100);
    });
    expect(routerReload).not.toHaveBeenCalled();

    act(() => {
      vi.advanceTimersByTime(1000);
    });

    expect(routerReload).toHaveBeenCalledTimes(1);
    expect(routerReload).toHaveBeenCalledWith({ only: ["users"] });
  });
});

describe("inline cell saves", () => {
  it("reload the table's rows and its summary once a cell saves", () => {
    window.history.replaceState(null, "", "/admin/plans");
    let cellSaved: (() => void) | undefined;
    function CapturingHeader() {
      cellSaved = useContext(CellSavedContext);

      return "Name";
    }

    render(
      <AbilityProvider>
        <XDataTable
          columns={[
            { accessorKey: "name", header: CapturingHeader, id: "name" },
          ]}
          entity={Entity.Users}
          propKey="users"
          summaryProp="summary"
        />
      </AbilityProvider>
    );

    act(() => {
      cellSaved?.();
      vi.advanceTimersByTime(1000);
    });

    expect(routerReload).toHaveBeenCalledTimes(1);
    expect(routerReload).toHaveBeenCalledWith({ only: ["users", "summary"] });
  });
});

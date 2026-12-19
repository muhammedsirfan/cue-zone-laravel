import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { createFormMock } from "@/components/x/form/__tests__/test-form";
import type { SavedView, SavedViewState } from "../x-data-table-type";

const formMock = createFormMock();
const router = vi.hoisted(() => ({
  delete: vi.fn(),
  on: () => () => undefined,
  patch: vi.fn(),
}));

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    router,
    useForm: () => formMock,
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});
vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => false }));

const { destroy, update } = await import("@/generated/routes/table-views");
const { viewMatches, XTableViews } = await import("../x-table-views");

const current: SavedViewState = {
  cardFields: null,
  columns: { name: true, type: false },
  filter: { status: ["1", "2"] },
  perPage: 25,
  sort: "-name",
  tab: { trashed: "without" },
};

const MINE: SavedView = {
  mine: true,
  name: "Active cheap",
  shared: false,
  state: {
    filter: { status: ["2", "1"] },
    perPage: 25,
    sort: "-name",
    tab: { trashed: "without" },
  },
  uuid: "view-mine",
};
const THEIRS: SavedView = {
  mine: false,
  name: "Team view",
  shared: true,
  state: { filter: {}, tab: {} },
  uuid: "view-theirs",
};

function renderViews(
  props: Partial<React.ComponentProps<typeof XTableViews>> = {}
) {
  const onApply = vi.fn();
  const result = render(
    <XTableViews
      currentState={current}
      onApply={onApply}
      tableKey="products"
      views={[MINE, THEIRS]}
      {...props}
    />
  );

  return { ...result, onApply };
}

beforeEach(() => {
  vi.clearAllMocks();
  formMock.errors = {};
  formMock.isDirty = false;
});

describe("viewMatches", () => {
  it("ignores key and array order", () => {
    expect(
      viewMatches(
        {
          filter: { a: "1", b: ["y", "x"] },
          sort: "name",
          tab: { t: "1" },
        },
        {
          filter: { a: ["1"], b: ["x", "y"] },
          perPage: 10,
          sort: "name",
          tab: { t: "1" },
        }
      )
    ).toBe(true);
  });

  it("tells a different filter, tab or sort apart", () => {
    const base = { filter: { a: "1" }, perPage: 10, sort: "name", tab: {} };

    expect(viewMatches({ ...base }, { ...base, filter: { a: "2" } })).toBe(
      false
    );
    expect(viewMatches({ ...base }, { ...base, tab: { t: "1" } })).toBe(false);
    expect(viewMatches({ ...base }, { ...base, sort: "-name" })).toBe(false);
    expect(viewMatches({ ...base }, { ...base, sort: null })).toBe(false);
  });

  it("treats a missing key and the empty PHP array as nothing", () => {
    expect(
      viewMatches(
        { filter: [] as never, tab: undefined },
        { filter: {}, perPage: 10, sort: null, tab: {} }
      )
    ).toBe(true);
  });

  it("only compares the page size a view stored", () => {
    const now = { filter: {}, perPage: 50, sort: null, tab: {} };

    expect(viewMatches({ perPage: 25 }, now)).toBe(false);
    expect(viewMatches({ perPage: null }, now)).toBe(true);
  });
});

describe("XTableViews", () => {
  it("is hidden without a views key", () => {
    const { container } = renderViews({ views: undefined });

    expect(container).toBeEmptyDOMElement();
  });

  it("shows a button named Views while no view is active", () => {
    renderViews({ currentState: { ...current, filter: { status: "9" } } });

    expect(screen.getByRole("button", { name: "Views" })).toBeInTheDocument();
  });

  it("names the active view in the trigger while the URL matches it", () => {
    renderViews();

    expect(
      screen.getByRole("button", { name: "View: Active cheap" })
    ).toBeInTheDocument();
  });

  it("lists my views and shared views apart", async () => {
    renderViews({ currentState: { ...current, filter: { status: "9" } } });
    await userEvent.click(screen.getByRole("button", { name: "Views" }));

    const mine = screen.getByRole("group", { name: "My views" });
    const shared = screen.getByRole("group", { name: "Shared views" });

    expect(within(mine).getByText("Active cheap")).toBeInTheDocument();
    expect(within(shared).getByText("Team view")).toBeInTheDocument();
  });

  it("applies a chosen view and closes the list", async () => {
    const { onApply } = renderViews({
      currentState: { ...current, filter: { status: "9" } },
    });
    await userEvent.click(screen.getByRole("button", { name: "Views" }));
    await userEvent.click(screen.getByRole("button", { name: "Team view" }));

    expect(onApply).toHaveBeenCalledWith(THEIRS);
    expect(screen.queryByRole("group", { name: "My views" })).toBeNull();
  });

  it("shows Modified with Update view once the URL drifts from the active view", async () => {
    const { rerender } = renderViews({
      currentState: { ...current, filter: { status: "9" } },
    });
    await userEvent.click(screen.getByRole("button", { name: "Views" }));
    await userEvent.click(screen.getByRole("button", { name: "Active cheap" }));

    rerender(
      <XTableViews
        currentState={{ ...current, perPage: 50 }}
        onApply={vi.fn()}
        tableKey="products"
        views={[MINE, THEIRS]}
      />
    );
    await userEvent.click(
      screen.getByRole("button", { name: "View: Active cheap" })
    );

    expect(screen.getByText("Modified")).toBeInTheDocument();

    await userEvent.click(screen.getByRole("button", { name: "Update view" }));

    expect(router.patch).toHaveBeenCalledWith(
      update("view-mine").url,
      { state: { ...current, perPage: 50 } },
      expect.objectContaining({ preserveScroll: true })
    );
  });

  it("shows no Modified marker while the URL matches", async () => {
    renderViews();
    await userEvent.click(
      screen.getByRole("button", { name: "View: Active cheap" })
    );

    expect(screen.queryByText("Modified")).toBeNull();
  });

  it("offers edit actions on my views only", async () => {
    renderViews({ currentState: { ...current, filter: { status: "9" } } });
    await userEvent.click(screen.getByRole("button", { name: "Views" }));

    expect(
      screen.getByRole("button", { name: "Actions for view Active cheap" })
    ).toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: "Actions for view Team view" })
    ).toBeNull();
  });

  it("shares and unshares a view with one patch", async () => {
    renderViews({ currentState: { ...current, filter: { status: "9" } } });
    await userEvent.click(screen.getByRole("button", { name: "Views" }));
    await userEvent.click(
      screen.getByRole("button", { name: "Actions for view Active cheap" })
    );
    await userEvent.click(
      await screen.findByRole("menuitem", { name: "Share" })
    );

    expect(router.patch).toHaveBeenCalledWith(
      update("view-mine").url,
      { is_shared: true },
      expect.objectContaining({ preserveScroll: true })
    );
  });

  it("asks before deleting a view", async () => {
    renderViews({ currentState: { ...current, filter: { status: "9" } } });
    await userEvent.click(screen.getByRole("button", { name: "Views" }));
    await userEvent.click(
      screen.getByRole("button", { name: "Actions for view Active cheap" })
    );
    await userEvent.click(
      await screen.findByRole("menuitem", { name: "Delete" })
    );

    expect(router.delete).not.toHaveBeenCalled();

    await userEvent.click(screen.getByRole("button", { name: "Delete view" }));

    expect(router.delete).toHaveBeenCalledWith(
      destroy("view-mine").url,
      expect.objectContaining({ preserveScroll: true })
    );
  });

  it("opens the save sheet and posts the current state under the table key", async () => {
    renderViews({ currentState: { ...current, filter: { status: "9" } } });
    await userEvent.click(screen.getByRole("button", { name: "Views" }));
    await userEvent.click(
      screen.getByRole("button", { name: "Save current view…" })
    );

    expect(
      screen.getByRole("dialog", { name: "Save view" })
    ).toBeInTheDocument();

    const transform = formMock.transform.mock.calls.at(-1)?.[0] as (
      data: Record<string, unknown>
    ) => unknown;

    expect(transform({ is_shared: true, name: "Mine" })).toEqual({
      is_shared: true,
      name: "Mine",
      state: { ...current, filter: { status: "9" } },
      table_key: "products",
    });
  });

  it("renames through the same sheet without resending the state", async () => {
    renderViews({ currentState: { ...current, filter: { status: "9" } } });
    await userEvent.click(screen.getByRole("button", { name: "Views" }));
    await userEvent.click(
      screen.getByRole("button", { name: "Actions for view Active cheap" })
    );
    await userEvent.click(
      await screen.findByRole("menuitem", { name: "Rename…" })
    );

    expect(
      screen.getByRole("dialog", { name: "Rename view" })
    ).toBeInTheDocument();
    expect(formMock.setData).toHaveBeenCalledWith({
      is_shared: false,
      name: "Active cheap",
      uuid: "view-mine",
    });

    const transform = formMock.transform.mock.calls.at(-1)?.[0] as (
      data: Record<string, unknown>
    ) => unknown;

    expect(
      transform({ is_shared: false, name: "Renamed", uuid: "view-mine" })
    ).toEqual({
      is_shared: false,
      name: "Renamed",
    });
  });
});

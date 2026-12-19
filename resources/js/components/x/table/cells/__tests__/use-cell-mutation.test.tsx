import { act, renderHook } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";

const outcome = vi.hoisted(() => ({ succeeds: true }));

vi.mock("@inertiajs/react", () => ({
  useHttp: () => ({
    errors: {},
    patch: (
      _url: string,
      options: { onError: () => void; onSuccess: () => void }
    ) => {
      if (outcome.succeeds) {
        options.onSuccess();
      } else {
        options.onError();
      }

      return Promise.resolve();
    },
    processing: false,
    setData: vi.fn(),
  }),
}));
vi.mock("@/lib/toast", () => ({ toast: { error: vi.fn() } }));

const { useCellMutation } = await import("../use-cell-mutation");
const { CellSavedContext } = await import("../use-cell-editable");

function saveWith(succeeds: boolean) {
  outcome.succeeds = succeeds;
  const onCellSaved = vi.fn();
  const wrapper = ({ children }: { children: ReactNode }) => (
    <CellSavedContext.Provider value={onCellSaved}>
      {children}
    </CellSavedContext.Provider>
  );
  const { result } = renderHook(
    () =>
      useCellMutation<boolean>({ field: "status", url: "/cell", value: false }),
    { wrapper }
  );

  return { onCellSaved, result };
}

describe("useCellMutation", () => {
  it("tells the surrounding list once a save succeeds", async () => {
    const { onCellSaved, result } = saveWith(true);

    await act(() => result.current.save(true));

    expect(onCellSaved).toHaveBeenCalledOnce();
    expect(result.current.value).toBe(true);
  });

  it("does not refresh the list when the save fails", async () => {
    const { onCellSaved, result } = saveWith(false);

    await act(() => result.current.save(true));

    expect(onCellSaved).not.toHaveBeenCalled();
    expect(result.current.value).toBe(false);
  });
});

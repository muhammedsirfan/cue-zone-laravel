import { act, render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createFormMock } from "./test-form";

const formMock = createFormMock({ name: "" });
const saveDraft = vi.fn();

vi.mock("@/lib/drafts", () => ({
  discardDraft: vi.fn(),
  saveDraft: (...args: unknown[]) => saveDraft(...args),
}));

vi.mock("../use-x-form", () => ({
  useXForm: () => formMock,
}));

const { XFormAutosave, withoutSecrets } = await import(
  "../components/x-form-autosave"
);

function renderAutosave(children?: ReactNode) {
  return render(
    <>
      <XFormAutosave exclude={["image"]} formKey="products.create" />
      {children}
    </>
  );
}

async function advance(ms: number) {
  await act(async () => {
    await vi.advanceTimersByTimeAsync(ms);
  });
}

beforeEach(() => {
  vi.useFakeTimers();
  saveDraft.mockReset();
  saveDraft.mockResolvedValue("2026-10-03T10:00:00+00:00");
  formMock.data = { name: "" };
  formMock.processing = false;
});

afterEach(() => {
  vi.useRealTimers();
});

describe("XFormAutosave", () => {
  it("saves nothing at mount, however long it waits", async () => {
    renderAutosave();
    await advance(10_000);

    expect(saveDraft).not.toHaveBeenCalled();
  });

  it("saves once after the delay when the data changes", async () => {
    const { rerender } = renderAutosave();
    formMock.data = { name: "Water" };
    rerender(<XFormAutosave exclude={["image"]} formKey="products.create" />);

    await advance(2999);
    expect(saveDraft).not.toHaveBeenCalled();
    await advance(1);

    expect(saveDraft).toHaveBeenCalledTimes(1);
    expect(saveDraft).toHaveBeenCalledWith(
      "products.create",
      { name: "Water" },
      expect.any(AbortSignal)
    );
  });

  it("strips passwords and excluded keys at any depth", async () => {
    const { rerender } = renderAutosave();
    formMock.data = {
      image: "x",
      name: "Water",
      nested: [{ image: "y", ok: 1, Password_confirmation: "s" }],
    };
    rerender(<XFormAutosave exclude={["image"]} formKey="products.create" />);
    await advance(3000);

    expect(saveDraft.mock.calls[0][1]).toEqual({
      name: "Water",
      nested: [{ ok: 1 }],
    });
  });

  it("does not save while the form is processing", async () => {
    const { rerender } = renderAutosave();
    formMock.data = { name: "Water" };
    formMock.processing = true;
    rerender(<XFormAutosave exclude={["image"]} formKey="products.create" />);
    await advance(5000);

    expect(saveDraft).not.toHaveBeenCalled();
  });

  it("cancels a pending save on unmount", async () => {
    const { rerender, unmount } = renderAutosave();
    formMock.data = { name: "Water" };
    rerender(<XFormAutosave exclude={["image"]} formKey="products.create" />);
    unmount();
    await advance(5000);

    expect(saveDraft).not.toHaveBeenCalled();
  });

  it("aborts a save in flight once the form starts processing", async () => {
    saveDraft.mockReturnValue(new Promise(() => undefined));
    const { rerender } = renderAutosave();
    formMock.data = { name: "Water" };
    rerender(<XFormAutosave exclude={["image"]} formKey="products.create" />);
    await advance(3000);
    const signal = saveDraft.mock.calls[0][2] as AbortSignal;
    expect(signal.aborted).toBe(false);

    formMock.processing = true;
    rerender(<XFormAutosave exclude={["image"]} formKey="products.create" />);
    await advance(10_000);

    expect(signal.aborted).toBe(true);
    expect(saveDraft).toHaveBeenCalledTimes(1);
  });

  it("announces saving, then saved", async () => {
    let finish: (value: string) => void = () => undefined;
    saveDraft.mockReturnValue(
      new Promise<string>((resolve) => {
        finish = resolve;
      })
    );
    const { rerender, container } = renderAutosave();
    formMock.data = { name: "Water" };
    rerender(<XFormAutosave exclude={["image"]} formKey="products.create" />);
    await advance(3000);

    expect(screen.getByText("Saving draft…")).toBeInTheDocument();
    expect(container.querySelector('[aria-live="polite"]')).not.toBeNull();

    await act(() => {
      finish("2026-10-03T10:00:00+00:00");
      return Promise.resolve();
    });

    expect(screen.getByText(/^Draft saved/u)).toBeInTheDocument();
  });

  it("says so when a save fails", async () => {
    saveDraft.mockResolvedValue(null);
    const { rerender } = renderAutosave();
    formMock.data = { name: "Water" };
    rerender(<XFormAutosave exclude={["image"]} formKey="products.create" />);
    await advance(3000);

    expect(screen.getByRole("status")).toHaveTextContent("Draft not saved");
  });
});

describe("withoutSecrets", () => {
  it("leaves non-plain values alone", () => {
    const date = new Date();

    expect(withoutSecrets({ at: date }, [])).toEqual({ at: date });
  });
});

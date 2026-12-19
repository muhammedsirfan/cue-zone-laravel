import { act, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createFormMock } from "./test-form";

const formMock = createFormMock({ name: "" });

vi.mock("@/lib/drafts", () => ({
  discardDraft: vi.fn(),
  saveDraft: vi.fn(() => Promise.resolve("2026-10-03T10:00:00+00:00")),
}));

vi.mock("../use-x-form", () => ({
  useXForm: () => formMock,
}));

const { XFormActions } = await import("../x-form-actions");
const { XFormAutosave } = await import("../components/x-form-autosave");
const { defaultXFormLabels } = await import("../use-x-form-labels");

beforeEach(() => {
  vi.useFakeTimers();
  formMock.data = { name: "" };
  formMock.processing = false;
  formMock.isDirty = false;
});

afterEach(() => {
  vi.useRealTimers();
});

describe("XFormActions", () => {
  it("marks the row so the coarse-pointer rule reaches caller-supplied buttons", () => {
    render(
      <XFormActions labels={defaultXFormLabels}>
        <button type="button">Cancel</button>
      </XFormActions>
    );

    const container = screen.getByRole("button", { name: "Cancel" })
      .parentElement as HTMLElement;
    expect(container.dataset.slot).toBe("form-actions");
    expect(container.className).not.toContain("pointer-coarse");
  });

  it("keeps one live region when autosave renders inside, and announces it", async () => {
    const { container, rerender } = render(
      <XFormActions labels={defaultXFormLabels}>
        <XFormAutosave formKey="k" />
      </XFormActions>
    );
    formMock.data = { name: "Water" };
    rerender(
      <XFormActions labels={defaultXFormLabels}>
        <XFormAutosave formKey="k" />
      </XFormActions>
    );
    await act(async () => {
      await vi.advanceTimersByTimeAsync(3000);
    });

    expect(container.querySelectorAll("[role=status]")).toHaveLength(1);
    expect(screen.getByRole("status").textContent).toContain("Draft saved");
  });

  it("reserves the status slot so a status appearing never moves the buttons", () => {
    const { container, rerender } = render(
      <XFormActions labels={defaultXFormLabels} />
    );

    const sizer = () =>
      container.querySelector(
        '[data-slot="form-status"] > [aria-hidden]'
      ) as HTMLElement;
    const before = sizer().outerHTML;

    expect(screen.getByRole("status").className).not.toContain("sr-only");
    for (const text of ["Checking...", "Saved", "Unsaved changes"]) {
      expect(sizer()).toHaveTextContent(text);
    }

    formMock.isDirty = true;
    rerender(<XFormActions labels={defaultXFormLabels} />);

    expect(screen.getByRole("status")).toHaveTextContent("Unsaved changes");
    expect(sizer().outerHTML).toBe(before);
  });

  it("keeps Reset readable as an outline button", () => {
    render(<XFormActions labels={defaultXFormLabels} />);

    const reset = screen.getByRole("button", { name: "Reset" });
    expect(reset.className).toContain("border-border");
    expect(reset.className).toContain("text-foreground");
  });
});

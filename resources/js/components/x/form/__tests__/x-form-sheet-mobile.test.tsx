import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import { resetHistoryBlocker } from "../use-history-blocker";
import { createFormMock } from "./test-form";

const formMock = createFormMock();

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    router: { on: () => () => undefined },
    useForm: () => formMock,
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => true }));

const { XFormSheet, useXFormSheet } = await import("../x-form-sheet");

function Harness() {
  const { sheet, openSheet } = useXFormSheet<{ name: string }>();

  return (
    <>
      <button onClick={() => openSheet()} type="button">
        Open
      </button>
      <XFormSheet action="/users" sheet={sheet} title="Edit User">
        <input aria-label="Name" />
      </XFormSheet>
    </>
  );
}

afterEach(() => {
  resetHistoryBlocker();
});

describe("XFormSheet on a phone", () => {
  it("opens from the bottom", async () => {
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));

    expect(document.querySelector('[data-side="bottom"]')).not.toBeNull();
  });

  it("focuses the sheet itself, not a field that would raise the keyboard", async () => {
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));

    await waitFor(() =>
      expect(document.querySelector('[data-side="bottom"]')).toHaveFocus()
    );
  });

  it("gives the close button a full touch target", async () => {
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));

    expect(screen.getByRole("button", { name: "Close" })).toHaveClass(
      "size-11"
    );
  });
});

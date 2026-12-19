import { fireEvent, render } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { useSubmitShortcut } from "../use-submit-shortcut";

function Probe({
  onSubmit,
  active = true,
}: {
  onSubmit: () => void;
  active?: boolean;
}) {
  useSubmitShortcut(onSubmit, active);
  return null;
}

describe("useSubmitShortcut", () => {
  it("submits on Ctrl+S and Meta+S", async () => {
    const onSubmit = vi.fn();
    render(<Probe onSubmit={onSubmit} />);
    await userEvent.keyboard("{Control>}s{/Control}");
    await userEvent.keyboard("{Meta>}s{/Meta}");
    expect(onSubmit).toHaveBeenCalledTimes(2);
  });

  it("only the most recently activated form submits", async () => {
    const page = vi.fn();
    const sheet = vi.fn();
    render(
      <>
        <Probe onSubmit={page} />
        <Probe onSubmit={sheet} />
      </>
    );
    await userEvent.keyboard("{Control>}s{/Control}");
    expect(sheet).toHaveBeenCalledOnce();
    expect(page).not.toHaveBeenCalled();
  });

  it("hands back to the page form when the sheet deactivates", async () => {
    const page = vi.fn();
    const sheet = vi.fn();
    const { rerender } = render(
      <>
        <Probe onSubmit={page} />
        <Probe active onSubmit={sheet} />
      </>
    );
    rerender(
      <>
        <Probe onSubmit={page} />
        <Probe active={false} onSubmit={sheet} />
      </>
    );
    await userEvent.keyboard("{Control>}s{/Control}");
    expect(page).toHaveBeenCalledOnce();
  });

  it("ignores plain s and Ctrl+Shift+S", async () => {
    const onSubmit = vi.fn();
    render(<Probe onSubmit={onSubmit} />);
    await userEvent.keyboard("s{Control>}{Shift>}s{/Shift}{/Control}");
    expect(onSubmit).not.toHaveBeenCalled();
  });

  it("ignores key repeat and IME composition", () => {
    const onSubmit = vi.fn();
    render(<Probe onSubmit={onSubmit} />);
    fireEvent.keyDown(document, { ctrlKey: true, key: "s", repeat: true });
    fireEvent.keyDown(document, { ctrlKey: true, isComposing: true, key: "s" });
    expect(onSubmit).not.toHaveBeenCalled();
    fireEvent.keyDown(document, { ctrlKey: true, key: "s" });
    expect(onSubmit).toHaveBeenCalledOnce();
  });
});

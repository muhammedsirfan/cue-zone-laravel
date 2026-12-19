import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { useState } from "react";
import { describe, expect, it, vi } from "vitest";
import { XInputBox } from "../x-input-box";

/** Mirrors how a form binds the control: value in, committed value out. */
function NumberField({
  onCommit,
}: {
  onCommit: (value: number | null) => void;
}) {
  const [value, setValue] = useState<number | null>(null);

  return (
    <XInputBox<number | null>
      id="litres"
      label="Litres"
      onChange={(next) => {
        setValue(next);
        onCommit(next);
      }}
      type="number"
      value={value}
    />
  );
}

describe("XInputBox number handling", () => {
  it("lets a decimal be typed in full", async () => {
    const user = userEvent.setup();
    const onCommit = vi.fn();
    render(<NumberField onCommit={onCommit} />);

    const input = screen.getByLabelText(/litres/iu);
    await user.type(input, "1.5");

    // The in-progress "1." stays visible instead of collapsing back to "1".
    expect(input).toHaveValue("1.5");
    expect(onCommit).toHaveBeenLastCalledWith(1.5);
  });

  it("lets a negative number be typed and never commits NaN", async () => {
    const user = userEvent.setup();
    const onCommit = vi.fn();
    render(<NumberField onCommit={onCommit} />);

    const input = screen.getByLabelText(/litres/iu);
    await user.type(input, "-");

    expect(input).toHaveValue("-");
    expect(onCommit).not.toHaveBeenCalled();

    await user.type(input, "12");

    expect(input).toHaveValue("-12");
    expect(onCommit).toHaveBeenLastCalledWith(-12);
  });

  it("commits null for an emptied field", async () => {
    const user = userEvent.setup();
    const onCommit = vi.fn();
    render(<NumberField onCommit={onCommit} />);

    const input = screen.getByLabelText(/litres/iu);
    await user.type(input, "5");
    await user.clear(input);

    expect(onCommit).toHaveBeenLastCalledWith(null);
  });

  it("snaps the display back to the committed value on blur", async () => {
    const user = userEvent.setup();
    render(<NumberField onCommit={vi.fn()} />);

    const input = screen.getByLabelText(/litres/iu);
    await user.type(input, "7.");
    expect(input).toHaveValue("7.");

    await user.tab();
    expect(input).toHaveValue("7");
  });

  it("describes the input by its error for assistive technology", () => {
    render(
      <XInputBox
        error="Litres is required."
        id="litres"
        label="Litres"
        onChange={vi.fn()}
        required
        value=""
      />
    );

    const input = screen.getByLabelText(/litres/iu);

    expect(input).toHaveAttribute("aria-invalid", "true");
    expect(input).toHaveAttribute("aria-required", "true");
    expect(input).toHaveAccessibleDescription("Litres is required.");
  });
});

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { useState } from "react";
import { describe, expect, it, vi } from "vitest";
import { XMoney } from "../x-money";

/** Mirrors how a form binds the control: value in, committed value out. */
function MoneyField({
  initial = null,
  locale,
  onCommit,
  precision,
}: {
  initial?: number | null;
  locale?: string;
  onCommit: (value: number | null) => void;
  precision?: number;
}) {
  const [value, setValue] = useState<number | null>(initial);

  return (
    <XMoney
      id="amount"
      label="Amount"
      locale={locale}
      onChange={(next) => {
        setValue(next);
        onCommit(next);
      }}
      precision={precision}
      value={value}
    />
  );
}

describe("XMoney locale parsing", () => {
  it("edits an existing de-DE value without inflating it", async () => {
    const user = userEvent.setup();
    const onCommit = vi.fn();
    render(<MoneyField initial={19.99} locale="de-DE" onCommit={onCommit} />);

    const input = screen.getByLabelText(/amount/iu);
    await user.click(input);
    await user.type(input, "{backspace}8");

    expect(onCommit).toHaveBeenLastCalledWith(19.98);
  });

  it("reads a comma decimal in de-DE as cents, not thousands", async () => {
    const user = userEvent.setup();
    const onCommit = vi.fn();
    render(<MoneyField locale="de-DE" onCommit={onCommit} />);

    await user.type(screen.getByLabelText(/amount/iu), "19,99");

    expect(onCommit).toHaveBeenLastCalledWith(19.99);
  });

  it("strips en-US grouping while keeping the decimal point", async () => {
    const user = userEvent.setup();
    const onCommit = vi.fn();
    render(<MoneyField locale="en-US" onCommit={onCommit} />);

    await user.type(screen.getByLabelText(/amount/iu), "1,234.5");

    expect(onCommit).toHaveBeenLastCalledWith(1234.5);
  });

  it("rounds a commit to the field's precision", async () => {
    const user = userEvent.setup();
    const onCommit = vi.fn();
    render(<MoneyField locale="en-US" onCommit={onCommit} precision={2} />);

    await user.type(screen.getByLabelText(/amount/iu), "5.678");

    expect(onCommit).toHaveBeenLastCalledWith(5.68);
  });

  it("commits null for an emptied field", async () => {
    const user = userEvent.setup();
    const onCommit = vi.fn();
    render(<MoneyField locale="de-DE" onCommit={onCommit} />);

    await user.type(screen.getByLabelText(/amount/iu), "7");
    await user.clear(screen.getByLabelText(/amount/iu));

    expect(onCommit).toHaveBeenLastCalledWith(null);
  });
});

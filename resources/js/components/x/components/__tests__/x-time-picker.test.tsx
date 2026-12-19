import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import type { ComponentProps } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { XTimePicker } from "../x-time-picker";

/** The trigger needs an id for its label to be associated with it. */
function renderPicker(props: Partial<ComponentProps<typeof XTimePicker>> = {}) {
  const onChange = vi.fn();

  render(
    <XTimePicker
      id="send_at"
      label="Send at"
      onChange={onChange}
      value={undefined}
      {...props}
    />
  );

  return onChange;
}

function openPicker() {
  return userEvent.click(screen.getByLabelText(/send at/iu));
}

describe("XTimePicker Now button", () => {
  beforeEach(() => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("sets the current local time", async () => {
    vi.setSystemTime(new Date(2026, 8, 7, 14, 30));
    const onChange = renderPicker();

    await openPicker();
    await userEvent.click(screen.getByRole("button", { name: "Now" }));

    expect(onChange).toHaveBeenCalledWith("14:30");
  });

  it("snaps to the nearest step, so the minute select can show it", async () => {
    // 14:33 is not on the 5-minute grid the minute select offers.
    vi.setSystemTime(new Date(2026, 8, 7, 14, 33));
    const onChange = renderPicker();

    await openPicker();
    await userEvent.click(screen.getByRole("button", { name: "Now" }));

    expect(onChange).toHaveBeenCalledWith("14:35");
  });

  it("honours a custom minute step", async () => {
    vi.setSystemTime(new Date(2026, 8, 7, 14, 20));
    const onChange = renderPicker({ minuteStep: 15 });

    await openPicker();
    await userEvent.click(screen.getByRole("button", { name: "Now" }));

    expect(onChange).toHaveBeenCalledWith("14:15");
  });

  it("wraps past midnight rather than producing hour 24", async () => {
    // 23:58 rounds up to 24:00, which is not a valid hour.
    vi.setSystemTime(new Date(2026, 8, 7, 23, 58));
    const onChange = renderPicker();

    await openPicker();
    await userEvent.click(screen.getByRole("button", { name: "Now" }));

    expect(onChange).toHaveBeenCalledWith("00:00");
  });

  it("is offered even when a caller hides the presets", async () => {
    vi.setSystemTime(new Date(2026, 8, 7, 9, 0));
    renderPicker({ presets: [] });

    await openPicker();

    expect(screen.getByRole("button", { name: "Now" })).toBeInTheDocument();
  });
});

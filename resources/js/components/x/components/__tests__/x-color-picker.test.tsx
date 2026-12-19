import { act, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { useState } from "react";
import { describe, expect, it, vi } from "vitest";
import { TestForm } from "@/components/x/form/__tests__/test-harness";
import { useXForm } from "@/components/x/form/use-x-form";
import { XColorPicker } from "../x-color-picker";

const HEX6 = /^#[0-9a-f]{6}$/u;
const HEX8 = /^#[0-9a-f]{8}$/u;

function Host({
  alpha,
  initial = "#3b82f6",
  onEmit,
}: {
  alpha?: boolean;
  initial?: string;
  onEmit?: (value: string) => void;
}) {
  const [value, setValue] = useState<string | null>(initial);

  return (
    <XColorPicker
      alpha={alpha}
      id="brand"
      label="Brand"
      onChange={(next) => {
        onEmit?.(next);
        setValue(next);
      }}
      value={value}
    />
  );
}

/**
 * Focus a slider thumb and nudge it, which is what makes the picker emit.
 * Direction matters: opacity starts at 100, so ArrowRight there is a no-op.
 */
async function nudgeSlider(index: number, key = "{ArrowRight}") {
  const thumb = screen.getAllByRole("slider")[index];
  thumb.focus();
  await userEvent.keyboard(key);
}

describe("XColorPicker", () => {
  it("emits a well-formed hex and settles rather than oscillating", async () => {
    // The vendored picker holds state as HSL and re-emits whenever the
    // controlled value is applied, so hex -> hsl -> rgb -> hex drift would
    // bounce the value between two representations indefinitely.
    const onEmit = vi.fn();
    render(<Host onEmit={onEmit} />);

    await userEvent.click(screen.getByLabelText("Brand colour picker"));
    await nudgeSlider(0);

    expect(onEmit).toHaveBeenCalled();
    for (const [emitted] of onEmit.mock.calls) {
      expect(emitted).toMatch(HEX6);
    }

    // Settled: a handful of emissions for one nudge, not an unbounded loop.
    const afterNudge = onEmit.mock.calls.length;
    expect(afterNudge).toBeLessThan(10);
    await new Promise((resolve) => setTimeout(resolve, 250));
    expect(onEmit.mock.calls.length).toBe(afterNudge);
  });

  it("widens the stored value to 8 digits only when alpha is enabled", async () => {
    const withoutAlpha = vi.fn();
    const { unmount } = render(<Host onEmit={withoutAlpha} />);
    await userEvent.click(screen.getByLabelText("Brand colour picker"));
    // Hue only: no opacity slider is offered.
    expect(screen.getAllByRole("slider")).toHaveLength(1);
    await nudgeSlider(0);
    for (const [emitted] of withoutAlpha.mock.calls) {
      expect(emitted).toMatch(HEX6);
    }
    unmount();

    const withAlpha = vi.fn();
    render(<Host alpha onEmit={withAlpha} />);
    await userEvent.click(screen.getByLabelText("Brand colour picker"));
    // Hue plus opacity.
    expect(screen.getAllByRole("slider")).toHaveLength(2);
    await nudgeSlider(1, "{ArrowLeft}");
    expect(withAlpha).toHaveBeenCalled();
    for (const [emitted] of withAlpha.mock.calls) {
      expect(emitted).toMatch(HEX8);
    }
  });

  it("does not run away when the field re-renders with the picker open", async () => {
    // The vendor root lists `onChange` in its emit effect's dependencies, and
    // the adapter builds a fresh handler on every render. Every field
    // re-renders on every keystroke, so with the picker open that effect is
    // re-fired constantly: unguarded it emits, sets state, re-renders, and
    // never settles. The popover must be open — the root is not mounted until
    // then, which is why closed-popover variants of this test prove nothing.
    let bump: () => void = () => undefined;

    function Bumper() {
      const form = useXForm();
      bump = () =>
        act(() => {
          form.setData((data: Record<string, unknown>) => ({
            ...data,
            name: `${String(data.name ?? "")}x`,
          }));
        });
      return null;
    }

    const onEmit = vi.fn();

    render(
      <TestForm initialData={{ colour: "#3b82f6", name: "" }}>
        <Bumper />
        <Host onEmit={onEmit} />
      </TestForm>
    );

    await userEvent.click(screen.getByLabelText("Brand colour picker"));
    expect(screen.getAllByRole("slider")).toHaveLength(1);

    const baseline = onEmit.mock.calls.length;
    bump();
    bump();
    bump();
    await new Promise((resolve) => setTimeout(resolve, 250));

    // A re-render must not turn into a stream of self-sustaining emissions.
    expect(onEmit.mock.calls.length - baseline).toBeLessThan(5);
    expect(screen.getByDisplayValue("#3b82f6")).toBeInTheDocument();
  });
});

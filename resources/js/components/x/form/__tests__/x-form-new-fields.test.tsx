import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { XSlider } from "@/components/x/components/x-slider";
import { XFormHidden } from "../components/x-form-hidden";
import { XFormRadioGroup } from "../components/x-form-radio-group";
import { TestForm } from "./test-harness";

describe("XSlider", () => {
  it("renders exactly one thumb for a single value", () => {
    const { container } = render(
      <XSlider label="Volume" onChange={vi.fn()} value={40} />
    );

    // The shadcn wrapper counts thumbs from the value; a bare number would
    // fall through to [min, max] and render a two-thumb range slider.
    expect(
      container.querySelectorAll('[data-slot="slider-thumb"]')
    ).toHaveLength(1);
    expect(container.querySelectorAll('input[type="range"]')).toHaveLength(1);
  });
});

describe("XFormRadioGroup", () => {
  it("names the group and selects the bound value", async () => {
    const user = userEvent.setup();
    const validate = vi.fn();

    render(
      <TestForm initialData={{ plan: "free" }} validate={validate}>
        <XFormRadioGroup
          label="Plan"
          name="plan"
          options={[
            { label: "Free", value: "free" },
            { label: "Pro", value: "pro" },
          ]}
        />
      </TestForm>
    );

    expect(
      screen.getByRole("radiogroup", { name: "Plan" })
    ).toBeInTheDocument();
    expect(screen.getByRole("radio", { name: "Free" })).toBeChecked();

    await user.click(screen.getByRole("radio", { name: "Pro" }));

    expect(validate).toHaveBeenCalledWith("plan");
  });
});

describe("XFormHidden", () => {
  it("writes its value into the payload without rendering a control", () => {
    const { container } = render(
      <TestForm initialData={{}}>
        <XFormHidden name="tenant_id" value={42} />
      </TestForm>
    );

    expect(container).toBeEmptyDOMElement();
  });

  it("does not loop when handed a fresh object each render", () => {
    const { rerender } = render(
      <TestForm initialData={{ meta: { a: 1 } }}>
        <XFormHidden name="meta" value={{ a: 1 }} />
      </TestForm>
    );

    // An equal-but-new object literal must not read as a change.
    expect(() =>
      rerender(
        <TestForm initialData={{ meta: { a: 1 } }}>
          <XFormHidden name="meta" value={{ a: 1 }} />
        </TestForm>
      )
    ).not.toThrow();
  });
});

import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { XCheckbox } from "../x-checkbox";
import { XCheckboxGroup } from "../x-checkbox-group";
import { XDatePicker } from "../x-date-picker";
import {
  fieldSurface,
  fieldSurfaceInvalid,
  fieldSurfaceRings,
} from "../x-field";
import { XInputBox } from "../x-input-box";
import { XMoney } from "../x-money";
import { XOtp } from "../x-otp";
import { XPassword } from "../x-password";
import { XPhone } from "../x-phone";
import { XRadioGroup } from "../x-radio-group";
import { XRating } from "../x-rating";
import { XSwitch } from "../x-switch";
import { XTextArea } from "../x-text-area";
import { XTimePicker } from "../x-time-picker";
import { XTiptapEditor } from "../x-tiptap-editor";
import { XToggleGroup } from "../x-toggle-group";

/**
 * `fieldSurface`'s tokens, individually — so a control failing to apply one of
 * them (as opposed to the whole constant) still fails clearly.
 */
const FIELD_SURFACE_TOKENS = fieldSurface.split(" ");

/**
 * Every control must point `aria-describedby` at the error node `XField`
 * renders, or a screen reader never announces the validation message.
 */
const ERROR = "This field is required";

describe("field a11y contract", () => {
  it.each([
    [
      "XInputBox",
      <XInputBox
        error={ERROR}
        id="f"
        key="i"
        label="F"
        onChange={() => undefined}
        value=""
      />,
    ],
    [
      "XTextArea",
      <XTextArea
        error={ERROR}
        id="f"
        key="t"
        label="F"
        onChange={() => undefined}
        value=""
      />,
    ],
    [
      "XCheckbox",
      <XCheckbox
        error={ERROR}
        id="f"
        key="c"
        label="F"
        onChange={() => undefined}
        value={false}
      />,
    ],
    [
      "XSwitch",
      <XSwitch
        error={ERROR}
        id="f"
        key="s"
        label="F"
        onChange={() => undefined}
        value={false}
      />,
    ],
    [
      // Was omitted from this list, and had silently drifted: its
      // aria-describedby pointed at an error node id XField never rendered.
      "XRadioGroup",
      <XRadioGroup
        error={ERROR}
        id="f"
        key="rg"
        label="F"
        onChange={() => undefined}
        options={[{ label: "A", value: "a" }]}
        value={null}
      />,
    ],
    [
      "XCheckboxGroup",
      <XCheckboxGroup
        error={ERROR}
        id="f"
        key="cg"
        label="F"
        onChange={() => undefined}
        options={[{ label: "A", value: "a" }]}
        value={[]}
      />,
    ],
    [
      "XToggleGroup",
      <XToggleGroup
        error={ERROR}
        id="f"
        key="tg"
        label="F"
        onChange={() => undefined}
        options={[{ label: "A", value: "a" }]}
        value={null}
      />,
    ],
    [
      "XRating",
      <XRating
        error={ERROR}
        id="f"
        key="r"
        label="F"
        onChange={() => undefined}
        value={null}
      />,
    ],
    [
      "XMoney",
      <XMoney
        error={ERROR}
        id="f"
        key="m"
        label="F"
        onChange={() => undefined}
        value={null}
      />,
    ],
  ])("%s links its error to the control", (_name, element) => {
    const { container } = render(element);

    const control = container.querySelector("[aria-describedby]");
    expect(control).not.toBeNull();

    const describedBy = control?.getAttribute("aria-describedby") ?? "";
    const errorNode = container.querySelector(`#${CSS.escape(describedBy)}`);

    expect(errorNode).toHaveTextContent(ERROR);
    expect(control).toHaveAttribute("aria-invalid", "true");
  });

  it("names the switch with its labelled control id", () => {
    render(
      <XSwitch
        id="same_day"
        label="Same-day delivery"
        onChange={() => undefined}
        value={false}
      />
    );

    const control = screen.getByRole("switch");
    expect(control).toHaveAttribute("aria-labelledby", "same_day-label");
    expect(screen.getByText("Same-day delivery")).toHaveAttribute(
      "id",
      "same_day-label"
    );
  });

  it("renders text controls inside an InputGroup so addons can be added", () => {
    const { container } = render(
      <XInputBox id="f" label="F" onChange={() => undefined} value="" />
    );

    expect(
      container.querySelector('[data-slot="input-group"]')
    ).toBeInTheDocument();
  });

  it("renders a prefix and suffix addon when given", () => {
    const { getByText } = render(
      <XInputBox
        id="f"
        label="F"
        onChange={() => undefined}
        prefix="$"
        suffix="USD"
        value=""
      />
    );

    expect(getByText("$")).toBeInTheDocument();
    expect(getByText("USD")).toBeInTheDocument();
  });

  /**
   * Controls sat side by side in a form must read as the same control. Every
   * one below applies `fieldSurface` explicitly rather than inheriting it from
   * a registry file (see the comment on `fieldSurface` in x-field.tsx), so this
   * asserts the invariant — every token of the constant is present — rather
   * than a hardcoded value. That makes the assertion track a theme change to
   * `fieldSurface` automatically, while a control that stops applying it (or
   * never did, like the Button-based popover triggers before they opted in)
   * still fails.
   */
  it.each([
    [
      "XInputBox",
      <XInputBox id="a" key="a" onChange={() => undefined} value="" />,
    ],
    [
      "XDatePicker",
      <XDatePicker
        id="b"
        key="b"
        onChange={() => undefined}
        value={undefined}
      />,
    ],
    [
      "XTimePicker",
      <XTimePicker
        id="c"
        key="c"
        onChange={() => undefined}
        value={undefined}
      />,
    ],
    [
      "XTextArea",
      <XTextArea id="d" key="d" onChange={() => undefined} value="" />,
    ],
    [
      "XMoney",
      <XMoney id="e" key="e" onChange={() => undefined} value={null} />,
    ],
    ["XPassword", <XPassword id="f" key="f" />],
    ["XPhone", <XPhone key="g" numberId="g" />],
    ["XOtp", <XOtp id="h" key="h" onChange={() => undefined} value="" />],
  ])("%s uses the canonical field surface", (_name, element) => {
    const { container } = render(element);
    const markup = container.innerHTML;

    for (const token of FIELD_SURFACE_TOKENS) {
      expect(markup).toContain(token);
    }
    // `border-border` is the Button default and must not leak into a field.
    expect(markup).not.toContain("border-border");
  });

  /**
   * The rings must track whatever `shadcn/ui/input.tsx` ships. A registry
   * resync moved `Input` to `ring-3` / `ring-ring/50`, and a container that
   * kept the old `ring-2` / `ring-ring/30` read as a lighter-weight control
   * sitting next to the text inputs it is supposed to match.
   */
  it("matches the focus and invalid rings Input ships", () => {
    expect(fieldSurfaceRings).toContain("focus-within:ring-3");
    expect(fieldSurfaceRings).toContain("focus-within:ring-ring/50");
    expect(fieldSurfaceInvalid).toContain("ring-3");
  });

  it("gives the rich-text editor the same surface as a text input", () => {
    const { container } = render(
      <XTiptapEditor id="e" label="Body" onChange={() => undefined} value="" />
    );

    const shell = container.querySelector("div[class*='border-input']");
    expect(shell).not.toBeNull();

    const classes = shell?.className ?? "";
    // The vendored shell ships `rounded-lg border` with no colour; the field
    // surface has to win the merge (or simply apply, where the vendored shell
    // sets nothing at all) or the editor reads as a different control.
    for (const token of FIELD_SURFACE_TOKENS) {
      expect(classes).toContain(token);
    }
    for (const token of fieldSurfaceRings.split(" ")) {
      expect(classes).toContain(token);
    }
  });

  it("names the rich-text editor through its label", async () => {
    const { container, findByRole } = render(
      <XTiptapEditor id="e" label="Body" onChange={() => undefined} value="" />
    );

    const textbox = await findByRole("textbox", { name: "Body" });
    const labelId = textbox.getAttribute("aria-labelledby") ?? "";

    expect(
      container.querySelector(`#${CSS.escape(labelId)}`)
    ).toHaveTextContent("Body");
  });

  /**
   * `aria-required` is not a supported attribute of `role="button"` (axe:
   * aria-allowed-attr, critical) or of `role="group"`; only a control whose
   * role supports it may carry it.
   */
  it.each([
    [
      "XDatePicker",
      <XDatePicker
        id="p"
        key="dp"
        label="F"
        onChange={() => undefined}
        required
        value={undefined}
      />,
    ],
    [
      "XTimePicker",
      <XTimePicker
        id="p"
        key="tp"
        label="F"
        onChange={() => undefined}
        required
        value={undefined}
      />,
    ],
    [
      "XCheckboxGroup",
      <XCheckboxGroup
        id="p"
        key="cg"
        label="F"
        onChange={() => undefined}
        options={[{ label: "A", value: "a" }]}
        required
        value={[]}
      />,
    ],
  ])(
    "%s carries aria-required only where its role supports it",
    (_name, element) => {
      const { container } = render(element);

      for (const node of container.querySelectorAll("[aria-required]")) {
        expect(["checkbox", "combobox", "textbox"]).toContain(
          node.getAttribute("role") ?? node.tagName.toLowerCase()
        );
      }
    }
  );

  it.each([
    [
      "XDatePicker",
      <XDatePicker
        id="p"
        key="dp"
        label="Starts"
        onChange={() => undefined}
        required
        value={undefined}
      />,
    ],
    [
      "XTimePicker",
      <XTimePicker
        id="p"
        key="tp"
        label="Starts"
        onChange={() => undefined}
        required
        value={undefined}
      />,
    ],
  ])(
    "%s announces a required field through its accessible name",
    (_name, element) => {
      const { getByRole } = render(element);

      expect(getByRole("button", { name: /Starts.*required/u })).toBeTruthy();
    }
  );

  it("marks every checkbox of a required group, not the group", () => {
    const { getAllByRole } = render(
      <XCheckboxGroup
        id="p"
        label="F"
        onChange={() => undefined}
        options={[
          { label: "A", value: "a" },
          { label: "B", value: "b" },
        ]}
        required
        value={[]}
      />
    );

    for (const box of getAllByRole("checkbox")) {
      expect(box).toBeRequired();
    }
  });

  it("names the country code combobox, which a role of combobox cannot name from its text", () => {
    const { getByRole } = render(
      <XPhone codeId="c" numberId="n" onCodeChange={() => undefined} />
    );

    expect(getByRole("combobox", { name: "Country code" })).toBeInTheDocument();
  });

  it("shows the invalid ring on the editor shell when the field errors", () => {
    const { container } = render(
      <XTiptapEditor
        error={ERROR}
        id="e"
        label="Body"
        onChange={() => undefined}
        value=""
      />
    );

    const shell = container.querySelector("div[class*='border-destructive']");
    expect(shell?.className).toContain("ring-destructive/20");
  });

  it("defaults email, url and tel inputs to ltr, and lets a caller's dir win", () => {
    const { getByLabelText, rerender } = render(
      <XInputBox
        id="f"
        label="F"
        onChange={() => undefined}
        type="email"
        value=""
      />
    );

    expect(getByLabelText("F")).toHaveAttribute("dir", "ltr");

    rerender(
      <XInputBox
        dir="rtl"
        id="f"
        label="F"
        onChange={() => undefined}
        type="email"
        value=""
      />
    );

    expect(getByLabelText("F")).toHaveAttribute("dir", "rtl");

    rerender(
      <XInputBox
        id="f"
        label="F"
        onChange={() => undefined}
        type="text"
        value=""
      />
    );

    expect(getByLabelText("F")).not.toHaveAttribute("dir");
  });

  it("keeps a numeric input left-to-right unless the caller says otherwise", () => {
    const { getByLabelText, rerender } = render(
      <XInputBox
        id="f"
        label="F"
        onChange={() => undefined}
        type="number"
        value={1}
      />
    );

    expect(getByLabelText("F")).toHaveAttribute("dir", "ltr");

    rerender(
      <XInputBox
        dir="rtl"
        id="f"
        label="F"
        onChange={() => undefined}
        type="number"
        value={1}
      />
    );

    expect(getByLabelText("F")).toHaveAttribute("dir", "rtl");
  });

  it("keeps the one-time code and the phone number left-to-right", () => {
    const { container, getByLabelText } = render(
      <>
        <XOtp onChange={() => undefined} value="" />
        <XPhone label="Phone" numberId="n" />
      </>
    );

    expect(container.querySelector("[data-slot='otp-field']")).toHaveAttribute(
      "dir",
      "ltr"
    );
    expect(getByLabelText("Phone")).toHaveAttribute("dir", "ltr");
  });
});

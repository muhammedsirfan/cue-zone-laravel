import { render, screen } from "@testing-library/react";
import { expect, it } from "vitest";
import { XPhoneText } from "../x-phone-text";

it("always reads left to right, masked numbers included", () => {
  render(<XPhoneText>+973••••••56</XPhoneText>);

  expect(screen.getByText("+973••••••56")).toHaveAttribute("dir", "ltr");
});

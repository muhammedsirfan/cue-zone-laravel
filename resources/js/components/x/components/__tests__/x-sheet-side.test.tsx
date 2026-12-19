import { render, screen, waitFor } from "@testing-library/react";
import { createRef } from "react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { DirectionProvider } from "@/components/shadcn/ui/direction";
import { Sheet } from "@/components/shadcn/ui/sheet";
import { XSheetContent } from "../x-sheet";

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});

beforeEach(() => {
  vi.stubGlobal("innerWidth", 900);
  vi.stubGlobal(
    "matchMedia",
    vi.fn(() => ({
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    }))
  );
});

afterEach(() => {
  vi.unstubAllGlobals();
});

it("opens from the right at 900px, above the sheet's own 768px breakpoint", () => {
  render(
    <Sheet open>
      <XSheetContent>
        <p>Body</p>
      </XSheetContent>
    </Sheet>
  );

  expect(screen.getByText("Body").closest("[data-side]")).toHaveAttribute(
    "data-side",
    "right"
  );
});

it("hands the popup to a caller ref while mobile focus still lands on it", async () => {
  vi.stubGlobal("innerWidth", 400);
  const ref = createRef<HTMLDivElement>();

  render(
    <Sheet open>
      <XSheetContent ref={ref}>
        <input aria-label="Name" />
      </XSheetContent>
    </Sheet>
  );

  const popup = screen.getByLabelText("Name").closest("[data-side]");

  expect(ref.current).toBe(popup);
  await waitFor(() => expect(document.activeElement).toBe(popup));
});

it("opens from the left under rtl, with the width and close button at the inline end", () => {
  render(
    <DirectionProvider direction="rtl">
      <Sheet open>
        <XSheetContent size="lg">
          <p>Body</p>
        </XSheetContent>
      </Sheet>
    </DirectionProvider>
  );

  const popup = screen.getByText("Body").closest("[data-side]");

  expect(popup).toHaveAttribute("data-side", "left");
  expect(popup).toHaveClass(
    "data-[side=left]:sm:max-w-3xl",
    "data-[side=left]:w-full"
  );
  expect(screen.getByRole("button", { name: "Close" })).toHaveClass("end-3");
});

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import { Toaster } from "@/components/shadcn/ui/toast";
import { toast } from "@/lib/toast";
import type { FlashToast } from "@/types/ui";

const handlers = new Map<string, (event: unknown) => void>();
const visit = vi.fn();

vi.mock("@inertiajs/react", () => ({
  router: {
    on: (event: string, handler: (e: unknown) => void) => {
      handlers.set(event, handler);
      return () => handlers.delete(event);
    },
    visit: (...args: unknown[]) => visit(...args),
  },
}));

const { useFlashToast } = await import("../use-flash-toast");

function Harness() {
  useFlashToast();
  return null;
}

/** Replays what Inertia emits when Laravel's `Toast::success(...)` flashes. */
function emitFlash(payload: FlashToast | undefined) {
  handlers.get("flash")?.({ detail: { flash: { toast: payload } } });
}

afterEach(() => {
  toast.dismiss();
  handlers.clear();
  visit.mockClear();
});

describe("useFlashToast", () => {
  it.each<FlashToast["type"]>(["success", "info", "warning", "error"])(
    "surfaces a %s flash from the backend",
    async (type) => {
      render(
        <>
          <Toaster />
          <Harness />
        </>
      );

      emitFlash({ message: `${type} from Laravel`, type });

      expect(
        await screen.findByText(`${type} from Laravel`)
      ).toBeInTheDocument();
    }
  );

  it("navigates to a flashed action's url when it is clicked", async () => {
    const user = userEvent.setup();
    render(
      <>
        <Toaster />
        <Harness />
      </>
    );

    emitFlash({
      action: { label: "View products", url: "/dashboard/products" },
      message: "Product deleted.",
      type: "success",
    });

    await user.click(
      await screen.findByRole("button", { name: "View products" })
    );

    expect(visit).toHaveBeenCalledWith("/dashboard/products");
  });

  it("visits a flashed action with the method it names", async () => {
    const user = userEvent.setup();
    render(
      <>
        <Toaster />
        <Harness />
      </>
    );

    emitFlash({
      action: {
        data: { ids: ["a", "b"] },
        label: "Undo",
        method: "patch",
        url: "/admin/products/bulk-restore",
      },
      message: "2 products deleted.",
      type: "success",
    });

    await user.click(await screen.findByRole("button", { name: "Undo" }));

    expect(visit).toHaveBeenCalledWith("/admin/products/bulk-restore", {
      data: { ids: ["a", "b"] },
      method: "patch",
      preserveScroll: true,
    });
  });

  it("ignores a flash payload with no toast", async () => {
    render(
      <>
        <Toaster />
        <Harness />
      </>
    );

    emitFlash(undefined);

    // Nothing to await, so give the manager a tick to have done nothing.
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(document.querySelector('[data-slot="toast-title"]')).toBeNull();
  });
});

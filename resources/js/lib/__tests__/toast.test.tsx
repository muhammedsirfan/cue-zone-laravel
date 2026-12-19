import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import { toast as manager, Toaster } from "@/components/shadcn/ui/toast";
import { toast } from "../toast";

/**
 * The manager lives at module scope, so a mounted `<Toaster />` is all the
 * surface a test needs.
 */
function renderToaster() {
  return render(<Toaster />);
}

/** `undefined` means no explicit timeout, so the provider default applies. */
function toastTimeout(id: string): number | undefined {
  let timeout: number | undefined;

  // The updater form is the only read path the manager exposes.
  manager.update(id, ({ timeout: stored }) => {
    timeout = stored;
    return {};
  });

  return timeout;
}

// `cleanup()` does not clear the module-scope manager, so queued toasts leak.
afterEach(() => {
  toast.dismiss();
});

describe("toast wrapper", () => {
  it("renders a toast raised from outside React", async () => {
    renderToaster();

    toast.success("Profile updated.");

    expect(await screen.findByText("Profile updated.")).toBeInTheDocument();
  });

  it("maps every FlashToast type the backend can send", async () => {
    renderToaster();

    // The exact union in types/ui.ts, which App\Helpers\Toast produces.
    for (const type of ["success", "info", "warning", "error"] as const) {
      toast[type](`${type} message`);
    }

    for (const type of ["success", "info", "warning", "error"]) {
      expect(await screen.findByText(`${type} message`)).toBeInTheDocument();
    }
  });

  it("collapses repeats sharing an id into a single toast", async () => {
    renderToaster();

    toast.error("Connection lost.", { id: "network" });
    toast.error("Connection lost.", { id: "network" });
    toast.error("Connection lost.", { id: "network" });

    await waitFor(() =>
      expect(screen.getAllByText("Connection lost.")).toHaveLength(1)
    );
  });

  it("renders a description alongside the message", async () => {
    renderToaster();

    toast.error("Upload failed", { description: "The file was too large." });

    expect(await screen.findByText("Upload failed")).toBeInTheDocument();
    expect(screen.getByText("The file was too large.")).toBeInTheDocument();
  });

  it("dismisses a toast by id", async () => {
    renderToaster();

    const id = toast.info("Backup started.");
    expect(await screen.findByText("Backup started.")).toBeInTheDocument();

    toast.dismiss(id);

    await waitFor(() =>
      expect(screen.queryByText("Backup started.")).not.toBeInTheDocument()
    );
  });

  it("closes a toast from its close button", async () => {
    const user = userEvent.setup();
    renderToaster();

    toast.success("Saved.");
    expect(await screen.findByText("Saved.")).toBeInTheDocument();

    await user.click(screen.getByLabelText("Close toast"));

    await waitFor(() =>
      expect(screen.queryByText("Saved.")).not.toBeInTheDocument()
    );
  });

  describe("action", () => {
    it("renders an action button and runs its handler", async () => {
      const user = userEvent.setup();
      renderToaster();

      const undo = vi.fn();
      toast.success("Product deleted.", {
        action: { label: "Undo", onClick: undo },
      });

      await user.click(await screen.findByRole("button", { name: "Undo" }));

      expect(undo).toHaveBeenCalledTimes(1);
    });

    it("dismisses the toast once the action has run", async () => {
      const user = userEvent.setup();
      renderToaster();

      toast.success("Product deleted.", {
        action: { label: "Undo", onClick: () => undefined },
      });

      await user.click(await screen.findByRole("button", { name: "Undo" }));

      await waitFor(() =>
        expect(screen.queryByText("Product deleted.")).not.toBeInTheDocument()
      );
    });

    it("keeps the toast open when the action opts out", async () => {
      const user = userEvent.setup();
      renderToaster();

      toast.error("Upload failed", {
        action: { keepOpen: true, label: "Retry", onClick: () => undefined },
      });

      await user.click(await screen.findByRole("button", { name: "Retry" }));

      expect(screen.getByText("Upload failed")).toBeInTheDocument();
    });

    it("gives an action toast longer than the default before it dismisses", () => {
      renderToaster();

      // 5s is the provider default; an action toast is bumped to 10s.
      const plain = toast.info("No action here.");
      const withAction = toast.info("Take an action.", {
        action: { label: "Go", onClick: () => undefined },
      });

      expect(toastTimeout(plain)).toBeUndefined();
      expect(toastTimeout(withAction)).toBe(10_000);
    });

    it("keeps a caller's own timeout alongside an action", () => {
      renderToaster();

      const id = toast.info("Brief.", {
        action: { label: "Go", onClick: () => undefined },
        timeout: 2000,
      });

      expect(toastTimeout(id)).toBe(2000);
    });

    it("renders no action button when none is given", async () => {
      renderToaster();

      toast.info("Backup started.");
      expect(await screen.findByText("Backup started.")).toBeInTheDocument();

      // `ToastAction` renders nothing without `actionProps`.
      expect(
        document.querySelector('[data-slot="toast-action"]')
      ).not.toBeInTheDocument();
    });
  });

  describe("update", () => {
    it("adds an action to a live toast", async () => {
      const user = userEvent.setup();
      renderToaster();

      const id = toast.loading("Working…");
      expect(await screen.findByText("Working…")).toBeInTheDocument();

      const retry = vi.fn();
      toast.update(id, {
        action: { label: "Retry", onClick: retry },
        title: "Failed.",
        type: "error",
      });

      await user.click(await screen.findByRole("button", { name: "Retry" }));

      expect(retry).toHaveBeenCalledTimes(1);
    });

    it("clears an existing action when the update omits one", async () => {
      renderToaster();

      const id = toast.error("Failed.", {
        action: { label: "Retry", onClick: () => undefined },
      });
      expect(
        await screen.findByRole("button", { name: "Retry" })
      ).toBeInTheDocument();

      toast.update(id, { title: "Recovered.", type: "success" });

      await waitFor(() =>
        expect(
          screen.queryByRole("button", { name: "Retry" })
        ).not.toBeInTheDocument()
      );
    });
  });

  describe("promise", () => {
    it("moves one toast from loading to success", async () => {
      renderToaster();

      let settle: (value: string) => void = () => undefined;
      const pending = new Promise<string>((resolve) => {
        settle = resolve;
      });

      toast.promise(pending, {
        error: "Upload failed",
        loading: "Uploading image…",
        success: "Image uploaded",
      });

      expect(await screen.findByText("Uploading image…")).toBeInTheDocument();

      settle("done");

      expect(await screen.findByText("Image uploaded")).toBeInTheDocument();
      // Same toast updated in place, not a second one stacked on top.
      expect(screen.queryByText("Uploading image…")).not.toBeInTheDocument();
    });

    it("moves to error and still rejects so callers can catch", async () => {
      renderToaster();

      const failure = new Error("Disk full");
      const rejected = toast.promise(Promise.reject(failure), {
        error: (reason) => (reason as Error).message,
        loading: "Uploading image…",
        success: "Image uploaded",
      });

      await expect(rejected).rejects.toThrow("Disk full");
      expect(await screen.findByText("Disk full")).toBeInTheDocument();
    });

    it("renders an action on the error stage", async () => {
      const user = userEvent.setup();
      renderToaster();

      const retry = vi.fn();
      const rejected = toast.promise(Promise.reject(new Error("Disk full")), {
        error: (reason) => ({
          action: { label: "Retry", onClick: retry },
          title: (reason as Error).message,
        }),
        loading: "Uploading…",
        success: "Uploaded",
      });

      await expect(rejected).rejects.toThrow("Disk full");
      await user.click(await screen.findByRole("button", { name: "Retry" }));

      expect(retry).toHaveBeenCalledTimes(1);
      await waitFor(() =>
        expect(screen.queryByText("Disk full")).not.toBeInTheDocument()
      );
    });

    it("accepts a full stage object for loading and success", async () => {
      renderToaster();

      await toast.promise(Promise.resolve("ok"), {
        error: "Failed",
        loading: { description: "Hold tight.", title: "Uploading…" },
        success: { title: "Uploaded" },
      });

      expect(await screen.findByText("Uploaded")).toBeInTheDocument();
    });

    it("derives the success message from the resolved value", async () => {
      renderToaster();

      await toast.promise(Promise.resolve({ name: "logo.png" }), {
        error: "Upload failed",
        loading: "Uploading…",
        success: (file) => `${file.name} uploaded`,
      });

      expect(await screen.findByText("logo.png uploaded")).toBeInTheDocument();
    });
  });
});

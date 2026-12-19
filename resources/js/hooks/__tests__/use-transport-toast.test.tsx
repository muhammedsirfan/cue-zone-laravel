import { render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { Toaster } from "@/components/shadcn/ui/toast";
import { toast } from "@/lib/toast";

type Listener = (event: unknown) => void;

const listeners = new Map<string, Listener>();

vi.mock("@inertiajs/react", () => ({
  router: {
    on: (name: string, listener: Listener) => {
      listeners.set(name, listener);

      return () => listeners.delete(name);
    },
    reload: vi.fn(),
  },
}));

const { useTransportToast } = await import("../use-transport-toast");

function Harness() {
  useTransportToast();

  return null;
}

function respond(status: number, data: unknown) {
  listeners.get("httpException")?.({ detail: { response: { data, status } } });
}

afterEach(() => {
  toast.dismiss();
  listeners.clear();
});

describe("useTransportToast", () => {
  it("shows no error toast for the password-confirmation 423", async () => {
    render(
      <>
        <Toaster />
        <Harness />
      </>
    );

    respond(423, { confirm: true });
    respond(500, "<html>");

    expect(
      await screen.findByText("Something went wrong (500). Please try again.")
    ).toBeInTheDocument();
    expect(screen.queryByText(/\(423\)/u)).not.toBeInTheDocument();
  });
});

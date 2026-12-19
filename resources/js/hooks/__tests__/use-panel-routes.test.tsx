import { renderHook } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

const panel = { current: "admin" as string | null };

vi.mock("@inertiajs/react", () => ({
  usePage: () => ({ props: { auth: { panel: panel.current } } }),
}));

// The registry is project-owned, so the hook is tested against a stand-in
// rather than whichever panels this project happens to define.
vi.mock("@/config/panels", () => ({
  defaultPanel: "admin",
  panelRoutes: {
    admin: {
      dashboard: () => ({ url: "/admin/dashboard" }),
      roles: {},
      users: {},
    },
    warehouse: {
      dashboard: () => ({ url: "/warehouse/dashboard" }),
      roles: {},
      users: {},
    },
  },
}));

const { usePanelRoutes } = await import("../use-panel-routes");

beforeEach(() => {
  panel.current = "admin";
});

describe("usePanelRoutes", () => {
  it("returns the routes registered for the viewer's panel", () => {
    panel.current = "warehouse";

    const { result } = renderHook(() => usePanelRoutes());

    expect(result.current.dashboard().url).toBe("/warehouse/dashboard");
  });

  it("falls back to the default panel when the viewer has none", () => {
    // A user with no role yet still renders the shell; it must not crash.
    panel.current = null;

    const { result } = renderHook(() => usePanelRoutes());

    expect(result.current.dashboard().url).toBe("/admin/dashboard");
  });

  it("falls back when the viewer's panel is not in the registry", () => {
    // A panel removed from config while a session is still open.
    panel.current = "retired";

    const { result } = renderHook(() => usePanelRoutes());

    expect(result.current.dashboard().url).toBe("/admin/dashboard");
  });
});

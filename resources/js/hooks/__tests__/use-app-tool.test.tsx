import { render } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { Action, Entity } from "@/lib/permissions";

const page = vi.hoisted(() => ({
  props: {
    auth: {
      panel: "admin",
      permissions: ["read.users"] as string[],
      user: { id: 1 } as { id: number } | null,
    },
  },
}));

vi.mock("@inertiajs/react", () => ({ usePage: () => page }));

const { useAppTool } = await import("../use-app-tool");
const { AbilityProvider } = await import("@/provider/ability");
const { installModelContextShim } = await import("@/lib/webmcp");

const registerTool = vi.fn();

function Tool({ action = Action.Read }: { action?: Action }) {
  useAppTool({
    description: "Test tool",
    execute: () => "ok",
    name: "users_test",
    permission: { action, entity: Entity.Users },
  });

  return null;
}

function renderTool(action?: Action) {
  return render(
    <AbilityProvider>
      <Tool action={action} />
    </AbilityProvider>
  );
}

describe("useAppTool", () => {
  beforeEach(() => {
    vi.stubEnv("VITE_WEBMCP_ENABLED", "true");
    Object.defineProperty(document, "modelContext", {
      configurable: true,
      value: { registerTool },
    });
    page.props.auth.user = { id: 1 };
  });

  afterEach(() => {
    vi.unstubAllEnvs();
    registerTool.mockReset();
    Reflect.deleteProperty(document, "modelContext");
  });

  it("registers the tool when the user holds the permission", () => {
    renderTool();

    expect(registerTool).toHaveBeenCalledTimes(1);
    expect(registerTool.mock.calls[0][0]).toMatchObject({ name: "users_test" });
  });

  it("does not register when the ability denies it", () => {
    renderTool(Action.Delete);

    expect(registerTool).not.toHaveBeenCalled();
  });

  it("does not register when the feature flag is off", () => {
    vi.stubEnv("VITE_WEBMCP_ENABLED", "false");
    renderTool();

    expect(registerTool).not.toHaveBeenCalled();
  });

  it("does not register for a guest", () => {
    page.props.auth.user = null;
    renderTool();

    expect(registerTool).not.toHaveBeenCalled();
  });

  it("unregisters by aborting the signal on unmount", () => {
    const { unmount } = renderTool();
    const { signal } = registerTool.mock.calls[0][1] as {
      signal: AbortSignal;
    };

    unmount();

    expect(signal.aborted).toBe(true);
  });

  it("maps the legacy navigator.modelContext onto document", () => {
    Reflect.deleteProperty(document, "modelContext");
    const legacy = { registerTool };
    Object.defineProperty(navigator, "modelContext", {
      configurable: true,
      value: legacy,
    });

    installModelContextShim();

    expect(document.modelContext).toBe(legacy);
    Reflect.deleteProperty(navigator, "modelContext");
  });
});

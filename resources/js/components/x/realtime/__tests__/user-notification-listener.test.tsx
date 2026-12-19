import { render } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { englishTranslations } from "@/test/translations";

const toastInfo = vi.fn();
const playChime = vi.fn();
const visit = vi.fn();
const handlers: Record<string, (payload: unknown) => void> = {};

vi.mock("@inertiajs/react", () => ({
  router: { visit: (...args: unknown[]) => visit(...args) },
  usePage: () => ({
    props: { auth: { user: { id: 1 } }, translations: englishTranslations },
  }),
}));

vi.mock("@/hooks/use-has-mounted", () => ({ useHasMounted: () => true }));

vi.mock("@/hooks/use-realtime", () => ({
  useUserNotification: (
    callback: (payload: unknown) => void,
    event: string | string[]
  ) => {
    handlers[Array.isArray(event) ? event.join(",") : event] = callback;
  },
}));

vi.mock("@/lib/toast", () => ({
  toast: {
    error: vi.fn(),
    info: (...args: unknown[]) => toastInfo(...args),
    success: vi.fn(),
  },
}));

vi.mock("@/hooks/use-notification-sound", () => ({
  useNotificationSound: () => ({ play: playChime }),
}));

const { UserNotificationListener } = await import(
  "../user-notification-listener"
);
const { INBOX_CHANGED_EVENT } = await import("@/hooks/use-notification-inbox");

describe("UserNotificationListener", () => {
  afterEach(() => {
    vi.clearAllMocks();
  });

  it("toasts an inbox notification with a View action and chimes", () => {
    render(<UserNotificationListener />);

    handlers.InboxNotification({
      body: "Ready.",
      link: "/reports/1",
      title: "Report",
    });

    expect(toastInfo).toHaveBeenCalledWith(
      "Report",
      expect.objectContaining({
        action: expect.objectContaining({ label: "View" }),
        description: "Ready.",
        id: "notice:Report:Ready.",
      })
    );
    expect(playChime).toHaveBeenCalledTimes(1);

    toastInfo.mock.calls[0][1].action.onClick();
    expect(visit).toHaveBeenCalledWith("/reports/1");
  });

  it("refreshes the bell without waiting for its poll", () => {
    const refreshed = vi.fn();
    window.addEventListener(INBOX_CHANGED_EVENT, refreshed);
    render(<UserNotificationListener />);

    handlers.InboxNotification({ body: "b", title: "T" });

    expect(refreshed).toHaveBeenCalledTimes(1);
    window.removeEventListener(INBOX_CHANGED_EVENT, refreshed);
  });

  it("omits the action when the notification has no link", () => {
    render(<UserNotificationListener />);

    handlers.InboxNotification({ body: "b", title: "T" });

    expect(toastInfo.mock.calls[0][1].action).toBeUndefined();
  });

  it("chimes for a backup or campaign result", () => {
    render(<UserNotificationListener />);

    handlers["BackupCompleted,CampaignCompleted"]({
      message: "Done",
      status: "success",
    });

    expect(playChime).toHaveBeenCalledTimes(1);
  });
});

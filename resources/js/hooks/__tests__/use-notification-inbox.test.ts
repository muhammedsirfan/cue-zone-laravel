import { act, renderHook, waitFor } from "@testing-library/react";
import { HttpResponse, http } from "msw";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { server } from "@/test/server";
import {
  INBOX_CHANGED_EVENT,
  useNotificationInbox,
} from "../use-notification-inbox";

vi.mock("@/generated/routes/inbox", () => ({
  destroy: {
    url: ({ notification }: { notification: string }) =>
      `/api/notifications/${notification}`,
  },
  index: {
    url: (options?: { query?: { category?: string } }) =>
      options?.query?.category
        ? `/api/notifications?category=${options.query.category}`
        : "/api/notifications",
  },
  read: {
    url: ({ notification }: { notification: string }) =>
      `/api/notifications/${notification}/read`,
  },
}));

const setAppBadge = vi.fn().mockResolvedValue(undefined);
const clearAppBadge = vi.fn().mockResolvedValue(undefined);

function inboxBody(unread: number, read: string | null = null) {
  return {
    notifications: [
      {
        body: "All green.",
        category: "account",
        created_at: "2026-09-07T12:00:00.000Z",
        id: "abc",
        link: "/dashboard",
        read_at: read,
        title: "Deploy finished",
      },
    ],
    unread,
    unread_by_category: { account: unread, marketing: 0, security: 0 },
  };
}

/** Answer the inbox poll, and accept the two writes the hook can make. */
function serveInbox(unread: number, read: string | null = null) {
  server.use(
    http.get("/api/notifications", () =>
      HttpResponse.json(inboxBody(unread, read))
    ),
    http.post("/api/notifications/:id/read", () => HttpResponse.json({})),
    http.delete("/api/notifications/:id", () => HttpResponse.json({}))
  );
}

describe("useNotificationInbox", () => {
  beforeEach(() => {
    Object.defineProperty(navigator, "setAppBadge", {
      configurable: true,
      value: setAppBadge,
      writable: true,
    });
    Object.defineProperty(navigator, "clearAppBadge", {
      configurable: true,
      value: clearAppBadge,
      writable: true,
    });
  });

  afterEach(() => {
    vi.clearAllMocks();
  });

  it("loads notifications and the unread count", async () => {
    serveInbox(1);

    const { result } = renderHook(() => useNotificationInbox());

    await waitFor(() => expect(result.current.notifications).toHaveLength(1));
    expect(result.current.unread).toBe(1);
  });

  it("mirrors the unread count onto the app icon badge", async () => {
    serveInbox(3);

    renderHook(() => useNotificationInbox());

    // So an installed app shows a badge without being open.
    await waitFor(() => expect(setAppBadge).toHaveBeenCalledWith(3));
  });

  it("clears the badge when nothing is unread", async () => {
    serveInbox(0, "2026-09-07T12:00:00.000Z");

    renderHook(() => useNotificationInbox());

    await waitFor(() => expect(clearAppBadge).toHaveBeenCalled());
  });

  it("drops the count before the request returns", async () => {
    serveInbox(1);

    const { result } = renderHook(() => useNotificationInbox());
    await waitFor(() => expect(result.current.unread).toBe(1));

    // The badge should clear on the click, not a round-trip later.
    await act(async () => {
      await result.current.markAsRead("abc");
    });

    expect(result.current.unread).toBe(0);
    expect(result.current.notifications[0].read_at).not.toBeNull();
  });

  it("polls once on mount, not twice", async () => {
    let polls = 0;
    server.use(
      http.get("/api/notifications", () => {
        polls += 1;
        return HttpResponse.json(inboxBody(1));
      })
    );

    const { result } = renderHook(() => useNotificationInbox());
    await waitFor(() => expect(result.current.notifications).toHaveLength(1));

    expect(polls).toBe(1);
  });

  it("drops the count for a dismissed notification that was unread", async () => {
    serveInbox(1);

    const { result } = renderHook(() => useNotificationInbox());
    await waitFor(() => expect(result.current.unread).toBe(1));

    await act(async () => {
      await result.current.dismiss("abc");
    });

    // Dismissing an unread row must not leave the badge counting it.
    expect(result.current.unread).toBe(0);
    expect(clearAppBadge).toHaveBeenCalled();
  });

  it("leaves the count alone when the dismissed notification was already read", async () => {
    serveInbox(0, "2026-09-07T12:00:00.000Z");

    const { result } = renderHook(() => useNotificationInbox());
    await waitFor(() => expect(result.current.notifications).toHaveLength(1));

    await act(async () => {
      await result.current.dismiss("abc");
    });

    expect(result.current.unread).toBe(0);
  });

  it("removes a dismissed notification from the list", async () => {
    serveInbox(1);

    const { result } = renderHook(() => useNotificationInbox());
    await waitFor(() => expect(result.current.notifications).toHaveLength(1));

    await act(async () => {
      await result.current.dismiss("abc");
    });

    expect(result.current.notifications).toHaveLength(0);
  });

  it("keeps the previous list when a poll fails", async () => {
    serveInbox(1);

    const { result } = renderHook(() => useNotificationInbox());
    await waitFor(() => expect(result.current.notifications).toHaveLength(1));

    server.use(http.get("/api/notifications", () => HttpResponse.error()));

    await act(async () => {
      await result.current.refresh();
    });

    // A dropped connection should not blank the bell.
    expect(result.current.notifications).toHaveLength(1);
  });

  it("survives a browser with no badging support", async () => {
    Object.defineProperty(navigator, "setAppBadge", {
      configurable: true,
      value: undefined,
      writable: true,
    });
    serveInbox(2);

    const { result } = renderHook(() => useNotificationInbox());

    await waitFor(() => expect(result.current.unread).toBe(2));
  });

  it("asks the server for one category and exposes the per-category counts", async () => {
    const requested: (string | null)[] = [];
    server.use(
      http.get("/api/notifications", ({ request }) => {
        requested.push(new URL(request.url).searchParams.get("category"));
        return HttpResponse.json(inboxBody(1));
      })
    );

    const { result } = renderHook(() => useNotificationInbox("account"));
    await waitFor(() => expect(result.current.notifications).toHaveLength(1));

    expect(requested).toEqual(["account"]);
    expect(result.current.unreadByCategory.account).toBe(1);
  });

  it("drops the category count with the notification that was read", async () => {
    serveInbox(1);

    const { result } = renderHook(() => useNotificationInbox());
    await waitFor(() => expect(result.current.unread).toBe(1));

    await act(async () => {
      await result.current.markAsRead("abc");
    });

    expect(result.current.unreadByCategory.account).toBe(0);
  });

  it("refreshes when another part of the page changes the inbox", async () => {
    let polls = 0;
    server.use(
      http.get("/api/notifications", () => {
        polls += 1;
        return HttpResponse.json(inboxBody(1));
      })
    );

    const { result } = renderHook(() => useNotificationInbox());
    await waitFor(() => expect(result.current.notifications).toHaveLength(1));

    // The history page marking items read must clear the bell badge.
    act(() => {
      window.dispatchEvent(new Event(INBOX_CHANGED_EVENT));
    });

    await waitFor(() => expect(polls).toBe(2));
  });

  describe("arrival detection", () => {
    it("stays quiet on the first fetch", async () => {
      serveInbox(3);
      const onNewUnread = vi.fn();

      const { result } = renderHook(() =>
        useNotificationInbox(null, onNewUnread)
      );
      await waitFor(() => expect(result.current.unread).toBe(3));

      expect(onNewUnread).not.toHaveBeenCalled();
    });

    it("fires once when a later poll finds more unread", async () => {
      serveInbox(1);
      const onNewUnread = vi.fn();

      const { result } = renderHook(() =>
        useNotificationInbox(null, onNewUnread)
      );
      await waitFor(() => expect(result.current.unread).toBe(1));

      serveInbox(2);
      await act(async () => {
        await result.current.refresh();
      });

      expect(result.current.unread).toBe(2);
      expect(onNewUnread).toHaveBeenCalledTimes(1);

      await act(async () => {
        await result.current.refresh();
      });

      expect(onNewUnread).toHaveBeenCalledTimes(1);
    });

    it("stays quiet when the count falls", async () => {
      serveInbox(2);
      const onNewUnread = vi.fn();

      const { result } = renderHook(() =>
        useNotificationInbox(null, onNewUnread)
      );
      await waitFor(() => expect(result.current.unread).toBe(2));

      serveInbox(1);
      await act(async () => {
        await result.current.refresh();
      });

      expect(onNewUnread).not.toHaveBeenCalled();
    });

    it("does not count the user's own mark-read as an arrival", async () => {
      serveInbox(1);
      const onNewUnread = vi.fn();

      const { result } = renderHook(() =>
        useNotificationInbox(null, onNewUnread)
      );
      await waitFor(() => expect(result.current.unread).toBe(1));

      await act(async () => {
        await result.current.markAsRead("abc");
      });
      // The server agrees with the local drop.
      serveInbox(0, "2026-09-07T12:00:00.000Z");
      await act(async () => {
        await result.current.refresh();
      });

      expect(onNewUnread).not.toHaveBeenCalled();
    });
  });

  it("ignores a stale response that resolves after a newer category", async () => {
    let releaseOld: () => void = () => undefined;
    const gate = new Promise<void>((resolve) => {
      releaseOld = resolve;
    });
    server.use(
      http.get("/api/notifications", async ({ request }) => {
        const category = new URL(request.url).searchParams.get("category");

        if (category === "account") {
          await gate;
        }

        return HttpResponse.json({
          ...inboxBody(1),
          notifications: [
            { ...inboxBody(1).notifications[0], id: category ?? "all" },
          ],
        });
      })
    );

    const { result, rerender } = renderHook(
      ({ category }) => useNotificationInbox(category),
      { initialProps: { category: "account" as string | null } }
    );
    rerender({ category: "marketing" });
    await waitFor(() =>
      expect(result.current.notifications[0]?.id).toBe("marketing")
    );

    await act(async () => {
      releaseOld();
      await gate;
    });

    expect(result.current.notifications[0].id).toBe("marketing");
  });
});

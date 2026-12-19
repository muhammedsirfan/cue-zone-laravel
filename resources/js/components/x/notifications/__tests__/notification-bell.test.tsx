import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { HttpResponse, http } from "msw";
import { describe, expect, it, vi } from "vitest";
import { server } from "@/test/server";

const patch = vi.hoisted(() => vi.fn());

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    Link: ({
      href,
      children,
      ...rest
    }: {
      href: string;
      children: React.ReactNode;
    }) => (
      <a href={href} {...rest}>
        {children}
      </a>
    ),
    router: { patch, visit: vi.fn() },
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});

vi.mock("@/generated/routes/inbox", () => ({
  destroy: { url: () => "/api/notifications/x" },
  index: {
    url: (options?: { query?: { category?: string } }) =>
      options?.query?.category
        ? `/api/notifications?category=${options.query.category}`
        : "/api/notifications",
  },
  read: { url: () => "/api/notifications/x/read" },
  readAll: () => ({ url: "/api/notifications/read" }),
}));

vi.mock("@/generated/routes/notifications", () => ({
  index: (options?: { query?: { category?: string } }) => ({
    url: options?.query?.category
      ? `/notifications?category=${options.query.category}`
      : "/notifications",
  }),
}));

const play = vi.hoisted(() => vi.fn());

vi.mock("@/hooks/use-notification-sound", () => ({
  useNotificationSound: () => ({ muted: false, play, setMuted: vi.fn() }),
}));

const { INBOX_CHANGED_EVENT } = await import("@/hooks/use-notification-inbox");
const { NotificationBell } = await import("../notification-bell");

function serve() {
  const requested: (string | null)[] = [];
  server.use(
    http.get("/api/notifications", ({ request }) => {
      requested.push(new URL(request.url).searchParams.get("category"));
      return HttpResponse.json({
        notifications: [
          {
            body: "",
            category: "account",
            created_at: "2026-09-07T12:00:00.000Z",
            id: "abc",
            link: null,
            read_at: null,
            title: "Deploy finished",
          },
        ],
        unread: 2,
        unread_by_category: { account: 1, marketing: 1, security: 0 },
      });
    })
  );

  return requested;
}

describe("NotificationBell", () => {
  it("links to the history page and offers a labelled category filter", async () => {
    serve();
    render(<NotificationBell />);

    await userEvent.click(
      await screen.findByRole("button", { name: "Notifications, 2 unread" })
    );

    expect(
      await screen.findByRole("combobox", { name: "Filter by category" })
    ).toBeTruthy();
    expect(
      screen.getByRole("link", { name: "View all" }).getAttribute("href")
    ).toBe("/notifications");
  });

  it("marks the whole inbox read from the header", async () => {
    serve();
    render(<NotificationBell />);

    await userEvent.click(
      await screen.findByRole("button", { name: "Notifications, 2 unread" })
    );
    await userEvent.click(
      await screen.findByRole("button", { name: "Mark all read" })
    );

    expect(patch).toHaveBeenCalledWith(
      "/api/notifications/read",
      {},
      expect.anything()
    );
  });

  it("refetches filtered by the chosen category", async () => {
    const requested = serve();
    render(<NotificationBell />);

    await userEvent.click(
      await screen.findByRole("button", { name: "Notifications, 2 unread" })
    );
    await userEvent.click(
      await screen.findByRole("combobox", { name: "Filter by category" })
    );
    await userEvent.click(
      await screen.findByRole("option", { name: "Marketing (1)" })
    );

    await waitFor(() => expect(requested).toContain("marketing"));
  });

  it("shows the chosen category's label, not its slug, and hides mark-read when it has nothing unread", async () => {
    serve();
    render(<NotificationBell />);

    await userEvent.click(
      await screen.findByRole("button", { name: "Notifications, 2 unread" })
    );
    await userEvent.click(
      await screen.findByRole("combobox", { name: "Filter by category" })
    );
    await userEvent.click(
      await screen.findByRole("option", { name: "Security" })
    );

    const filter = await screen.findByRole("combobox", {
      name: "Filter by category",
    });
    expect(filter).toHaveTextContent("Security");
    expect(filter).not.toHaveTextContent("security");
    expect(
      screen.queryByRole("button", { name: /^Mark .* read$/u })
    ).toBeNull();
  });

  it("reloads the badge when another page announces a change", async () => {
    let unread = 2;
    server.use(
      http.get("/api/notifications", () =>
        HttpResponse.json({
          notifications: [],
          unread,
          unread_by_category: {},
        })
      )
    );
    render(<NotificationBell />);
    await screen.findByRole("button", { name: "Notifications, 2 unread" });

    unread = 0;
    window.dispatchEvent(new Event(INBOX_CHANGED_EVENT));

    await screen.findByRole("button", { name: "Notifications" });
  });

  it("keeps the list in a bounded, scrolling container", async () => {
    serve();
    render(<NotificationBell />);

    await userEvent.click(
      await screen.findByRole("button", { name: "Notifications, 2 unread" })
    );
    const list = await screen.findByTestId("notification-list");

    expect(list.className).toContain("max-h-[min(24rem,60vh)]");
    expect(list.className).toContain("overflow-y-auto");
  });

  it("keeps one mute label and reflects the state in aria-pressed", async () => {
    serve();
    render(<NotificationBell />);

    await userEvent.click(
      await screen.findByRole("button", { name: "Notifications, 2 unread" })
    );
    const mute = await screen.findByRole("button", {
      name: "Mute notification sound",
    });

    expect(mute.getAttribute("aria-pressed")).toBe("false");
    expect(play).not.toHaveBeenCalled();
  });
  it("plays the chime when a later poll finds more unread, not on first load", async () => {
    play.mockClear();
    let unread = 2;
    server.use(
      http.get("/api/notifications", () =>
        HttpResponse.json({
          notifications: [],
          unread,
          unread_by_category: { account: 1, marketing: 1, security: 0 },
        })
      )
    );
    render(<NotificationBell />);

    await screen.findByRole("button", { name: "Notifications, 2 unread" });
    expect(play).not.toHaveBeenCalled();

    unread = 3;
    document.dispatchEvent(new Event("visibilitychange"));

    await screen.findByRole("button", { name: "Notifications, 3 unread" });
    expect(play).toHaveBeenCalledTimes(1);
  });
});

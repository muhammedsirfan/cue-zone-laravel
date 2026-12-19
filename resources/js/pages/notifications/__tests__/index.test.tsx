import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";

const patch = vi.hoisted(() => vi.fn());

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    Head: () => null,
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
    router: { get: vi.fn(), patch, reload: vi.fn(), visit: vi.fn() },
    usePage: () => ({
      props: { translations: englishTranslations },
      url: "/notifications",
    }),
  };
});

vi.mock("@/components/x/page/x-page", () => ({
  XPage: ({
    actions,
    children,
    heading,
  }: {
    actions: React.ReactNode;
    children: React.ReactNode;
    heading: string;
  }) => (
    <div>
      <h1>{heading}</h1>
      {actions}
      {children}
    </div>
  ),
}));

const markInboxItemRead = vi.hoisted(() =>
  vi.fn().mockResolvedValue(undefined)
);

vi.mock("@/hooks/use-notification-inbox", () => ({
  INBOX_CHANGED_EVENT: "notifications:changed",
  markInboxItemRead,
}));

vi.mock("@/generated/routes/inbox", () => ({
  readAll: () => ({ url: "/api/notifications/read" }),
}));

vi.mock("@/generated/routes/notifications", () => ({
  index: () => ({ url: "/notifications" }),
}));

const { default: NotificationHistory } = await import("../index");

const item = {
  body: "All green.",
  category: "account",
  created_at: "2026-09-07T12:00:00.000Z",
  id: "abc",
  link: null,
  read_at: null,
  title: "Deploy finished",
};

const props = {
  category: null,
  notifications: {
    data: [item],
    links: [],
    next_page_url: "/notifications?page=2",
    prev_page_url: null,
  },
  unread: 1,
  unreadByCategory: { account: 1, marketing: 0, security: 0 },
};

const INBOX_CHANGED_EVENT = "notifications:changed";

describe("NotificationHistory", () => {
  it("lists notifications with a link to the next page", () => {
    render(<NotificationHistory {...props} />);

    expect(screen.getByText("Deploy finished")).toBeTruthy();
    expect(
      screen.getByRole("link", { name: "Next" }).getAttribute("href")
    ).toBe("/notifications?page=2");
    expect(screen.queryByRole("link", { name: "Previous" })).toBeNull();
  });

  it("tells the bell to refresh after marking everything read", async () => {
    const changed = vi.fn();
    window.addEventListener(INBOX_CHANGED_EVENT, changed);
    patch.mockImplementation(
      (_url: string, _data: unknown, options: { onSuccess: () => void }) =>
        options.onSuccess()
    );
    render(<NotificationHistory {...props} />);

    await userEvent.click(
      screen.getByRole("button", { name: "Mark all read" })
    );

    expect(changed).toHaveBeenCalled();
    window.removeEventListener(INBOX_CHANGED_EVENT, changed);
  });

  it("scopes mark-read to the open category", async () => {
    render(<NotificationHistory {...props} category="account" />);

    await userEvent.click(
      screen.getByRole("button", { name: "Mark Account read" })
    );

    expect(patch).toHaveBeenCalledWith(
      "/api/notifications/read",
      { category: "account" },
      expect.anything()
    );
  });

  it("offers mark-all-read in the All view from the server total, even without categories", () => {
    render(
      <NotificationHistory
        {...props}
        unread={2}
        unreadByCategory={{ account: 0, marketing: 0, security: 0 }}
      />
    );

    expect(screen.getByRole("button", { name: "Mark all read" })).toBeTruthy();
  });

  it("marks an unlinked row read from its button and tells the bell", async () => {
    const changed = vi.fn();
    window.addEventListener(INBOX_CHANGED_EVENT, changed);
    render(<NotificationHistory {...props} />);

    await userEvent.click(screen.getByRole("button", { name: "Mark read" }));

    expect(markInboxItemRead).toHaveBeenCalledWith("abc");
    expect(changed).toHaveBeenCalled();
    window.removeEventListener(INBOX_CHANGED_EVENT, changed);
  });

  it("marks a linked row read when its link is clicked", async () => {
    const changed = vi.fn();
    window.addEventListener(INBOX_CHANGED_EVENT, changed);
    render(
      <NotificationHistory
        {...props}
        notifications={{
          ...props.notifications,
          data: [{ ...item, link: "/dashboard" }],
        }}
      />
    );

    expect(screen.queryByRole("button", { name: "Mark read" })).toBeNull();
    await userEvent.click(
      screen.getByRole("link", { name: "Deploy finished" })
    );

    expect(markInboxItemRead).toHaveBeenCalledWith("abc");
    await vi.waitFor(() => expect(changed).toHaveBeenCalled());
    window.removeEventListener(INBOX_CHANGED_EVENT, changed);
  });

  it("labels the pagination", () => {
    render(<NotificationHistory {...props} />);

    expect(
      screen.getByRole("navigation", { name: "Notification pages" })
    ).toBeTruthy();
  });
});

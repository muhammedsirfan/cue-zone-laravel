import { render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import ShowNotification from "../show";

vi.mock("@inertiajs/react", () => ({
  router: { post: vi.fn() },
  usePage: () => ({ props: {} }),
}));

vi.mock("@/lib/i18n", () => ({
  t: (key: string) => key,
  useT: () => (key: string) => key,
}));

vi.mock("@/components/x/page/x-page", () => ({
  XPage: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));

vi.mock("@/components/x/x-deferred", () => ({
  XDeferred: () => null,
}));

vi.mock("@/components/x/dashboard/x-stat-card", () => ({
  XStatCard: ({ label, value }: { label: string; value: ReactNode }) => (
    <div data-testid={label}>{value}</div>
  ),
}));

const campaign = (audience: string, recipients = 42) => ({
  audience,
  body: "Body",
  category: "marketing",
  channels: ["fcm"],
  content: null,
  created_at: "2026-01-01T00:00:00Z",
  created_by_name: "Admin",
  deliveries: [],
  failed_count: 0,
  failure_reason: null,
  filters: null,
  recipients_count: recipients,
  scheduled_at: null,
  sent_at: null,
  sent_count: 0,
  state: "sent",
  title: "Sale",
  topic: null,
  uuid: "u1",
});

describe("ShowNotification matched users", () => {
  it.each(["topic", "customer_topic"])(
    "shows a dash for a %s campaign",
    (audience) => {
      render(<ShowNotification campaign={campaign(audience)} />);

      expect(
        within(screen.getByTestId("Users matched")).getByText("—")
      ).toBeTruthy();
    }
  );

  it.each(["customers", "customer_list", "filters"])(
    "shows the count for a %s campaign",
    (audience) => {
      render(<ShowNotification campaign={campaign(audience)} />);

      expect(screen.getByTestId("Users matched").textContent).toBe("42");
    }
  );
});

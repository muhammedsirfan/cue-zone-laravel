import { render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { englishTranslations } from "@/test/translations";

const reload = vi.hoisted(() => vi.fn());

vi.mock("@inertiajs/react", () => ({
  Head: () => null,
  router: { reload },
  usePage: () => ({ props: { translations: englishTranslations } }),
}));

const { default: Exports } = await import("../exports");

const row = {
  created_at: "2026-10-28T09:00:00+00:00",
  download_url: null as string | null,
  expires_at: "2099-01-01T00:00:00+00:00" as string | null,
  format: "csv",
  label: "Audit log",
  rows: 12,
  status: "ready" as const,
  uuid: "11111111-1111-4111-8111-111111111111",
};

describe("Exports", () => {
  afterEach(() => {
    vi.useRealTimers();
    reload.mockClear();
  });

  it("offers a download link only for a usable export", () => {
    render(
      <Exports
        exports={[
          { ...row, download_url: "/settings/exports/abc" },
          { ...row, download_url: null, status: "failed", uuid: "2" },
        ]}
        open={false}
      />
    );

    const links = [...document.querySelectorAll("a[href]")];

    expect(links).toHaveLength(1);
    expect(links[0].getAttribute("href")).toBe("/settings/exports/abc");
  });

  it("shows a ready export past its expiry as expired", () => {
    render(
      <Exports
        exports={[{ ...row, expires_at: "2020-01-01T00:00:00+00:00" }]}
        open={false}
      />
    );

    expect(screen.getByText("Expired")).toBeTruthy();
    expect(screen.queryByText("Ready")).toBeNull();
  });

  it("says so when there are no exports", () => {
    render(<Exports exports={[]} open={false} />);

    expect(screen.getByText("No exports yet.")).toBeTruthy();
  });

  it("polls while an export is open and stops when none is", () => {
    vi.useFakeTimers();
    const { rerender } = render(
      <Exports exports={[{ ...row, status: "running" }]} open />
    );

    vi.advanceTimersByTime(5000);
    expect(reload).toHaveBeenCalledTimes(1);

    rerender(<Exports exports={[row]} open={false} />);
    vi.advanceTimersByTime(15_000);
    expect(reload).toHaveBeenCalledTimes(1);
  });
});

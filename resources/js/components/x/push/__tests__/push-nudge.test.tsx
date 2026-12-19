import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { englishTranslations } from "@/test/translations";
import { usePushNudge } from "../push-nudge";

const useWebPushMock = vi.fn();

vi.mock("@inertiajs/react", () => ({
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => (
    <a href={href}>{children}</a>
  ),
  usePage: () => ({
    props: { auth: { user: { id: 1 } }, translations: englishTranslations },
  }),
}));

vi.mock("@/hooks/use-web-push", () => ({
  useWebPush: () => useWebPushMock(),
}));

function Harness() {
  const nudge = usePushNudge();

  if (!nudge) {
    return null;
  }

  return (
    <div>
      <p>{nudge.title}</p>
      {nudge.actions}
      <button aria-label="Dismiss" onClick={nudge.dismiss} type="button" />
    </div>
  );
}

describe("usePushNudge", () => {
  beforeEach(() => {
    window.localStorage.clear();
    useWebPushMock.mockReturnValue({ enable: vi.fn(), status: "default" });
  });

  it("is hidden once a permission choice was made", () => {
    useWebPushMock.mockReturnValue({ enable: vi.fn(), status: "denied" });

    render(<Harness />);

    expect(screen.queryByText("Turn on notifications")).not.toBeInTheDocument();
  });

  it("is shown while the permission is undecided", async () => {
    render(<Harness />);

    expect(
      await screen.findByText("Turn on notifications")
    ).toBeInTheDocument();
  });

  it("remembers a dismissal", async () => {
    render(<Harness />);

    await userEvent.click(await screen.findByLabelText("Dismiss"));

    expect(screen.queryByText("Turn on notifications")).not.toBeInTheDocument();
    expect(window.localStorage.getItem("push:prompt-dismissed")).toBe("1");
  });
});

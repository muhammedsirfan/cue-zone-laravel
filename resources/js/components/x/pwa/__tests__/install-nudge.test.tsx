import { act, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { clearInstallPrompt } from "@/lib/install-prompt";
import { englishTranslations } from "@/test/translations";
import { useInstallNudge } from "../install-nudge";

const usePageMock = vi.fn();

const authedProps = {
  props: { auth: { user: { id: 1 } }, translations: englishTranslations },
};

function Harness() {
  const nudge = useInstallNudge();

  if (!nudge) {
    return null;
  }

  return (
    <div>
      <p>{nudge.title}</p>
      <p>{nudge.description}</p>
      {nudge.actions}
      <button aria-label="Dismiss" onClick={nudge.dismiss} type="button" />
    </div>
  );
}

vi.mock("@inertiajs/react", () => ({
  usePage: () => usePageMock(),
}));

/** A stand-in for the non-standard Chromium install event. */
function beforeInstallPromptEvent() {
  const event = new Event("beforeinstallprompt") as Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: "accepted" | "dismissed" }>;
  };

  event.prompt = vi.fn().mockResolvedValue(undefined);
  event.userChoice = Promise.resolve({ outcome: "accepted" as const });

  return event;
}

/** jsdom has no matchMedia, and the hook uses it to detect standalone mode. */
function mockDisplayMode(standalone: boolean) {
  window.matchMedia = vi.fn().mockImplementation((query: string) => ({
    addEventListener: vi.fn(),
    addListener: vi.fn(),
    dispatchEvent: vi.fn(),
    matches: standalone && query.includes("standalone"),
    media: query,
    onchange: null,
    removeEventListener: vi.fn(),
    removeListener: vi.fn(),
  }));
}

function fireInstallable() {
  act(() => {
    window.dispatchEvent(beforeInstallPromptEvent());
  });
}

describe("useInstallNudge", () => {
  beforeEach(() => {
    // The prompt is held in a module-scope store that outlives a single test.
    clearInstallPrompt();
    mockDisplayMode(false);
    window.localStorage.clear();
    usePageMock.mockReturnValue(authedProps);
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("stays hidden until the browser offers an install", () => {
    render(<Harness />);

    expect(screen.queryByText("Install the app")).not.toBeInTheDocument();
  });

  it("appears once the browser offers an install", async () => {
    render(<Harness />);
    fireInstallable();

    expect(await screen.findByText("Install the app")).toBeInTheDocument();
  });

  it("stays hidden for a guest", () => {
    usePageMock.mockReturnValue({
      props: { auth: { user: null }, translations: englishTranslations },
    });

    render(<Harness />);
    fireInstallable();

    expect(screen.queryByText("Install the app")).not.toBeInTheDocument();
  });

  it("hides for good once dismissed", async () => {
    const { unmount } = render(<Harness />);
    fireInstallable();

    await userEvent.click(await screen.findByLabelText("Dismiss"));

    expect(screen.queryByText("Install the app")).not.toBeInTheDocument();

    // A remembered dismissal must survive the next page load.
    unmount();
    render(<Harness />);
    fireInstallable();

    expect(screen.queryByText("Install the app")).not.toBeInTheDocument();
  });

  it("prompts the browser and stops asking after the install button", async () => {
    render(<Harness />);
    fireInstallable();

    await userEvent.click(
      await screen.findByRole("button", { name: "Install" })
    );

    expect(screen.queryByText("Install the app")).not.toBeInTheDocument();
    expect(window.localStorage.getItem("pwa:install-dismissed")).toBe("1");
  });

  it("stays hidden when the app already runs standalone", () => {
    mockDisplayMode(true);

    render(<Harness />);
    fireInstallable();

    expect(screen.queryByText("Install the app")).not.toBeInTheDocument();
  });

  it("survives localStorage being unavailable", async () => {
    vi.spyOn(Storage.prototype, "getItem").mockImplementation(() => {
      throw new Error("denied");
    });
    vi.spyOn(Storage.prototype, "setItem").mockImplementation(() => {
      throw new Error("denied");
    });

    render(<Harness />);
    fireInstallable();

    await userEvent.click(await screen.findByLabelText("Dismiss"));

    expect(screen.queryByText("Install the app")).not.toBeInTheDocument();
  });
});

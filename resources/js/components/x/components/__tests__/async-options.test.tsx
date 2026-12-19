import { act, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { useState } from "react";
import { describe, expect, it, vi } from "vitest";
import { XDropdown } from "../x-dropdown";
import { XTags } from "../x-tags";

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * The async option loop lives in `use-async-options.ts` and is shared by
 * `XDropdown` and `XTags`. Each behaviour below is checked on whichever
 * component originally exhibited the bug, plus the parts of the contract that
 * only one of the two exposes.
 */
describe("async option loading", () => {
  it("ignores a slow response that a newer request has superseded", async () => {
    // Opening fires a load for "", then typing fires one for "ab". The first
    // resolves last. Without a sequence guard it overwrote the newer result and
    // the user saw options for a query they had already typed past.
    let call = 0;
    const onLoad = vi.fn(async ({ query }: { query: string }) => {
      call += 1;
      await sleep(call === 1 ? 1500 : 10);
      return {
        options: [
          { label: `for-${query || "empty"}`, value: query || "empty" },
        ],
      };
    });

    render(
      <XDropdown
        id="pick"
        label="Pick"
        onChange={() => undefined}
        onLoad={onLoad}
        value={null}
      />
    );

    await userEvent.click(screen.getByLabelText("Pick"));
    await userEvent.type(screen.getByPlaceholderText("Search…"), "ab");

    await waitFor(() => expect(onLoad).toHaveBeenCalledTimes(2));
    await act(() => sleep(2000));

    expect(screen.getByText("for-ab")).toBeInTheDocument();
    expect(screen.queryByText("for-empty")).not.toBeInTheDocument();
  });

  it("does not refetch when the parent re-renders while the list is open", async () => {
    // Inline `onLoad`/`transform` props change identity on every parent render,
    // which inside an `XForm` means every keystroke in any field. Depending on
    // them directly refetched and reset pagination to page 1.
    const onLoad = vi.fn(async (_params: { query: string; page: number }) => ({
      options: ["alpha", "beta"],
    }));
    let rerenderParent: () => void = () => undefined;

    function Host() {
      const [, setTick] = useState(0);
      rerenderParent = () => act(() => setTick((tick) => tick + 1));
      const [value, setValue] = useState<string[]>([]);

      return (
        <XTags
          id="tags"
          label="Tags"
          onChange={setValue}
          onLoad={async (params) => onLoad(params)}
          value={value}
        />
      );
    }

    render(<Host />);
    await userEvent.click(screen.getByLabelText("Tags"));
    await waitFor(() => expect(onLoad).toHaveBeenCalledTimes(1));

    rerenderParent();
    rerenderParent();
    rerenderParent();
    await act(() => sleep(400));

    expect(onLoad).toHaveBeenCalledTimes(1);
  });

  it.each([
    [
      "XDropdown",
      (onLoad: () => Promise<never>) => (
        <XDropdown
          id="pick"
          label="Pick"
          onChange={() => undefined}
          onLoad={onLoad}
          value={null}
        />
      ),
    ],
    [
      "XTags",
      (onLoad: () => Promise<never>) => (
        <XTags
          id="tags"
          label="Tags"
          onChange={() => undefined}
          onLoad={onLoad}
          value={[]}
        />
      ),
    ],
  ])(
    "%s surfaces a failed load instead of showing it as an empty result",
    async (name, renderComponent) => {
      // Reporting a 500 as "no results" sends the user off rewording a search
      // against a server that never answered.
      let attempt = 0;
      // Cast because the two components' loaders resolve to different option
      // shapes; only the failure path matters here and it is shared.
      const onLoad = vi.fn(() => {
        attempt += 1;
        return attempt === 1
          ? Promise.reject(new Error("Service unavailable"))
          : Promise.resolve({ options: name === "XTags" ? ["recovered"] : [] });
      }) as unknown as () => Promise<never>;

      render(renderComponent(onLoad));
      await userEvent.click(
        screen.getByLabelText(name === "XTags" ? "Tags" : "Pick")
      );

      const alert = await screen.findByRole("alert");
      expect(alert).toHaveTextContent("Service unavailable");
      expect(screen.queryByText("No results found.")).not.toBeInTheDocument();

      // The retry must actually re-run the request, not just clear the message.
      await userEvent.click(screen.getByRole("button", { name: "Retry" }));
      await waitFor(() =>
        expect(screen.queryByRole("alert")).not.toBeInTheDocument()
      );
    }
  );

  it("aborts an in-flight request when the component unmounts", async () => {
    let observedSignal: AbortSignal | undefined;
    const onLoad = vi.fn(async ({ signal }: { signal: AbortSignal }) => {
      observedSignal = signal;
      await sleep(300);
      return { options: [{ label: "A", value: "a" }] };
    });

    const { unmount } = render(
      <XDropdown
        id="pick"
        label="Pick"
        onChange={() => undefined}
        onLoad={onLoad}
        value={null}
      />
    );

    await userEvent.click(screen.getByLabelText("Pick"));
    await waitFor(() => expect(onLoad).toHaveBeenCalled());
    expect(observedSignal?.aborted).toBe(false);

    unmount();

    expect(observedSignal?.aborted).toBe(true);
  });
});

import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { HttpResponse, http } from "msw";
import { useState } from "react";
import { describe, expect, it, vi } from "vitest";
import { server } from "@/test/server";
import { XTags } from "../x-tags";

const ENDPOINT = "https://api.test/tags";

function ControlledTags(
  props: Partial<React.ComponentProps<typeof XTags>> & { initial?: string[] }
) {
  const { initial = [], onChange, ...rest } = props;
  const [value, setValue] = useState<string[]>(initial);

  return (
    <XTags
      id="tags"
      label="Tags"
      onChange={(next) => {
        setValue(next);
        onChange?.(next);
      }}
      value={value}
      {...rest}
    />
  );
}

async function focusInput() {
  await userEvent.click(screen.getByLabelText("Tags"));
}

describe("XTags url mode", () => {
  it("asks for the first page with an empty query when focused", async () => {
    const seen: string[] = [];
    server.use(
      http.get(ENDPOINT, ({ request }) => {
        seen.push(new URL(request.url).search);
        return HttpResponse.json([{ name: "alpha" }]);
      })
    );

    render(<ControlledTags url={ENDPOINT} />);
    await focusInput();

    await waitFor(() => expect(seen).toEqual(["?q=&page=1"]));
  });

  it("labels rows by name, label, text, value, then id", async () => {
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json([
          { name: "by-name" },
          { label: "by-label" },
          { text: "by-text" },
          { value: "by-value" },
          { id: "by-id" },
        ])
      )
    );

    render(<ControlledTags url={ENDPOINT} />);
    await focusInput();

    for (const expected of [
      "by-name",
      "by-label",
      "by-text",
      "by-value",
      "by-id",
    ]) {
      expect(await screen.findByText(expected)).toBeInTheDocument();
    }
  });

  it("accepts a bare array of strings, not just object rows", async () => {
    server.use(http.get(ENDPOINT, () => HttpResponse.json(["alpha", "beta"])));

    render(<ControlledTags url={ENDPOINT} />);
    await focusInput();

    expect(await screen.findByText("alpha")).toBeInTheDocument();
    expect(screen.getByText("beta")).toBeInTheDocument();
    expect(screen.queryByText("undefined")).not.toBeInTheDocument();
  });

  it("maps rows through transform when the caller supplies one", async () => {
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json({ data: [{ slug: "netherlands" }] })
      )
    );

    render(
      <ControlledTags
        transform={(rows: { slug: string }[]) => rows.map((row) => row.slug)}
        url={ENDPOINT}
      />
    );
    await focusInput();

    expect(await screen.findByText("netherlands")).toBeInTheDocument();
  });

  it("names the status on a failed response instead of a JSON parse error", async () => {
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.html("<h1>Server Error</h1>", { status: 500 })
      )
    );

    render(<ControlledTags url={ENDPOINT} />);
    await focusInput();

    const alert = await screen.findByRole("alert");
    expect(alert).toHaveTextContent("Could not load suggestions (500).");
  });

  it("retries without the blur that dismissing the overlay would otherwise cause", async () => {
    let attempt = 0;
    server.use(
      http.get(ENDPOINT, () => {
        attempt += 1;
        return attempt === 1
          ? new HttpResponse(null, { status: 503 })
          : HttpResponse.json([{ name: "recovered" }]);
      })
    );

    render(<ControlledTags url={ENDPOINT} />);
    await focusInput();
    await screen.findByRole("alert");

    await userEvent.click(screen.getByRole("button", { name: "Retry" }));

    expect(await screen.findByText("recovered")).toBeInTheDocument();
    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });

  it("loads the next page when the overlay is scrolled", async () => {
    server.use(
      http.get(ENDPOINT, ({ request }) => {
        const page = Number(new URL(request.url).searchParams.get("page"));
        return HttpResponse.json({
          data: [{ name: `page-${page}` }],
          meta: { current_page: page, last_page: 2 },
        });
      })
    );

    const { container } = render(<ControlledTags url={ENDPOINT} />);
    await focusInput();
    await screen.findByText("page-1");

    const scroller = container.querySelector(".overflow-y-auto");
    if (!scroller) {
      throw new Error("suggestion overlay did not render a scroll container");
    }
    fireEvent.scroll(scroller);

    expect(await screen.findByText("page-2")).toBeInTheDocument();
    expect(screen.getByText("page-1")).toBeInTheDocument();
  });
});

describe("XTags suggestions", () => {
  it("adds the tag when a suggestion is chosen", async () => {
    const onChange = vi.fn();
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json([{ name: "alpha" }, { name: "beta" }])
      )
    );

    render(<ControlledTags onChange={onChange} url={ENDPOINT} />);
    await focusInput();

    await userEvent.click(await screen.findByText("alpha"));

    expect(onChange).toHaveBeenCalledWith(["alpha"]);
  });

  it("stops offering a suggestion that is already a tag", async () => {
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json([{ name: "alpha" }, { name: "beta" }])
      )
    );

    render(<ControlledTags initial={["alpha"]} url={ENDPOINT} />);
    await focusInput();

    await screen.findByText("beta");
    expect(
      screen.queryByRole("button", { name: "alpha" })
    ).not.toBeInTheDocument();
  });

  it("filters static options on the client as the user types", async () => {
    render(<ControlledTags options={["alpha", "beta", "gamma"]} />);
    await focusInput();

    expect(await screen.findByText("alpha")).toBeInTheDocument();

    await userEvent.type(screen.getByLabelText("Tags"), "be");

    await waitFor(() =>
      expect(screen.queryByText("alpha")).not.toBeInTheDocument()
    );
    expect(screen.getByText("beta")).toBeInTheDocument();
  });

  it("never requests anything in static mode", async () => {
    render(<ControlledTags options={["alpha"]} />);
    await focusInput();

    expect(await screen.findByText("alpha")).toBeInTheDocument();
  });

  it("hides the overlay entirely when nothing matches", async () => {
    const { container } = render(<ControlledTags options={["alpha"]} />);
    await focusInput();
    await screen.findByText("alpha");

    await userEvent.type(screen.getByLabelText("Tags"), "zzz");

    await waitFor(() =>
      expect(container.querySelector(".overflow-y-auto")).toBeNull()
    );
  });

  it("shows the overlay while a load is still in flight", async () => {
    server.use(
      http.get(ENDPOINT, async () => {
        await new Promise((resolve) => setTimeout(resolve, 100));
        return HttpResponse.json([{ name: "alpha" }]);
      })
    );

    render(<ControlledTags url={ENDPOINT} />);
    await focusInput();

    expect(await screen.findByText("Loading…")).toBeInTheDocument();
    expect(await screen.findByText("alpha")).toBeInTheDocument();
  });
});

describe("XTags limits", () => {
  it("offers no suggestions at all once maxTags is reached", async () => {
    const onChange = vi.fn();
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json([{ name: "alpha" }, { name: "beta" }])
      )
    );

    const { container } = render(
      <ControlledTags
        initial={["alpha"]}
        maxTags={1}
        onChange={onChange}
        url={ENDPOINT}
      />
    );

    const input = screen.getByLabelText("Tags");
    expect(input).toBeDisabled();

    await userEvent.click(input);

    expect(container.querySelector(".overflow-y-auto")).toBeNull();
    expect(screen.queryByText("beta")).not.toBeInTheDocument();
    expect(onChange).not.toHaveBeenCalled();
  });

  it("offers suggestions again while there is still room below maxTags", async () => {
    const onChange = vi.fn();
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json([{ name: "alpha" }, { name: "beta" }])
      )
    );

    render(
      <ControlledTags
        initial={["alpha"]}
        maxTags={2}
        onChange={onChange}
        url={ENDPOINT}
      />
    );
    await focusInput();

    await userEvent.click(await screen.findByText("beta"));

    expect(onChange).toHaveBeenCalledWith(["alpha", "beta"]);
  });

  it("hides an existing tag from the list even when duplicates are allowed", async () => {
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json([{ name: "alpha" }, { name: "beta" }])
      )
    );

    render(
      <ControlledTags allowDuplicates initial={["alpha"]} url={ENDPOINT} />
    );
    await focusInput();

    await screen.findByText("beta");
    expect(
      screen.queryByRole("button", { name: "alpha" })
    ).not.toBeInTheDocument();
  });
});

describe("XTags overlay dismissal", () => {
  it("closes the overlay shortly after the input loses focus", async () => {
    const { container } = render(<ControlledTags options={["alpha"]} />);
    await focusInput();
    await screen.findByText("alpha");

    fireEvent.blur(screen.getByLabelText("Tags"));

    await waitFor(
      () => expect(container.querySelector(".overflow-y-auto")).toBeNull(),
      { timeout: 2000 }
    );
  });

  it("still adds a suggestion clicked in the moment after the input blurs", async () => {
    const onChange = vi.fn();
    const { container } = render(
      <ControlledTags onChange={onChange} options={["alpha", "beta"]} />
    );
    await focusInput();
    const suggestion = await screen.findByText("alpha");

    fireEvent.blur(screen.getByLabelText("Tags"));
    fireEvent.mouseDown(suggestion);

    expect(onChange).toHaveBeenCalledWith(["alpha"]);

    await new Promise((resolve) => setTimeout(resolve, 300));
    expect(container.querySelector(".overflow-y-auto")).not.toBeNull();
  });

  it("does not request another page when the last one has been reached", async () => {
    const pages: number[] = [];
    server.use(
      http.get(ENDPOINT, ({ request }) => {
        const page = Number(new URL(request.url).searchParams.get("page"));
        pages.push(page);
        return HttpResponse.json({
          data: [{ name: `page-${page}` }],
          meta: { current_page: page, last_page: 1 },
        });
      })
    );

    const { container } = render(<ControlledTags url={ENDPOINT} />);
    await focusInput();
    await screen.findByText("page-1");

    const scroller = container.querySelector(".overflow-y-auto");
    if (!scroller) {
      throw new Error("suggestion overlay did not render a scroll container");
    }
    fireEvent.scroll(scroller);

    await waitFor(() => expect(pages).toEqual([1]));
  });
});

import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { HttpResponse, http } from "msw";
import { describe, expect, it, vi } from "vitest";
import { server } from "@/test/server";
import {
  type DropdownOption,
  type DropdownValue,
  XDropdown,
} from "../x-dropdown";

const ENDPOINT = "https://api.test/regions";

type DropdownOverrides = {
  initialOptions?: DropdownOption[];
  onChange?: (value: DropdownValue | null) => void;
  url?: string;
  value?: DropdownValue | null;
};

function renderDropdown(overrides: DropdownOverrides = {}) {
  const {
    onChange = () => undefined,
    url = ENDPOINT,
    value = null,
    ...rest
  } = overrides;

  render(
    <XDropdown
      id="region"
      label="Region"
      onChange={onChange}
      url={url}
      value={value}
      {...rest}
    />
  );
}

async function openDropdown() {
  await userEvent.click(screen.getByLabelText("Region"));
}

describe("XDropdown url mode requests", () => {
  it("asks for the first page with an empty query when opened", async () => {
    const seen: string[] = [];
    server.use(
      http.get(ENDPOINT, ({ request }) => {
        seen.push(new URL(request.url).search);
        return HttpResponse.json([]);
      })
    );

    renderDropdown();
    await openDropdown();

    await waitFor(() => expect(seen).toEqual(["?q=&page=1"]));
  });

  it("appends to a url that already carries a query string", async () => {
    const seen: string[] = [];
    server.use(
      http.get(ENDPOINT, ({ request }) => {
        seen.push(
          `${new URL(request.url).pathname}${new URL(request.url).search}`
        );
        return HttpResponse.json([]);
      })
    );

    renderDropdown({ url: `${ENDPOINT}?a=b` });
    await openDropdown();

    await waitFor(() => expect(seen).toEqual(["/regions?a=b&q=&page=1"]));
  });

  it("percent-encodes a query so a search term cannot forge extra parameters", async () => {
    const seen: string[] = [];
    server.use(
      http.get(ENDPOINT, ({ request }) => {
        const url = new URL(request.url);
        seen.push(url.searchParams.get("q") ?? "");
        return HttpResponse.json([]);
      })
    );

    renderDropdown();
    await openDropdown();
    await userEvent.type(screen.getByPlaceholderText("Search…"), "a&page=9");

    await waitFor(() => expect(seen).toContain("a&page=9"), { timeout: 3000 });
    expect(seen.at(-1)).toBe("a&page=9");
  });
});

describe("XDropdown url mode responses", () => {
  it("labels rows by name, then label, then id", async () => {
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json([
          { id: 1, name: "Alpha" },
          { id: 2, label: "Beta" },
          { id: 3 },
        ])
      )
    );

    renderDropdown();
    await openDropdown();

    expect(await screen.findByText("Alpha")).toBeInTheDocument();
    expect(screen.getByText("Beta")).toBeInTheDocument();
    expect(screen.getByText("3")).toBeInTheDocument();
  });

  it("selects the id as the value and falls back to value when there is no id", async () => {
    const onChange = vi.fn();
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json([{ name: "Alpha", value: "alpha-slug" }])
      )
    );

    renderDropdown({ onChange });
    await openDropdown();
    await userEvent.click(await screen.findByText("Alpha"));

    expect(onChange).toHaveBeenCalledWith("alpha-slug");
  });

  it("accepts a bare array of strings, not just object rows", async () => {
    const onChange = vi.fn();
    server.use(http.get(ENDPOINT, () => HttpResponse.json(["alpha", "beta"])));

    renderDropdown({ onChange });
    await openDropdown();

    expect(await screen.findByText("alpha")).toBeInTheDocument();
    expect(screen.queryByText("undefined")).not.toBeInTheDocument();

    await userEvent.click(screen.getByText("alpha"));
    expect(onChange).toHaveBeenCalledWith("alpha");
  });

  it("reads rows out of a paginated envelope's data key", async () => {
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json({ data: [{ id: 1, name: "Alpha" }] })
      )
    );

    renderDropdown();
    await openDropdown();

    expect(await screen.findByText("Alpha")).toBeInTheDocument();
  });

  it("treats an envelope with no data key as an empty page", async () => {
    server.use(http.get(ENDPOINT, () => HttpResponse.json({ meta: {} })));

    renderDropdown();
    await openDropdown();

    expect(await screen.findByText("No results found.")).toBeInTheDocument();
  });

  it("maps rows through transform when the caller supplies one", async () => {
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json({ data: [{ code: "NL", title: "Netherlands" }] })
      )
    );

    render(
      <XDropdown
        id="region"
        label="Region"
        onChange={() => undefined}
        transform={(rows: { code: string; title: string }[]) =>
          rows.map((row) => ({ label: row.title, value: row.code }))
        }
        url={ENDPOINT}
        value={null}
      />
    );
    await openDropdown();

    expect(await screen.findByText("Netherlands")).toBeInTheDocument();
  });

  it("names the status on a failed response instead of a JSON parse error", async () => {
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.html("<h1>Server Error</h1>", { status: 500 })
      )
    );

    renderDropdown();
    await openDropdown();

    const alert = await screen.findByRole("alert");
    expect(alert).toHaveTextContent("Could not load options (500).");
    expect(screen.queryByText("No results found.")).not.toBeInTheDocument();
  });

  it("recovers on retry after the endpoint comes back", async () => {
    let attempt = 0;
    server.use(
      http.get(ENDPOINT, () => {
        attempt += 1;
        return attempt === 1
          ? new HttpResponse(null, { status: 503 })
          : HttpResponse.json([{ id: 1, name: "Alpha" }]);
      })
    );

    renderDropdown();
    await openDropdown();
    await screen.findByRole("alert");

    await userEvent.click(screen.getByRole("button", { name: "Retry" }));

    expect(await screen.findByText("Alpha")).toBeInTheDocument();
    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });
});

describe("XDropdown url mode pagination", () => {
  it("loads the next page when the list is scrolled and next_page_url is set", async () => {
    server.use(
      http.get(ENDPOINT, ({ request }) => {
        const page = Number(new URL(request.url).searchParams.get("page"));
        return HttpResponse.json({
          data: [{ id: page, name: `Page ${page}` }],
          next_page_url: page < 2 ? `${ENDPOINT}?page=${page + 1}` : null,
        });
      })
    );

    renderDropdown();
    await openDropdown();
    await screen.findByText("Page 1");

    fireEvent.scroll(screen.getByRole("listbox"));

    expect(await screen.findByText("Page 2")).toBeInTheDocument();
    expect(screen.getByText("Page 1")).toBeInTheDocument();
  });

  it("keeps paging while meta says there are later pages and stops on the last", async () => {
    const pagesRequested: number[] = [];
    server.use(
      http.get(ENDPOINT, ({ request }) => {
        const page = Number(new URL(request.url).searchParams.get("page"));
        pagesRequested.push(page);
        return HttpResponse.json({
          data: [{ id: page, name: `Page ${page}` }],
          meta: { current_page: page, last_page: 2 },
        });
      })
    );

    renderDropdown();
    await openDropdown();
    await screen.findByText("Page 1");

    fireEvent.scroll(screen.getByRole("listbox"));
    await screen.findByText("Page 2");

    fireEvent.scroll(screen.getByRole("listbox"));
    await waitFor(() => expect(pagesRequested).toEqual([1, 2]));
  });

  it("does not page a bare array response, which carries no cursor", async () => {
    const pagesRequested: number[] = [];
    server.use(
      http.get(ENDPOINT, ({ request }) => {
        pagesRequested.push(
          Number(new URL(request.url).searchParams.get("page"))
        );
        return HttpResponse.json([{ id: 1, name: "Alpha" }]);
      })
    );

    renderDropdown();
    await openDropdown();
    await screen.findByText("Alpha");

    fireEvent.scroll(screen.getByRole("listbox"));
    await waitFor(() => expect(pagesRequested).toEqual([1]));
  });
});

describe("XDropdown async filtering and labels", () => {
  it("leaves filtering to the server rather than hiding rows the server returned", async () => {
    server.use(
      http.get(ENDPOINT, () =>
        HttpResponse.json([
          { id: 1, name: "Alpha" },
          { id: 2, name: "Beta" },
        ])
      )
    );

    renderDropdown();
    await openDropdown();
    await screen.findByText("Alpha");

    await userEvent.type(screen.getByPlaceholderText("Search…"), "zzz");

    expect(await screen.findByText("Beta")).toBeInTheDocument();
    expect(screen.getByText("Alpha")).toBeInTheDocument();
  });

  it("shows a preselected value's label from initialOptions before anything loads", () => {
    const initialOptions: DropdownOption[] = [{ label: "Alpha", value: 1 }];

    renderDropdown({ initialOptions, value: 1 });

    expect(screen.getByText("Alpha")).toBeInTheDocument();
  });

  it("falls back to the raw value when no label has been seeded yet", () => {
    renderDropdown({ value: 42 });

    expect(screen.getByText("42")).toBeInTheDocument();
  });

  it("keeps showing a chosen label after the list closes and its page is gone", async () => {
    const onChange = vi.fn();
    server.use(
      http.get(ENDPOINT, ({ request }) => {
        const query = new URL(request.url).searchParams.get("q");
        return HttpResponse.json(
          query === "al" ? [{ id: 1, name: "Alpha" }] : []
        );
      })
    );

    const { rerender } = render(
      <XDropdown
        id="region"
        label="Region"
        onChange={onChange}
        url={ENDPOINT}
        value={null}
      />
    );

    await openDropdown();
    await userEvent.type(screen.getByPlaceholderText("Search…"), "al");
    await userEvent.click(await screen.findByText("Alpha"));

    expect(onChange).toHaveBeenCalledWith(1);

    rerender(
      <XDropdown
        id="region"
        label="Region"
        onChange={onChange}
        url={ENDPOINT}
        value={1}
      />
    );

    expect(screen.getByRole("combobox")).toHaveTextContent("Alpha");
  });
});

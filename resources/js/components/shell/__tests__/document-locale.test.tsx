import { act, render } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { useDirection } from "@/components/shadcn/ui/direction";
import { DocumentLocale } from "../document-locale";

type NavigateListener = (event: {
  detail: { page: { props: { direction: string; locale: string } } };
}) => void;

const listeners: NavigateListener[] = [];

vi.mock("@inertiajs/react", () => ({
  router: {
    on: (_event: string, listener: NavigateListener) => {
      listeners.push(listener);
      return () => listeners.splice(listeners.indexOf(listener), 1);
    },
  },
}));

function navigate(direction: string, locale: string) {
  act(() => {
    for (const listener of [...listeners]) {
      listener({ detail: { page: { props: { direction, locale } } } });
    }
  });
}

function Direction() {
  return <span data-testid="direction">{useDirection()}</span>;
}

describe("DocumentLocale", () => {
  beforeEach(() => {
    listeners.length = 0;
  });

  it("follows each Inertia visit, not only the first page", () => {
    const { getByTestId } = render(
      <DocumentLocale direction="ltr" locale="en">
        <Direction />
      </DocumentLocale>
    );

    expect(document.documentElement.dir).toBe("ltr");
    expect(document.documentElement.lang).toBe("en");
    expect(getByTestId("direction").textContent).toBe("ltr");

    navigate("rtl", "ar");

    expect(document.documentElement.dir).toBe("rtl");
    expect(document.documentElement.lang).toBe("ar");
    expect(getByTestId("direction").textContent).toBe("rtl");
  });

  it("writes a BCP 47 tag for an underscore locale", () => {
    render(
      <DocumentLocale direction="ltr" locale="pt_BR">
        <span />
      </DocumentLocale>
    );

    expect(document.documentElement.lang).toBe("pt-BR");
  });
});

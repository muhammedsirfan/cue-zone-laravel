import { describe, expect, it, vi } from "vitest";
import {
  type EventSource,
  isConfirmRequest,
  replayableVisit,
  watchForPasswordConfirmation,
} from "../password-confirm";

type Listener = (event: unknown) => void;

function fakeSource() {
  const listeners = new Map<string, Listener>();
  const source: EventSource = {
    on: (name, listener) => {
      listeners.set(name, listener as Listener);

      return () => listeners.delete(name);
    },
  };

  return {
    finish: (visit: Record<string, unknown>) =>
      listeners.get("finish")?.({ detail: { visit } }),
    listeners,
    respond: (status: number, data: unknown) => {
      const event = {
        detail: { response: { data, status } },
        preventDefault: vi.fn(),
      };
      listeners.get("httpException")?.(event);

      return event;
    },
    source,
    start: (visit: Record<string, unknown>) =>
      listeners.get("start")?.({ detail: { visit } }),
  };
}

const write = {
  completed: false,
  data: { name: "Supervisor" },
  id: "v1",
  method: "post",
  onFinish: vi.fn(),
  url: new URL("https://app.test/admin/roles"),
};

describe("isConfirmRequest", () => {
  it("accepts only a 423 that says confirm", () => {
    expect(isConfirmRequest({ data: { confirm: true }, status: 423 })).toBe(
      true
    );
    expect(isConfirmRequest({ data: { confirm: true }, status: 403 })).toBe(
      false
    );
    expect(isConfirmRequest({ data: { message: "x" }, status: 423 })).toBe(
      false
    );
    expect(isConfirmRequest({ data: "<html>", status: 423 })).toBe(false);
  });
});

describe("replayableVisit", () => {
  it("keeps method, data and callbacks but drops bookkeeping", () => {
    const replay = replayableVisit(write);

    expect(replay.url).toBe("https://app.test/admin/roles");
    expect(replay.options).toMatchObject({
      data: { name: "Supervisor" },
      method: "post",
      onFinish: write.onFinish,
    });
    expect(replay.options).not.toHaveProperty("id");
    expect(replay.options).not.toHaveProperty("url");
    expect(replay.options).not.toHaveProperty("completed");
  });
});

describe("watchForPasswordConfirmation", () => {
  it("hands the refused write to the dialog and swallows the 423", () => {
    const fake = fakeSource();
    const onConfirmRequired = vi.fn();
    watchForPasswordConfirmation(onConfirmRequired, fake.source);

    fake.start(write);
    const event = fake.respond(423, { confirm: true });

    expect(event.preventDefault).toHaveBeenCalledOnce();
    expect(onConfirmRequired).toHaveBeenCalledOnce();
    expect(onConfirmRequired.mock.calls[0][0].options).toMatchObject({
      data: { name: "Supervisor" },
      method: "post",
    });
  });

  it("ignores GET visits, other errors and a 423 with nothing in flight", () => {
    const fake = fakeSource();
    const onConfirmRequired = vi.fn();
    watchForPasswordConfirmation(onConfirmRequired, fake.source);

    expect(
      fake.respond(423, { confirm: true }).preventDefault
    ).not.toHaveBeenCalled();

    fake.start({ ...write, method: "get" });
    fake.respond(423, { confirm: true });

    fake.start(write);
    expect(
      fake.respond(500, { confirm: true }).preventDefault
    ).not.toHaveBeenCalled();
    expect(onConfirmRequired).not.toHaveBeenCalled();
  });

  it("forgets a write once it finishes", () => {
    const fake = fakeSource();
    const onConfirmRequired = vi.fn();
    watchForPasswordConfirmation(onConfirmRequired, fake.source);

    fake.start(write);
    fake.finish(write);

    expect(
      fake.respond(423, { confirm: true }).preventDefault
    ).not.toHaveBeenCalled();
    expect(onConfirmRequired).not.toHaveBeenCalled();
  });

  it("confirms without replaying when two writes overlap", () => {
    const fake = fakeSource();
    const onConfirmRequired = vi.fn();
    watchForPasswordConfirmation(onConfirmRequired, fake.source);

    fake.start(write);
    fake.start({ ...write, id: "v2", url: new URL("https://app.test/other") });
    const event = fake.respond(423, { confirm: true });

    expect(event.preventDefault).toHaveBeenCalledOnce();
    expect(onConfirmRequired).toHaveBeenCalledWith(null, "password");
  });

  it("removes every listener on cleanup", () => {
    const fake = fakeSource();
    watchForPasswordConfirmation(vi.fn(), fake.source)();

    expect(fake.listeners.size).toBe(0);
  });
});

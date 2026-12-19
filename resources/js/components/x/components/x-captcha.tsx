import { useEffect, useRef, useState } from "react";
import { Input } from "@/components/shadcn/ui/input";
import { useT } from "@/lib/i18n";
import { fieldDescribedBy, fieldErrorId, XField } from "./x-field";

const TURNSTILE_SCRIPT =
  "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";

type TurnstileApi = {
  render: (
    element: HTMLElement,
    options: {
      sitekey: string;
      action: string;
      callback: (token: string) => void;
      "expired-callback": () => void;
      "error-callback": () => void;
    }
  ) => string;
  reset: (widgetId: string) => void;
  remove: (widgetId: string) => void;
};

declare global {
  interface Window {
    turnstile?: TurnstileApi;
  }
}

let turnstileScript: Promise<TurnstileApi> | null = null;

function loadTurnstile(): Promise<TurnstileApi> {
  turnstileScript ??= new Promise<TurnstileApi>((resolve, reject) => {
    const script = document.createElement("script");
    script.src = TURNSTILE_SCRIPT;
    script.async = true;
    script.onload = () =>
      window.turnstile ? resolve(window.turnstile) : reject(new Error("empty"));
    script.onerror = () => reject(new Error("blocked"));
    document.head.append(script);
  }).catch((error: unknown) => {
    // A failed load must not poison the next mount.
    turnstileScript = null;
    throw error;
  });

  return turnstileScript;
}

export type XCaptchaProps = {
  /** The server's `captcha.driver`; the Turnstile script loads only for `turnstile`. */
  driver: string;
  siteKey: string | null;
  action: string;
  error?: string;
  /** A provider accepts each token once: change this after every submit to get a fresh one. */
  resetKey?: unknown;
  id?: string;
};

/**
 * Posts the answer as `captcha_token`. A Turnstile widget fills it in; any
 * other driver gets a text input for the typed answer.
 */
export function XCaptcha({
  driver,
  siteKey,
  action,
  error,
  resetKey,
  id = "captcha",
}: XCaptchaProps) {
  const t = useT();

  if (driver === "turnstile" && siteKey) {
    return (
      <TurnstileWidget
        action={action}
        error={error}
        id={id}
        resetKey={resetKey}
        siteKey={siteKey}
      />
    );
  }

  return (
    <XField error={error} htmlFor={id} label={t("ui.captcha.label")}>
      <Input
        aria-describedby={fieldDescribedBy({ error, id })}
        aria-invalid={Boolean(error)}
        autoComplete="off"
        id={id}
        name="captcha_token"
        placeholder={t("ui.captcha.placeholder")}
        required
      />
    </XField>
  );
}

function TurnstileWidget({
  siteKey,
  action,
  error,
  resetKey,
  id,
}: Pick<XCaptchaProps, "action" | "error" | "resetKey"> & {
  siteKey: string;
  id: string;
}) {
  const t = useT();
  const container = useRef<HTMLDivElement>(null);
  const widget = useRef<{ api: TurnstileApi; id: string } | null>(null);
  const [token, setToken] = useState("");
  const [state, setState] = useState<"loading" | "ready" | "failed">("loading");

  useEffect(() => {
    let cancelled = false;

    loadTurnstile()
      .then((api) => {
        if (cancelled || !container.current) {
          return;
        }
        widget.current = {
          api,
          id: api.render(container.current, {
            action,
            callback: setToken,
            "error-callback": () => setToken(""),
            "expired-callback": () => setToken(""),
            sitekey: siteKey,
          }),
        };
        setState("ready");
      })
      .catch(() => setState("failed"));

    return () => {
      cancelled = true;
      widget.current?.api.remove(widget.current.id);
      widget.current = null;
    };
  }, [siteKey, action]);

  // biome-ignore lint/correctness/useExhaustiveDependencies: a changed key is the signal to reset
  useEffect(() => {
    if (widget.current) {
      widget.current.api.reset(widget.current.id);
    }
    setToken("");
  }, [resetKey]);

  const message =
    state === "failed" ? t("ui.captcha.unavailable") : (error ?? undefined);

  return (
    <XField error={message} htmlFor={id}>
      <fieldset
        aria-describedby={message ? fieldErrorId(id) : undefined}
        id={id}
      >
        <legend className="sr-only">{t("ui.captcha.label")}</legend>
        <div ref={container} />
        {state === "loading" && (
          <p className="text-muted-foreground text-sm">
            {t("ui.captcha.loading")}
          </p>
        )}
        <input name="captcha_token" type="hidden" value={token} />
      </fieldset>
    </XField>
  );
}

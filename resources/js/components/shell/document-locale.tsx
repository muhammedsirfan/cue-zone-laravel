import { router } from "@inertiajs/react";
import { type ReactNode, useEffect, useState } from "react";
import { DirectionProvider } from "@/components/shadcn/ui/direction";
import type { SharedData } from "@/types";

type DocumentLocaleProps = {
  children: ReactNode;
  direction: SharedData["direction"];
  locale: string;
};

/**
 * Keeps `<html dir lang>` and Base UI's direction in step with the page props.
 * `withApp` only ever sees the first page, so a visit that changes the locale
 * (login, logout, impersonation, a profile save) is picked up from the
 * `navigate` event instead.
 */
export function DocumentLocale({
  children,
  direction: initialDirection,
  locale: initialLocale,
}: DocumentLocaleProps) {
  const [{ direction, locale }, setDocument] = useState({
    direction: initialDirection,
    locale: initialLocale,
  });

  useEffect(
    () =>
      router.on("navigate", (event) => {
        // The event's page is not typed with the shared props.
        const { direction: next, locale: nextLocale } = event.detail.page.props;
        setDocument({
          direction: next === "rtl" ? "rtl" : "ltr",
          locale: String(nextLocale),
        });
      }),
    []
  );

  useEffect(() => {
    document.documentElement.dir = direction;
    document.documentElement.lang = locale.replace("_", "-");
  }, [direction, locale]);

  return (
    <DirectionProvider direction={direction}>{children}</DirectionProvider>
  );
}

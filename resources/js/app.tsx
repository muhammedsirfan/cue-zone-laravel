import "../css/app.css";
import "./lib/install-prompt";

import { createInertiaApp, type ResolvedComponent } from "@inertiajs/react";
import type { Translations } from "@/lib/i18n";
import AppLayout from "./components/layouts/app-layout";
import AuthLayout from "./components/layouts/auth-layout";
import SettingsLayout from "./components/layouts/settings/layout";
import { Toaster } from "./components/shadcn/ui/toast";
import { TooltipProvider } from "./components/shadcn/ui/tooltip";
import { DocumentLocale } from "./components/shell/document-locale";
import { PasswordConfirmDialog } from "./components/x/auth/password-confirm-dialog";
import { installHistoryBlocker } from "./components/x/form/use-history-blocker";
import { ToastBridge } from "./components/x/toast-bridge";
import { AppSettings } from "./config/app";
import { initializeTheme } from "./hooks/use-appearance";
import { viewerTimeZone } from "./lib/datetime";
import { startNavigationTrail } from "./lib/navigation-trail";
import { applyThemeColor } from "./lib/theme-color";
import { installModelContextShim } from "./lib/webmcp";
import type { SharedData } from "./types";

const appName = AppSettings.title || "Laravel";

installHistoryBlocker();

// The plugin's page glob has no ignore option, so co-located specs would ship as chunks.
const pageModules = import.meta.glob<{ default: ResolvedComponent }>([
  "./pages/**/*.{ts,tsx}",
  "!**/__tests__/**",
  "!**/*.test.{ts,tsx}",
]);

async function resolvePageComponent(name: string): Promise<ResolvedComponent> {
  // Auth pages mount no realtime consumers; resolve() runs before render, so Echo is ready elsewhere.
  if (!name.startsWith("auth/")) {
    await import("./lib/echo");
  }

  const loader =
    pageModules[`./pages/${name}.tsx`] ?? pageModules[`./pages/${name}.ts`];
  const module = await loader?.();

  if (!module) {
    throw new Error(`Page not found: ${name}`);
  }

  return module.default;
}

createInertiaApp({
  defaults: {
    visitOptions: () => ({ viewTransition: true }),
  },
  layout: (name) => {
    switch (true) {
      case name.startsWith("auth/"):
        return AuthLayout;
      case name.startsWith("settings/"):
        return [AppLayout, SettingsLayout];
      // Error pages stand alone: an unmatched route never starts the session,
      // so there is no signed-in user for the app shell to render.
      case name.startsWith("errors/"):
        return null;
      // Printed sheets and the customer's QR page have no app shell.
      case name.startsWith("print/"):
      case name.startsWith("public/"):
        return null;
      default:
        return AppLayout;
    }
  },
  progress: {
    color: AppSettings.themeColor,
  },
  resolve: resolvePageComponent,
  strictMode: true,
  title: (title) => (title ? `${title} - ${appName}` : appName),
  withApp(app, { page }) {
    return (
      <DocumentLocale
        direction={page.props.direction as SharedData["direction"]}
        locale={page.props.locale as SharedData["locale"]}
      >
        <TooltipProvider delay={0}>
          {app}
          <Toaster />
          <ToastBridge />
          <PasswordConfirmDialog
            translations={(page.props.translations ?? {}) as Translations}
          />
        </TooltipProvider>
      </DocumentLocale>
    );
  },
});

// This will set light / dark mode on load...
initializeTheme();

// Apply the configured brand color to the `--primary` design token.
applyThemeColor(AppSettings.themeColor);

installModelContextShim();

startNavigationTrail();

/**
 * Tell the server which zone the viewer is in, so a "day" in a date filter or a
 * chart bucket means their day rather than a UTC one. A cookie rather than a
 * header, because export links are plain navigations that carry no headers.
 */
function publishViewerTimeZone(): void {
  if (typeof document === "undefined") {
    return;
  }

  const zone = viewerTimeZone();
  const oneYear = 60 * 60 * 24 * 365;

  // A single write of a non-sensitive value; CookieStore is async and not
  // universally supported yet.
  // biome-ignore lint/suspicious/noDocumentCookie: see above
  document.cookie = `viewer_timezone=${encodeURIComponent(zone)};path=/;max-age=${oneYear};SameSite=Lax`;
}

publishViewerTimeZone();

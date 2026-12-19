import type { AppConfig } from "@/types";

const appName = import.meta.env.VITE_APP_NAME || "Cue Zone";

/**
 * Branding, from the Cue Zone logo. The wordmark has a dark-mode file with
 * white lettering, because an `<img>` cannot inherit the text colour; the
 * square mark is green with white lines, so it reads on both.
 */
export const AppSettings: AppConfig = {
  defaultLogo: {
    className: "h-8 w-auto",
    darkPath: "/logo-dark.svg",
    path: "/logo.svg",
  },
  login: {
    logo: {
      className: "h-12 w-auto",
      darkPath: "/logo-dark.svg",
      path: "/logo.svg",
    },
  },
  menu: {
    appName,
    collapsedLogo: {
      className: "size-8",
      path: "/logo-mark.svg",
    },
    display: {
      appName: false,
      logo: true,
    },
    logo: {
      className: "h-8 w-auto",
      darkPath: "/logo-dark.svg",
    },
  },
  themeColor: "#0F7A3E",
  title: appName,
};

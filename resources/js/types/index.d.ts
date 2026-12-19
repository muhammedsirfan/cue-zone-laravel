import type { Translations } from "@/lib/i18n";
import type { Auth } from "./auth";
import type { FlashToast } from "./ui";

export type SharedData = {
  auth: Auth;
  flash?: {
    toast?: FlashToast;
  };
  /** Present only while the current session is impersonating another user. */
  impersonate?: {
    active: true;
    impersonator: string | null;
    user: string;
  } | null;
  /** Data-table defaults sourced from `config/datatable.php`. */
  datatable: {
    perPage: number;
    perPageOptions: number[];
  };
  /** `ltr` or `rtl`, from the locale; logical classes follow it. */
  direction: "ltr" | "rtl";
  /** The locale in force for this request, and the ones `config('app.locales')` lets a user choose. */
  locale: string;
  locales: string[];
  name: string;
  /** Whether Settings › Privacy is published (`privacy.notice.contact.email` is set). */
  privacyNotice: boolean;
  sidebarOpen: boolean;
  /** The `lang/ui` group for the current locale, English filling missing keys. */
  translations: Translations;
  [key: string]: unknown;
};

export type * from "./auth";
export type * from "./config";
export type * from "./navigation";
export type * from "./ui";

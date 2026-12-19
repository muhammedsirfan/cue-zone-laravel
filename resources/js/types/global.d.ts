import type { Translations } from "@/lib/i18n";
import type { Auth } from "@/types/auth";
import type { NavBadges } from "@/types/navigation";

declare module "react" {
  // eslint-disable-next-line @typescript-eslint/no-unused-vars
  type InputHTMLAttributes<T> = {
    passwordrules?: string;
  };
}

declare module "@inertiajs/core" {
  export type InertiaConfig = {
    sharedPageProps: {
      name: string;
      auth: Auth;
      direction: "ltr" | "rtl";
      locale: string;
      navBadges?: NavBadges;
      sidebarOpen: boolean;
      translations: Translations;
      [key: string]: unknown;
    };
  };
}

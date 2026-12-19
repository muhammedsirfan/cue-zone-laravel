import type { Panel } from "@/lib/permissions";
import type { NavItem } from "./navigation";

/** A logo/image reference, reused across the menu, login, and default branding. */
export type LogoConfig = {
  path?: string;
  /** Shown instead of `path` in dark mode, for a logo whose lettering would vanish on a dark background. */
  darkPath?: string;
  className?: string;
};

/**
 * App-wide branding and menu configuration.
 *
 * @see AppSettings in `@/config/app`
 */
export type AppConfig = {
  menu?: {
    appName?: string;
    display?: {
      logo?: boolean;
      appName?: boolean;
    };
    logo?: LogoConfig;
    /**
     * The mark shown in place of `logo` when the sidebar is collapsed to icons.
     * Without it the full logo is squeezed into the icon rail.
     */
    collapsedLogo?: LogoConfig;
  };
  login?: {
    logo?: LogoConfig;
  };
  title: string;
  defaultLogo?: LogoConfig;
  /**
   * Brand accent color; applied to `--primary` and `--ring` on boot. A hex
   * value also derives a readable `--primary-foreground`.
   */
  themeColor: string;
};

/**
 * Navigation configuration consumed by the sidebar and command palette.
 *
 * @see Configs in `@/config/nav`
 */
export type NavConfig = {
  /** Navigation items per panel; the sidebar picks the current user's panel. */
  navByPanel: Record<Panel, NavItem[]>;
};

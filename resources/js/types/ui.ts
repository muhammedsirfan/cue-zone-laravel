import type { ReactNode } from "react";
import type { BreadcrumbItem } from "@/types/navigation";

export type AppLayoutProps = {
  children: ReactNode;
  breadcrumbs?: BreadcrumbItem[];
};

export type AppVariant = "header" | "sidebar";

/**
 * A flashed action button. A URL crosses the wire (plus a method and body for
 * an Undo), which `use-flash-toast` turns into a `router.visit`.
 */
export type FlashToastAction = {
  label: string;
  url: string;
  /** Defaults to a plain GET visit; `patch` is how an Undo restores a record. */
  method?: "get" | "patch" | "post";
  /** Body for a non-GET `method`; keeps a long id list out of the URL. */
  data?: Record<string, string | string[]>;
};

export type FlashToast = {
  type: "success" | "info" | "warning" | "error";
  message: string;
  action?: FlashToastAction;
};

export type AuthLayoutProps = {
  children?: ReactNode;
  name?: string;
  title?: string;
  description?: string;
};

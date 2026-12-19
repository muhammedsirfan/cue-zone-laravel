import type { Panel } from "@/lib/permissions";

export type User = {
  id: number;
  name: string;
  email: string;
  avatar?: string;
  locale: string | null;
  email_verified_at: string | null;
  created_at: string;
  updated_at: string;
  [key: string]: unknown;
};

export type Auth = {
  user: User;
  permissions: string[];
  roles: string[];
  /** The panel (application surface) the current user belongs to. */
  panel: Panel | null;
};

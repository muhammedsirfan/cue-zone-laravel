import type { LucideIcon } from "lucide-react";
import type { ReactNode } from "react";

export type Nudge = {
  id: string;
  icon: LucideIcon;
  title: string;
  description: string;
  actions: ReactNode;
  dismiss: () => void;
};

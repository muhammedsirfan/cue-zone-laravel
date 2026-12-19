import { router } from "@inertiajs/react";
import { useEffect, useState } from "react";
import type { XBreadcrumbItem } from "@/components/x/page/x-breadcrumbs";
import {
  crumbsFromTrail,
  projectTrail,
  type TrailEntry,
} from "@/lib/navigation-trail";

export function useNavigationTrail(
  currentUrl: string,
  currentTitle: string
): { crumbs: XBreadcrumbItem[] | null; previous?: TrailEntry } {
  const [, setVersion] = useState(0);

  useEffect(
    () => router.on("navigate", () => setVersion((version) => version + 1)),
    []
  );

  const trail = projectTrail(currentUrl);

  return {
    crumbs: crumbsFromTrail(trail, currentTitle),
    previous: trail.at(-2),
  };
}

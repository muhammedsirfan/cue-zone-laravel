import { Link, usePage } from "@inertiajs/react";
import { Fragment } from "react/jsx-runtime";
import {
  Breadcrumb,
  BreadcrumbEllipsis,
  BreadcrumbItem,
  BreadcrumbLink,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from "@/components/shadcn/ui/breadcrumb";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/shadcn/ui/dropdown-menu";
import { useNavigationTrail } from "@/hooks/use-navigation-trail";
import { usePanelRoutes } from "@/hooks/use-panel-routes";
import { resetTrailOnPlainClick } from "@/lib/navigation-trail";

export type XBreadcrumbItem = {
  label: string;
  href?:
    | string
    | { url: string; method: "get" | "post" | "put" | "patch" | "delete" };
};

type BreadcrumbsProps = {
  items?: XBreadcrumbItem[];
  /** The page's own title; with it, a navigation trail can replace `items`. */
  currentTitle?: string;
  /** Only the parent crumb, as a link — for a phone header. */
  compact?: boolean;
};

export function XBreadcrumbs({
  items = [],
  currentTitle,
  compact = false,
}: BreadcrumbsProps) {
  const { url } = usePage();
  const { crumbs } = useNavigationTrail(url, currentTitle ?? "");
  const source = currentTitle ? (crumbs ?? items) : items;

  // The dashboard root is panel-scoped (`/admin/dashboard`, `/<panel>/dashboard`);
  // there is no unprefixed `/dashboard` route to fall back on.
  const { dashboard } = usePanelRoutes();

  const trail: XBreadcrumbItem[] = [
    { href: dashboard().url, label: "Dashboard" },
    ...source,
  ];

  if (compact) {
    const ancestors = trail.slice(0, -1);
    const parent =
      ancestors.findLast((item) => item.href !== undefined) ?? ancestors.at(-1);

    if (!parent) {
      return null;
    }

    return (
      <Breadcrumb>
        <BreadcrumbList>
          <BreadcrumbItem>
            {parent.href === undefined ? (
              <BreadcrumbPage>{parent.label}</BreadcrumbPage>
            ) : (
              <BreadcrumbLink render={<Link href={parent.href} />}>
                {parent.label}
              </BreadcrumbLink>
            )}
          </BreadcrumbItem>
        </BreadcrumbList>
      </Breadcrumb>
    );
  }

  const repeatsTitle =
    currentTitle !== undefined && trail.at(-1)?.label === currentTitle;
  const shown = repeatsTitle ? trail.slice(0, -1) : trail;
  const totalItems = shown.length;
  const isDashboard = url.split("?")[0] === dashboard().url;

  if (totalItems === 0 || (totalItems === 1 && (repeatsTitle || isDashboard))) {
    return null;
  }

  if (totalItems <= 3) {
    return (
      <Breadcrumb>
        <BreadcrumbList>
          {shown.map((item, index) => {
            const isLast = !repeatsTitle && index === totalItems - 1;
            return (
              // biome-ignore lint/suspicious/noArrayIndexKey: trails can repeat a label
              <Fragment key={`${index}-${item.label}`}>
                <BreadcrumbItem>
                  {isLast ? (
                    <BreadcrumbPage>{item.label}</BreadcrumbPage>
                  ) : (
                    <BreadcrumbLink
                      render={
                        <Link
                          href={item.href}
                          onClick={
                            index === 0 ? resetTrailOnPlainClick : undefined
                          }
                        />
                      }
                    >
                      {item.label}
                    </BreadcrumbLink>
                  )}
                </BreadcrumbItem>
                {index < totalItems - 1 && <BreadcrumbSeparator />}
              </Fragment>
            );
          })}
        </BreadcrumbList>
      </Breadcrumb>
    );
  }

  const [firstItem] = shown;
  const middleItems = shown.slice(1, totalItems - 2);
  const secondLastItem = shown[totalItems - 2];
  const lastItem = shown[totalItems - 1];

  return (
    <Breadcrumb>
      <BreadcrumbList>
        {/* First item */}
        <BreadcrumbItem>
          <BreadcrumbLink
            render={
              <Link href={firstItem.href} onClick={resetTrailOnPlainClick} />
            }
          >
            {firstItem.label}
          </BreadcrumbLink>
        </BreadcrumbItem>
        <BreadcrumbSeparator />

        {/* Dropdown for middle items */}
        <BreadcrumbItem>
          <DropdownMenu>
            <DropdownMenuTrigger className="flex items-center gap-1">
              <BreadcrumbEllipsis className="size-4" />
              <span className="sr-only">Toggle menu</span>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
              {middleItems.map((item, index) => (
                <DropdownMenuItem
                  // biome-ignore lint/suspicious/noArrayIndexKey: trails can repeat a label
                  key={`${index}-${item.label}`}
                  render={<Link href={item.href} />}
                >
                  {item.label}
                </DropdownMenuItem>
              ))}
            </DropdownMenuContent>
          </DropdownMenu>
        </BreadcrumbItem>
        <BreadcrumbSeparator />

        {/* Second last item */}
        <BreadcrumbItem>
          <BreadcrumbLink render={<Link href={secondLastItem.href} />}>
            {secondLastItem.label}
          </BreadcrumbLink>
        </BreadcrumbItem>
        <BreadcrumbSeparator />

        {/* Last item */}
        <BreadcrumbItem>
          {repeatsTitle ? (
            <BreadcrumbLink render={<Link href={lastItem.href} />}>
              {lastItem.label}
            </BreadcrumbLink>
          ) : (
            <BreadcrumbPage>{lastItem.label}</BreadcrumbPage>
          )}
        </BreadcrumbItem>
      </BreadcrumbList>
    </Breadcrumb>
  );
}

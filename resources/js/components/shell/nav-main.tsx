import { Link, usePage } from "@inertiajs/react";
import { ChevronRight } from "lucide-react";
import {
  Collapsible,
  CollapsibleContent,
  CollapsibleTrigger,
} from "@/components/shadcn/ui/collapsible";
import {
  SidebarGroup,
  SidebarGroupLabel,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  SidebarMenuSub,
  SidebarMenuSubButton,
  SidebarMenuSubItem,
} from "@/components/shadcn/ui/sidebar";
import { NavBadge, useNavBadges } from "@/components/shell/nav-badge";
import { findActiveNavItem, isNavItemActive } from "@/lib/nav-active";
import { resetTrailOnPlainClick } from "@/lib/navigation-trail";
import type { NavItem } from "@/types";

// Group items by their `group` property
function groupBy<T>(arr: T[], key: keyof T) {
  return arr.reduce((acc: Record<string, T[]>, item: T) => {
    const group = String(item[key] ?? "");
    if (!acc[group]) {
      acc[group] = [];
    }
    acc[group].push(item);
    return acc;
  }, {});
}

export function NavMain({ items = [] }: { items: NavItem[] }) {
  const page = usePage();
  const badges = useNavBadges();
  const groupedItems = groupBy(items, "group");
  const activeItem = findActiveNavItem(items, page.url);

  return (
    <>
      {Object.entries(groupedItems).map(([groupName, groupItems]) => (
        <SidebarGroup className="px-2 py-0" key={groupName}>
          {!!groupName && (
            <SidebarGroupLabel className="group-data-[collapsible=icon]:pointer-events-none">
              {groupName}
            </SidebarGroupLabel>
          )}
          <SidebarMenu>
            {groupItems.map((item) => {
              const isActive = isNavItemActive(item, activeItem);
              if (item.children && item.children.length > 0) {
                return (
                  <Collapsible
                    defaultOpen={isActive}
                    key={item.title}
                    render={<SidebarMenuItem />}
                  >
                    <CollapsibleTrigger
                      render={
                        <SidebarMenuButton
                          className="group cursor-pointer"
                          isActive={isActive}
                          tooltip={{ children: item.title }}
                        />
                      }
                    >
                      {item.icon && <item.icon className="me-2 h-4 w-4" />}
                      <span>{item.title}</span>
                      <ChevronRight className="ms-auto h-4 w-4 transition-transform duration-200 group-data-[state=open]:rotate-90 rtl:rotate-180 rtl:group-data-[state=open]:rotate-90" />
                    </CollapsibleTrigger>
                    <CollapsibleContent>
                      <SidebarMenuSub className="me-0 pe-0">
                        {item.children.map((child) => (
                          <SidebarMenuSubItem key={child.title}>
                            <SidebarMenuSubButton
                              isActive={isNavItemActive(child, activeItem)}
                              render={
                                <Link
                                  href={child.href}
                                  onClick={resetTrailOnPlainClick}
                                  prefetch
                                />
                              }
                            >
                              {child.icon && (
                                <child.icon className="me-2 h-4 w-4" />
                              )}
                              <span>{child.title}</span>
                            </SidebarMenuSubButton>
                          </SidebarMenuSubItem>
                        ))}
                      </SidebarMenuSub>
                    </CollapsibleContent>
                  </Collapsible>
                );
              }
              return (
                <SidebarMenuItem key={item.title}>
                  <SidebarMenuButton
                    isActive={isActive}
                    render={
                      <Link
                        href={item.href}
                        onClick={resetTrailOnPlainClick}
                        prefetch
                      />
                    }
                    tooltip={{ children: item.title }}
                  >
                    {item.icon && <item.icon className="me-2 h-4 w-4" />}
                    <span>{item.title}</span>
                  </SidebarMenuButton>
                  {item.badge ? (
                    <NavBadge title={item.title} value={badges[item.badge]} />
                  ) : null}
                </SidebarMenuItem>
              );
            })}
          </SidebarMenu>
        </SidebarGroup>
      ))}
    </>
  );
}

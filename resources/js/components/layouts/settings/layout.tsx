import { Link, usePage } from "@inertiajs/react";
import { cn } from "cn";
import { motion, useReducedMotion } from "motion/react";
import { type PropsWithChildren, useEffect, useId } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { useEdgeFade } from "@/components/vendor/data-table/data-table-tabs";
import { XPage } from "@/components/x/page/x-page";
import { edit as editAppearance } from "@/generated/routes/appearance";
import { edit as editBackups } from "@/generated/routes/backups";
import { index as exportsIndex } from "@/generated/routes/exports";
import { edit as editNotifications } from "@/generated/routes/notifications";
import { edit as editPassword } from "@/generated/routes/password";
import { show as showPrivacy } from "@/generated/routes/privacy";
import { edit } from "@/generated/routes/profile";
import { useAbility } from "@/hooks/use-ability";
import { useT } from "@/lib/i18n";
import { resetTrailOnPlainClick } from "@/lib/navigation-trail";
import { Entity } from "@/lib/permissions";
import type { NavItem, SharedData } from "@/types";

const baseNavItems: NavItem[] = [
  {
    href: edit(),
    icon: null,
    title: "ui.settings.profile",
  },
  {
    href: editPassword(),
    icon: null,
    title: "ui.settings.password",
  },
  {
    href: editAppearance(),
    icon: null,
    title: "ui.settings.appearance",
  },
  // Unconditional: every user has their own devices to manage.
  {
    href: editNotifications(),
    icon: null,
    title: "ui.settings.notifications",
  },
  // Unconditional: the page lists the caller's own exports and nothing else.
  {
    href: exportsIndex(),
    icon: null,
    title: "ui.settings.exports",
  },
];

// Settings pages that need the full content width (multi-column dashboards)
// instead of the default narrow form column.
const WIDE_PAGES = ["settings/backups"];

export default function SettingsLayout({ children }: PropsWithChildren) {
  const page = usePage<SharedData>();
  const t = useT();
  // Inertia's page URL is available on both the server and the client, so the
  // active-item highlight stays consistent through hydration (no `window`).
  const [currentPath] = page.url.split("?");
  const isWide = WIDE_PAGES.includes(page.component);
  const prefersReduced = useReducedMotion();
  const pillId = useId();
  const { ref: tabRowRef, style: tabRowFade } = useEdgeFade<HTMLElement>();

  const { canRead: canReadBackups } = useAbility(Entity.Backups);

  const sidebarNavItems: NavItem[] = [
    ...baseNavItems,
    ...(canReadBackups
      ? [{ href: editBackups(), icon: null, title: "ui.settings.backups" }]
      : []),
    ...(page.props.privacyNotice
      ? [{ href: showPrivacy(), icon: null, title: "ui.settings.privacy" }]
      : []),
  ];

  const hrefOf = (item: NavItem) =>
    typeof item.href === "string" ? item.href : item.href.url;
  const activeItem = sidebarNavItems.find(
    (item) => hrefOf(item) === currentPath
  );

  // Keyed on the page, not on every render: a ref callback rebuilt each render
  // re-ran the smooth scroll and fought the user's own swipe.
  // biome-ignore lint/correctness/useExhaustiveDependencies: re-run when the active page changes
  useEffect(() => {
    tabRowRef.current
      ?.querySelector<HTMLElement>('[aria-current="page"]')
      ?.scrollIntoView?.({
        behavior: prefersReduced ? "auto" : "smooth",
        block: "nearest",
        inline: "center",
      });
  }, [currentPath]);

  return (
    <XPage
      breadcrumbs={[
        { label: t("ui.settings.title") },
        {
          label: t(activeItem?.title ?? "ui.settings.title"),
        },
      ]}
      description={t("ui.settings.description")}
      title={t("ui.settings.title")}
    >
      <div className="flex flex-col gap-6 lg:flex-row lg:gap-12">
        <aside className="w-full min-w-0 lg:w-48 lg:max-w-xl">
          <nav
            aria-label={t("ui.settings.title")}
            className="flex scrollbar-none gap-1 overflow-x-auto overflow-y-hidden lg:hidden"
            ref={tabRowRef}
            style={tabRowFade}
          >
            {sidebarNavItems.map((item) => {
              const isActive = currentPath === hrefOf(item);

              return (
                <Button
                  aria-current={isActive ? "page" : undefined}
                  className={cn("shrink-0", isActive && "bg-muted")}
                  key={hrefOf(item)}
                  nativeButton={false}
                  render={
                    <Link href={item.href} onClick={resetTrailOnPlainClick} />
                  }
                  size="sm"
                  variant="ghost"
                >
                  {t(item.title)}
                </Button>
              );
            })}
          </nav>
          <nav
            aria-label={t("ui.settings.title")}
            className="hidden flex-col gap-1 lg:flex"
          >
            {sidebarNavItems.map((item, index) => {
              const href = hrefOf(item);
              const isActive = currentPath === href;

              return (
                <motion.div
                  animate={{ opacity: 1, x: 0 }}
                  className="relative"
                  initial={prefersReduced ? false : { opacity: 0, x: -6 }}
                  key={href}
                  transition={{
                    delay: prefersReduced ? 0 : index * 0.04,
                    duration: 0.2,
                    ease: "easeOut",
                  }}
                >
                  {isActive && (
                    <motion.span
                      className="bg-muted absolute inset-0 rounded-md"
                      layoutId={`settings-nav-active-${pillId}`}
                      transition={
                        prefersReduced
                          ? { duration: 0 }
                          : { damping: 40, stiffness: 500, type: "spring" }
                      }
                    />
                  )}
                  <Button
                    aria-current={isActive ? "page" : undefined}
                    className="relative w-full justify-start bg-transparent"
                    nativeButton={false}
                    render={
                      <Link href={item.href} onClick={resetTrailOnPlainClick} />
                    }
                    size="sm"
                    variant="ghost"
                  >
                    {item.icon && <item.icon className="h-4 w-4" />}
                    {t(item.title)}
                  </Button>
                </motion.div>
              );
            })}
          </nav>
        </aside>

        <div className={cn("min-w-0 flex-1", { "md:max-w-2xl": !isWide })}>
          <motion.section
            animate={{ opacity: 1, y: 0 }}
            className={cn("space-y-12", isWide ? "w-full" : "max-w-xl")}
            initial={prefersReduced ? false : { opacity: 0, y: 8 }}
            key={page.component}
            transition={{ duration: 0.22, ease: "easeOut" }}
          >
            {children}
          </motion.section>
        </div>
      </div>
    </XPage>
  );
}

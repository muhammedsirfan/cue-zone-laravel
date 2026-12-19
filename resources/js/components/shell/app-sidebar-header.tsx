import { SidebarTrigger } from "@/components/shadcn/ui/sidebar";
import { useT } from "@/lib/i18n";
import { AppHeaderRight } from "./app-header-right";
import AppHeaderSearch from "./app-header-search";

export function AppSidebarHeader() {
  const t = useT();

  return (
    <header className="bg-background/10 sticky top-0 z-50 flex h-14 shrink-0 items-center gap-2 border-b backdrop-blur-xs transition-[width,height] ease-linear lg:rounded-ss-xl lg:rounded-se-xl">
      <div className="flex w-full items-center gap-1 px-4 lg:gap-2">
        <SidebarTrigger
          aria-label={t("ui.shell.toggle_sidebar")}
          className="-ms-1 size-8 max-sm:size-10"
        />
        <div className="bg-border mx-2 h-4 w-px" />
        <AppHeaderSearch />
        <AppHeaderRight />
      </div>
    </header>
  );
}

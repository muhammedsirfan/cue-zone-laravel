import type { PropsWithChildren } from "react";
import { AppContent } from "@/components/shell/app-content";
import { AppShell } from "@/components/shell/app-shell";
import { AppSidebar } from "@/components/shell/app-sidebar";
import { AppSidebarHeader } from "@/components/shell/app-sidebar-header";
import { ImpersonationBanner } from "@/components/shell/impersonation-banner";

export default function AppSidebarLayout({ children }: PropsWithChildren) {
  return (
    <AppShell variant="sidebar">
      <AppSidebar />
      <AppContent
        className="relative flex h-svh w-full flex-1 flex-col overflow-hidden peer-data-[variant=inset]:h-[calc(100svh-(--spacing(4)))] lg:m-2 lg:ms-0 lg:h-[calc(100svh-16px)] lg:rounded-xl lg:peer-data-[state=collapsed]:ms-2"
        variant="sidebar"
      >
        <ImpersonationBanner />
        <AppSidebarHeader />
        {/* Focusable so the keyboard can scroll a page that has no control of its own (axe scrollable-region-focusable). */}
        <div
          className="scroll-fade-b min-h-0 flex-1 scrollbar-none overflow-y-auto"
          // biome-ignore lint/a11y/noNoninteractiveTabindex: a scroll container must take focus for keyboard scrolling.
          tabIndex={0}
        >
          {children}
        </div>
      </AppContent>
    </AppShell>
  );
}

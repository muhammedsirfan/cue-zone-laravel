import type { ReactNode } from "react";
import AppLayoutTemplate from "@/components/layouts/app/app-sidebar-layout";
import { WebPushListener } from "@/components/x/push/web-push-listener";
import { PwaUpdateToast } from "@/components/x/pwa/update-toast";
import { UserNotificationListener } from "@/components/x/realtime/user-notification-listener";
import { AppTools } from "@/components/x/webmcp/app-tools";
import { AbilityProvider } from "@/provider/ability";

type AppLayoutProps = {
  children: ReactNode;
};

export default function AppLayout({ children, ...props }: AppLayoutProps) {
  return (
    <AbilityProvider>
      <UserNotificationListener />
      <AppTools />
      <WebPushListener />
      <PwaUpdateToast />
      <AppLayoutTemplate {...props}>{children}</AppLayoutTemplate>
    </AbilityProvider>
  );
}

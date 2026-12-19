import { clsx } from "cn";
import { AppSettings } from "@/config/app";
import AppLogoIcon from "./app-logo-icon";

type AppLogoProps = {
  className?: string;
  logoClassName?: string;
  appNameClassName?: string;
};

export default function AppLogo({
  className,
  logoClassName,
  appNameClassName,
}: AppLogoProps) {
  const collapsedLogo = AppSettings.menu?.collapsedLogo;
  const logoClasses =
    clsx(
      AppSettings.menu?.logo?.className,
      logoClassName,
      collapsedLogo?.path && "group-data-[collapsible=icon]:hidden"
    ) || undefined;

  const showLogo = AppSettings.menu?.display?.logo ?? true;
  const showAppName = AppSettings.menu?.display?.appName ?? true;

  return (
    <div className={clsx("flex items-center", className)}>
      {showLogo && (
        <div className="flex items-center justify-center rounded-md">
          <AppLogoIcon
            className={logoClasses}
            darkPath={AppSettings.menu?.logo?.darkPath}
            path={AppSettings.menu?.logo?.path}
          />
          {collapsedLogo?.path ? (
            <AppLogoIcon
              className={clsx(
                "hidden group-data-[collapsible=icon]:block",
                collapsedLogo.className
              )}
              path={collapsedLogo.path}
            />
          ) : null}
        </div>
      )}
      {showAppName && (
        <span className={clsx("ms-2 text-sm font-semibold", appNameClassName)}>
          {AppSettings.menu?.appName || "App"}
        </span>
      )}
    </div>
  );
}

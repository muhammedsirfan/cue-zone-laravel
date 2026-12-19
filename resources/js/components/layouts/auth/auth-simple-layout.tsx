import { Link } from "@inertiajs/react";
import AppLogoIcon from "@/components/shell/app-logo-icon";
import { AppSettings } from "@/config/app";
import { home } from "@/generated/routes";
import type { AuthLayoutProps } from "@/types";

export default function AuthSimpleLayout({
  children,
  title,
  description,
}: AuthLayoutProps) {
  return (
    <div className="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
      <div className="w-full max-w-sm">
        <div className="flex flex-col gap-8">
          <div className="flex flex-col items-center gap-4">
            <Link
              className="flex flex-col items-center gap-2 font-medium"
              href={home()}
            >
              <div className="mb-1 flex h-12 items-center justify-center rounded-md">
                <AppLogoIcon
                  className={
                    AppSettings.login?.logo?.className ||
                    "h-9 w-auto fill-current text-(--foreground)"
                  }
                  darkPath={AppSettings.login?.logo?.darkPath}
                  path={AppSettings.login?.logo?.path}
                />
              </div>
              <span className="sr-only">{title}</span>
            </Link>

            <div className="space-y-2 text-center">
              <h1 className="text-xl font-medium">{title}</h1>
              <p className="text-muted-foreground text-center text-sm">
                {description}
              </p>
            </div>
          </div>
          {children}
        </div>
      </div>
    </div>
  );
}

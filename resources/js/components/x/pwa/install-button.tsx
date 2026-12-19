import { Download } from "lucide-react";
import { Button } from "@/components/shadcn/ui/button";
import { useHasMounted } from "@/hooks/use-has-mounted";
import { useInstallPrompt } from "@/hooks/use-install-prompt";

type InstallButtonProps = {
  className?: string;
  size?: "default" | "sm" | "lg" | "icon";
  variant?: "default" | "outline" | "ghost" | "secondary";
};

function Prompt({
  className,
  size = "sm",
  variant = "outline",
}: InstallButtonProps) {
  const { canInstall, promptInstall } = useInstallPrompt();

  if (!canInstall) {
    return null;
  }

  return (
    <Button
      className={className}
      onClick={() => promptInstall()}
      size={size}
      type="button"
      variant={variant}
    >
      <Download className="h-4 w-4" />
      Install app
    </Button>
  );
}

/**
 * Offers to install the app, rendering nothing when that is not possible —
 * already installed, or a browser that never fires `beforeinstallprompt`.
 */
export function InstallButton(props: InstallButtonProps) {
  return useHasMounted() ? <Prompt {...props} /> : null;
}

import { useEffect, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/shadcn/ui/dialog";

export type CredentialsDialogProps = {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  email: string;
  password: string;
  loginUrl: string;
};

const COPIED_MS = 2000;

type CopyState = "idle" | "copied" | "failed";

const COPY_LABELS: Record<CopyState, string> = {
  copied: "Copied",
  failed: "Copy failed",
  idle: "Copy",
};

/**
 * The only time the new user's password exists: the server never sends it
 * back, so the admin copies it here before closing the dialog.
 */
export function CredentialsDialog({
  open,
  onOpenChange,
  email,
  password,
  loginUrl,
}: CredentialsDialogProps) {
  const [copied, setCopied] = useState<CopyState>("idle");

  useEffect(() => {
    if (copied === "idle") {
      return;
    }

    const timer = setTimeout(() => setCopied("idle"), COPIED_MS);

    return () => clearTimeout(timer);
  }, [copied]);

  useEffect(() => {
    if (!open) {
      setCopied("idle");
    }
  }, [open]);

  const copy = async () => {
    // The clipboard is refused off HTTPS or without permission; the values stay selectable.
    try {
      await navigator.clipboard.writeText(
        `Login: ${loginUrl}\nEmail: ${email}\nPassword: ${password}`
      );
      setCopied("copied");
    } catch {
      setCopied("failed");
    }
  };

  return (
    <Dialog onOpenChange={onOpenChange} open={open}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Credentials</DialogTitle>
          <DialogDescription>
            Share these sign-in details with the new user. The password cannot
            be shown again.
          </DialogDescription>
        </DialogHeader>

        <dl className="grid gap-3 text-sm">
          <div className="grid gap-1">
            <dt className="text-muted-foreground">Login URL</dt>
            <dd className="font-mono break-all">{loginUrl}</dd>
          </div>
          <div className="grid gap-1">
            <dt className="text-muted-foreground">Email</dt>
            <dd className="font-mono break-all">{email}</dd>
          </div>
          <div className="grid gap-1">
            <dt className="text-muted-foreground">Password</dt>
            <dd className="font-mono break-all">{password}</dd>
          </div>
        </dl>

        <DialogFooter>
          <Button onClick={copy} type="button" variant="outline">
            {COPY_LABELS[copied]}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

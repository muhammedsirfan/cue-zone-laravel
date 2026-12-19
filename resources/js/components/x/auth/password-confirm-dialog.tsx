import { router, useHttp } from "@inertiajs/react";
import { type FormEvent, useEffect, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/shadcn/ui/dialog";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { XPassword } from "@/components/x/components/x-password";
import ConfirmablePasswordController from "@/generated/actions/App/Http/Controllers/Auth/ConfirmablePasswordController";
import type { Translations } from "@/lib/i18n";
import { toast } from "@/lib/toast";
import { CodeConfirmDialog } from "./code-confirm-dialog";
import {
  type PendingWrite,
  watchForPasswordConfirmation,
} from "./password-confirm";

const FAILED_MESSAGE = "The password could not be confirmed. Try again.";

/** `write` is null when the refused request cannot be told apart from another in flight. */
type Pending = { write: PendingWrite | null };

/**
 * Asks for the password when the server refuses an Inertia write because the
 * confirmation went stale, then repeats that write so the user's click is not
 * lost. Mounted once beside the Inertia app, so it listens to the router
 * rather than to any page.
 */
export function PasswordConfirmDialog({
  translations,
}: {
  translations?: Translations;
}) {
  // Mounted beside the Inertia app, where no page props exist (so the strings
  // come in as a prop): each dialog listens for the 423 and opens only for the mode the server asked for.
  return (
    <>
      <PasswordConfirmFlow />
      <CodeConfirmDialog translations={translations ?? {}} />
    </>
  );
}

function PasswordConfirmFlow() {
  const [pending, setPending] = useState<Pending | null>(null);
  const [error, setError] = useState<string | null>(null);
  const http = useHttp<{ password: string }>(
    "post",
    ConfirmablePasswordController.store.url(),
    { password: "" }
  );

  useEffect(
    () =>
      watchForPasswordConfirmation((write, mode) => {
        if (mode === "password") {
          setPending({ write });
        }
      }),
    []
  );

  function close() {
    http.resetAndClearErrors();
    setError(null);
    setPending(null);
  }

  async function submit(event: FormEvent) {
    event.preventDefault();

    if (!pending) {
      return;
    }

    const { write } = pending;
    let confirmed = false;

    try {
      await http.post(ConfirmablePasswordController.store.url(), {
        onError: (errors) => setError(errors.password ?? FAILED_MESSAGE),
        // Only the JSON branch answers 204; a followed redirect is not a confirmation.
        onSuccess: (_data, response) => {
          confirmed = response.status === 204;
        },
      });
    } catch {
      // A rejected check is reported through `onError`; anything else falls through to the generic message.
    }

    if (!confirmed) {
      setError((current) => current ?? FAILED_MESSAGE);

      return;
    }

    close();

    if (write) {
      router.visit(write.url, write.options);
    } else {
      toast.info("Password confirmed. Repeat the action to continue.");
    }
  }

  return (
    <Dialog
      onOpenChange={(open) => {
        // Closing during the check would still repeat the write once the password is accepted.
        if (!(open || http.processing)) {
          close();
        }
      }}
      open={pending !== null}
    >
      <DialogContent>
        <form className="grid gap-4" onSubmit={submit}>
          <DialogHeader>
            <DialogTitle>Confirm your password</DialogTitle>
            <DialogDescription>
              This action needs a recent password confirmation. Enter your
              password and it will continue.
            </DialogDescription>
          </DialogHeader>
          <XPassword
            autoComplete="current-password"
            autoFocus
            error={error ?? undefined}
            id="confirm-password-dialog"
            label="Password"
            onChange={(value) => {
              http.setData("password", value);
              setError(null);
            }}
            required
            value={http.data.password}
          />
          <DialogFooter>
            <Button
              disabled={http.processing}
              onClick={close}
              type="button"
              variant="outline"
            >
              Cancel
            </Button>
            <Button
              data-test="password-confirm-dialog-submit"
              disabled={http.processing || http.data.password === ""}
              type="submit"
            >
              {http.processing ? <Spinner /> : null}
              Confirm and continue
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

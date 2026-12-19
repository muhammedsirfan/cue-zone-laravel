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
import { XOtp } from "@/components/x/components/x-otp";
import ConfirmablePasswordController from "@/generated/actions/App/Http/Controllers/Auth/ConfirmablePasswordController";
import { type Translations, translate } from "@/lib/i18n";
import { toast } from "@/lib/toast";
import {
  type PendingWrite,
  watchForPasswordConfirmation,
} from "./password-confirm";

type Pending = { write: PendingWrite | null };

/**
 * The step-up dialog for a user whose panel has no password: it mails a code,
 * takes it, then repeats the refused write, like {@link PasswordConfirmDialog}.
 */
export function CodeConfirmDialog({
  translations: initialTranslations,
}: {
  translations: Translations;
}) {
  const [translations, setTranslations] = useState(initialTranslations);
  const t = (key: string) => translate(translations, key);
  const [pending, setPending] = useState<Pending | null>(null);
  const [sent, setSent] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const sender = useHttp<Record<string, never>>(
    "post",
    ConfirmablePasswordController.sendCode.url(),
    {}
  );
  const http = useHttp<{ code: string }>(
    "post",
    ConfirmablePasswordController.store.url(),
    { code: "" }
  );

  // Outside the Inertia context, so the strings follow the page through its events.
  useEffect(
    () =>
      router.on("navigate", (event) => {
        const next = event.detail.page.props.translations;

        if (next) {
          setTranslations(next as Translations);
        }
      }),
    []
  );

  useEffect(
    () =>
      watchForPasswordConfirmation((write, mode) => {
        if (mode === "code") {
          setPending({ write });
        }
      }),
    []
  );

  function close() {
    http.resetAndClearErrors();
    setError(null);
    setSent(false);
    setPending(null);
  }

  async function sendCode() {
    setError(null);

    try {
      await sender.post(ConfirmablePasswordController.sendCode.url(), {
        onError: (errors) =>
          setError(errors.code ?? t("ui.auth.confirm.failed")),
        onSuccess: () => setSent(true),
      });
    } catch {
      // A refusal is reported through `onError`.
    }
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
        onError: (errors) =>
          setError(errors.code ?? t("ui.auth.confirm.failed")),
        onSuccess: (_data, response) => {
          confirmed = response.status === 204;
        },
      });
    } catch {
      // A rejected check is reported through `onError`.
    }

    if (!confirmed) {
      setError((current) => current ?? t("ui.auth.confirm.failed"));

      return;
    }

    close();

    if (write) {
      router.visit(write.url, write.options);
    } else {
      toast.info(t("ui.auth.confirm.repeat"));
    }
  }

  return (
    <Dialog
      onOpenChange={(open) => {
        if (!(open || http.processing)) {
          close();
        }
      }}
      open={pending !== null}
    >
      <DialogContent>
        <form className="grid gap-4" onSubmit={submit}>
          <DialogHeader>
            <DialogTitle>{t("ui.auth.confirm.dialog_title")}</DialogTitle>
            <DialogDescription>
              {t("ui.auth.confirm.dialog_description")}
            </DialogDescription>
          </DialogHeader>
          {sent ? (
            <XOtp
              error={error ?? undefined}
              id="confirm-code-dialog"
              label={t("ui.auth.code.code_label")}
              length={6}
              onChange={(value) => {
                http.setData("code", value);
                setError(null);
              }}
              required
              value={http.data.code}
            />
          ) : null}
          {!sent && error ? (
            <p className="text-destructive text-sm" role="alert">
              {error}
            </p>
          ) : null}
          <DialogFooter>
            <Button
              disabled={http.processing}
              onClick={close}
              type="button"
              variant="outline"
            >
              {t("ui.auth.confirm.cancel")}
            </Button>
            <Button
              data-test="code-confirm-send"
              disabled={sender.processing}
              onClick={sendCode}
              type="button"
              variant={sent ? "ghost" : "default"}
            >
              {sender.processing ? <Spinner /> : null}
              {sent ? t("ui.auth.code.resend") : t("ui.auth.code.send")}
            </Button>
            {sent ? (
              <Button
                data-test="code-confirm-submit"
                disabled={http.processing || http.data.code.length < 6}
                type="submit"
              >
                {http.processing ? <Spinner /> : null}
                {t("ui.auth.confirm.submit")}
              </Button>
            ) : null}
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

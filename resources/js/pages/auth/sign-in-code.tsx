import { Form, Head, Link, router } from "@inertiajs/react";
import { useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { XOtp } from "@/components/x/components/x-otp";
import SignInCodeController from "@/generated/actions/App/Http/Controllers/Auth/SignInCodeController";
import { login } from "@/generated/routes";
import { useT } from "@/lib/i18n";

type SignInCodeProps = {
  email: string;
  sendError?: string | null;
};

export default function SignInCode({ email, sendError }: SignInCodeProps) {
  const t = useT();
  const [code, setCode] = useState("");
  const [resending, setResending] = useState(false);

  return (
    <>
      <Head title={t("ui.auth.sign_in_code.title")} />

      <p className="text-muted-foreground text-center text-sm">
        {t("ui.auth.sign_in_code.description", { email })}
      </p>

      {sendError ? (
        <p className="text-destructive text-center text-sm" role="alert">
          {sendError}
        </p>
      ) : null}

      <Form
        {...SignInCodeController.store.form()}
        className="flex flex-col gap-6"
        resetOnSuccess
        transform={(data) => ({ ...data, code })}
      >
        {({ processing, errors }) => (
          <div className="grid gap-6">
            <XOtp
              error={errors.code}
              id="code"
              label={t("ui.auth.code.code_label")}
              length={6}
              onChange={setCode}
              required
              value={code}
            />

            <Button
              className="w-full"
              data-test="verify-code-button"
              disabled={processing || code.length < 6}
              type="submit"
            >
              {processing && <Spinner />}
              {t("ui.auth.sign_in_code.verify")}
            </Button>
          </div>
        )}
      </Form>

      <div className="flex flex-col gap-2">
        <Button
          data-test="resend-code-button"
          disabled={resending}
          onClick={() =>
            router.post(
              SignInCodeController.resend.url(),
              {},
              {
                onFinish: () => setResending(false),
                onStart: () => setResending(true),
              }
            )
          }
          type="button"
          variant="outline"
        >
          {resending && <Spinner />}
          {t("ui.auth.code.resend")}
        </Button>
        <Link
          className="text-muted-foreground hover:text-foreground text-center text-sm underline underline-offset-4"
          href={login()}
        >
          {t("ui.auth.sign_in_code.back")}
        </Link>
      </div>
    </>
  );
}

import { Form, Head } from "@inertiajs/react";
import { useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { XOtp } from "@/components/x/components/x-otp";
import { XPassword } from "@/components/x/components/x-password";
import ConfirmablePasswordController from "@/generated/actions/App/Http/Controllers/Auth/ConfirmablePasswordController";
import { useT } from "@/lib/i18n";

/**
 * Step-up screen shown when a route carrying `password.confirm` is reached and
 * the password has not been confirmed recently (impersonation, privilege
 * grants, account deletion, backup download).
 */
type ConfirmPasswordProps = {
  mode?: "password" | "code";
  email?: string | null;
};

export default function ConfirmPassword({
  mode = "password",
  email,
}: ConfirmPasswordProps) {
  return mode === "code" ? (
    <ConfirmByCode email={email} />
  ) : (
    <ConfirmWithPassword />
  );
}

/** For a user whose panel has no password: a mailed code stands in for it. */
function ConfirmByCode({ email }: { email?: string | null }) {
  const t = useT();
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState("");

  return (
    <>
      <Head title={t("ui.auth.confirm.title")} />

      <p className="text-muted-foreground mb-4 text-sm">
        {t("ui.auth.confirm.code_description", { email: email ?? "" })}
      </p>

      <Form
        {...ConfirmablePasswordController.sendCode.form()}
        className="mb-6 flex flex-col gap-2"
        onSuccess={() => setSent(true)}
      >
        {({ processing, errors }) => (
          <>
            <Button
              className="w-full"
              data-test="confirm-send-code-button"
              disabled={processing}
              type="submit"
              variant={sent ? "outline" : "default"}
            >
              {processing && <Spinner />}
              {sent ? t("ui.auth.code.resend") : t("ui.auth.code.send")}
            </Button>
            {sent ? null : (
              <p className="text-destructive text-sm" role="alert">
                {errors.code}
              </p>
            )}
          </>
        )}
      </Form>

      {sent ? (
        <Form
          {...ConfirmablePasswordController.store.form()}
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
                data-test="confirm-code-button"
                disabled={processing || code.length < 6}
                type="submit"
              >
                {processing && <Spinner />}
                {t("ui.auth.confirm.submit")}
              </Button>
            </div>
          )}
        </Form>
      ) : null}
    </>
  );
}

function ConfirmWithPassword() {
  return (
    <>
      <Head title="Confirm password" />

      <p className="text-muted-foreground mb-4 text-sm">
        This is a secure area of the application. Please confirm your password
        before continuing.
      </p>

      <Form
        {...ConfirmablePasswordController.store.form()}
        className="flex flex-col gap-6"
        resetOnSuccess={["password"]}
      >
        {({ processing, errors }) => (
          <div className="grid gap-6">
            <XPassword
              autoComplete="current-password"
              autoFocus
              error={errors.password}
              id="password"
              label="Password"
              name="password"
              placeholder="Password"
              required
              tabIndex={1}
            />

            <Button
              className="w-full"
              data-test="confirm-password-button"
              disabled={processing}
              tabIndex={2}
              type="submit"
            >
              {processing && <Spinner />}
              Confirm password
            </Button>
          </div>
        )}
      </Form>
    </>
  );
}

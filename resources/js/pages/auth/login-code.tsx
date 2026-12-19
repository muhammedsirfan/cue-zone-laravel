import { Form, Head, Link } from "@inertiajs/react";
import { useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import { Field, FieldError, FieldLabel } from "@/components/shadcn/ui/field";
import { Input } from "@/components/shadcn/ui/input";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { XCaptcha } from "@/components/x/components/x-captcha";
import { XOtp } from "@/components/x/components/x-otp";
import CodeSignInController from "@/generated/actions/App/Http/Controllers/Auth/CodeSignInController";
import { login } from "@/generated/routes";
import { useT } from "@/lib/i18n";

type LoginCodeProps = {
  email: string | null;
  captcha?: { driver: string; site_key: string | null; action: string } | null;
};

export default function LoginCode({ email, captcha }: LoginCodeProps) {
  const t = useT();
  const [attempts, setAttempts] = useState(0);
  const [captchaAsked, setCaptchaAsked] = useState(false);
  const [code, setCode] = useState("");

  const captchaField = (error?: string) =>
    captcha && captchaAsked ? (
      <XCaptcha
        action={captcha.action}
        driver={captcha.driver}
        error={error}
        resetKey={attempts}
        siteKey={captcha.site_key}
      />
    ) : null;

  return (
    <>
      <Head title={t("ui.auth.code.title")} />

      {email === null ? (
        <>
          <p className="text-muted-foreground text-center text-sm">
            {t("ui.auth.code.email_description")}
          </p>

          <Form
            {...CodeSignInController.send.form()}
            className="flex flex-col gap-6"
            onError={(errors) => {
              if (errors.captcha) {
                setCaptchaAsked(true);
              }
            }}
            onFinish={() => setAttempts((count) => count + 1)}
          >
            {({ processing, errors }) => (
              <div className="grid gap-6">
                <Field data-invalid={errors.email ? true : undefined}>
                  <FieldLabel htmlFor="email">
                    {t("ui.auth.code.email_label")}
                  </FieldLabel>
                  <Input
                    aria-invalid={Boolean(errors.email)}
                    autoComplete="email"
                    id="email"
                    name="email"
                    placeholder="email@example.com"
                    required
                    type="email"
                  />
                  <FieldError>{errors.email}</FieldError>
                </Field>

                {captchaField(errors.captcha)}

                <Button
                  className="w-full"
                  data-test="send-code-button"
                  disabled={processing}
                  type="submit"
                >
                  {processing && <Spinner />}
                  {t("ui.auth.code.send")}
                </Button>
              </div>
            )}
          </Form>
        </>
      ) : (
        <>
          <p className="text-muted-foreground text-center text-sm">
            {t("ui.auth.code.sent_description", { email })}
          </p>

          <Form
            {...CodeSignInController.verify.form()}
            className="flex flex-col gap-6"
            resetOnSuccess
            transform={(data) => ({ ...data, code, email })}
          >
            {({ processing, errors }) => (
              <div className="grid gap-6">
                <XOtp
                  description={t("ui.auth.code.code_description")}
                  error={errors.code}
                  id="code"
                  label={t("ui.auth.code.code_label")}
                  length={6}
                  onChange={setCode}
                  required
                  value={code}
                />

                <Field orientation="horizontal">
                  <Checkbox id="remember" name="remember" />
                  <FieldLabel htmlFor="remember">
                    {t("ui.auth.code.remember")}
                  </FieldLabel>
                </Field>

                <Button
                  className="w-full"
                  data-test="verify-code-button"
                  disabled={processing || code.length < 6}
                  type="submit"
                >
                  {processing && <Spinner />}
                  {t("ui.auth.code.verify")}
                </Button>
              </div>
            )}
          </Form>

          <Form
            {...CodeSignInController.send.form()}
            className="flex flex-col gap-2"
            onError={(errors) => {
              if (errors.captcha) {
                setCaptchaAsked(true);
              }
            }}
            onFinish={() => setAttempts((count) => count + 1)}
            transform={(data) => ({ ...data, email })}
          >
            {({ processing, errors }) => (
              <>
                {captchaField(errors.captcha)}
                <Button
                  className="w-full"
                  data-test="resend-code-button"
                  disabled={processing}
                  type="submit"
                  variant="outline"
                >
                  {processing && <Spinner />}
                  {t("ui.auth.code.resend")}
                </Button>
                <FieldError>{errors.email}</FieldError>
              </>
            )}
          </Form>

          <div className="text-center">
            <Link
              className="text-muted-foreground hover:text-foreground text-sm underline underline-offset-4"
              href={CodeSignInController.create.url({ query: { change: 1 } })}
            >
              {t("ui.auth.code.change_email")}
            </Link>
          </div>
        </>
      )}

      <div className="text-center">
        <Link
          className="text-muted-foreground hover:text-foreground text-sm underline underline-offset-4"
          href={login()}
        >
          {t("ui.auth.use_password")}
        </Link>
      </div>
    </>
  );
}

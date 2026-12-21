import { Form, Head, Link } from "@inertiajs/react";
import { useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import { Field, FieldError, FieldLabel } from "@/components/shadcn/ui/field";
import { Input } from "@/components/shadcn/ui/input";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { XCaptcha } from "@/components/x/components/x-captcha";
import { XPassword } from "@/components/x/components/x-password";
import AuthenticatedSessionController from "@/generated/actions/App/Http/Controllers/Auth/AuthenticatedSessionController";
import CodeSignInController from "@/generated/actions/App/Http/Controllers/Auth/CodeSignInController";
import { request as passwordRequest } from "@/generated/routes/password";
import { useT } from "@/lib/i18n";

type LoginProps = {
  shop?: { name: string; logo: string | null };
  canResetPassword?: boolean;
  status?: string;
  captcha?: { driver: string; site_key: string | null; action: string } | null;
  codeSignIn?: boolean;
};

export default function Login({
  shop,
  canResetPassword,
  status,
  captcha,
  codeSignIn,
}: LoginProps) {
  const t = useT();
  const [attempts, setAttempts] = useState(0);
  const [captchaAsked, setCaptchaAsked] = useState(false);

  return (
    <>
      <Head title={shop ? `Sign in to ${shop.name}` : "Log in"} />
      {shop && (
        <header className="mb-6 text-center">
          {shop.logo && <img src={shop.logo} alt="" className="mx-auto mb-3 h-14 object-contain" />}
          <h1 className="text-xl font-semibold">{shop.name}</h1>
          <p className="text-sm text-muted-foreground">Staff sign-in</p>
        </header>
      )}

      <Form
        {...AuthenticatedSessionController.store.form()}
        className="flex flex-col gap-6"
        onError={(errors) => {
          if (errors.captcha) {
            setCaptchaAsked(true);
          }
        }}
        onFinish={() => setAttempts((count) => count + 1)}
        resetOnSuccess={["password"]}
      >
        {({ processing, errors }) => (
          <div className="grid gap-6">
            <Field data-invalid={errors.email ? true : undefined}>
              <FieldLabel htmlFor="email">Email address</FieldLabel>
              <Input
                aria-invalid={Boolean(errors.email)}
                autoComplete="email"
                autoFocus
                id="email"
                name="email"
                placeholder="email@example.com"
                required
                type="email"
              />
              <FieldError>{errors.email}</FieldError>
            </Field>

            <XPassword
              autoComplete="current-password"
              error={errors.password}
              id="password"
              label="Password"
              name="password"
              placeholder="Password"
              required
            />

            {captcha && captchaAsked ? (
              <XCaptcha
                action={captcha.action}
                driver={captcha.driver}
                error={errors.captcha}
                resetKey={attempts}
                siteKey={captcha.site_key}
              />
            ) : null}

            <Field orientation="horizontal">
              <Checkbox id="remember" name="remember" />
              <FieldLabel htmlFor="remember">Remember me</FieldLabel>
            </Field>

            <Button
              className="w-full"
              data-test="login-button"
              disabled={processing}
              type="submit"
            >
              {processing && <Spinner />}
              Log in
            </Button>

            {codeSignIn ? (
              <div className="text-center">
                <Link
                  className="text-muted-foreground hover:text-foreground text-sm underline underline-offset-4"
                  href={CodeSignInController.create()}
                >
                  {t("ui.auth.use_code")}
                </Link>
              </div>
            ) : null}

            {canResetPassword ? (
              <div className="text-center">
                <Link
                  className="text-muted-foreground hover:text-foreground text-sm underline underline-offset-4"
                  href={passwordRequest()}
                >
                  Forgot password?
                </Link>
              </div>
            ) : null}
          </div>
        )}
      </Form>

      {status && (
        <div className="mb-4 text-center text-sm font-medium text-green-600">
          {status}
        </div>
      )}
    </>
  );
}

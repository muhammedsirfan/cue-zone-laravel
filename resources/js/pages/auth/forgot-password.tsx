import { Form, Head, Link } from "@inertiajs/react";
import { Button } from "@/components/shadcn/ui/button";
import { Field, FieldError, FieldLabel } from "@/components/shadcn/ui/field";
import { Input } from "@/components/shadcn/ui/input";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { login } from "@/generated/routes";
import { email as passwordEmail } from "@/generated/routes/password";

type ForgotPasswordProps = {
  status?: string;
};

export default function ForgotPassword({ status }: ForgotPasswordProps) {
  return (
    <>
      <Head title="Forgot password" />

      {status ? (
        <div className="text-center text-sm font-medium text-green-600">
          {status}
        </div>
      ) : null}

      <Form
        {...passwordEmail.form()}
        className="flex flex-col gap-6"
        resetOnSuccess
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

            <Button
              className="w-full"
              data-test="send-reset-link-button"
              disabled={processing}
              type="submit"
            >
              {processing && <Spinner />}
              Email password reset link
            </Button>
          </div>
        )}
      </Form>

      <div className="text-muted-foreground text-center text-sm">
        Or, return to{" "}
        <Link
          className="text-foreground underline underline-offset-4"
          href={login()}
        >
          log in
        </Link>
      </div>
    </>
  );
}

import { Form, Head } from "@inertiajs/react";
import { Button } from "@/components/shadcn/ui/button";
import { Field, FieldError, FieldLabel } from "@/components/shadcn/ui/field";
import { Input } from "@/components/shadcn/ui/input";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { XPassword } from "@/components/x/components/x-password";
import { store as passwordStore } from "@/generated/routes/password";

type ResetPasswordProps = {
  email: string;
  token: string;
};

export default function ResetPassword({ email, token }: ResetPasswordProps) {
  return (
    <>
      <Head title="Reset password" />

      <Form
        {...passwordStore.form()}
        className="flex flex-col gap-6"
        resetOnSuccess={["password", "password_confirmation"]}
        transform={(data) => ({ ...data, token })}
      >
        {({ processing, errors }) => (
          <div className="grid gap-6">
            <Field data-invalid={errors.email ? true : undefined}>
              <FieldLabel htmlFor="email">Email address</FieldLabel>
              <Input
                aria-invalid={Boolean(errors.email)}
                autoComplete="email"
                defaultValue={email}
                id="email"
                name="email"
                readOnly
                required
                type="email"
              />
              <FieldError>{errors.email}</FieldError>
            </Field>

            <XPassword
              autoComplete="new-password"
              autoFocus
              error={errors.password}
              id="password"
              label="New password"
              name="password"
              placeholder="New password"
              required
            />

            <XPassword
              autoComplete="new-password"
              error={errors.password_confirmation}
              id="password_confirmation"
              label="Confirm password"
              name="password_confirmation"
              placeholder="Confirm password"
              required
            />

            <Button
              className="w-full"
              data-test="reset-password-button"
              disabled={processing}
              type="submit"
            >
              {processing && <Spinner />}
              Reset password
            </Button>
          </div>
        )}
      </Form>
    </>
  );
}

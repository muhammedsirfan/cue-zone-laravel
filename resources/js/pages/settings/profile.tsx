import { Form, Head, usePage } from "@inertiajs/react";
import { useState } from "react";
import { Alert, AlertDescription } from "@/components/shadcn/ui/alert";
import { Button } from "@/components/shadcn/ui/button";
import { Field, FieldError, FieldLabel } from "@/components/shadcn/ui/field";
import { Input } from "@/components/shadcn/ui/input";
import { FormSavedIndicator } from "@/components/shell/form-saved-indicator";
import HeadingSmall from "@/components/shell/heading-small";
import { LanguageField } from "@/components/shell/language-field";
import ProfileController from "@/generated/actions/App/Http/Controllers/Settings/ProfileController";
import { useAccountSettingsLock } from "@/hooks/use-account-settings-lock";
import type { SharedData } from "@/types";

export default function Profile() {
  const lockReason = useAccountSettingsLock();
  const { auth } = usePage<SharedData>().props;
  const [email, setEmail] = useState(auth.user.email);
  const emailChanged = email.trim().toLowerCase() !== auth.user.email;

  return (
    <>
      <Head title="Profile settings" />

      <div className="space-y-6">
        <HeadingSmall
          description="Update your name and email address"
          title="Profile information"
        />

        {lockReason && (
          <Alert>
            <AlertDescription>{lockReason}</AlertDescription>
          </Alert>
        )}

        <Form
          {...ProfileController.update.form()}
          className="space-y-6"
          options={{
            preserveScroll: true,
          }}
        >
          {({ processing, recentlySuccessful, errors }) => (
            <fieldset className="space-y-6" disabled={Boolean(lockReason)}>
              <Field data-invalid={errors.name ? true : undefined}>
                <FieldLabel htmlFor="name">Name</FieldLabel>
                <Input
                  aria-invalid={Boolean(errors.name)}
                  autoComplete="name"
                  defaultValue={auth.user.name}
                  id="name"
                  name="name"
                  placeholder="Full name"
                  required
                />
                <FieldError>{errors.name}</FieldError>
              </Field>

              <Field data-invalid={errors.email ? true : undefined}>
                <FieldLabel htmlFor="email">Email address</FieldLabel>
                <Input
                  aria-invalid={Boolean(errors.email)}
                  autoComplete="username"
                  defaultValue={auth.user.email}
                  id="email"
                  name="email"
                  onChange={(event) => setEmail(event.target.value)}
                  placeholder="Email address"
                  required
                  type="email"
                />
                <FieldError>{errors.email}</FieldError>
              </Field>

              <LanguageField error={errors.locale} />

              {emailChanged && (
                <Field
                  data-invalid={errors.current_password ? true : undefined}
                >
                  <FieldLabel htmlFor="current_password">
                    Current password
                  </FieldLabel>
                  <Input
                    aria-invalid={Boolean(errors.current_password)}
                    autoComplete="current-password"
                    id="current_password"
                    name="current_password"
                    type="password"
                  />
                  <FieldError>{errors.current_password}</FieldError>
                </Field>
              )}

              <div className="flex items-center gap-4">
                <Button
                  data-test="update-profile-button"
                  disabled={processing || Boolean(lockReason)}
                  type="submit"
                >
                  Save
                </Button>

                <FormSavedIndicator show={recentlySuccessful} />
              </div>
            </fieldset>
          )}
        </Form>
      </div>
    </>
  );
}

import { Form, Head } from "@inertiajs/react";
import { useRef } from "react";
import { Alert, AlertDescription } from "@/components/shadcn/ui/alert";
import { Button } from "@/components/shadcn/ui/button";
import { FormSavedIndicator } from "@/components/shell/form-saved-indicator";
import HeadingSmall from "@/components/shell/heading-small";
import { XPassword } from "@/components/x/components/x-password";
import PasswordController from "@/generated/actions/App/Http/Controllers/Settings/PasswordController";
import { useAccountSettingsLock } from "@/hooks/use-account-settings-lock";

export default function Password() {
  const lockReason = useAccountSettingsLock();
  const passwordInput = useRef<HTMLInputElement>(null);
  const currentPasswordInput = useRef<HTMLInputElement>(null);

  return (
    <>
      <Head title="Password settings" />

      <div className="space-y-6">
        <HeadingSmall
          description="Ensure your account is using a long, random password to stay secure"
          title="Update password"
        />

        {lockReason && (
          <Alert>
            <AlertDescription>{lockReason}</AlertDescription>
          </Alert>
        )}

        <Form
          {...PasswordController.update.form()}
          className="space-y-6"
          onError={(errors) => {
            if (errors.password) {
              passwordInput.current?.focus();
            }

            if (errors.current_password) {
              currentPasswordInput.current?.focus();
            }
          }}
          options={{
            preserveScroll: true,
          }}
          resetOnError={[
            "password",
            "password_confirmation",
            "current_password",
          ]}
          resetOnSuccess
        >
          {({ errors, processing, recentlySuccessful }) => (
            <fieldset className="space-y-6" disabled={Boolean(lockReason)}>
              <XPassword
                autoComplete="current-password"
                error={errors.current_password}
                id="current_password"
                label="Current password"
                name="current_password"
                placeholder="Current password"
                ref={currentPasswordInput}
              />

              <XPassword
                autoComplete="new-password"
                error={errors.password}
                id="password"
                label="New password"
                name="password"
                placeholder="New password"
                ref={passwordInput}
              />

              <XPassword
                autoComplete="new-password"
                error={errors.password_confirmation}
                id="password_confirmation"
                label="Confirm password"
                name="password_confirmation"
                placeholder="Confirm password"
              />

              <div className="flex items-center gap-4">
                <Button
                  data-test="update-password-button"
                  disabled={processing || Boolean(lockReason)}
                  type="submit"
                >
                  Save password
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

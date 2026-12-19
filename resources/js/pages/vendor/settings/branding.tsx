import { XFormColorPicker } from "@/components/x/form/components/x-form-color-picker";
import {
  FileType,
  XFormFileInput,
} from "@/components/x/form/components/x-form-file-input";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { XForm } from "@/components/x/form/x-form";
import { XFormSection } from "@/components/x/form/x-form-section";
import { XPage } from "@/components/x/page/x-page";
import { update } from "@/generated/routes/vendor/settings";

type Settings = {
  display_name: string | null;
  logo: string | null;
  logo_url: string | null;
  brand_color: string;
  phone: string | null;
  email: string | null;
  address: string | null;
  tax_number: string | null;
  tax_percent: string | null;
  ticket_terms: string | null;
  ticket_prefix: string;
};

type Values = Omit<Settings, "logo_url"> & {
  [key: string]: string | null;
};

export default function Branding({
  settings,
  prefixLocked,
}: {
  settings: Settings;
  prefixLocked: boolean;
}) {
  const { logo_url: logoUrl, ...values } = settings;

  return (
    <XPage breadcrumbs={[{ label: "Shop branding" }]}>
      <XForm<Values>
        action={update.url()}
        defaultValues={values}
        method="put"
        submitLabel="Save branding"
        syncDefaults
        title="Shop branding"
      >
        <XFormSection
          description="Shown on receipts, labels and the customer tracking page."
          title="Identity"
        >
          <XFormInput label="Shop name on documents" name="display_name" />
          <XFormColorPicker label="Brand colour" name="brand_color" />
          <XFormFileInput
            fileType={[FileType.IMAGE]}
            label="Logo"
            maxFiles={1}
            name="logo"
            previewUrls={
              settings.logo && logoUrl
                ? { [settings.logo]: logoUrl }
                : undefined
            }
            uploadType="vendor_logo"
            wrapperClassName="col-span-full"
          />
        </XFormSection>
        <XFormSection title="Contact and tax">
          <XFormInput label="Phone" name="phone" />
          <XFormInput label="Email" name="email" type="email" />
          <XFormInput label="Tax / VAT / GST number" name="tax_number" />
          <XFormInput
            description="Added to every estimate. 0 means no tax."
            label="Tax percent"
            max={100}
            min={0}
            name="tax_percent"
            type="number"
          />
          <XFormInput
            description={
              prefixLocked
                ? "Fixed once the first ticket is raised."
                : "Ticket numbers read PREFIX-000001."
            }
            disabled={prefixLocked}
            label="Ticket number prefix"
            maxLength={6}
            name="ticket_prefix"
          />
          <XFormTextArea
            label="Address"
            name="address"
            wrapperClassName="col-span-full"
          />
          <XFormTextArea
            description="Printed at the bottom of every receipt."
            label="Receipt terms"
            name="ticket_terms"
            wrapperClassName="col-span-full"
          />
        </XFormSection>
      </XForm>
    </XPage>
  );
}

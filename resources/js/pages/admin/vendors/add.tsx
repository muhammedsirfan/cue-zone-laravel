import { Building2, CreditCard, LockKeyhole } from "lucide-react";
import { XFormConditional } from "@/components/x/form/components/x-form-conditional";
import { XFormDatePicker } from "@/components/x/form/components/x-form-date-picker";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormPassword } from "@/components/x/form/components/x-form-password";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { useXField } from "@/components/x/form/use-x-field";
import { XForm } from "@/components/x/form/x-form";
import { XFormSection } from "@/components/x/form/x-form-section";
import { XPage } from "@/components/x/page/x-page";
import { index, store } from "@/generated/routes/admin/vendors";
import { VendorDetailsFields } from "./_components/vendor-details-fields";

type Option = { label: string; value: string };

type OnboardValues = {
  name: string;
  industry_id: string;
  contact_name: string;
  email: string;
  phone: string;
  address: string;
  country_code: string;
  currency: string;
  timezone: string;
  plan_id: string;
  offer_id: string;
  starts_on: string;
  grace_days: string;
  admin_name: string;
  admin_email: string;
  admin_password: string;
  first_payment: boolean;
  payment_method: string;
  payment_reference: string;
};

type Props = {
  industries: Option[];
  plans: Option[];
  offers: (Option & { plan: string })[];
  paymentMethods: Option[];
  today: string;
};

export default function OnboardVendor({
  industries,
  plans,
  offers,
  paymentMethods,
  today,
}: Props) {
  const defaults: OnboardValues = {
    address: "",
    admin_email: "",
    admin_name: "",
    admin_password: "",
    contact_name: "",
    country_code: "AE",
    currency: "AED",
    email: "",
    first_payment: false,
    grace_days: "7",
    industry_id: "",
    name: "",
    offer_id: "",
    payment_method: "bank_transfer",
    payment_reference: "",
    phone: "",
    plan_id: "",
    starts_on: today,
    timezone: "Asia/Dubai",
  };

  return (
    <XPage
      breadcrumbs={[
        { href: index.url(), label: "Vendors" },
        { label: "Onboard vendor" },
      ]}
    >
      <XForm<OnboardValues>
        action={store.url()}
        card="sections"
        defaultValues={defaults}
        description="Add the business, choose its plan and create the Vendor Admin login."
        method="post"
        submitLabel="Onboard vendor"
        title="Onboard vendor"
        transform={(data) => ({
          ...data,
          industry_id: data.industry_id || null,
          offer_id: data.offer_id || null,
        })}
      >
        <XFormSection
          description="Who the vendor is and where they operate."
          icon={<Building2 />}
          title="Business"
        >
          <VendorDetailsFields industries={industries} />
        </XFormSection>

        <XFormSection
          description="The monthly charge is fixed at onboarding: the plan price, or the offer price when an offer is chosen."
          icon={<CreditCard />}
          title="Plan and billing"
        >
          <XFormDropdown label="Plan" name="plan_id" options={plans} required />
          <OfferField offers={offers} />
          <XFormDatePicker label="Start date" name="starts_on" required />
          <XFormInput
            label="Grace days after the due date"
            min={0}
            name="grace_days"
            required
            type="number"
          />
          <XFormSwitch
            description="Records the first month's payment now."
            label="First month already paid"
            name="first_payment"
          />
          <XFormConditional
            clear={["payment_method", "payment_reference"]}
            when={(data) => data.first_payment === true}
          >
            <XFormDropdown
              label="Payment method"
              name="payment_method"
              options={paymentMethods}
              required
            />
            <XFormInput label="Payment reference" name="payment_reference" />
          </XFormConditional>
        </XFormSection>

        <XFormSection
          description="The Vendor Admin signs in with these details and sets up the rest of the shop."
          icon={<LockKeyhole />}
          title="Vendor Admin login"
        >
          <XFormInput label="Name" name="admin_name" required />
          <XFormInput
            autoComplete="off"
            label="Email"
            name="admin_email"
            required
            type="email"
          />
          <XFormPassword
            autoComplete="new-password"
            generate
            label="Password"
            name="admin_password"
            required
          />
        </XFormSection>
      </XForm>
    </XPage>
  );
}

function OfferField({ offers }: { offers: (Option & { plan: string })[] }) {
  const { value: planId } = useXField<string>("plan_id");
  const options = offers.filter((offer) => offer.plan === planId);

  if (options.length === 0) {
    return null;
  }

  return (
    <XFormDropdown
      clearable
      label="Offer (optional)"
      name="offer_id"
      options={options}
    />
  );
}

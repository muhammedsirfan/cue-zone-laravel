import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";

type Option = { label: string; value: string };

const COUNTRIES: Option[] = [
  { label: "United Arab Emirates", value: "AE" },
  { label: "India", value: "IN" },
  { label: "Saudi Arabia", value: "SA" },
  { label: "Oman", value: "OM" },
  { label: "Qatar", value: "QA" },
  { label: "Kuwait", value: "KW" },
  { label: "Bahrain", value: "BH" },
];

const TIMEZONES: Option[] = [
  "Asia/Dubai",
  "Asia/Kolkata",
  "Asia/Riyadh",
  "Asia/Muscat",
  "Asia/Qatar",
  "Asia/Kuwait",
  "Asia/Bahrain",
].map((zone) => ({ label: zone, value: zone }));

const CURRENCIES: Option[] = [
  "AED",
  "INR",
  "SAR",
  "OMR",
  "QAR",
  "KWD",
  "BHD",
].map((code) => ({ label: code, value: code }));

/** Business fields shared by onboarding and the edit sheet. */
export function VendorDetailsFields({ industries }: { industries: Option[] }) {
  return (
    <>
      <XFormInput label="Business name" name="name" required />
      <XFormDropdown
        clearable
        label="Industry"
        name="industry_id"
        options={industries}
      />
      <XFormInput label="Contact person" name="contact_name" />
      <XFormInput label="Business email" name="email" type="email" />
      <XFormInput label="Business phone" name="phone" type="tel" />
      <XFormDropdown
        label="Country"
        name="country_code"
        options={COUNTRIES}
        required
      />
      <XFormDropdown
        label="Currency"
        name="currency"
        options={CURRENCIES}
        required
      />
      <XFormDropdown
        label="Time zone"
        name="timezone"
        options={TIMEZONES}
        required
      />
      <XFormTextArea
        label="Address"
        name="address"
        wrapperClassName="col-span-full"
      />
    </>
  );
}

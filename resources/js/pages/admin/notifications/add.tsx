import type { XBreadcrumbItem } from "@/components/x/page/x-breadcrumbs";
import { XPage } from "@/components/x/page/x-page";
import { index as notifications } from "@/generated/routes/admin/notifications";
import CampaignForm, {
  type CampaignDraft,
  type ComposerOptions,
} from "./_components/form-page";

const breadcrumbs: XBreadcrumbItem[] = [
  { href: notifications(), label: "Notifications" },
  { label: "New Campaign" },
];

export default function AddNotification({
  draft,
  options,
}: {
  draft: CampaignDraft | null;
  options: ComposerOptions;
}) {
  return (
    <XPage breadcrumbs={breadcrumbs}>
      <CampaignForm draft={draft} options={options} title="New Campaign" />
    </XPage>
  );
}

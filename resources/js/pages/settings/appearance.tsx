import { Head } from "@inertiajs/react";

import AppearanceTabs from "@/components/shell/appearance-tabs";
import HeadingSmall from "@/components/shell/heading-small";

export default function Appearance() {
  return (
    <>
      <Head title="Appearance settings" />

      <div className="space-y-6">
        <HeadingSmall
          description="Update your account's appearance settings"
          title="Appearance settings"
        />
        <AppearanceTabs />
      </div>
    </>
  );
}

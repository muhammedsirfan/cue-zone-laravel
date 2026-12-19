import { Link } from "@inertiajs/react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { XPage } from "@/components/x/page/x-page";
import { create, edit } from "@/generated/routes/vendor/service-types";

type ServiceType = {
  uuid: string;
  name: string;
  description: string | null;
  item_identifier_label: string;
  status: number;
  fields_count: number;
};

export default function ServiceTypes({
  serviceTypes,
}: {
  serviceTypes: ServiceType[];
}) {
  return (
    <XPage
      actions={
        <Button render={<Link href={create.url()} />}>Add service type</Button>
      }
      breadcrumbs={[{ label: "Service types" }]}
      description="What the shop services. Each type names the item identifier and adds its own questions to the intake form. Switch a type off instead of deleting it: old tickets keep pointing at it."
    >
      {serviceTypes.length === 0 && (
        <Card>
          <CardContent className="text-muted-foreground py-10 text-center">
            No service types yet. Add one to start raising tickets.
          </CardContent>
        </Card>
      )}
      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {serviceTypes.map((type) => (
          <Card key={type.uuid}>
            <CardContent className="flex flex-col gap-3">
              <div className="flex items-start justify-between gap-2">
                <div>
                  <p className="font-medium">{type.name}</p>
                  <p className="text-muted-foreground text-sm">
                    {type.description ?? "—"}
                  </p>
                </div>
                <Badge variant={type.status === 1 ? "secondary" : "outline"}>
                  {type.status === 1 ? "On" : "Off"}
                </Badge>
              </div>
              <p className="text-muted-foreground text-sm">
                Identifier: {type.item_identifier_label} · {type.fields_count}{" "}
                ticket fields
              </p>
              <div>
                <Button
                  render={<Link href={edit.url(type.uuid)} />}
                  size="sm"
                  variant="outline"
                >
                  Edit
                </Button>
              </div>
            </CardContent>
          </Card>
        ))}
      </div>
    </XPage>
  );
}

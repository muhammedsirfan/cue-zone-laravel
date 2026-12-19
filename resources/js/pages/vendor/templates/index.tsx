import { Link, router } from "@inertiajs/react";
import { useState } from "react";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/shadcn/ui/alert-dialog";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { XPage } from "@/components/x/page/x-page";
import { create, destroy, edit } from "@/generated/routes/vendor/templates";

type Template = {
  uuid: string;
  name: string;
  description: string | null;
  status: number;
  fields_count: number;
};

export default function Templates({ templates }: { templates: Template[] }) {
  const [deleting, setDeleting] = useState<Template | null>(null);

  return (
    <XPage
      actions={
        <Button render={<Link href={create.url()} />}>Add template</Button>
      }
      breadcrumbs={[{ label: "Service templates" }]}
      description="A template is the intake form for one kind of job: which device details and visit details the counter records."
    >
      {templates.length === 0 && (
        <Card>
          <CardContent className="text-muted-foreground py-10 text-center">
            No templates yet. Add one to start raising tickets.
          </CardContent>
        </Card>
      )}
      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {templates.map((template) => (
          <Card key={template.uuid}>
            <CardContent className="flex flex-col gap-3">
              <div className="flex items-start justify-between gap-2">
                <div>
                  <p className="font-medium">{template.name}</p>
                  <p className="text-muted-foreground text-sm">
                    {template.description ?? "—"}
                  </p>
                </div>
                <Badge
                  variant={template.status === 1 ? "secondary" : "outline"}
                >
                  {template.status === 1 ? "Active" : "Inactive"}
                </Badge>
              </div>
              <p className="text-muted-foreground text-sm">
                {template.fields_count} custom fields
              </p>
              <div className="flex gap-2">
                <Button
                  render={<Link href={edit.url(template.uuid)} />}
                  size="sm"
                  variant="outline"
                >
                  Edit
                </Button>
                <Button
                  onClick={() => setDeleting(template)}
                  size="sm"
                  variant="ghost"
                >
                  Delete
                </Button>
              </div>
            </CardContent>
          </Card>
        ))}
      </div>

      <AlertDialog
        onOpenChange={(open) => !open && setDeleting(null)}
        open={deleting !== null}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Delete {deleting?.name}?</AlertDialogTitle>
            <AlertDialogDescription>
              Existing tickets keep their details. The template can no longer be
              used for new tickets.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction
              onClick={() =>
                deleting &&
                router.delete(destroy.url(deleting.uuid), {
                  onFinish: () => setDeleting(null),
                })
              }
            >
              Delete
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </XPage>
  );
}

import { router } from "@inertiajs/react";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import {
  FileType,
  XFormFileInput,
} from "@/components/x/form/components/x-form-file-input";
import { XForm } from "@/components/x/form/x-form";
import { destroy, store } from "@/generated/routes/vendor/tickets/photos";

export type Photo = { uuid: string; kind: string; url: string };

export function TicketPhotos({
  ticket,
  photos,
  kinds,
  canAdd,
  canRemove,
}: {
  ticket: string;
  photos: Photo[];
  kinds: { label: string; value: string }[];
  canAdd: boolean;
  canRemove: boolean;
}) {
  return (
    <>
      {photos.length > 0 && (
        <Card>
          <CardHeader>
            <CardTitle>Photos</CardTitle>
          </CardHeader>
          <CardContent className="grid grid-cols-2 gap-3 md:grid-cols-4">
            {photos.map((photo) => (
              <figure className="flex flex-col gap-1" key={photo.uuid}>
                <a href={photo.url} rel="noopener" target="_blank">
                  <img
                    alt={`${photo.kind} condition of the item`}
                    className="aspect-square w-full rounded-lg object-cover"
                    height={200}
                    src={photo.url}
                    width={200}
                  />
                </a>
                <figcaption className="flex items-center justify-between text-sm">
                  {photo.kind}
                  {canRemove && (
                    <Button
                      onClick={() =>
                        router.delete(
                          destroy.url({ photo: photo.uuid, ticket }),
                          { preserveScroll: true }
                        )
                      }
                      size="sm"
                      variant="ghost"
                    >
                      Remove
                    </Button>
                  )}
                </figcaption>
              </figure>
            ))}
          </CardContent>
        </Card>
      )}
      {canAdd && (
        <XForm<{ kind: string; photos: string[] }>
          action={store.url(ticket)}
          // Re-mounted after each save, so the picker empties.
          key={photos.length}
          defaultValues={{ kind: "intake", photos: [] }}
          inPageHeader={false}
          method="post"
          submitLabel="Add photos"
          title="Add photos"
        >
          <XFormDropdown label="Taken at" name="kind" options={kinds} required />
          <XFormFileInput
            fileType={[FileType.IMAGE]}
            label="Photos"
            maxFiles={5}
            maxSizeKb={10_240}
            multiple
            name="photos"
            uploadType="ticket_photo"
            wrapperClassName="col-span-full"
          />
        </XForm>
      )}
    </>
  );
}

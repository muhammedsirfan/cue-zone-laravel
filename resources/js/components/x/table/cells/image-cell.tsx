import { cn } from "cn";
import { ImageIcon } from "lucide-react";
import {
  Avatar,
  AvatarFallback,
  AvatarImage,
} from "@/components/shadcn/ui/avatar";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/shadcn/ui/dialog";

export type ImageCellProps = {
  /** Thumbnail source for the 36px cell. Pass the smallest available file. */
  src?: string | null;
  /**
   * Full-size source for the lightbox. Defaults to `src`, so a row without a
   * generated thumbnail still previews — but passing both means the table does
   * not download a 2000px original to render it at 36px.
   */
  previewSrc?: string | null;
  title?: string;
  description?: string;
  alt?: string;
};

function fallbackInitial(title?: string): string | null {
  const initial = title?.trim().charAt(0);

  return initial ? initial.toUpperCase() : null;
}

export function ImageCell({
  src,
  previewSrc,
  title,
  description,
  alt,
}: ImageCellProps) {
  const initial = fallbackInitial(title);
  const resolvedAlt = alt ?? title ?? "Image";
  const fullSrc = previewSrc ?? src;

  const thumbnail = (
    <Avatar className="size-9 rounded-md after:rounded-md">
      {src ? <AvatarImage alt={resolvedAlt} src={src} /> : null}
      <AvatarFallback className="rounded-md">
        {initial ?? <ImageIcon aria-hidden="true" className="size-4" />}
      </AvatarFallback>
    </Avatar>
  );

  const previewThumbnail = src ? (
    <Dialog>
      <DialogTrigger
        aria-label={`Preview ${resolvedAlt}`}
        className="focus-visible:ring-ring/50 cursor-pointer rounded-md outline-none focus-visible:ring-3"
        render={<button type="button" />}
      >
        {thumbnail}
      </DialogTrigger>
      <DialogContent className="sm:max-w-lg">
        {(title || description) && (
          <DialogHeader>
            {title && <DialogTitle>{title}</DialogTitle>}
            {description && (
              <DialogDescription>{description}</DialogDescription>
            )}
          </DialogHeader>
        )}
        <img
          alt={resolvedAlt}
          className="h-auto w-full rounded-md object-contain"
          height={512}
          src={fullSrc ?? undefined}
          width={512}
        />
      </DialogContent>
    </Dialog>
  ) : (
    thumbnail
  );

  if (!(title || description)) {
    return previewThumbnail;
  }

  return (
    <div className="flex items-center gap-2">
      {previewThumbnail}
      <div className="flex max-w-100 min-w-0 flex-col">
        {title && (
          <span
            className={cn(
              "text-sm font-medium wrap-break-word whitespace-normal"
            )}
          >
            {title}
          </span>
        )}
        {description && (
          <span className="text-muted-foreground text-xs wrap-break-word whitespace-normal">
            {description}
          </span>
        )}
      </div>
    </div>
  );
}

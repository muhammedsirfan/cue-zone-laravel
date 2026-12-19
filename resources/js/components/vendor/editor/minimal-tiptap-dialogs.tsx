"use client";
import { useCurrentEditor, useEditorState } from "@tiptap/react";
import ColorLib from "color";
import { Upload } from "lucide-react";
import type { ChangeEvent } from "react";
import { useCallback, useEffect, useRef, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/shadcn/ui/dialog";
import { Input } from "@/components/shadcn/ui/input";
import { Label } from "@/components/shadcn/ui/label";
import { Separator } from "@/components/shadcn/ui/separator";
import {
  ColorPicker,
  ColorPickerAlpha,
  ColorPickerFormat,
  ColorPickerHue,
  ColorPickerSelection,
} from "../color-picker";

const PRESET_COLORS = [
  "#000000",
  "#FFFFFF",
  "#EF4444",
  "#F97316",
  "#EAB308",
  "#22C55E",
  "#14B8A6",
  "#3B82F6",
  "#6366F1",
  "#A855F7",
  "#EC4899",
  "#78716C",
];

type DialogProps = {
  onOpenChange: (open: boolean) => void;
  open: boolean;
};

const DEFAULT_COLOR = "#000000";

export function ColorDialog({ onOpenChange, open }: DialogProps) {
  const { editor } = useCurrentEditor();
  const [selectedColor, setSelectedColor] = useState(DEFAULT_COLOR);
  const lastColorRef = useRef(DEFAULT_COLOR);
  const currentColor = useEditorState({
    editor,
    selector: ({ editor: e }) =>
      (e?.getAttributes("textStyle")?.color as string) || DEFAULT_COLOR,
  });

  // Open on the colour already applied at the cursor, so re-opening the dialog
  // shows what is there rather than the last colour picked in this session.
  // biome-ignore lint/correctness/useExhaustiveDependencies: re-seed on open only, not while the user picks
  useEffect(() => {
    if (open) {
      setSelectedColor(currentColor ?? DEFAULT_COLOR);
    }
  }, [open]);

  const handleColorChange = useCallback((value: unknown) => {
    let hex: string;
    try {
      if (Array.isArray(value) && value.length >= 3) {
        hex = ColorLib.rgb(value.slice(0, 3) as [number, number, number]).hex();
      } else if (typeof value === "string") {
        hex = ColorLib(value).hex();
      } else {
        hex = ColorLib(String(value)).hex();
      }

      if (hex !== lastColorRef.current) {
        lastColorRef.current = hex;
        setSelectedColor(hex);
      }
    } catch {
      // Ignore invalid color values
    }
  }, []);

  useEffect(() => {
    lastColorRef.current = selectedColor;
  }, [selectedColor]);

  return (
    <Dialog onOpenChange={onOpenChange} open={open}>
      <DialogContent className="max-w-sm">
        <DialogHeader>
          <DialogTitle>Choose Text Color</DialogTitle>
        </DialogHeader>
        <div className="space-y-4">
          <div className="flex flex-wrap gap-2">
            {PRESET_COLORS.map((color) => (
              <button
                className="h-7 w-7 rounded-md border transition-transform hover:scale-110"
                key={color}
                onClick={() => setSelectedColor(color)}
                style={{ backgroundColor: color }}
                title={color}
                type="button"
              />
            ))}
          </div>
          <ColorPicker
            className="h-fit w-full"
            onChange={handleColorChange}
            value={selectedColor}
          >
            <ColorPickerSelection className="h-40 w-full" />
            <div className="flex gap-2">
              <ColorPickerHue className="flex-1" />
              <ColorPickerAlpha className="flex-1" />
            </div>
            <ColorPickerFormat />
          </ColorPicker>
          <div className="flex justify-end gap-2">
            <Button
              onClick={() => {
                editor?.chain().focus().unsetColor().run();
                onOpenChange(false);
              }}
              variant="outline"
            >
              Reset
            </Button>
            <Button
              onClick={() => {
                editor?.chain().focus().setColor(selectedColor).run();
                onOpenChange(false);
              }}
            >
              Apply
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

export function LinkDialog({ onOpenChange, open }: DialogProps) {
  const { editor } = useCurrentEditor();
  const [linkUrl, setLinkUrl] = useState("");
  const link = useEditorState({
    editor,
    selector: ({ editor: e }) => ({
      isActive: e?.isActive("link") ?? false,
      url: (e?.getAttributes("link")?.href as string) || "",
    }),
  });

  const isLinkActive = link?.isActive ?? false;
  const currentLinkUrl = link?.url ?? "";

  // Seed the input from the link under the cursor each time the dialog opens.
  // biome-ignore lint/correctness/useExhaustiveDependencies: re-seed on open only, not while the user types
  useEffect(() => {
    if (open) {
      setLinkUrl(isLinkActive ? currentLinkUrl : "");
    }
  }, [open]);

  const addLink = () => {
    const href = linkUrl.trim();

    if (!(editor && href)) {
      return;
    }

    const chain = editor.chain().focus();

    if (isLinkActive) {
      // The cursor usually sits inside the link rather than selecting it, and
      // `setLink` on a collapsed selection only primes the stored marks — the
      // existing link would keep its old href. Cover the whole link first.
      chain.extendMarkRange("link").setLink({ href }).run();
    } else if (editor.state.selection.empty) {
      // Nothing selected to turn into a link, so write the URL as the text.
      chain
        .insertContent({
          marks: [{ attrs: { href }, type: "link" }],
          text: href,
          type: "text",
        })
        .run();
    } else {
      chain.setLink({ href }).run();
    }

    setLinkUrl("");
    onOpenChange(false);
  };

  const removeLink = () => {
    editor?.chain().focus().extendMarkRange("link").unsetLink().run();
    setLinkUrl("");
    onOpenChange(false);
  };

  return (
    <Dialog onOpenChange={onOpenChange} open={open}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{isLinkActive ? "Edit Link" : "Add Link"}</DialogTitle>
        </DialogHeader>
        <div className="space-y-4">
          <div className="space-y-1.5">
            <Label htmlFor="link-url">URL</Label>
            <Input
              id="link-url"
              onChange={(e) => setLinkUrl(e.target.value)}
              placeholder="https://example.com"
              value={linkUrl}
            />
          </div>
          <div className="flex justify-between gap-2">
            {isLinkActive && (
              <Button onClick={removeLink} variant="destructive">
                Remove Link
              </Button>
            )}
            <div className="ms-auto flex gap-2">
              <Button onClick={() => onOpenChange(false)} variant="outline">
                Cancel
              </Button>
              <Button disabled={!linkUrl.trim()} onClick={addLink}>
                {isLinkActive ? "Update Link" : "Add Link"}
              </Button>
            </div>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

type ImageDialogProps = DialogProps & {
  /**
   * Upload an inserted image and resolve to the URL to embed. When provided,
   * images upload immediately (no base64 is written into the content). Reject
   * to abort insertion (the caller is expected to surface the error).
   */
  onImageUpload?: (file: File) => Promise<string>;
};

export function ImageDialog({
  onImageUpload,
  onOpenChange,
  open,
}: ImageDialogProps) {
  const { editor } = useCurrentEditor();
  const [imageUrl, setImageUrl] = useState("");
  const [imageAlt, setImageAlt] = useState("");
  const [isUploadingImage, setIsUploadingImage] = useState(false);
  const fileInputRef = useRef<HTMLInputElement>(null);

  const insertImage = (src: string) => {
    if (!src) {
      return;
    }
    editor
      ?.chain()
      .focus()
      .setImage({ alt: imageAlt || undefined, src })
      .run();
    setImageUrl("");
    setImageAlt("");
    onOpenChange(false);
  };

  const onImageFile = (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) {
      return;
    }

    // Preferred path: upload immediately and embed the returned URL — no base64
    // ever enters the stored content.
    if (onImageUpload) {
      setIsUploadingImage(true);
      onImageUpload(file)
        .then((url) => insertImage(url))
        // Errors are surfaced by the uploader (toast); just stop the spinner.
        .catch(() => undefined)
        .finally(() => setIsUploadingImage(false));
    }

    // DIVERGENCE FROM UPSTREAM (deliberate): upstream falls back to inlining
    // the file as a base64 data URL when no uploader is wired. That bypasses
    // every server-side upload control — type, size, dimensions — and writes an
    // unbounded string straight into a longText column. There is no fallback:
    // an image is inserted by uploading it, or not at all. `XTiptapEditor`
    // always supplies `onImageUpload`, so this branch is unreachable in-app.
  };

  return (
    <Dialog onOpenChange={onOpenChange} open={open}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Add Image</DialogTitle>
        </DialogHeader>
        <div className="space-y-4">
          <button
            className="text-muted-foreground hover:border-ring hover:bg-muted/50 flex w-full flex-col items-center gap-2 rounded-lg border border-dashed p-6 text-sm transition-colors disabled:cursor-not-allowed disabled:opacity-60"
            disabled={isUploadingImage}
            onClick={() => fileInputRef.current?.click()}
            type="button"
          >
            <Upload className="size-5" />
            <span>
              {isUploadingImage ? "Uploading…" : "Click to upload an image"}
            </span>
            <span className="text-xs">
              {onImageUpload
                ? "Uploaded to secure storage"
                : "Stored inline as base64"}
            </span>
          </button>
          <input
            accept="image/*"
            className="hidden"
            onChange={onImageFile}
            ref={fileInputRef}
            type="file"
          />

          <div className="text-muted-foreground flex items-center gap-3 text-xs">
            <Separator className="flex-1" />
            or paste a URL
            <Separator className="flex-1" />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="image-url">Image URL</Label>
            <Input
              id="image-url"
              onChange={(e) => setImageUrl(e.target.value)}
              placeholder="https://example.com/image.jpg"
              value={imageUrl}
            />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="image-alt">Alt text (optional)</Label>
            <Input
              id="image-alt"
              onChange={(e) => setImageAlt(e.target.value)}
              placeholder="Describe the image"
              value={imageAlt}
            />
          </div>
          <div className="flex justify-end gap-2">
            <Button onClick={() => onOpenChange(false)} variant="outline">
              Cancel
            </Button>
            <Button
              disabled={!imageUrl.trim()}
              onClick={() => insertImage(imageUrl.trim())}
            >
              Insert from URL
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

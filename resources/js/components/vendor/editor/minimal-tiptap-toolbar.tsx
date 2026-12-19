"use client";
import { useCurrentEditor, useEditorState } from "@tiptap/react";
import { BubbleMenu } from "@tiptap/react/menus";
import { cn } from "cn";
import {
  AlignCenter,
  AlignJustify,
  AlignLeft,
  AlignRight,
  BetweenHorizontalStart,
  BetweenVerticalStart,
  Bold,
  Code,
  Code2,
  Columns3,
  Heading1,
  Heading2,
  Heading3,
  Image as ImageIcon,
  Italic,
  Link as LinkIcon,
  List,
  ListOrdered,
  ListTodo,
  Minus,
  Palette,
  PanelTop,
  Quote,
  Redo,
  RotateCcw,
  Rows3,
  Strikethrough,
  Subscript as SubscriptIcon,
  Superscript as SuperscriptIcon,
  TableCellsMerge,
  Table as TableIcon,
  Trash2,
  Type,
  Underline as UnderlineIcon,
  Undo,
  Unlink,
} from "lucide-react";
import type { ReactNode } from "react";
import { Fragment, useCallback } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Separator } from "@/components/shadcn/ui/separator";
import { Toggle } from "@/components/shadcn/ui/toggle";
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from "@/components/shadcn/ui/tooltip";
import { type EditorFeatures, hasFeature } from "./minimal-tiptap-features";
import { toggleHeading } from "./minimal-tiptap-heading";

const ANY_COLOR_REGEX = /.*/u;

const HEADING_ICONS = { 1: Heading1, 2: Heading2, 3: Heading3 } as const;

export const ToolbarButton = ({
  pressed,
  onPressedChange,
  disabled,
  children,
  tooltip,
}: {
  pressed: boolean;
  onPressedChange: () => void;
  disabled?: boolean;
  children: ReactNode;
  tooltip: string;
}) => (
  <Tooltip>
    <TooltipTrigger
      render={
        <Toggle
          // Icon-only control: the tooltip is not an accessible name.
          aria-label={tooltip}
          className={cn(
            pressed && "border-primary text-primary border",
            "hover:bg-muted"
          )}
          disabled={disabled}
          onPressedChange={onPressedChange}
          pressed={pressed}
          size="sm"
        />
      }
    >
      {children}
    </TooltipTrigger>
    <TooltipContent>{tooltip}</TooltipContent>
  </Tooltip>
);

export const ToolbarAction = ({
  onClick,
  disabled,
  children,
  tooltip,
  className,
  active,
}: {
  onClick: () => void;
  disabled?: boolean;
  children: ReactNode;
  tooltip: string;
  className?: string;
  active?: boolean;
}) => (
  <Tooltip>
    <TooltipTrigger
      render={
        <Button
          aria-label={tooltip}
          className={cn(
            className,
            active && "border-primary text-primary border",
            "hover:bg-muted px-1.5"
          )}
          disabled={disabled}
          onClick={onClick}
          size="sm"
          type="button"
          variant="ghost"
        />
      }
    >
      {children}
    </TooltipTrigger>
    <TooltipContent>{tooltip}</TooltipContent>
  </Tooltip>
);

type MinimalTiptapToolbarProps = {
  features?: EditorFeatures;
  onOpenColorDialog: () => void;
  onOpenImageDialog: () => void;
  onOpenLinkDialog: () => void;
};

/**
 * The main toolbar. Owns its own editor subscription, so a keystroke only
 * re-renders this component — and only when one of the flags below flips.
 */
export function MinimalTiptapToolbar({
  features,
  onOpenColorDialog,
  onOpenImageDialog,
  onOpenLinkDialog,
}: MinimalTiptapToolbarProps) {
  const { editor } = useCurrentEditor();
  const has = useCallback(
    (feature: Parameters<typeof hasFeature>[1]) =>
      hasFeature(features, feature),
    [features]
  );

  const state = useEditorState({
    editor,
    selector: ({ editor: e }) => {
      if (!e) {
        return null;
      }
      return {
        canRedo: e.can().chain().focus().redo().run(),
        canToggleBold: e.can().chain().focus().toggleBold().run(),
        canToggleCode: e.can().chain().focus().toggleCode().run(),
        canToggleHighlight: e.can().chain().focus().toggleHighlight().run(),
        canToggleItalic: e.can().chain().focus().toggleItalic().run(),
        canToggleStrike: e.can().chain().focus().toggleStrike().run(),
        canToggleUnderline: e.can().chain().focus().toggleUnderline().run(),
        canUndo: e.can().chain().focus().undo().run(),
        color: (e.getAttributes("textStyle")?.color as string) || "#000000",
        isBlockquote: e.isActive("blockquote"),
        isBold: e.isActive("bold"),
        isBulletList: e.isActive("bulletList"),
        isCode: e.isActive("code"),
        isCodeBlock: e.isActive("codeBlock"),
        isColor: e.isActive("textStyle", { color: ANY_COLOR_REGEX }),
        isHeading1: e.isActive("heading", { level: 1 }),
        isHeading2: e.isActive("heading", { level: 2 }),
        isHeading3: e.isActive("heading", { level: 3 }),
        isHighlight: e.isActive("highlight"),
        isItalic: e.isActive("italic"),
        isLink: e.isActive("link"),
        isOrderedList: e.isActive("orderedList"),
        isStrike: e.isActive("strike"),
        isSubscript: e.isActive("subscript"),
        isSuperscript: e.isActive("superscript"),
        isTable: e.isActive("table"),
        isTaskList: e.isActive("taskList"),
        isTextAlignCenter: e.isActive({ textAlign: "center" }),
        isTextAlignJustify: e.isActive({ textAlign: "justify" }),
        isTextAlignLeft: e.isActive({ textAlign: "left" }),
        isTextAlignRight: e.isActive({ textAlign: "right" }),
        isUnderline: e.isActive("underline"),
      };
    },
  });

  if (!(editor && state)) {
    return null;
  }

  // Lookups for the two groups rendered from a list; keeps the subscription
  // above flat (one boolean per button) rather than re-deriving during render.
  const headingActive = {
    1: state.isHeading1,
    2: state.isHeading2,
    3: state.isHeading3,
  } as const;
  const textAlignActive = {
    center: state.isTextAlignCenter,
    justify: state.isTextAlignJustify,
    left: state.isTextAlignLeft,
    right: state.isTextAlignRight,
  } as const;

  // Toolbar groups — only rendered when at least one feature in them is on.
  const inlineGroup = (
    [
      "bold",
      "italic",
      "underline",
      "strikethrough",
      "code",
      "highlight",
      "color",
    ] as const
  ).some(has);
  const headingGroup = has("heading");
  const blockGroup = (
    [
      "bulletList",
      "orderedList",
      "taskList",
      "blockquote",
      "codeBlock",
    ] as const
  ).some(has);
  const alignGroup = has("textAlign");
  const scriptGroup = has("superscript") || has("subscript");
  const insertGroup = has("link") || has("image") || has("table");
  const extraGroup = has("horizontalRule") || has("clearFormatting");
  const historyGroup = has("undoRedo");

  const groups = [
    inlineGroup && (
      <Fragment key="inline">
        {has("bold") && (
          <ToolbarButton
            disabled={!state.canToggleBold}
            onPressedChange={() => editor.chain().focus().toggleBold().run()}
            pressed={state.isBold}
            tooltip="Bold"
          >
            <Bold className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("italic") && (
          <ToolbarButton
            disabled={!state.canToggleItalic}
            onPressedChange={() => editor.chain().focus().toggleItalic().run()}
            pressed={state.isItalic}
            tooltip="Italic"
          >
            <Italic className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("underline") && (
          <ToolbarButton
            disabled={!state.canToggleUnderline}
            onPressedChange={() =>
              editor.chain().focus().toggleUnderline().run()
            }
            pressed={state.isUnderline}
            tooltip="Underline"
          >
            <UnderlineIcon className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("strikethrough") && (
          <ToolbarButton
            disabled={!state.canToggleStrike}
            onPressedChange={() => editor.chain().focus().toggleStrike().run()}
            pressed={state.isStrike}
            tooltip="Strikethrough"
          >
            <Strikethrough className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("code") && (
          <ToolbarButton
            disabled={!state.canToggleCode}
            onPressedChange={() => editor.chain().focus().toggleCode().run()}
            pressed={state.isCode}
            tooltip="Inline Code"
          >
            <Code className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("highlight") && (
          <ToolbarButton
            disabled={!state.canToggleHighlight}
            onPressedChange={() =>
              editor.chain().focus().toggleHighlight().run()
            }
            pressed={state.isHighlight}
            tooltip="Highlight"
          >
            <Palette className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("color") && (
          <ToolbarAction
            active={state.isColor}
            onClick={onOpenColorDialog}
            tooltip="Text Color"
          >
            <div className="relative">
              <Type className="h-4 w-4" />
              <div
                className="ring-background absolute -end-1 -bottom-1 h-1.5 w-1.5 rounded-full ring-1"
                style={{ backgroundColor: state.color }}
              />
            </div>
          </ToolbarAction>
        )}
      </Fragment>
    ),
    headingGroup && (
      <Fragment key="heading">
        {([1, 2, 3] as const).map((level) => {
          const Icon = HEADING_ICONS[level];
          return (
            <ToolbarButton
              key={level}
              onPressedChange={() => toggleHeading(editor, level)}
              pressed={headingActive[level]}
              tooltip={`Heading ${level}`}
            >
              <Icon className="h-4 w-4" />
            </ToolbarButton>
          );
        })}
      </Fragment>
    ),
    blockGroup && (
      <Fragment key="block">
        {has("bulletList") && (
          <ToolbarButton
            onPressedChange={() =>
              editor.chain().focus().toggleBulletList().run()
            }
            pressed={state.isBulletList}
            tooltip="Bullet List"
          >
            <List className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("orderedList") && (
          <ToolbarButton
            onPressedChange={() =>
              editor.chain().focus().toggleOrderedList().run()
            }
            pressed={state.isOrderedList}
            tooltip="Ordered List"
          >
            <ListOrdered className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("taskList") && (
          <ToolbarButton
            onPressedChange={() =>
              editor.chain().focus().toggleTaskList().run()
            }
            pressed={state.isTaskList}
            tooltip="Task List"
          >
            <ListTodo className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("blockquote") && (
          <ToolbarButton
            onPressedChange={() =>
              editor.chain().focus().toggleBlockquote().run()
            }
            pressed={state.isBlockquote}
            tooltip="Blockquote"
          >
            <Quote className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("codeBlock") && (
          <ToolbarButton
            onPressedChange={() =>
              editor.chain().focus().toggleCodeBlock().run()
            }
            pressed={state.isCodeBlock}
            tooltip="Code Block"
          >
            <Code2 className="h-4 w-4" />
          </ToolbarButton>
        )}
      </Fragment>
    ),
    alignGroup && (
      <Fragment key="align">
        {(
          [
            ["left", AlignLeft, "Align Left"],
            ["center", AlignCenter, "Align Center"],
            ["right", AlignRight, "Align Right"],
            ["justify", AlignJustify, "Justify"],
          ] as const
        ).map(([value, Icon, tip]) => (
          <ToolbarButton
            key={value}
            onPressedChange={() =>
              editor.chain().focus().setTextAlign(value).run()
            }
            pressed={textAlignActive[value]}
            tooltip={tip}
          >
            <Icon className="h-4 w-4" />
          </ToolbarButton>
        ))}
      </Fragment>
    ),
    scriptGroup && (
      <Fragment key="script">
        {has("superscript") && (
          <ToolbarButton
            onPressedChange={() =>
              editor.chain().focus().toggleSuperscript().run()
            }
            pressed={state.isSuperscript}
            tooltip="Superscript"
          >
            <SuperscriptIcon className="h-4 w-4" />
          </ToolbarButton>
        )}
        {has("subscript") && (
          <ToolbarButton
            onPressedChange={() =>
              editor.chain().focus().toggleSubscript().run()
            }
            pressed={state.isSubscript}
            tooltip="Subscript"
          >
            <SubscriptIcon className="h-4 w-4" />
          </ToolbarButton>
        )}
      </Fragment>
    ),
    insertGroup && (
      <Fragment key="insert">
        {has("link") && (
          <ToolbarAction
            active={state.isLink}
            onClick={onOpenLinkDialog}
            tooltip={state.isLink ? "Edit Link" : "Add Link"}
          >
            <LinkIcon className="h-4 w-4" />
          </ToolbarAction>
        )}
        {has("image") && (
          <ToolbarAction onClick={onOpenImageDialog} tooltip="Add Image">
            <ImageIcon className="h-4 w-4" />
          </ToolbarAction>
        )}
        {has("table") && (
          <ToolbarAction
            active={state.isTable}
            onClick={() =>
              editor
                .chain()
                .focus()
                .insertTable({ cols: 3, rows: 3, withHeaderRow: true })
                .run()
            }
            tooltip="Insert Table"
          >
            <TableIcon className="h-4 w-4" />
          </ToolbarAction>
        )}
      </Fragment>
    ),
    extraGroup && (
      <Fragment key="extra">
        {has("horizontalRule") && (
          <ToolbarAction
            onClick={() => editor.chain().focus().setHorizontalRule().run()}
            tooltip="Horizontal Rule"
          >
            <Minus className="h-4 w-4" />
          </ToolbarAction>
        )}
        {has("clearFormatting") && (
          <ToolbarAction
            onClick={() =>
              editor.chain().focus().unsetAllMarks().clearNodes().run()
            }
            tooltip="Clear Formatting"
          >
            <RotateCcw className="h-4 w-4" />
          </ToolbarAction>
        )}
      </Fragment>
    ),
    historyGroup && (
      <Fragment key="history">
        <ToolbarAction
          disabled={!state.canUndo}
          onClick={() => editor.chain().focus().undo().run()}
          tooltip="Undo"
        >
          <Undo className="h-4 w-4" />
        </ToolbarAction>
        <ToolbarAction
          disabled={!state.canRedo}
          onClick={() => editor.chain().focus().redo().run()}
          tooltip="Redo"
        >
          <Redo className="h-4 w-4" />
        </ToolbarAction>
      </Fragment>
    ),
  ].filter(Boolean);

  return (
    <div
      className="flex flex-wrap items-center gap-1 border-b p-2"
      data-density="compact"
    >
      {groups.map((group, index) => (
        <Fragment key={index}>
          {index > 0 && (
            <Separator className="mx-1 h-6!" orientation="vertical" />
          )}
          {group}
        </Fragment>
      ))}
    </div>
  );
}

/** Contextual table controls, shown only when the cursor is in a table. */
export function MinimalTiptapTableControls() {
  const { editor } = useCurrentEditor();
  const isTable = useEditorState({
    editor,
    selector: ({ editor: e }) => e?.isActive("table") ?? false,
  });

  if (!(editor && isTable)) {
    return null;
  }

  return (
    <div
      className="bg-muted/40 flex flex-wrap items-center gap-1 border-b p-1.5"
      data-density="compact"
    >
      <ToolbarAction
        onClick={() => editor.chain().focus().addColumnAfter().run()}
        tooltip="Add column"
      >
        <BetweenVerticalStart className="h-4 w-4" />
      </ToolbarAction>
      <ToolbarAction
        onClick={() => editor.chain().focus().deleteColumn().run()}
        tooltip="Delete column"
      >
        <Columns3 className="h-4 w-4" />
      </ToolbarAction>
      <ToolbarAction
        onClick={() => editor.chain().focus().addRowAfter().run()}
        tooltip="Add row"
      >
        <BetweenHorizontalStart className="h-4 w-4" />
      </ToolbarAction>
      <ToolbarAction
        onClick={() => editor.chain().focus().deleteRow().run()}
        tooltip="Delete row"
      >
        <Rows3 className="h-4 w-4" />
      </ToolbarAction>
      <Separator className="mx-1 h-6!" orientation="vertical" />
      <ToolbarAction
        onClick={() => editor.chain().focus().toggleHeaderRow().run()}
        tooltip="Toggle header row"
      >
        <PanelTop className="h-4 w-4" />
      </ToolbarAction>
      <ToolbarAction
        onClick={() => editor.chain().focus().mergeOrSplit().run()}
        tooltip="Merge / split cells"
      >
        <TableCellsMerge className="h-4 w-4" />
      </ToolbarAction>
      <Separator className="mx-1 h-6!" orientation="vertical" />
      <ToolbarAction
        className="text-destructive hover:text-destructive"
        onClick={() => editor.chain().focus().deleteTable().run()}
        tooltip="Delete table"
      >
        <Trash2 className="h-4 w-4" />
      </ToolbarAction>
    </div>
  );
}

/** Link controls on the selection itself, not only in the toolbar. */
export function LinkBubbleMenu({ onEdit }: { onEdit: () => void }) {
  const { editor } = useCurrentEditor();
  const linkUrl = useEditorState({
    editor,
    selector: ({ editor: e }) =>
      (e?.getAttributes("link")?.href as string) || "",
  });

  if (!editor) {
    return null;
  }

  return (
    <BubbleMenu
      editor={editor}
      shouldShow={({ editor: e }) => e.isActive("link")}
    >
      <div
        className="bg-popover flex items-center gap-1 rounded-lg border p-1 shadow-md"
        data-density="compact"
      >
        <span className="text-muted-foreground max-w-50 truncate px-2 text-xs">
          {linkUrl}
        </span>
        <ToolbarAction onClick={onEdit} tooltip="Edit link">
          <LinkIcon className="h-4 w-4" />
        </ToolbarAction>
        <ToolbarAction
          className="text-destructive hover:text-destructive"
          onClick={() =>
            editor.chain().focus().extendMarkRange("link").unsetLink().run()
          }
          tooltip="Remove link"
        >
          <Unlink className="h-4 w-4" />
        </ToolbarAction>
      </div>
    </BubbleMenu>
  );
}

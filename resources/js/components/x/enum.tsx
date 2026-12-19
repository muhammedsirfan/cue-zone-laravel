/**
 * Whether a shared add/edit form page is creating or updating a record.
 * A const object rather than a TS `enum` so it erases cleanly and stays a plain
 * value at runtime; `FormMode` remains usable as both a value and a type.
 */
export const FormMode = {
  CREATE: "create",
  EDIT: "edit",
} as const;

export type FormMode = (typeof FormMode)[keyof typeof FormMode];

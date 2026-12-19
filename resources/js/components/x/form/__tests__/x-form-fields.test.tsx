import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import {
  FileType,
  XFileUploader,
} from "@/components/x/components/x-file-uploader";
import { XFormEditor } from "../components/x-form-editor";
import { XFormInput } from "../components/x-form-input";
import { XFormPhone } from "../components/x-form-phone";
import { XFormTextArea } from "../components/x-form-text-area";
import { TestForm } from "./test-harness";

describe("XFormPhone", () => {
  it("validates the number when it loses focus", async () => {
    const user = userEvent.setup();
    const validate = vi.fn();

    render(
      <TestForm initialData={{ phone: "", phone_code: "" }} validate={validate}>
        <XFormPhone
          label="Phone"
          namePhoneCode="phone_code"
          namePhoneNumber="phone"
        />
      </TestForm>
    );

    const input = screen.getByLabelText(/phone/iu);
    await user.type(input, "5551234");

    expect(validate).not.toHaveBeenCalled();

    await user.tab();

    // The number half previously had no validation path at all: no blur hook
    // on the input and no `validate()` on change.
    expect(input).toHaveValue("5551234");
    expect(validate).toHaveBeenCalledWith("phone");
  });

  it("marks the number invalid and describes it when the field errors", () => {
    render(
      <TestForm
        errors={{ phone: "That number is not valid." }}
        initialData={{ phone: "123", phone_code: "+1" }}
      >
        <XFormPhone
          label="Phone"
          namePhoneCode="phone_code"
          namePhoneNumber="phone"
          required
        />
      </TestForm>
    );

    const input = screen.getByLabelText(/phone/iu);

    expect(input).toHaveAttribute("aria-invalid", "true");
    expect(input).toHaveAttribute("aria-required", "true");
    expect(input).toHaveAccessibleDescription("That number is not valid.");
  });
});

describe("XFileUploader accepted types", () => {
  it("accepts every kind it is given, not just the first", () => {
    render(
      <XFileUploader
        fileType={[FileType.IMAGE, FileType.VIDEO]}
        label="Product media"
        onChange={vi.fn()}
        uploadType="image"
        value={null}
      />
    );

    // Previously narrowed to `fileType[0]`, silently dropping video.
    expect(screen.getByLabelText(/product media/iu)).toHaveAttribute(
      "accept",
      "image/*,video/*"
    );
  });

  it("still accepts a single kind passed on its own", () => {
    render(
      <XFileUploader
        fileType={FileType.PDF}
        label="Contract"
        onChange={vi.fn()}
        uploadType="documents"
        value={null}
      />
    );

    expect(screen.getByLabelText(/contract/iu)).toHaveAttribute(
      "accept",
      ".pdf"
    );
  });
});

describe("dir and lang", () => {
  it("land on the input and the textarea, not the label or wrapper", () => {
    render(
      <TestForm initialData={{ bio: "", name: "" }}>
        <XFormInput dir="rtl" label="Name" lang="ar" name="name" />
        <XFormTextArea dir="rtl" label="Bio" lang="ar" name="bio" />
      </TestForm>
    );

    for (const label of ["Name", "Bio"]) {
      const control = screen.getByLabelText(label);

      expect(control).toHaveAttribute("dir", "rtl");
      expect(control).toHaveAttribute("lang", "ar");
    }
    expect(screen.getByText("Name").closest("[dir]")).toBeNull();
  });

  it("land on the editor's contenteditable", async () => {
    render(
      <TestForm initialData={{ body: "" }}>
        <XFormEditor dir="rtl" label="Body" lang="ar" name="body" />
      </TestForm>
    );

    const editable = await screen.findByRole("textbox", { name: "Body" });

    expect(editable).toHaveAttribute("dir", "rtl");
    expect(editable).toHaveAttribute("lang", "ar");
  });
});

import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";

vi.mock("@/lib/upload", () => ({
  uploadTemporaryFile: vi
    .fn()
    .mockRejectedValue(
      new Error(
        "The file field must have one of the following extensions: xlsx, csv."
      )
    ),
}));

const { XFileUploader } = await import("../x-file-uploader");
const { FileType } = await import("../x-file-uploader");

describe("XFileUploader", () => {
  it("shows why an upload was rejected instead of the form's required error", async () => {
    const user = userEvent.setup({ applyAccept: false });

    const { container } = render(
      <XFileUploader
        acceptTypes=".xlsx,.csv"
        error="The file field is required."
        fileType={[FileType.PDF]}
        onChange={() => undefined}
        uploadType="catalog-import"
        value={null}
      />
    );

    await user.upload(
      container.querySelector('input[type="file"]') as HTMLInputElement,
      new File(["a,b"], "notes.txt", { type: "text/plain" })
    );

    await waitFor(() => {
      expect(
        screen.getAllByText(/must have one of the following extensions/u).length
      ).toBeGreaterThan(0);
    });
    expect(screen.queryByText("The file field is required.")).toBeNull();
  });
});

import { act, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { HttpResponse, http } from "msw";
import { describe, expect, it, vi } from "vitest";
import type {
  AsyncLoaderParams,
  AsyncLoadResult,
} from "@/components/x/components/use-async-options";
import type { DropdownOption } from "@/components/x/components/x-dropdown";
import { server } from "@/test/server";
import { XFormDropdown } from "../components/x-form-dropdown";
import { XFormTags } from "../components/x-form-tags";
import { useXField } from "../use-x-field";
import { FormDataProbe, TestForm } from "./test-harness";

const ENDPOINT = "https://api.test/regions";

function regionLoader() {
  return vi.fn(({ query }: AsyncLoaderParams) =>
    Promise.resolve<AsyncLoadResult<DropdownOption>>({
      options: [{ label: `Region ${query || "all"}`, value: query || "all" }],
    })
  );
}

describe("XFormDropdown async binding", () => {
  it("writes the chosen value to the bound field and validates it", async () => {
    const validate = vi.fn();
    server.use(
      http.get(ENDPOINT, () => HttpResponse.json([{ id: 7, name: "Alpha" }]))
    );

    render(
      <TestForm initialData={{ region: null }} validate={validate}>
        <XFormDropdown label="Region" name="region" url={ENDPOINT} />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByRole("combobox"));
    await userEvent.click(await screen.findByText("Alpha"));

    expect(screen.getByTestId("form-data")).toHaveTextContent('{"region":7}');
    expect(validate).toHaveBeenCalledWith("region");
  });

  it("shows the server error for the field alongside the loaded options", () => {
    server.use(
      http.get(ENDPOINT, () => HttpResponse.json([{ id: 7, name: "Alpha" }]))
    );

    render(
      <TestForm
        errors={{ region: "The region field is required." }}
        initialData={{ region: null }}
      >
        <XFormDropdown label="Region" name="region" url={ENDPOINT} />
      </TestForm>
    );

    expect(
      screen.getByText("The region field is required.")
    ).toBeInTheDocument();
    expect(screen.getByRole("combobox")).toHaveAttribute(
      "aria-invalid",
      "true"
    );
  });

  it("keeps a multi select usable when the bound value is not yet an array", async () => {
    server.use(
      http.get(ENDPOINT, () => HttpResponse.json([{ id: 7, name: "Alpha" }]))
    );

    render(
      <TestForm initialData={{ region: null }}>
        <XFormDropdown label="Region" multiple name="region" url={ENDPOINT} />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByRole("combobox"));
    await userEvent.click(await screen.findByText("Alpha"));

    expect(screen.getByTestId("form-data")).toHaveTextContent('{"region":[7]}');
  });

  it("does not reload the open list when another field's value changes", async () => {
    const onLoad = regionLoader();
    let changeOtherField: () => void = () => undefined;

    function NameField() {
      const field = useXField<string>("name");
      changeOtherField = () => act(() => field.setValue("Ada"));

      return null;
    }

    function RegionField() {
      useXField("region");

      return (
        <XFormDropdown
          label="Region"
          name="region"
          onLoad={(params) => onLoad(params)}
        />
      );
    }

    render(
      <TestForm initialData={{ name: "", region: null }}>
        <NameField />
        <RegionField />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByRole("combobox"));
    await waitFor(() => expect(onLoad).toHaveBeenCalledTimes(1));

    changeOtherField();
    changeOtherField();

    await waitFor(() =>
      expect(screen.getByTestId("form-data")).toHaveTextContent('"name":"Ada"')
    );
    expect(screen.getByPlaceholderText("Search…")).toBeInTheDocument();
    expect(onLoad).toHaveBeenCalledTimes(1);
  });
});

describe("XFormTags async binding", () => {
  it("appends a chosen suggestion to the bound array and validates it", async () => {
    const validate = vi.fn();
    server.use(
      http.get(ENDPOINT, () => HttpResponse.json([{ name: "alpha" }]))
    );

    render(
      <TestForm initialData={{ tags: [] }} validate={validate}>
        <XFormTags label="Tags" name="tags" url={ENDPOINT} />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByLabelText("Tags"));
    await userEvent.click(await screen.findByText("alpha"));

    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '{"tags":["alpha"]}'
    );
    expect(validate).toHaveBeenCalledWith("tags");
  });

  it("treats a non-array bound value as no tags rather than crashing", async () => {
    server.use(
      http.get(ENDPOINT, () => HttpResponse.json([{ name: "alpha" }]))
    );

    render(
      <TestForm initialData={{ tags: null }}>
        <XFormTags label="Tags" name="tags" url={ENDPOINT} />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByLabelText("Tags"));
    await userEvent.click(await screen.findByText("alpha"));

    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '{"tags":["alpha"]}'
    );
  });

  it("announces a failed suggestion load without blocking free-form entry", async () => {
    server.use(
      http.get(ENDPOINT, () => new HttpResponse(null, { status: 500 }))
    );

    render(
      <TestForm initialData={{ tags: [] }}>
        <XFormTags label="Tags" name="tags" url={ENDPOINT} />
        <FormDataProbe />
      </TestForm>
    );

    const input = screen.getByLabelText("Tags");
    await userEvent.click(input);
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Could not load suggestions (500)."
    );

    await userEvent.type(input, "manual{Enter}");

    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '{"tags":["manual"]}'
    );
  });
});

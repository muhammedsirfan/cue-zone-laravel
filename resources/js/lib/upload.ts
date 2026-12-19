/**
 * Direct/temporary upload client for `POST /api/upload`.
 *
 * The endpoint lives behind the `web` (session + CSRF) middleware, so the
 * request must carry the `XSRF-TOKEN` cookie as an `X-XSRF-TOKEN` header and be
 * sent with credentials. On success it returns a `file_token` that the owning
 * form submits later; the real file validation (mime/magic-number/size) happens
 * server-side and surfaces here as an `UploadError` (typically HTTP 422).
 */

import { store as uploadStore } from "@/generated/actions/App/Http/Controllers/Api/UploadController";

// Wayfinder, not a hardcoded path: the route is generated from the controller,
// so renaming it here is a type error rather than a 404 at runtime.
const UPLOAD_URL = uploadStore.url();
const XSRF_COOKIE_REGEX = /(?:^|;\s*)XSRF-TOKEN=([^;]+)/u;

export type UploadedFile = {
  file_token: string;
  filename: string;
  url: string;
  /** Stored size in bytes (after any server-side resize/optimize). */
  size: number;
};

export class UploadError extends Error {
  readonly status: number;

  constructor(message: string, status: number, options?: ErrorOptions) {
    super(message, options);
    this.name = "UploadError";
    this.status = status;
  }
}

function readXsrfToken(): string {
  const match = document.cookie.match(XSRF_COOKIE_REGEX);
  return match ? decodeURIComponent(match[1]) : "";
}

/**
 * Upload a single file to the temporary store. `type` selects the server-side
 * validation rule set (e.g. "avatar", "document"). Rejects with an
 * {@link UploadError} on validation/permission/network failure.
 *
 * Uses XMLHttpRequest rather than `fetch` for one reason: only XHR reports
 * upload progress. `fetch` can only say "still going", which is no use for the
 * large files this endpoint accepts.
 */
export function uploadTemporaryFile(
  file: File,
  type: string,
  signal?: AbortSignal,
  onProgress?: (percent: number) => void
): Promise<UploadedFile> {
  const body = new FormData();
  body.append("file", file);
  body.append("type", type);

  return new Promise<UploadedFile>((resolve, reject) => {
    if (signal?.aborted) {
      reject(new DOMException("Upload aborted", "AbortError"));
      return;
    }

    const request = new XMLHttpRequest();
    request.open("POST", UPLOAD_URL);
    request.withCredentials = true;
    request.responseType = "json";
    request.setRequestHeader("Accept", "application/json");
    request.setRequestHeader("X-XSRF-TOKEN", readXsrfToken());

    const abort = () => request.abort();
    signal?.addEventListener("abort", abort, { once: true });

    const settle = (finish: () => void) => {
      signal?.removeEventListener("abort", abort);
      finish();
    };

    if (onProgress) {
      request.upload.addEventListener("progress", (event) => {
        if (event.lengthComputable && event.total > 0) {
          onProgress(Math.round((event.loaded / event.total) * 100));
        }
      });
    }

    request.addEventListener("abort", () => {
      settle(() => reject(new DOMException("Upload aborted", "AbortError")));
    });

    request.addEventListener("error", () => {
      settle(() =>
        reject(
          new UploadError("Network error while uploading. Please try again.", 0)
        )
      );
    });

    request.addEventListener("load", () => {
      settle(() => {
        const data = request.response as Record<string, never> | null;

        if (request.status >= 200 && request.status < 300) {
          resolve(data as unknown as UploadedFile);
          return;
        }

        const errors = data?.errors as
          | Record<string, string[] | undefined>
          | undefined;
        const message =
          errors?.file?.[0] ??
          errors?.type?.[0] ??
          (data?.message as string | undefined) ??
          "The file could not be uploaded.";

        reject(new UploadError(message, request.status));
      });
    });

    request.send(body);
  });
}

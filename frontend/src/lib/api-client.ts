import type { ApiEnvelope, ApiErrorBody } from "@/types/api";

/**
 * The ONLY place that talks to the backend (docs/05-development-guide.md §5.4).
 * Sends the session cookie, adds the CSRF header for state-changing requests,
 * applies a timeout and turns every failure into an ApiError.
 */

const DEFAULT_TIMEOUT_MS = 20_000;
const SAFE_METHODS = new Set(["GET", "HEAD", "OPTIONS"]);

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly code: string,
    public readonly body?: ApiErrorBody,
  ) {
    super(message);
    this.name = "ApiError";
  }
}

type RequestOptions = {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  body?: unknown;
  signal?: AbortSignal;
  timeoutMs?: number;
};

function readCookie(name: string): string | null {
  const match = document.cookie.split("; ").find((c) => c.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

let csrfRequest: Promise<void> | null = null;

/** Ask Laravel for the XSRF-TOKEN cookie once; concurrent callers share the same request. */
async function ensureCsrfCookie(force = false): Promise<void> {
  if (!force && readCookie("XSRF-TOKEN")) return;
  csrfRequest ??= fetch("/sanctum/csrf-cookie", { credentials: "include" })
    .then((res) => {
      if (!res.ok) throw new ApiError("Could not reach the server.", res.status, "CSRF_UNAVAILABLE");
    })
    .finally(() => {
      csrfRequest = null;
    });
  return csrfRequest;
}

async function send(path: string, options: RequestOptions): Promise<Response> {
  const method = options.method ?? "GET";
  const headers: Record<string, string> = { Accept: "application/json" };

  if (!SAFE_METHODS.has(method)) {
    await ensureCsrfCookie();
    const token = readCookie("XSRF-TOKEN");
    if (token) headers["X-XSRF-TOKEN"] = token;
  }
  if (options.body !== undefined) headers["Content-Type"] = "application/json";

  const timeout = AbortSignal.timeout(options.timeoutMs ?? DEFAULT_TIMEOUT_MS);
  const signal = options.signal ? AbortSignal.any([options.signal, timeout]) : timeout;

  try {
    return await fetch(`/api/v1${path}`, {
      method,
      headers,
      credentials: "include",
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
      signal,
    });
  } catch (error) {
    if (error instanceof DOMException && error.name === "TimeoutError") {
      throw new ApiError("The server took too long to answer.", 0, "TIMEOUT");
    }
    if (error instanceof DOMException && error.name === "AbortError") throw error;
    throw new ApiError("Cannot reach the server. Check your connection.", 0, "NETWORK_ERROR");
  }
}

/**
 * Call a backend endpoint under /api/v1 and return its `data` (or undefined for 204).
 *
 * @throws ApiError with the backend error code, or NETWORK_ERROR / TIMEOUT.
 * @throws DOMException AbortError when the caller aborts via `signal`.
 */
export async function api<T>(path: string, options: RequestOptions = {}): Promise<T> {
  let response = await send(path, options);

  // An expired CSRF token: refresh it once and retry.
  if (response.status === 419) {
    await ensureCsrfCookie(true);
    response = await send(path, options);
  }

  if (response.status === 204) return undefined as T;

  const body: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    const error = (body ?? {}) as Partial<ApiErrorBody>;
    throw new ApiError(
      error.message ?? `Request failed (${response.status}).`,
      response.status,
      error.code ?? `HTTP_${response.status}`,
      body as ApiErrorBody,
    );
  }

  return (body as ApiEnvelope<T>).data;
}

/** Message for showing an unknown error to the user. */
export function errorMessage(error: unknown): string {
  return error instanceof Error ? error.message : "Something went wrong.";
}

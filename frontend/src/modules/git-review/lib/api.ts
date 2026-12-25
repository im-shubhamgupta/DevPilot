/**
 * The Git Review module's own backend client (D-017: no imports from DevPilot code).
 * Calls /api/git-review/v1, sends the session cookie, adds the CSRF header for
 * state-changing requests, applies a timeout and turns every failure into a GitReviewApiError.
 */

const BASE = "/api/git-review/v1";
const TIMEOUT_MS = 30_000;

export class GitReviewApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly code: string,
    public readonly errors?: Record<string, string[]>,
  ) {
    super(message);
    this.name = "GitReviewApiError";
  }
}

type Options = { method?: "GET" | "POST" | "DELETE"; body?: unknown; signal?: AbortSignal };

function readCookie(name: string): string | null {
  const match = document.cookie.split("; ").find((c) => c.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

async function ensureCsrfCookie(force = false): Promise<void> {
  if (!force && readCookie("XSRF-TOKEN")) return;
  const res = await fetch("/sanctum/csrf-cookie", { credentials: "include" });
  if (!res.ok) throw new GitReviewApiError("Could not reach the server.", res.status, "CSRF_UNAVAILABLE");
}

async function send(path: string, { method = "GET", body, signal }: Options): Promise<Response> {
  const headers: Record<string, string> = { Accept: "application/json" };
  if (method !== "GET") {
    await ensureCsrfCookie();
    const token = readCookie("XSRF-TOKEN");
    if (token) headers["X-XSRF-TOKEN"] = token;
  }
  if (body !== undefined) headers["Content-Type"] = "application/json";

  const timeout = AbortSignal.timeout(TIMEOUT_MS);
  try {
    return await fetch(`${BASE}${path}`, {
      method,
      headers,
      credentials: "include",
      body: body === undefined ? undefined : JSON.stringify(body),
      signal: signal ? AbortSignal.any([signal, timeout]) : timeout,
    });
  } catch (error) {
    if (error instanceof DOMException && error.name === "TimeoutError") {
      throw new GitReviewApiError("The server took too long to answer.", 0, "TIMEOUT");
    }
    if (error instanceof DOMException && error.name === "AbortError") throw error;
    throw new GitReviewApiError("Cannot reach the server. Check your connection.", 0, "NETWORK_ERROR");
  }
}

/**
 * Call a Git Review endpoint and return the whole JSON body (`{ data, meta? }`), or undefined for 204.
 *
 * @throws GitReviewApiError with the backend error code, or NETWORK_ERROR / TIMEOUT.
 * @throws DOMException AbortError when the caller aborts via `signal`.
 */
export async function gitReviewApi<T>(path: string, options: Options = {}): Promise<T> {
  let response = await send(path, options);
  if (response.status === 419) {
    await ensureCsrfCookie(true);
    response = await send(path, options);
  }
  if (response.status === 204) return undefined as T;

  const json: unknown = await response.json().catch(() => null);
  if (!response.ok) {
    const err = (json ?? {}) as { message?: string; code?: string; errors?: Record<string, string[]> };
    throw new GitReviewApiError(
      err.message ?? `Request failed (${response.status}).`,
      response.status,
      err.code ?? `HTTP_${response.status}`,
      err.errors,
    );
  }
  return json as T;
}

/** Message for showing an unknown error to the user (first validation error when there is one). */
export function messageOf(error: unknown): string {
  if (error instanceof GitReviewApiError && error.errors) {
    const first = Object.values(error.errors)[0]?.[0];
    if (first) return first;
  }
  return error instanceof Error ? error.message : "Something went wrong.";
}

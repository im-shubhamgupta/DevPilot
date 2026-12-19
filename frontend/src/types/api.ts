/** Error body returned by the backend for every failed request (docs/03-architecture.md §3.5). */
export type ApiErrorBody = {
  message: string;
  code: string;
  errors?: Record<string, string[]>;
  [extra: string]: unknown;
};

/** Successful responses wrap their payload in `data`. */
export type ApiEnvelope<T> = { data: T };

/**
 * Error raised for every failed API call. `code` is the backend's stable
 * error code, or one of the client-side codes `network_error` and
 * `invalid_response`.
 */
export class ApiError extends Error {
  constructor(
    public readonly code: string,
    message: string,
    public readonly status: number,
    public readonly correlationId: string | null,
    public readonly details: Record<string, unknown> = {},
  ) {
    super(message)
    this.name = 'ApiError'
  }
}

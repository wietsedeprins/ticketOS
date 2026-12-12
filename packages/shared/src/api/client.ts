import { ApiError } from './errors'
import type { ApiErrorBody, ApiSuccess } from './types'

export interface ApiClientOptions {
  /** Base URL including the version prefix, e.g. `/api/v1`. */
  baseUrl: string
  /** Returns the UI locale, sent as Accept-Language. */
  locale?: () => string
  fetchImpl?: typeof fetch
  generateCorrelationId?: () => string
}

export interface RequestOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'
  body?: unknown
  /** Required by the API for non-idempotent financial mutations. */
  idempotencyKey?: string
  signal?: AbortSignal
}

function isErrorBody(value: unknown): value is ApiErrorBody {
  return typeof value === 'object' && value !== null && 'error' in value
    && typeof (value as ApiErrorBody).error?.code === 'string'
}

function isSuccessBody<T>(value: unknown): value is ApiSuccess<T> {
  return typeof value === 'object' && value !== null && 'data' in value
}

/**
 * Thin typed wrapper around fetch for the TicketOS JSON API. Sends a
 * correlation ID with every request and maps the backend error envelope to
 * ApiError. Uses cookie credentials (same-site); never stores tokens in
 * localStorage (CLAUDE.md §15).
 */
export class ApiClient {
  private readonly fetchImpl: typeof fetch
  private readonly generateCorrelationId: () => string

  constructor(private readonly options: ApiClientOptions) {
    this.fetchImpl = options.fetchImpl ?? ((...args) => globalThis.fetch(...args))
    this.generateCorrelationId = options.generateCorrelationId ?? (() => globalThis.crypto.randomUUID())
  }

  get<T>(path: string, options: Omit<RequestOptions, 'method' | 'body'> = {}): Promise<ApiSuccess<T>> {
    return this.request<T>(path, { ...options, method: 'GET' })
  }

  async request<T>(path: string, options: RequestOptions = {}): Promise<ApiSuccess<T>> {
    const correlationId = this.generateCorrelationId()
    const headers: Record<string, string> = {
      Accept: 'application/json',
      'X-Correlation-ID': correlationId,
    }
    const locale = this.options.locale?.()
    if (locale) headers['Accept-Language'] = locale
    if (options.body !== undefined) headers['Content-Type'] = 'application/json'
    if (options.idempotencyKey) headers['Idempotency-Key'] = options.idempotencyKey

    let response: Response
    try {
      response = await this.fetchImpl(`${this.options.baseUrl}${path}`, {
        method: options.method ?? 'GET',
        headers,
        body: options.body === undefined ? undefined : JSON.stringify(options.body),
        credentials: 'same-origin',
        signal: options.signal,
      })
    } catch {
      throw new ApiError('network_error', 'The server could not be reached.', 0, correlationId)
    }

    const responseCorrelationId = response.headers.get('X-Correlation-ID') ?? correlationId
    let body: unknown = null
    try {
      body = response.status === 204 ? null : await response.json()
    } catch {
      throw new ApiError('invalid_response', 'The server returned an invalid response.', response.status, responseCorrelationId)
    }

    // Readiness returns its normal envelope with 503; treat any data envelope as a response.
    if (isSuccessBody<T>(body) && (response.ok || !isErrorBody(body))) {
      return body
    }

    if (isErrorBody(body)) {
      throw new ApiError(
        body.error.code,
        body.error.message,
        response.status,
        body.error.correlation_id ?? responseCorrelationId,
        body.error.details ?? {},
      )
    }

    throw new ApiError('invalid_response', 'The server returned an invalid response.', response.status, responseCorrelationId)
  }
}

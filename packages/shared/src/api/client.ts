import { ApiError } from './errors'
import type { ApiErrorBody, ApiSuccess } from './types'

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'

export interface ApiClientOptions {
  /** Base URL including the version prefix, e.g. `/api/v1`. */
  baseUrl: string
  /** Returns the UI locale, sent as Accept-Language. */
  locale?: () => string
  fetchImpl?: typeof fetch
  generateCorrelationId?: () => string
  /**
   * Sanctum CSRF handshake for cookie sessions (ADR-0004). When set, the
   * client fetches this URL before the first state-changing request and
   * echoes the XSRF-TOKEN cookie as X-XSRF-TOKEN.
   */
  csrfCookieUrl?: string
  /** Reads a cookie by name; defaults to document.cookie. */
  readCookie?: (name: string) => string | null
  /** Extra headers added to every request (e.g. the support session id). */
  defaultHeaders?: () => Record<string, string>
}

export interface RequestOptions {
  method?: Method
  body?: unknown
  /** Required by the API for non-idempotent financial mutations. */
  idempotencyKey?: string
  headers?: Record<string, string>
  signal?: AbortSignal
}

const XSRF_COOKIE = 'XSRF-TOKEN'
/** Laravel's status for an expired or missing CSRF token. */
const CSRF_MISMATCH = 419

function isErrorBody(value: unknown): value is ApiErrorBody {
  return typeof value === 'object' && value !== null && 'error' in value
    && typeof (value as ApiErrorBody).error?.code === 'string'
}

function isSuccessBody<T>(value: unknown): value is ApiSuccess<T> {
  return typeof value === 'object' && value !== null && 'data' in value
}

function documentCookie(name: string): string | null {
  if (typeof document === 'undefined') return null
  const prefix = `${name}=`
  const match = document.cookie.split('; ').find((part) => part.startsWith(prefix))
  return match ? decodeURIComponent(match.slice(prefix.length)) : null
}

/**
 * Thin typed wrapper around fetch for the TicketOS JSON API. Sends a
 * correlation ID with every request and maps the backend error envelope to
 * ApiError. Authentication uses the HttpOnly Sanctum session cookie; tokens
 * are never stored in localStorage (CLAUDE.md §15).
 */
export class ApiClient {
  private readonly fetchImpl: typeof fetch
  private readonly generateCorrelationId: () => string
  private readonly readCookie: (name: string) => string | null
  private csrfRequest: Promise<void> | null = null

  constructor(private readonly options: ApiClientOptions) {
    this.fetchImpl = options.fetchImpl ?? ((...args) => globalThis.fetch(...args))
    this.generateCorrelationId = options.generateCorrelationId ?? (() => globalThis.crypto.randomUUID())
    this.readCookie = options.readCookie ?? documentCookie
  }

  get<T>(path: string, options: Omit<RequestOptions, 'method' | 'body'> = {}): Promise<ApiSuccess<T>> {
    return this.request<T>(path, { ...options, method: 'GET' })
  }

  post<T>(path: string, body?: unknown, options: Omit<RequestOptions, 'method' | 'body'> = {}): Promise<ApiSuccess<T>> {
    return this.request<T>(path, { ...options, method: 'POST', body })
  }

  put<T>(path: string, body?: unknown, options: Omit<RequestOptions, 'method' | 'body'> = {}): Promise<ApiSuccess<T>> {
    return this.request<T>(path, { ...options, method: 'PUT', body })
  }

  patch<T>(path: string, body?: unknown, options: Omit<RequestOptions, 'method' | 'body'> = {}): Promise<ApiSuccess<T>> {
    return this.request<T>(path, { ...options, method: 'PATCH', body })
  }

  delete<T>(path: string, options: Omit<RequestOptions, 'method' | 'body'> = {}): Promise<ApiSuccess<T>> {
    return this.request<T>(path, { ...options, method: 'DELETE' })
  }

  /** Fetches a fresh CSRF cookie; concurrent callers share one request. */
  refreshCsrfCookie(): Promise<void> {
    const url = this.options.csrfCookieUrl
    if (!url) return Promise.resolve()

    this.csrfRequest ??= this.fetchImpl(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(() => undefined)
      .catch(() => {
        throw new ApiError('network_error', 'The server could not be reached.', 0, null)
      })
      .finally(() => {
        this.csrfRequest = null
      })

    return this.csrfRequest
  }

  async request<T>(path: string, options: RequestOptions = {}): Promise<ApiSuccess<T>> {
    const method = options.method ?? 'GET'
    const mutating = method !== 'GET'

    if (mutating && this.options.csrfCookieUrl && this.readCookie(XSRF_COOKIE) === null) {
      await this.refreshCsrfCookie()
    }

    try {
      return await this.send<T>(path, method, options)
    } catch (error) {
      // A stale session invalidates the CSRF token: refresh once and retry.
      if (mutating && this.options.csrfCookieUrl && error instanceof ApiError && error.status === CSRF_MISMATCH) {
        await this.refreshCsrfCookie()
        return this.send<T>(path, method, options)
      }
      throw error
    }
  }

  private async send<T>(path: string, method: Method, options: RequestOptions): Promise<ApiSuccess<T>> {
    const correlationId = this.generateCorrelationId()
    const headers: Record<string, string> = {
      Accept: 'application/json',
      'X-Correlation-ID': correlationId,
      ...this.options.defaultHeaders?.(),
      ...options.headers,
    }
    const locale = this.options.locale?.()
    if (locale) headers['Accept-Language'] = locale
    if (options.body !== undefined) headers['Content-Type'] = 'application/json'
    if (options.idempotencyKey) headers['Idempotency-Key'] = options.idempotencyKey
    if (method !== 'GET' && this.options.csrfCookieUrl) {
      const xsrf = this.readCookie(XSRF_COOKIE)
      if (xsrf !== null) headers['X-XSRF-TOKEN'] = xsrf
    }

    let response: Response
    try {
      response = await this.fetchImpl(`${this.options.baseUrl}${path}`, {
        method,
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

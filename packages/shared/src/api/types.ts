/**
 * Envelope types mirroring backend/openapi/v1.yaml. The backend is the
 * source of truth; keep these in sync with the OpenAPI contract.
 */
export interface ApiMeta {
  correlation_id: string | null
  [key: string]: unknown
}

export interface ApiSuccess<T> {
  data: T
  meta: ApiMeta
}

export interface ApiErrorBody {
  error: {
    code: string
    message: string
    details: Record<string, unknown>
    correlation_id: string | null
  }
}

export interface HealthStatus {
  status: 'ok'
  service: string
  api_version: string
  time: string
}

export type CheckStatus = 'ok' | 'fail'

export interface ReadinessStatus {
  status: 'ok' | 'degraded' | 'fail'
  checks: Record<string, { status: CheckStatus; critical: boolean; duration_ms: number }>
  time: string
}

import type { ApiClient } from './client'
import type { HealthStatus, ReadinessStatus } from './types'

export async function fetchHealth(client: ApiClient): Promise<HealthStatus> {
  return (await client.get<HealthStatus>('/health')).data
}

export async function fetchReadiness(client: ApiClient): Promise<ReadinessStatus> {
  return (await client.get<ReadinessStatus>('/health/ready')).data
}

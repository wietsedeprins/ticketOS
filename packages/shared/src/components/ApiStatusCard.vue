<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ApiClient } from '../api/client'
import { ApiError } from '../api/errors'
import { fetchHealth } from '../api/health'
import type { HealthStatus } from '../api/types'

const props = defineProps<{ client: ApiClient }>()
const { t } = useI18n()

type State =
  | { kind: 'loading' }
  | { kind: 'ok'; health: HealthStatus }
  | { kind: 'error'; correlationId: string | null; network: boolean }

const state = ref<State>({ kind: 'loading' })

async function load() {
  state.value = { kind: 'loading' }
  try {
    state.value = { kind: 'ok', health: await fetchHealth(props.client) }
  } catch (error) {
    const apiError = error instanceof ApiError ? error : null
    state.value = {
      kind: 'error',
      correlationId: apiError?.correlationId ?? null,
      network: apiError?.code === 'network_error',
    }
  }
}

onMounted(load)
</script>

<template>
  <section
    class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
    aria-live="polite"
  >
    <h2 class="mb-2 font-semibold">
      {{ t('status.title') }}
    </h2>
    <p
      v-if="state.kind === 'loading'"
      data-test="status-loading"
      class="text-slate-500"
    >
      {{ t('common.loading') }}
    </p>
    <div
      v-else-if="state.kind === 'ok'"
      data-test="status-ok"
    >
      <p class="text-green-700">
        {{ t('status.operational') }}
      </p>
      <p class="text-sm text-slate-500">
        {{ t('status.version', { version: state.health.api_version }) }}
      </p>
    </div>
    <div
      v-else
      data-test="status-error"
      role="alert"
    >
      <p class="text-red-700">
        {{ state.network || !state.correlationId ? t('status.unreachable') : t('status.errorWithReference', { id: state.correlationId }) }}
      </p>
      <button
        type="button"
        class="mt-2 rounded bg-brand-600 px-3 py-1 text-sm text-white hover:bg-brand-700"
        @click="load"
      >
        {{ t('common.retry') }}
      </button>
    </div>
  </section>
</template>

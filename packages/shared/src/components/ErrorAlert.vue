<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { ApiError } from '../api/errors'

const props = defineProps<{ error: unknown }>()
const { t } = useI18n()

/** Server messages are already localized (Accept-Language); field errors are listed. */
const message = computed(() => {
  const error = props.error
  if (error instanceof ApiError) {
    if (error.code === 'network_error') return t('status.unreachable')
    return error.message
  }
  return t('errors.unexpected')
})

const fieldErrors = computed(() => {
  const error = props.error
  if (!(error instanceof ApiError)) return []
  const fields = error.details.fields
  if (typeof fields !== 'object' || fields === null) return []
  return Object.values(fields as Record<string, unknown>).flatMap((v) => (Array.isArray(v) ? v.map(String) : []))
})

const reference = computed(() => (props.error instanceof ApiError ? props.error.correlationId : null))
</script>

<template>
  <div
    v-if="error"
    role="alert"
    class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800"
    data-test="error-alert"
  >
    <p>{{ message }}</p>
    <ul
      v-if="fieldErrors.length"
      class="mt-1 list-disc pl-5"
    >
      <li
        v-for="(item, index) in fieldErrors"
        :key="index"
      >
        {{ item }}
      </li>
    </ul>
    <p
      v-if="reference"
      class="mt-1 text-xs text-red-600"
    >
      {{ t('errors.reference', { id: reference }) }}
    </p>
  </div>
</template>

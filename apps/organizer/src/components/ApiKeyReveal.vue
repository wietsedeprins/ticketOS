<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * Shows a freshly created API key exactly once. The key lives only in
 * component memory and is dropped on dismiss; it is never persisted.
 */
defineProps<{ apiKey: string }>()
const emit = defineEmits<{ dismiss: [] }>()
const { t } = useI18n()
const copied = ref(false)

async function copy(value: string): Promise<void> {
  await globalThis.navigator?.clipboard?.writeText(value)
  copied.value = true
}
</script>

<template>
  <div
    role="alert"
    class="space-y-3 rounded-md border border-amber-400 bg-amber-50 p-4"
    data-test="api-key-reveal"
  >
    <h3 class="font-semibold">
      {{ t('apiKeys.createdTitle') }}
    </h3>
    <p class="text-sm">
      {{ t('apiKeys.createdWarning') }}
    </p>
    <div class="flex flex-wrap items-center gap-2">
      <code
        class="rounded bg-white px-2 py-1 text-xs break-all"
        data-test="api-key-value"
      >{{ apiKey }}</code>
      <button
        type="button"
        class="text-sm font-medium text-brand-700 hover:underline"
        @click="copy(apiKey)"
      >
        {{ copied ? t('common.copied') : t('common.copy') }}
      </button>
    </div>
    <button
      type="button"
      class="rounded-md bg-brand-700 px-3 py-1.5 text-sm font-medium text-white"
      data-test="api-key-dismiss"
      @click="emit('dismiss')"
    >
      {{ t('apiKeys.dismiss') }}
    </button>
  </div>
</template>

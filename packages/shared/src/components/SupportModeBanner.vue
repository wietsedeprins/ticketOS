<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { SupportSessionResource } from '../api/types'

/**
 * Mandatory, always-visible indicator while a platform operator acts in an
 * organization through a support session (Sprint 1 support mode).
 */
const props = defineProps<{
  session: SupportSessionResource
  /** Injectable clock for tests. */
  now?: () => number
}>()
const emit = defineEmits<{ end: [id: string]; expired: [id: string] }>()
const { t } = useI18n()

const clock = () => props.now?.() ?? Date.now()
const current = ref(clock())
let timer: ReturnType<typeof setInterval> | undefined

const remainingMinutes = computed(() => Math.max(0, Math.ceil((Date.parse(props.session.attributes.expires_at) - current.value) / 60000)))
const expired = computed(() => props.session.attributes.status !== 'active' || remainingMinutes.value === 0)

onMounted(() => {
  timer = setInterval(() => {
    const wasExpired = expired.value
    current.value = clock()
    if (!wasExpired && expired.value) emit('expired', props.session.id)
  }, 15000)
})
onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
  <div
    role="status"
    aria-live="polite"
    class="border-b-4 px-4 py-2 text-sm"
    :class="expired ? 'border-slate-500 bg-slate-200 text-slate-800' : 'border-amber-600 bg-amber-100 text-amber-950'"
    data-test="support-banner"
  >
    <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-2">
      <p>
        <strong>{{ t('support.banner.title') }}</strong>
        —
        {{ t('support.banner.organization', { name: session.attributes.organization?.name ?? '' }) }}
        ·
        <span data-test="support-level">{{ t(`support.level.${session.attributes.access_level}`) }}</span>
        ·
        <span data-test="support-remaining">{{ expired ? t('support.banner.expired') : t('support.banner.remaining', { minutes: remainingMinutes }) }}</span>
      </p>
      <button
        v-if="!expired"
        type="button"
        class="rounded-md border border-amber-700 px-3 py-1 font-medium hover:bg-amber-200"
        data-test="support-end"
        @click="emit('end', session.id)"
      >
        {{ t('support.end') }}
      </button>
    </div>
    <p class="mx-auto mt-1 max-w-5xl text-xs">
      {{ t('support.banner.reason', { reason: session.attributes.reason }) }}
    </p>
  </div>
</template>

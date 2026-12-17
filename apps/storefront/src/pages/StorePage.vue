<script setup lang="ts">
import { ErrorAlert, type OrganizerStore } from '@ticketos/shared'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { storefrontApi } from '../api'
import { brandingStyle } from '../branding'
import EventCard from '../components/EventCard.vue'

const props = defineProps<{ org: string }>()
const { t } = useI18n()
const store = ref<OrganizerStore | null>(null)
const loading = ref(true)
const error = ref<unknown>(null)
const style = computed(() => brandingStyle(store.value?.organization.branding))

async function load() {
  loading.value = true
  error.value = null
  try {
    store.value = await storefrontApi.store(props.org)
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

watch(() => props.org, load, { immediate: true })
</script>

<template>
  <div
    class="space-y-6"
    :style="style"
    data-test="store"
  >
    <p
      v-if="loading"
      aria-live="polite"
    >
      {{ t('common.loading') }}
    </p>
    <ErrorAlert
      v-else-if="error"
      :error="error"
    />
    <template v-else-if="store">
      <section class="rounded-lg bg-[var(--shop-primary,#4338ca)] p-6 text-white">
        <h1
          class="text-2xl font-bold"
          data-test="store-name"
        >
          {{ store.organization.name }}
        </h1>
        <p
          v-if="store.organization.branding.tagline"
          class="mt-1 opacity-90"
        >
          {{ store.organization.branding.tagline }}
        </p>
      </section>
      <h2 class="text-xl font-semibold">
        {{ t('shop.storeEvents') }}
      </h2>
      <p
        v-if="store.events.length === 0"
        class="text-slate-600"
      >
        {{ t('shop.noEvents') }}
      </p>
      <div
        v-else
        class="grid gap-4 sm:grid-cols-2"
      >
        <EventCard
          v-for="event in store.events"
          :key="event.id"
          :event="event"
          :org="store.organization.slug"
          channel="organizer_store"
        />
      </div>
      <p
        v-if="store.organization.branding.support_email"
        class="text-sm text-slate-600"
      >
        {{ t('shop.contact', { email: store.organization.branding.support_email }) }}
      </p>
    </template>
  </div>
</template>

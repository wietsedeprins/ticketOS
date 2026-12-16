<script setup lang="ts">
import { ErrorAlert, type StorefrontEvent } from '@ticketos/shared'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { storefrontApi } from '../api'
import EventCard from '../components/EventCard.vue'

const { t } = useI18n()
const events = ref<StorefrontEvent[]>([])
const loading = ref(true)
const error = ref<unknown>(null)

async function load() {
  loading.value = true
  error.value = null
  try {
    events.value = (await storefrontApi.marketplace()).events
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="space-y-6">
    <section>
      <h1 class="text-2xl font-bold">
        {{ t('shop.marketplaceTitle') }}
      </h1>
      <p class="text-slate-600">
        {{ t('shop.marketplaceIntro') }}
      </p>
    </section>
    <p
      v-if="loading"
      aria-live="polite"
      data-test="loading"
    >
      {{ t('common.loading') }}
    </p>
    <div v-else-if="error">
      <ErrorAlert :error="error" />
      <button
        type="button"
        class="mt-2 text-sm underline"
        @click="load"
      >
        {{ t('common.retry') }}
      </button>
    </div>
    <p
      v-else-if="events.length === 0"
      data-test="empty"
      class="text-slate-600"
    >
      {{ t('shop.noEvents') }}
    </p>
    <div
      v-else
      class="grid gap-4 sm:grid-cols-2"
    >
      <EventCard
        v-for="event in events"
        :key="event.id"
        :event="event"
        :org="event.attributes.organization?.slug ?? ''"
        channel="marketplace"
      />
    </div>
  </div>
</template>

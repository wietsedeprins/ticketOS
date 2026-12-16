<script setup lang="ts">
import { formatEventTime, type StorefrontChannel, type StorefrontEvent } from '@ticketos/shared'
import { useI18n } from 'vue-i18n'

defineProps<{ event: StorefrontEvent; org: string; channel: StorefrontChannel }>()
const { t, locale } = useI18n()
</script>

<template>
  <article class="flex flex-col justify-between rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
    <div>
      <h2 class="text-lg font-semibold">
        {{ event.attributes.name }}
      </h2>
      <p
        v-if="channel === 'marketplace' && event.attributes.organization"
        class="text-sm text-slate-500"
      >
        {{ t('shop.by', { name: event.attributes.organization.name }) }}
      </p>
      <p class="mt-2 text-sm text-slate-700">
        {{ formatEventTime(event.attributes.starts_at, event.attributes.timezone, locale) }}
        <template v-if="event.attributes.venue">
          · {{ [event.attributes.venue.name, event.attributes.venue.city].filter(Boolean).join(', ') }}
        </template>
      </p>
    </div>
    <RouterLink
      :to="{ name: 'event', params: { org, event: event.attributes.slug }, query: channel === 'marketplace' ? { channel } : {} }"
      class="mt-4 inline-block self-start rounded-md bg-[var(--shop-primary,#4338ca)] px-4 py-2 text-sm font-medium text-white hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-offset-2"
      :data-test="`event-link-${event.attributes.slug}`"
    >
      {{ t('shop.viewEvent') }}
    </RouterLink>
  </article>
</template>

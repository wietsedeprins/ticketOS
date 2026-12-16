<script setup lang="ts">
import { ErrorAlert, formatEventTime, type EventResource } from '@ticketos/shared'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { organizerApi, session } from '../api'

const props = defineProps<{ organizationId: string }>()
const { t, locale } = useI18n()

const events = ref<EventResource[]>([])
const loading = ref(true)
const error = ref<unknown>(null)
const form = ref({ name: '', starts_at: '', ends_at: '', timezone: 'Europe/Brussels', capacity: '' })

// Only decides what is shown; the API authorises every call again.
const canManage = computed(() => session.can(props.organizationId, 'events.manage'))

async function load(): Promise<void> {
  loading.value = true
  try {
    events.value = await organizerApi.events(props.organizationId)
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

async function create(): Promise<void> {
  error.value = null
  try {
    await organizerApi.createEvent(props.organizationId, {
      name: form.value.name,
      // datetime-local values carry no offset: the API reads them in `timezone`.
      starts_at: form.value.starts_at,
      ends_at: form.value.ends_at,
      timezone: form.value.timezone,
      capacity: form.value.capacity === '' ? null : Number(form.value.capacity),
    })
    form.value = { name: '', starts_at: '', ends_at: '', timezone: form.value.timezone, capacity: '' }
    await load()
  } catch (e) {
    error.value = e
  }
}

onMounted(load)
</script>

<template>
  <section class="space-y-6">
    <ErrorAlert :error="error" />
    <p
      v-if="loading"
      class="text-slate-500"
    >
      {{ t('common.loading') }}
    </p>
    <p
      v-else-if="events.length === 0"
      class="text-slate-500"
      data-test="events-empty"
    >
      {{ t('events.empty') }}
    </p>
    <table
      v-else
      class="w-full text-left text-sm"
    >
      <thead class="text-slate-500">
        <tr>
          <th class="py-2">
            {{ t('events.name') }}
          </th>
          <th>{{ t('events.when') }}</th>
          <th>{{ t('events.statusLabel') }}</th>
          <th><span class="sr-only">{{ t('common.actions') }}</span></th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="event in events"
          :key="event.id"
          class="border-t border-slate-200"
          data-test="event-row"
        >
          <td class="py-2 font-medium">
            {{ event.attributes.name }}
          </td>
          <td>{{ formatEventTime(event.attributes.starts_at, event.attributes.timezone, locale) }}</td>
          <td>{{ t(`events.status.${event.attributes.status}`) }}</td>
          <td class="text-right">
            <RouterLink
              :to="{ name: 'event', params: { id: organizationId, eventId: event.id } }"
              class="text-brand-700 underline"
            >
              {{ t('events.open') }}
            </RouterLink>
          </td>
        </tr>
      </tbody>
    </table>

    <form
      v-if="canManage"
      class="grid max-w-xl gap-3 rounded-md border border-slate-200 bg-white p-4"
      data-test="event-form"
      @submit.prevent="create"
    >
      <h2 class="font-semibold">
        {{ t('events.create') }}
      </h2>
      <label class="text-sm font-medium">{{ t('events.name') }}
        <input
          v-model="form.name"
          required
          minlength="2"
          name="name"
          class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
        >
      </label>
      <div class="grid gap-3 sm:grid-cols-2">
        <label class="text-sm font-medium">{{ t('events.startsAt') }}
          <input
            v-model="form.starts_at"
            type="datetime-local"
            required
            name="starts_at"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
          >
        </label>
        <label class="text-sm font-medium">{{ t('events.endsAt') }}
          <input
            v-model="form.ends_at"
            type="datetime-local"
            required
            name="ends_at"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
          >
        </label>
      </div>
      <div class="grid gap-3 sm:grid-cols-2">
        <label class="text-sm font-medium">{{ t('events.timezone') }}
          <input
            v-model="form.timezone"
            required
            name="timezone"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
          >
        </label>
        <label class="text-sm font-medium">{{ t('events.capacity') }}
          <input
            v-model="form.capacity"
            type="number"
            min="1"
            name="capacity"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
          >
        </label>
      </div>
      <button
        type="submit"
        class="justify-self-start rounded-md bg-brand-700 px-4 py-2 font-medium text-white"
      >
        {{ t('common.create') }}
      </button>
    </form>
  </section>
</template>

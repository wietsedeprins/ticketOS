<script setup lang="ts">
import {
  ErrorAlert, formatEventTime, formatMoney, parseMoneyToMinor,
  type EventAvailability, type EventResource, type EventStatus, type TicketCategory,
} from '@ticketos/shared'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { organizerApi, session } from '../api'

const props = defineProps<{ id: string; eventId: string }>()
const { t, locale } = useI18n()

const CATEGORIES: TicketCategory[] = [
  'standard', 'regular', 'early_bird', 'late_bird', 'vip', 'backstage', 'premium', 'group', 'combi',
  'free_registration', 'day', 'weekend', 'season', 'subscription', 'presale', 'membership',
]

const event = ref<EventResource | null>(null)
const availability = ref<EventAvailability | null>(null)
const error = ref<unknown>(null)
const priceError = ref(false)
const form = ref({ code: '', name: '', category: 'regular' as TicketCategory, price: '', capacity: '100', activate: true })

const canManage = computed(() => session.can(props.id, 'events.manage'))

/** Status actions offered per state; the server's state machine has the final word. */
const actions = computed<{ key: string; run: () => Promise<EventResource> }[]>(() => {
  const status = event.value?.attributes.status
  const to = (target: Exclude<EventStatus, 'scheduled' | 'draft'>) => () => organizerApi.setEventStatus(props.id, props.eventId, target)
  const list: { key: string; run: () => Promise<EventResource> }[] = []
  if (status === 'draft' || status === 'scheduled') list.push({ key: 'publish', run: () => organizerApi.publishEvent(props.id, props.eventId) })
  if (status === 'published') list.push({ key: 'pause', run: to('sales_paused') }, { key: 'soldOut', run: to('sold_out') })
  if (status === 'sales_paused' || status === 'sold_out') list.push({ key: 'resume', run: to('published') })
  if (status === 'published' || status === 'sales_paused' || status === 'sold_out') list.push({ key: 'complete', run: to('completed') })
  return list
})
const cancellable = computed(() => {
  const status = event.value?.attributes.status
  return status !== undefined && status !== 'completed' && status !== 'cancelled'
})

async function load(): Promise<void> {
  error.value = null
  try {
    const [loaded, stock] = await Promise.all([
      organizerApi.event(props.id, props.eventId),
      organizerApi.availability(props.id, props.eventId),
    ])
    event.value = loaded
    availability.value = stock
  } catch (e) {
    error.value = e
  }
}

async function run(action: () => Promise<EventResource>): Promise<void> {
  error.value = null
  try {
    event.value = await action()
    availability.value = await organizerApi.availability(props.id, props.eventId)
  } catch (e) {
    error.value = e
  }
}

function cancel(): void {
  if (!globalThis.confirm(t('events.confirmCancel'))) return
  void run(() => organizerApi.setEventStatus(props.id, props.eventId, 'cancelled'))
}

async function addTicketType(): Promise<void> {
  const priceMinor = parseMoneyToMinor(form.value.price)
  priceError.value = priceMinor === null
  if (priceMinor === null) return
  error.value = null
  try {
    await organizerApi.createTicketType(props.id, props.eventId, {
      code: form.value.code,
      name: form.value.name,
      category: form.value.category,
      price_minor: priceMinor,
      capacity: Number(form.value.capacity),
      status: form.value.activate ? 'active' : 'draft',
    })
    form.value = { code: '', name: '', category: 'regular', price: '', capacity: '100', activate: true }
    availability.value = await organizerApi.availability(props.id, props.eventId)
  } catch (e) {
    error.value = e
  }
}

watch(() => [props.id, props.eventId], load, { immediate: true })
</script>

<template>
  <div class="space-y-6">
    <RouterLink
      :to="{ name: 'organization', params: { id } }"
      class="text-sm text-brand-700 underline"
    >
      {{ t('events.back') }}
    </RouterLink>
    <ErrorAlert :error="error" />

    <template v-if="event">
      <header class="space-y-1">
        <h1 class="text-2xl font-bold">
          {{ event.attributes.name }}
        </h1>
        <p class="text-sm text-slate-600">
          {{ formatEventTime(event.attributes.starts_at, event.attributes.timezone, locale) }}
          – {{ formatEventTime(event.attributes.ends_at, event.attributes.timezone, locale) }}
          ({{ event.attributes.timezone }})
          <template v-if="event.attributes.venue">
            · {{ event.attributes.venue.name }}
          </template>
        </p>
        <p
          class="text-sm"
          data-test="event-status"
        >
          {{ t('events.statusLabel') }}: <strong>{{ t(`events.status.${event.attributes.status}`) }}</strong>
        </p>
      </header>

      <div
        v-if="canManage"
        class="flex flex-wrap gap-2"
      >
        <button
          v-for="action in actions"
          :key="action.key"
          type="button"
          class="rounded-md bg-brand-700 px-3 py-2 text-sm font-medium text-white"
          :data-test="`event-action-${action.key}`"
          @click="run(action.run)"
        >
          {{ t(`events.actions.${action.key}`) }}
        </button>
        <button
          v-if="cancellable"
          type="button"
          class="rounded-md border border-red-300 px-3 py-2 text-sm font-medium text-red-700"
          data-test="event-action-cancel"
          @click="cancel"
        >
          {{ t('events.actions.cancel') }}
        </button>
      </div>

      <section class="space-y-3">
        <div class="flex items-center justify-between">
          <h2 class="text-lg font-semibold">
            {{ t('events.ticketTypes') }}
          </h2>
          <button
            type="button"
            class="text-sm text-brand-700 underline"
            @click="load"
          >
            {{ t('events.refresh') }}
          </button>
        </div>
        <p class="text-xs text-slate-500">
          {{ t('events.sharedStock') }}
        </p>
        <p
          v-if="availability && availability.ticket_types.length === 0"
          class="text-slate-500"
        >
          {{ t('events.noTicketTypes') }}
        </p>
        <div
          v-else-if="availability"
          class="overflow-x-auto"
        >
          <table class="w-full text-left text-sm">
            <thead class="text-slate-500">
              <tr>
                <th class="py-2">
                  {{ t('events.name') }}
                </th>
                <th>{{ t('events.price') }}</th>
                <th class="text-right">
                  {{ t('events.total') }}
                </th>
                <th class="text-right">
                  {{ t('events.reserved') }}
                </th>
                <th class="text-right">
                  {{ t('events.sold') }}
                </th>
                <th class="text-right">
                  {{ t('events.available') }}
                </th>
                <th class="pl-4">
                  {{ t('events.statusLabel') }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in availability.ticket_types"
                :key="row.ticket_type_id"
                class="border-t border-slate-200"
                data-test="ticket-type-row"
              >
                <td class="py-2">
                  <span class="font-medium">{{ row.name }}</span>
                  <code class="ml-2 text-xs text-slate-500">{{ row.code }}</code>
                </td>
                <td>{{ formatMoney(row.current_price_minor, row.currency, locale) }}</td>
                <td class="text-right tabular-nums">
                  {{ row.total }}
                </td>
                <td class="text-right tabular-nums">
                  {{ row.reserved }}
                </td>
                <td class="text-right tabular-nums">
                  {{ row.sold }}
                </td>
                <td
                  class="text-right font-medium tabular-nums"
                  data-test="ticket-type-available"
                >
                  {{ row.available }}
                </td>
                <td class="pl-4">
                  {{ t(`events.ticketStatus.${row.status}`) }}
                  <span class="text-xs text-slate-500">· {{ row.on_sale ? t('events.onSale') : t('events.notOnSale') }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <form
        v-if="canManage"
        class="grid max-w-xl gap-3 rounded-md border border-slate-200 bg-white p-4"
        data-test="ticket-type-form"
        @submit.prevent="addTicketType"
      >
        <h2 class="font-semibold">
          {{ t('events.addTicketType') }}
        </h2>
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="text-sm font-medium">{{ t('events.code') }}
            <input
              v-model="form.code"
              required
              pattern="[A-Za-z0-9_\-]{1,40}"
              name="code"
              class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
            >
          </label>
          <label class="text-sm font-medium">{{ t('events.name') }}
            <input
              v-model="form.name"
              required
              name="ticket-name"
              class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
            >
          </label>
          <label class="text-sm font-medium">{{ t('events.category') }}
            <select
              v-model="form.category"
              name="category"
              class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
            >
              <option
                v-for="category in CATEGORIES"
                :key="category"
                :value="category"
              >
                {{ t(`events.categories.${category}`) }}
              </option>
            </select>
          </label>
          <label class="text-sm font-medium">{{ t('events.price') }}
            <input
              v-model="form.price"
              required
              inputmode="decimal"
              name="price"
              :aria-invalid="priceError"
              :placeholder="t('events.priceHint')"
              class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
            >
            <span
              v-if="priceError"
              class="text-xs text-red-700"
              role="alert"
            >{{ t('events.invalidPrice') }}</span>
          </label>
          <label class="text-sm font-medium">{{ t('events.quantity') }}
            <input
              v-model="form.capacity"
              type="number"
              min="0"
              required
              name="capacity"
              class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
            >
          </label>
          <label class="flex items-center gap-2 self-end text-sm">
            <input
              v-model="form.activate"
              type="checkbox"
              name="activate"
            >
            {{ t('events.activateNow') }}
          </label>
        </div>
        <button
          type="submit"
          class="justify-self-start rounded-md bg-brand-700 px-4 py-2 font-medium text-white"
        >
          {{ t('common.create') }}
        </button>
      </form>
    </template>
    <p
      v-else-if="!error"
      class="text-slate-500"
    >
      {{ t('common.loading') }}
    </p>
  </div>
</template>

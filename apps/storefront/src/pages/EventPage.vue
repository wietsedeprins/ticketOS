<script setup lang="ts">
import { ApiError, ErrorAlert, formatEventTime, formatMoney, type StorefrontChannel, type StorefrontEventDetail, type StorefrontTicketType } from '@ticketos/shared'
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { storefrontApi } from '../api'
import { saveOrderToken } from '../orderTokens'

const props = defineProps<{ org: string; event: string }>()
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()

const channel = computed<StorefrontChannel>(() => (route.query.channel === 'marketplace' ? 'marketplace' : 'organizer_store'))
const detail = ref<StorefrontEventDetail | null>(null)
const loading = ref(true)
const loadError = ref<unknown>(null)
const submitError = ref<unknown>(null)
const submitting = ref(false)
const selectionError = ref(false)
const quantities = reactive<Record<string, number>>({})
const form = reactive({ email: '', first_name: '', last_name: '', promotion_code: '', terms: false, opt_in: false })
/** One key per checkout attempt; reused only to retry the same attempt after a network error. */
let idempotencyKey: string | null = null

const eventAttrs = computed(() => detail.value?.event.attributes ?? null)
const selected = computed(() => Object.entries(quantities).filter(([, qty]) => qty > 0).map(([id, quantity]) => ({ ticket_type_id: id, quantity })))
const allFree = computed(() => selected.value.length > 0 && selected.value.every(({ ticket_type_id }) => detail.value?.ticket_types.find((tt) => tt.id === ticket_type_id)?.price_minor === 0))

function maxFor(type: StorefrontTicketType): number {
  const eventMax = eventAttrs.value?.max_tickets_per_order ?? 10
  return Math.min(type.max_per_order ?? eventMax, eventMax, 20)
}

function options(type: StorefrontTicketType): number[] {
  const values = [0]
  for (let n = Math.max(1, type.min_per_order); n <= maxFor(type); n++) values.push(n)
  return values
}

async function load() {
  loading.value = true
  loadError.value = null
  try {
    detail.value = await storefrontApi.event(props.org, props.event, channel.value)
    for (const type of detail.value.ticket_types) quantities[type.id] = 0
  } catch (e) {
    loadError.value = e
  } finally {
    loading.value = false
  }
}

watch(() => [props.org, props.event, channel.value], load, { immediate: true })
watch([quantities, form], () => {
  idempotencyKey = null
}, { deep: true })

async function submit() {
  selectionError.value = selected.value.length === 0
  if (selectionError.value || !detail.value) return
  submitting.value = true
  submitError.value = null
  idempotencyKey ??= crypto.randomUUID()
  try {
    const result = await storefrontApi.checkout({
      organization: props.org,
      event_id: detail.value.event.id,
      channel: channel.value,
      items: selected.value,
      promotion_code: form.promotion_code.trim() || null,
      buyer: { email: form.email.trim(), first_name: form.first_name.trim(), last_name: form.last_name.trim() },
      locale: locale.value,
      organizer_marketing_opt_in: form.opt_in,
      terms_accepted: form.terms,
    }, idempotencyKey)
    saveOrderToken(result.order.id, result.access_token)
    const checkoutUrl = result.order.attributes.payment?.checkout_url
    if (checkoutUrl && result.order.attributes.status === 'pending_payment') {
      window.location.assign(checkoutUrl)
      return
    }
    await router.push({ name: 'order', params: { order: result.order.id } })
  } catch (e) {
    submitError.value = e
    // A definitive answer from the server ends this attempt; a network error may be retried with the same key.
    if (!(e instanceof ApiError) || e.code !== 'network_error') idempotencyKey = null
  } finally {
    submitting.value = false
  }
}

function availabilityLabel(type: StorefrontTicketType): string | null {
  if (!type.on_sale) return t('shop.notOnSale')
  if (type.availability === 'sold_out') return t('shop.soldOut')
  if (type.availability === 'limited') return t('shop.limited')
  return null
}
</script>

<template>
  <div class="space-y-6">
    <p
      v-if="loading"
      aria-live="polite"
    >
      {{ t('common.loading') }}
    </p>
    <ErrorAlert
      v-else-if="loadError"
      :error="loadError"
    />
    <template v-else-if="detail && eventAttrs">
      <section>
        <h1
          class="text-2xl font-bold"
          data-test="event-name"
        >
          {{ eventAttrs.name }}
        </h1>
        <dl class="mt-2 grid gap-1 text-sm text-slate-700 sm:grid-cols-[auto_1fr] sm:gap-x-4">
          <dt class="font-medium">
            {{ t('shop.when') }}
          </dt>
          <dd>{{ formatEventTime(eventAttrs.starts_at, eventAttrs.timezone, locale) }} – {{ formatEventTime(eventAttrs.ends_at, eventAttrs.timezone, locale) }}</dd>
          <template v-if="eventAttrs.venue">
            <dt class="font-medium">
              {{ t('shop.where') }}
            </dt>
            <dd>{{ [eventAttrs.venue.name, eventAttrs.venue.city].filter(Boolean).join(', ') }}</dd>
          </template>
        </dl>
        <p
          v-if="eventAttrs.description"
          class="mt-3 whitespace-pre-line text-slate-700"
        >
          {{ eventAttrs.description }}
        </p>
      </section>

      <form
        class="space-y-6"
        novalidate
        data-test="checkout-form"
        @submit.prevent="submit"
      >
        <fieldset class="rounded-lg border border-slate-200 bg-white p-4">
          <legend class="px-1 text-lg font-semibold">
            {{ t('shop.tickets') }}
          </legend>
          <ul class="divide-y divide-slate-100">
            <li
              v-for="type in detail.ticket_types"
              :key="type.id"
              class="flex flex-wrap items-center justify-between gap-3 py-3"
            >
              <div>
                <p class="font-medium">
                  {{ type.name }}
                </p>
                <p
                  v-if="type.description"
                  class="text-sm text-slate-600"
                >
                  {{ type.description }}
                </p>
                <p class="text-sm">
                  <span data-test="price">{{ type.price_minor === 0 ? t('shop.free') : formatMoney(type.price_minor, type.currency, locale) }}</span>
                  <span
                    v-if="availabilityLabel(type)"
                    class="ml-2 text-amber-700"
                  >{{ availabilityLabel(type) }}</span>
                </p>
              </div>
              <select
                v-model.number="quantities[type.id]"
                :aria-label="t('shop.quantity', { name: type.name })"
                :disabled="!type.on_sale || type.availability === 'sold_out'"
                class="rounded-md border border-slate-300 px-3 py-2"
                :data-test="`qty-${type.id}`"
              >
                <option
                  v-for="n in options(type)"
                  :key="n"
                  :value="n"
                >
                  {{ n }}
                </option>
              </select>
            </li>
          </ul>
          <p
            v-if="eventAttrs.max_tickets_per_order"
            class="mt-2 text-xs text-slate-500"
          >
            {{ t('shop.maxPerOrder', { max: eventAttrs.max_tickets_per_order }) }}
          </p>
          <label class="mt-4 block text-sm">
            {{ t('shop.promotionCode') }}
            <input
              v-model="form.promotion_code"
              type="text"
              maxlength="40"
              autocomplete="off"
              class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 sm:w-64"
            >
          </label>
        </fieldset>

        <fieldset class="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
          <legend class="px-1 text-lg font-semibold">
            {{ t('shop.yourDetails') }}
          </legend>
          <label class="block text-sm">
            {{ t('shop.email') }}
            <input
              v-model="form.email"
              type="email"
              required
              autocomplete="email"
              class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2"
              data-test="email"
            >
          </label>
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="block text-sm">
              {{ t('shop.firstName') }}
              <input
                v-model="form.first_name"
                type="text"
                required
                autocomplete="given-name"
                class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2"
                data-test="first-name"
              >
            </label>
            <label class="block text-sm">
              {{ t('shop.lastName') }}
              <input
                v-model="form.last_name"
                type="text"
                required
                autocomplete="family-name"
                class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2"
                data-test="last-name"
              >
            </label>
          </div>
          <details
            v-if="eventAttrs.terms"
            class="text-sm"
          >
            <summary class="cursor-pointer underline">
              {{ t('shop.organizerTerms') }}
            </summary>
            <p class="mt-2 whitespace-pre-line text-slate-700">
              {{ eventAttrs.terms }}
            </p>
          </details>
          <label class="flex items-start gap-2 text-sm">
            <input
              v-model="form.terms"
              type="checkbox"
              required
              class="mt-1"
              data-test="terms"
            >
            <span>{{ t('shop.terms') }}</span>
          </label>
          <!-- Never pre-ticked; consent for this organizer only (CLAUDE.md §9). -->
          <label class="flex items-start gap-2 text-sm">
            <input
              v-model="form.opt_in"
              type="checkbox"
              class="mt-1"
              data-test="opt-in"
            >
            <span>{{ t('shop.marketingOptIn') }}</span>
          </label>
        </fieldset>

        <p
          v-if="selectionError"
          role="alert"
          class="text-sm text-red-700"
          data-test="selection-error"
        >
          {{ t('shop.selectTickets') }}
        </p>
        <ErrorAlert :error="submitError" />
        <p class="text-sm text-slate-600">
          {{ t('shop.pricesNote') }}
        </p>
        <button
          type="submit"
          :disabled="submitting"
          class="rounded-md bg-[var(--shop-primary,#4338ca)] px-5 py-2.5 font-medium text-white hover:opacity-90 disabled:opacity-50"
          data-test="submit"
        >
          {{ submitting ? t('shop.processing') : allFree ? t('shop.checkoutFree') : t('shop.checkout') }}
        </button>
      </form>
    </template>
  </div>
</template>

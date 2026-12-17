<script setup lang="ts">
import { ApiError, ErrorAlert, formatEventTime, formatMoney, type PaymentStatus, type StorefrontOrder } from '@ticketos/shared'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { storefrontApi } from '../api'
import { orderToken } from '../orderTokens'

const props = defineProps<{ order: string }>()
const { t, locale } = useI18n()

/** Fast polling right after the PSP return, then slower. The server decides the status. */
const FAST_POLL_MS = 3_000
const SLOW_POLL_MS = 15_000
const FAST_POLLS = 40

const current = ref<StorefrontOrder | null>(null)
const loading = ref(true)
const error = ref<unknown>(null)
const notFound = ref(false)
const paying = ref(false)
let polls = 0
let timer: ReturnType<typeof setTimeout> | null = null

const attrs = computed(() => current.value?.attributes ?? null)
const FAILED: PaymentStatus[] = ['failed', 'canceled', 'expired', 'creation_failed']
const canRetryPayment = computed(() => attrs.value?.status === 'pending_payment'
  && (attrs.value.payment === null || FAILED.includes(attrs.value.payment.status)))
const openCheckoutUrl = computed(() => (attrs.value?.status === 'pending_payment' ? attrs.value.payment?.checkout_url ?? null : null))
const money = (minor: number) => formatMoney(minor, attrs.value?.currency ?? 'EUR', locale.value)

function stop() {
  if (timer) clearTimeout(timer)
  timer = null
}

function schedule() {
  stop()
  if (attrs.value?.status !== 'pending_payment') return
  timer = setTimeout(() => void load(), polls++ < FAST_POLLS ? FAST_POLL_MS : SLOW_POLL_MS)
}

async function load() {
  const token = orderToken(props.order)
  if (!token) {
    notFound.value = true
    loading.value = false
    return
  }
  try {
    current.value = await storefrontApi.order(props.order, token)
    error.value = null
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound.value = true
    else error.value = e
  } finally {
    loading.value = false
  }
  if (!notFound.value) schedule()
}

async function payAgain() {
  const token = orderToken(props.order)
  if (!token) return
  paying.value = true
  error.value = null
  try {
    const updated = await storefrontApi.pay(props.order, token)
    const url = updated.attributes.payment?.checkout_url
    if (url) {
      window.location.assign(url)
      return
    }
    current.value = updated
    schedule()
  } catch (e) {
    error.value = e
  } finally {
    paying.value = false
  }
}

watch(() => props.order, () => {
  polls = 0
  loading.value = true
  notFound.value = false
  void load()
}, { immediate: true })
onBeforeUnmount(stop)
</script>

<template>
  <div class="space-y-6">
    <p
      v-if="loading"
      aria-live="polite"
    >
      {{ t('common.loading') }}
    </p>
    <p
      v-else-if="notFound"
      role="alert"
      class="rounded-md border border-amber-200 bg-amber-50 p-3 text-amber-900"
      data-test="order-not-found"
    >
      {{ t('shop.orderNotFound') }}
    </p>
    <template v-else-if="attrs">
      <section>
        <h1 class="text-2xl font-bold">
          {{ t('shop.orderTitle', { number: attrs.order_number }) }}
        </h1>
        <p class="text-slate-700">
          {{ attrs.event.name }} · {{ formatEventTime(attrs.event.starts_at, attrs.event.timezone, locale) }}
        </p>
        <p
          class="mt-3 text-lg font-semibold"
          aria-live="polite"
          :data-test="`status-${attrs.status}`"
        >
          {{ t(`shop.status.${attrs.status}`) }}
        </p>
        <p
          v-if="attrs.status === 'pending_payment'"
          class="text-sm text-slate-600"
        >
          {{ t('shop.waitingInfo') }}
        </p>
      </section>

      <div
        v-if="attrs.status === 'pending_payment'"
        class="space-y-2"
      >
        <p
          v-if="canRetryPayment"
          class="text-red-700"
          data-test="payment-failed"
        >
          {{ t('shop.paymentFailed') }}
        </p>
        <button
          v-if="canRetryPayment"
          type="button"
          :disabled="paying"
          class="rounded-md bg-[var(--shop-primary,#4338ca)] px-4 py-2 text-white disabled:opacity-50"
          data-test="pay-again"
          @click="payAgain"
        >
          {{ t('shop.payAgain') }}
        </button>
        <a
          v-else-if="openCheckoutUrl"
          :href="openCheckoutUrl"
          class="inline-block rounded-md bg-[var(--shop-primary,#4338ca)] px-4 py-2 text-white"
          data-test="pay-now"
        >{{ t('shop.payNow') }}</a>
      </div>
      <ErrorAlert :error="error" />

      <section class="rounded-lg border border-slate-200 bg-white p-4">
        <table class="w-full text-sm">
          <tbody>
            <tr
              v-for="(item, index) in attrs.items"
              :key="index"
            >
              <td class="py-1">
                {{ item.quantity }} × {{ item.description }}
              </td>
              <td class="py-1 text-right">
                {{ money(item.unit_price_minor * item.quantity) }}
              </td>
            </tr>
            <tr
              v-if="attrs.discount_minor > 0"
              class="text-green-700"
            >
              <td>{{ t('shop.discount') }}</td>
              <td class="text-right">
                − {{ money(attrs.discount_minor) }}
              </td>
            </tr>
            <tr v-if="attrs.service_fee_minor > 0">
              <td>{{ t('shop.serviceFee') }}</td>
              <td class="text-right">
                {{ money(attrs.service_fee_minor) }}
              </td>
            </tr>
            <tr class="border-t border-slate-200 font-semibold">
              <td class="pt-2">
                {{ t('shop.total') }}
              </td>
              <td
                class="pt-2 text-right"
                data-test="total"
              >
                {{ money(attrs.total_minor) }}
              </td>
            </tr>
            <tr class="text-slate-500">
              <td>{{ t('shop.taxIncluded') }}</td>
              <td class="text-right">
                {{ money(attrs.tax_minor) }}
              </td>
            </tr>
            <tr v-if="attrs.refunded_minor > 0">
              <td>{{ t('shop.refunded') }}</td>
              <td class="text-right">
                {{ money(attrs.refunded_minor) }}
              </td>
            </tr>
          </tbody>
        </table>
      </section>

      <section
        v-if="attrs.tickets.length"
        class="space-y-3"
        data-test="tickets"
      >
        <h2 class="text-xl font-semibold">
          {{ t('shop.yourTickets') }}
        </h2>
        <p
          v-if="attrs.status === 'paid'"
          class="text-sm text-slate-600"
        >
          {{ t('shop.emailSent') }}
        </p>
        <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
          <li
            v-for="ticket in attrs.tickets"
            :key="ticket.id"
            class="flex justify-between p-3 text-sm"
          >
            <span><span class="font-mono">{{ ticket.ticket_number }}</span> · {{ ticket.ticket_type }}</span>
            <span>{{ t(`shop.ticketStatus.${ticket.status}`) }}</span>
          </li>
        </ul>
        <a
          v-if="attrs.tickets_pdf_url"
          :href="attrs.tickets_pdf_url"
          class="inline-block rounded-md bg-[var(--shop-primary,#4338ca)] px-4 py-2 text-white"
          data-test="pdf"
        >{{ t('shop.downloadPdf') }}</a>
        <p class="text-xs text-slate-500">
          {{ t('shop.qrHint') }}
        </p>
      </section>

      <RouterLink
        :to="{ name: 'marketplace' }"
        class="text-sm underline"
      >
        {{ t('shop.backToMarketplace') }}
      </RouterLink>
    </template>
  </div>
</template>

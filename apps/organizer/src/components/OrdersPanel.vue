<script setup lang="ts">
import { ErrorAlert, formatMoney, parseMoneyToMinor, type OrderDetail, type OrderResource, type OrderStatus } from '@ticketos/shared'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { ordersApi, session } from '../api'

const props = defineProps<{ organizationId: string }>()
const { t, locale } = useI18n()

const STATUSES: OrderStatus[] = ['pending_payment', 'paid', 'partially_refunded', 'refunded', 'expired', 'cancelled']
const status = ref<OrderStatus | ''>('')
const orders = ref<OrderResource[]>([])
const selected = ref<OrderDetail | null>(null)
const loading = ref(true)
const busy = ref(false)
const error = ref<unknown>(null)
const notice = ref<string | null>(null)
const partialAmount = ref('')
const reason = ref('')
const amountError = ref(false)

// The UI hides what the server would refuse anyway; the API stays authoritative.
const canRefund = computed(() => session.can(props.organizationId, 'finance.manage'))
const canManage = computed(() => session.can(props.organizationId, 'orders.manage'))
const attrs = computed(() => selected.value?.attributes ?? null)
const refundable = computed(() => attrs.value !== null && ['paid', 'partially_refunded'].includes(attrs.value.status))
const remaining = computed(() => (attrs.value ? attrs.value.total_minor - attrs.value.refunded_minor : 0))
const cancellable = computed(() => attrs.value !== null && (attrs.value.status === 'pending_payment' || (refundable.value && canRefund.value)))
const money = (minor: number, currency = attrs.value?.currency ?? 'EUR') => formatMoney(minor, currency, locale.value)

async function load() {
  loading.value = true
  error.value = null
  try {
    orders.value = await ordersApi.list(props.organizationId, status.value || undefined)
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

async function open(orderId: string, keepNotice = false) {
  error.value = null
  if (!keepNotice) notice.value = null
  try {
    selected.value = await ordersApi.show(props.organizationId, orderId)
  } catch (e) {
    error.value = e
  }
}

async function run(action: () => Promise<unknown>, message: string | null = null) {
  if (!selected.value) return
  busy.value = true
  error.value = null
  notice.value = null
  try {
    await action()
    await open(selected.value.id, true)
    await load()
    notice.value = message
  } catch (e) {
    error.value = e
  } finally {
    busy.value = false
  }
}

function refund(partial: boolean) {
  if (!selected.value) return
  let amount: number | null = null
  amountError.value = false
  if (partial) {
    amount = parseMoneyToMinor(partialAmount.value)
    if (amount === null || amount <= 0) {
      amountError.value = true
      return
    }
  }
  if (!window.confirm(t('orders.refundConfirm', { amount: money(amount ?? remaining.value) }))) return
  const id = selected.value.id
  // A new key per confirmed request; a retry of the same click would reuse it.
  const key = crypto.randomUUID()
  void run(() => ordersApi.refund(props.organizationId, id, amount, reason.value.trim() || null, key), t('orders.refundRequested'))
}

function cancel() {
  if (!selected.value || !window.confirm(t('orders.cancelConfirm'))) return
  const id = selected.value.id
  void run(() => ordersApi.cancel(props.organizationId, id))
}

watch([() => props.organizationId, status], load, { immediate: true })
</script>

<template>
  <section class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <h2 class="text-xl font-semibold">
        {{ t('orders.title') }}
      </h2>
      <label class="text-sm">
        {{ t('orders.filterStatus') }}
        <select
          v-model="status"
          class="ml-2 rounded-md border border-slate-300 px-2 py-1"
          data-test="status-filter"
        >
          <option value="">{{ t('orders.all') }}</option>
          <option
            v-for="s in STATUSES"
            :key="s"
            :value="s"
          >
            {{ t(`orders.statuses.${s}`) }}
          </option>
        </select>
      </label>
    </div>
    <ErrorAlert :error="error" />
    <p
      v-if="notice"
      role="status"
      class="rounded-md border border-green-200 bg-green-50 p-3 text-sm text-green-800"
      data-test="notice"
    >
      {{ notice }}
    </p>
    <p v-if="loading">
      {{ t('common.loading') }}
    </p>
    <p
      v-else-if="orders.length === 0"
      class="text-slate-600"
      data-test="orders-empty"
    >
      {{ t('orders.empty') }}
    </p>
    <div
      v-else
      class="overflow-x-auto"
    >
      <table class="w-full text-left text-sm">
        <thead class="text-slate-500">
          <tr>
            <th class="py-2">
              {{ t('orders.number') }}
            </th>
            <th>{{ t('orders.customer') }}</th>
            <th>{{ t('orders.event') }}</th>
            <th>{{ t('orders.status') }}</th>
            <th class="text-right">
              {{ t('orders.total') }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="o in orders"
            :key="o.id"
            class="border-t border-slate-100"
            data-test="order-row"
          >
            <td class="py-2">
              <button
                type="button"
                class="font-mono text-brand-700 underline"
                @click="open(o.id)"
              >
                {{ o.attributes.order_number }}
              </button>
            </td>
            <td>{{ o.attributes.customer.first_name }} {{ o.attributes.customer.last_name }}</td>
            <td>{{ o.attributes.event_name }}</td>
            <td>{{ t(`orders.statuses.${o.attributes.status}`) }}</td>
            <td class="text-right">
              {{ money(o.attributes.total_minor, o.attributes.currency) }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <article
      v-if="selected && attrs"
      class="space-y-4 rounded-lg border border-slate-200 bg-white p-4"
      data-test="order-detail"
    >
      <header>
        <h3 class="text-lg font-semibold">
          {{ t('orders.detail') }} {{ attrs.order_number }}
        </h3>
        <p class="text-sm text-slate-600">
          {{ attrs.customer.email }} · {{ t(`orders.statuses.${attrs.status}`) }} · {{ money(attrs.total_minor) }}
          <template v-if="attrs.refunded_minor > 0">
            ({{ t('shop.refunded') }} {{ money(attrs.refunded_minor) }})
          </template>
        </p>
      </header>

      <div>
        <h4 class="font-medium">
          {{ t('orders.lines') }}
        </h4>
        <ul class="text-sm">
          <li
            v-for="(item, index) in attrs.items"
            :key="index"
          >
            {{ item.quantity }} × {{ item.description }} — {{ money(item.line_total_minor) }}
          </li>
        </ul>
      </div>
      <div>
        <h4 class="font-medium">
          {{ t('orders.payments') }}
        </h4>
        <ul class="text-sm">
          <li
            v-for="p in attrs.payments"
            :key="p.id"
          >
            #{{ p.attempt }} · {{ p.provider }} ({{ p.settlement_model }}) · {{ p.status }} · {{ money(p.amount_minor) }}
          </li>
        </ul>
      </div>
      <div v-if="attrs.refunds.length">
        <h4 class="font-medium">
          {{ t('orders.refunds') }}
        </h4>
        <ul class="text-sm">
          <li
            v-for="r in attrs.refunds"
            :key="r.id"
            data-test="refund-row"
          >
            {{ r.kind }} · {{ r.status }} · {{ money(r.amount_minor) }}
            <button
              v-if="r.status === 'failed' && canRefund"
              type="button"
              class="ml-2 underline"
              :disabled="busy"
              @click="run(() => ordersApi.retryRefund(organizationId, r.id))"
            >
              {{ t('orders.retryRefund') }}
            </button>
          </li>
        </ul>
      </div>
      <div v-if="attrs.tickets.length">
        <h4 class="font-medium">
          {{ t('orders.tickets') }}
        </h4>
        <ul class="text-sm">
          <li
            v-for="ticket in attrs.tickets"
            :key="ticket.id"
          >
            <span class="font-mono">{{ ticket.ticket_number }}</span> · {{ ticket.ticket_type }} · {{ t(`shop.ticketStatus.${ticket.status}`) }}
          </li>
        </ul>
      </div>

      <div
        v-if="refundable && canRefund"
        class="space-y-2 border-t border-slate-100 pt-3"
        data-test="refund-actions"
      >
        <label class="block text-sm">
          {{ t('orders.refundReason') }}
          <input
            v-model="reason"
            type="text"
            maxlength="200"
            class="mt-1 block w-full rounded-md border border-slate-300 px-2 py-1"
          >
        </label>
        <button
          type="button"
          :disabled="busy"
          class="rounded-md bg-brand-700 px-3 py-1.5 text-sm text-white disabled:opacity-50"
          data-test="refund-full"
          @click="refund(false)"
        >
          {{ t('orders.refundFull') }} ({{ money(remaining) }})
        </button>
        <div class="flex flex-wrap items-end gap-2">
          <label class="text-sm">
            {{ t('orders.refundAmount') }}
            <input
              v-model="partialAmount"
              type="text"
              inputmode="decimal"
              class="mt-1 block w-32 rounded-md border border-slate-300 px-2 py-1"
              data-test="refund-amount"
            >
          </label>
          <button
            type="button"
            :disabled="busy"
            class="rounded-md border border-slate-300 px-3 py-1.5 text-sm"
            data-test="refund-partial"
            @click="refund(true)"
          >
            {{ t('orders.refundPartial') }}
          </button>
        </div>
        <p
          v-if="amountError"
          role="alert"
          class="text-sm text-red-700"
        >
          {{ t('orders.invalidAmount') }}
        </p>
      </div>
      <div
        v-if="canManage"
        class="flex flex-wrap gap-2 border-t border-slate-100 pt-3"
      >
        <button
          v-if="attrs.tickets.some((tk) => tk.status === 'active')"
          type="button"
          :disabled="busy"
          class="rounded-md border border-slate-300 px-3 py-1.5 text-sm"
          @click="run(() => ordersApi.resend(organizationId, selected!.id), t('orders.resent'))"
        >
          {{ t('orders.resend') }}
        </button>
        <button
          v-if="cancellable"
          type="button"
          :disabled="busy"
          class="rounded-md border border-red-300 px-3 py-1.5 text-sm text-red-700"
          data-test="cancel-order"
          @click="cancel"
        >
          {{ t('orders.cancel') }}
        </button>
      </div>
    </article>
  </section>
</template>

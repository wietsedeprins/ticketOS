<script setup lang="ts">
import { ErrorAlert, type OrganizationResource } from '@ticketos/shared'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { organizerApi, session } from '../api'
import ApiKeysPanel from '../components/ApiKeysPanel.vue'
import EventsPanel from '../components/EventsPanel.vue'
import InvitationsPanel from '../components/InvitationsPanel.vue'
import MembersPanel from '../components/MembersPanel.vue'
import OrdersPanel from '../components/OrdersPanel.vue'

const props = defineProps<{ id: string }>()
const { t } = useI18n()

const organization = ref<OrganizationResource | null>(null)
const error = ref<unknown>(null)

// Tabs only reflect the permissions the server reported; every call is
// authorised again server-side.
const tabs = computed(() => [
  { key: 'events', permission: 'events.view' },
  { key: 'orders', permission: 'orders.view' },
  { key: 'members', permission: 'members.view' },
  { key: 'invitations', permission: 'members.view' },
  { key: 'apiKeys', permission: 'api_credentials.view' },
].filter((tab) => session.can(props.id, tab.permission)))
const active = ref<string>('events')

watch(() => props.id, async (id) => {
  organization.value = null
  error.value = null
  try {
    organization.value = await organizerApi.organization(id)
    active.value = tabs.value[0]?.key ?? ''
  } catch (e) {
    error.value = e
  }
}, { immediate: true })
</script>

<template>
  <div class="space-y-6">
    <ErrorAlert :error="error" />
    <template v-if="organization">
      <header>
        <h1 class="text-2xl font-bold">
          {{ organization.attributes.name }}
        </h1>
        <p class="text-sm text-slate-500">
          {{ t('org.statusLabel') }}: {{ t(`org.status.${organization.attributes.status}`) }}
        </p>
        <p
          v-if="organization.attributes.security.require_mfa"
          class="text-sm text-slate-500"
        >
          {{ t('org.mfaRequired') }}
        </p>
      </header>
      <nav
        v-if="tabs.length"
        class="flex gap-2 border-b border-slate-200"
        role="tablist"
      >
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          role="tab"
          :aria-selected="active === tab.key"
          class="-mb-px border-b-2 px-3 py-2 text-sm font-medium"
          :class="active === tab.key ? 'border-brand-700 text-brand-700' : 'border-transparent text-slate-600'"
          :data-test="`tab-${tab.key}`"
          @click="active = tab.key"
        >
          {{ t(`org.tabs.${tab.key}`) }}
        </button>
      </nav>
      <EventsPanel
        v-if="active === 'events'"
        :organization-id="id"
      />
      <OrdersPanel
        v-else-if="active === 'orders'"
        :organization-id="id"
      />
      <MembersPanel
        v-else-if="active === 'members'"
        :organization-id="id"
      />
      <InvitationsPanel
        v-else-if="active === 'invitations'"
        :organization-id="id"
      />
      <ApiKeysPanel
        v-else-if="active === 'apiKeys'"
        :organization-id="id"
      />
    </template>
    <p
      v-else-if="!error"
      class="text-slate-500"
    >
      {{ t('common.loading') }}
    </p>
  </div>
</template>

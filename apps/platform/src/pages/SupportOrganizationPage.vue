<script setup lang="ts">
import { ErrorAlert, type MembershipResource, type OrganizationResource } from '@ticketos/shared'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { platformApi, refreshSupportSessions, supportSessions } from '../api'

const props = defineProps<{ sessionId: string }>()
const { t } = useI18n()

const organization = ref<OrganizationResource | null>(null)
const members = ref<MembershipResource[]>([])
const error = ref<unknown>(null)
const current = computed(() => supportSessions.value.find((s) => s.id === props.sessionId) ?? null)

async function load(): Promise<void> {
  error.value = null
  if (current.value === null) await refreshSupportSessions()
  const orgId = current.value?.attributes.organization?.id
  if (!orgId) {
    organization.value = null
    return
  }
  const scoped = platformApi.supportScoped(props.sessionId, orgId)
  try {
    organization.value = await scoped.organization()
    members.value = await scoped.members()
  } catch (e) {
    // e.g. 403 support_session_expired: the banner disappears on refresh.
    error.value = e
    await refreshSupportSessions().catch(() => null)
  }
}

watch(() => props.sessionId, load, { immediate: true })
</script>

<template>
  <div class="space-y-6">
    <h1 class="text-2xl font-bold">
      {{ t('support.viewTitle') }}
    </h1>
    <p class="text-sm text-slate-600">
      {{ t('support.auditNotice') }}
    </p>
    <ErrorAlert :error="error" />
    <template v-if="organization">
      <section class="rounded-md border border-slate-200 bg-white p-4">
        <h2 class="text-lg font-semibold">
          {{ organization.attributes.name }}
        </h2>
        <p class="text-sm text-slate-500">
          {{ t('org.statusLabel') }}: {{ t(`org.status.${organization.attributes.status}`) }}
        </p>
      </section>
      <section class="space-y-2">
        <h2 class="font-semibold">
          {{ t('org.tabs.members') }}
        </h2>
        <ul class="divide-y divide-slate-200 rounded-md border border-slate-200 bg-white text-sm">
          <li
            v-for="m in members"
            :key="m.id"
            class="px-4 py-2"
            data-test="support-member"
          >
            {{ m.attributes.user?.name }} · {{ t(`members.kinds.${m.attributes.kind}`) }} · {{ t(`members.status.${m.attributes.status}`) }}
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>

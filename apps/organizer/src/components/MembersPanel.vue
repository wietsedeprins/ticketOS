<script setup lang="ts">
import { ErrorAlert, type MembershipResource } from '@ticketos/shared'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { organizerApi, session } from '../api'

const props = defineProps<{ organizationId: string }>()
const { t } = useI18n()

const members = ref<MembershipResource[]>([])
const loading = ref(true)
const error = ref<unknown>(null)
const canManage = () => session.can(props.organizationId, 'members.manage')
const ownMembershipId = () => session.membership(props.organizationId)?.id

async function load(): Promise<void> {
  loading.value = true
  try {
    members.value = await organizerApi.members(props.organizationId)
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

async function run(action: () => Promise<unknown>): Promise<void> {
  error.value = null
  try {
    await action()
    await load()
  } catch (e) {
    error.value = e
  }
}

function revoke(member: MembershipResource): void {
  if (!globalThis.confirm(t('members.confirmRevoke'))) return
  void run(() => organizerApi.revokeMember(props.organizationId, member.id))
}

onMounted(load)
</script>

<template>
  <section class="space-y-3">
    <ErrorAlert :error="error" />
    <p v-if="loading">
      {{ t('common.loading') }}
    </p>
    <p
      v-else-if="members.length === 0"
      class="text-slate-600"
    >
      {{ t('members.empty') }}
    </p>
    <div
      v-else
      class="overflow-x-auto"
    >
      <table class="w-full border-collapse bg-white text-left text-sm">
        <thead class="border-b border-slate-200 text-slate-600">
          <tr>
            <th class="px-3 py-2">
              {{ t('members.name') }}
            </th>
            <th class="px-3 py-2">
              {{ t('members.kind') }}
            </th>
            <th class="px-3 py-2">
              {{ t('members.roles') }}
            </th>
            <th class="px-3 py-2">
              {{ t('members.statusLabel') }}
            </th>
            <th
              v-if="canManage()"
              class="px-3 py-2"
            >
              {{ t('common.actions') }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="member in members"
            :key="member.id"
            class="border-b border-slate-100"
            data-test="member-row"
          >
            <td class="px-3 py-2">
              <p class="font-medium">
                {{ member.attributes.user?.name }}
              </p>
              <p class="text-xs text-slate-500">
                {{ member.attributes.user?.email }}
              </p>
            </td>
            <td class="px-3 py-2">
              {{ t(`members.kinds.${member.attributes.kind}`) }}
            </td>
            <td class="px-3 py-2">
              {{ member.attributes.roles?.map((r) => r.name).join(', ') || t('common.none') }}
            </td>
            <td class="px-3 py-2">
              {{ t(`members.status.${member.attributes.status}`) }}
            </td>
            <td
              v-if="canManage()"
              class="space-x-2 px-3 py-2 whitespace-nowrap"
            >
              <template v-if="member.id !== ownMembershipId() && member.attributes.status !== 'revoked'">
                <button
                  v-if="member.attributes.status === 'active'"
                  type="button"
                  class="text-brand-700 hover:underline"
                  @click="run(() => organizerApi.setMemberStatus(organizationId, member.id, 'suspended'))"
                >
                  {{ t('members.suspend') }}
                </button>
                <button
                  v-else
                  type="button"
                  class="text-brand-700 hover:underline"
                  @click="run(() => organizerApi.setMemberStatus(organizationId, member.id, 'active'))"
                >
                  {{ t('members.reactivate') }}
                </button>
                <button
                  type="button"
                  class="text-red-700 hover:underline"
                  @click="revoke(member)"
                >
                  {{ t('members.revoke') }}
                </button>
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

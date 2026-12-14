<script setup lang="ts">
import { ErrorAlert, type InvitationResource, type MembershipKind, type RoleResource } from '@ticketos/shared'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { organizerApi, session } from '../api'

const props = defineProps<{ organizationId: string }>()
const { t } = useI18n()

const invitations = ref<InvitationResource[]>([])
const roles = ref<RoleResource[]>([])
const loading = ref(true)
const error = ref<unknown>(null)
const sent = ref(false)
const form = ref<{ email: string; kind: MembershipKind; role_ids: string[] }>({ email: '', kind: 'staff', role_ids: [] })
const kinds: MembershipKind[] = ['staff', 'partner', 'external_seller']

const canInvite = computed(() => session.can(props.organizationId, 'members.invite'))
const canManage = computed(() => session.can(props.organizationId, 'members.manage'))

async function load(): Promise<void> {
  loading.value = true
  try {
    invitations.value = await organizerApi.invitations(props.organizationId)
    if (canInvite.value && session.can(props.organizationId, 'roles.view')) {
      roles.value = await organizerApi.roles(props.organizationId)
    }
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

async function invite(): Promise<void> {
  error.value = null
  sent.value = false
  try {
    await organizerApi.invite(props.organizationId, form.value)
    form.value = { email: '', kind: form.value.kind, role_ids: [] }
    sent.value = true
    await load()
  } catch (e) {
    error.value = e
  }
}

async function revoke(invitation: InvitationResource): Promise<void> {
  error.value = null
  try {
    await organizerApi.revokeInvitation(props.organizationId, invitation.id)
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
    <form
      v-if="canInvite"
      class="grid max-w-xl gap-3 rounded-md border border-slate-200 bg-white p-4"
      novalidate
      @submit.prevent="invite"
    >
      <h2 class="font-semibold">
        {{ t('invitations.invite') }}
      </h2>
      <p
        v-if="sent"
        role="status"
        class="text-sm text-green-800"
      >
        {{ t('invitations.sent') }}
      </p>
      <label class="text-sm font-medium">{{ t('invitations.email') }}
        <input
          v-model="form.email"
          type="email"
          required
          class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
        >
      </label>
      <label class="text-sm font-medium">{{ t('invitations.kind') }}
        <select
          v-model="form.kind"
          class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
        >
          <option
            v-for="kind in kinds"
            :key="kind"
            :value="kind"
          >
            {{ t(`members.kinds.${kind}`) }}
          </option>
        </select>
      </label>
      <fieldset class="text-sm">
        <legend class="font-medium">
          {{ t('invitations.roles') }}
        </legend>
        <label
          v-for="role in roles"
          :key="role.id"
          class="mt-1 flex items-center gap-2"
        >
          <input
            v-model="form.role_ids"
            type="checkbox"
            :value="role.id"
          >
          {{ role.attributes.name }}
        </label>
      </fieldset>
      <button
        type="submit"
        class="justify-self-start rounded-md bg-brand-700 px-4 py-2 font-medium text-white"
      >
        {{ t('invitations.send') }}
      </button>
    </form>

    <p v-if="loading">
      {{ t('common.loading') }}
    </p>
    <p
      v-else-if="invitations.length === 0"
      class="text-slate-600"
    >
      {{ t('invitations.empty') }}
    </p>
    <ul
      v-else
      class="divide-y divide-slate-200 rounded-md border border-slate-200 bg-white text-sm"
    >
      <li
        v-for="invitation in invitations"
        :key="invitation.id"
        class="flex flex-wrap items-center justify-between gap-2 px-4 py-3"
      >
        <div>
          <p class="font-medium">
            {{ invitation.attributes.email }}
          </p>
          <p class="text-xs text-slate-500">
            {{ t(`members.kinds.${invitation.attributes.kind}`) }} ·
            {{ t(`invitations.status.${invitation.attributes.status}`) }} ·
            {{ t('invitations.expires') }} {{ new Date(invitation.attributes.expires_at).toLocaleDateString() }}
          </p>
        </div>
        <button
          v-if="canManage && invitation.attributes.status === 'pending'"
          type="button"
          class="text-red-700 hover:underline"
          @click="revoke(invitation)"
        >
          {{ t('invitations.revoke') }}
        </button>
      </li>
    </ul>
  </section>
</template>

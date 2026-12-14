<script setup lang="ts">
import { ErrorAlert, type ApiCredentialResource } from '@ticketos/shared'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { organizerApi, session } from '../api'
import ApiKeyReveal from './ApiKeyReveal.vue'

const props = defineProps<{ organizationId: string }>()
const { t } = useI18n()

const credentials = ref<ApiCredentialResource[]>([])
const scopes = ref<string[]>([])
const loading = ref(true)
const error = ref<unknown>(null)
const revealed = ref<string | null>(null)
const form = ref<{ name: string; scopes: string[] }>({ name: '', scopes: [] })

const canManage = computed(() => session.can(props.organizationId, 'api_credentials.manage'))

async function load(): Promise<void> {
  loading.value = true
  try {
    credentials.value = await organizerApi.apiCredentials(props.organizationId)
    if (canManage.value && scopes.value.length === 0) {
      scopes.value = (await organizerApi.permissionCatalog()).api_scopes
    }
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

async function withKey(action: () => Promise<ApiCredentialResource>): Promise<void> {
  error.value = null
  try {
    const created = await action()
    revealed.value = created.attributes.key ?? null
    await load()
  } catch (e) {
    error.value = e
  }
}

function create(): void {
  void withKey(async () => {
    const created = await organizerApi.createApiCredential(props.organizationId, form.value)
    form.value = { name: '', scopes: [] }
    return created
  })
}

async function revoke(credential: ApiCredentialResource): Promise<void> {
  if (!globalThis.confirm(t('apiKeys.confirmRevoke'))) return
  error.value = null
  try {
    await organizerApi.revokeApiCredential(props.organizationId, credential.id)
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
    <ApiKeyReveal
      v-if="revealed"
      :api-key="revealed"
      @dismiss="revealed = null"
    />
    <form
      v-if="canManage"
      class="grid max-w-xl gap-3 rounded-md border border-slate-200 bg-white p-4"
      novalidate
      @submit.prevent="create"
    >
      <h2 class="font-semibold">
        {{ t('apiKeys.create') }}
      </h2>
      <label class="text-sm font-medium">{{ t('apiKeys.name') }}
        <input
          v-model="form.name"
          required
          class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
        >
      </label>
      <fieldset class="grid grid-cols-2 gap-1 text-sm">
        <legend class="col-span-2 font-medium">
          {{ t('apiKeys.scopes') }}
        </legend>
        <label
          v-for="scope in scopes"
          :key="scope"
          class="flex items-center gap-2"
        >
          <input
            v-model="form.scopes"
            type="checkbox"
            :value="scope"
          >
          <code>{{ scope }}</code>
        </label>
      </fieldset>
      <button
        type="submit"
        class="justify-self-start rounded-md bg-brand-700 px-4 py-2 font-medium text-white"
      >
        {{ t('common.create') }}
      </button>
    </form>

    <p v-if="loading">
      {{ t('common.loading') }}
    </p>
    <p
      v-else-if="credentials.length === 0"
      class="text-slate-600"
    >
      {{ t('apiKeys.empty') }}
    </p>
    <ul
      v-else
      class="divide-y divide-slate-200 rounded-md border border-slate-200 bg-white text-sm"
    >
      <li
        v-for="credential in credentials"
        :key="credential.id"
        class="flex flex-wrap items-center justify-between gap-2 px-4 py-3"
        data-test="api-key-row"
      >
        <div>
          <p class="font-medium">
            {{ credential.attributes.name }}
            <code class="ml-1 text-xs text-slate-500">{{ credential.attributes.key_prefix }}…</code>
          </p>
          <p class="text-xs text-slate-500">
            {{ t(`apiKeys.status.${credential.attributes.status}`) }} ·
            {{ credential.attributes.scopes.join(', ') }} ·
            {{ t('apiKeys.lastUsed') }}: {{ credential.attributes.last_used_at ? new Date(credential.attributes.last_used_at).toLocaleString() : t('apiKeys.never') }}
          </p>
        </div>
        <div
          v-if="canManage && credential.attributes.status === 'active'"
          class="space-x-3"
        >
          <button
            type="button"
            class="text-brand-700 hover:underline"
            @click="withKey(() => organizerApi.rotateApiCredential(organizationId, credential.id))"
          >
            {{ t('apiKeys.rotate') }}
          </button>
          <button
            type="button"
            class="text-red-700 hover:underline"
            @click="revoke(credential)"
          >
            {{ t('apiKeys.revoke') }}
          </button>
        </div>
      </li>
    </ul>
  </section>
</template>

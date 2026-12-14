<script setup lang="ts">
import { ErrorAlert } from '@ticketos/shared'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { authApi, organizerApi, session } from '../api'

const { t, locale } = useI18n()

const memberships = computed(() => session.me.value?.memberships ?? [])
const verified = computed(() => session.me.value?.user.attributes.email_verified ?? false)

const form = ref({ name: '', slug: '', country_code: 'BE' })
const busy = ref(false)
const error = ref<unknown>(null)
const created = ref(false)
const verificationSent = ref(false)

async function create(): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await organizerApi.createOrganization({ ...form.value, country_code: form.value.country_code.toUpperCase(), default_locale: locale.value })
    form.value = { name: '', slug: '', country_code: form.value.country_code }
    created.value = true
    await session.load(true)
  } catch (e) {
    error.value = e
  } finally {
    busy.value = false
  }
}

async function resend(): Promise<void> {
  try {
    await authApi.resendVerification()
    verificationSent.value = true
  } catch (e) {
    error.value = e
  }
}
</script>

<template>
  <div class="space-y-8">
    <div
      v-if="!verified"
      role="status"
      class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm"
      data-test="verify-notice"
    >
      <span>{{ verificationSent ? t('auth.verificationSent') : t('auth.verifyNotice') }}</span>
      <button
        v-if="!verificationSent"
        type="button"
        class="font-medium text-brand-700 hover:underline"
        @click="resend"
      >
        {{ t('auth.resendVerification') }}
      </button>
    </div>

    <section class="space-y-3">
      <h1 class="text-2xl font-bold">
        {{ t('org.title') }}
      </h1>
      <p
        v-if="memberships.length === 0"
        class="text-slate-600"
        data-test="org-empty"
      >
        {{ t('org.empty') }}
      </p>
      <ul
        v-else
        class="divide-y divide-slate-200 rounded-md border border-slate-200 bg-white"
      >
        <li
          v-for="m in memberships"
          :key="m.id"
          class="flex items-center justify-between gap-4 px-4 py-3"
          data-test="org-item"
        >
          <div>
            <p class="font-medium">
              {{ m.organization.name }}
            </p>
            <p class="text-xs text-slate-500">
              {{ t(`org.status.${m.organization.status}`) }} · {{ t(`members.kinds.${m.kind}`) }}
            </p>
          </div>
          <RouterLink
            :to="{ name: 'organization', params: { id: m.organization.id } }"
            class="text-sm font-medium text-brand-700 hover:underline"
          >
            {{ t('org.open') }}
          </RouterLink>
        </li>
      </ul>
    </section>

    <section
      v-if="verified"
      class="max-w-md space-y-3"
    >
      <h2 class="text-lg font-semibold">
        {{ t('org.createTitle') }}
      </h2>
      <p
        v-if="created"
        role="status"
        class="rounded-md bg-green-50 p-3 text-sm text-green-800"
      >
        {{ t('org.created') }}
      </p>
      <form
        class="space-y-3"
        novalidate
        @submit.prevent="create"
      >
        <ErrorAlert :error="error" />
        <label class="block text-sm font-medium">{{ t('org.name') }}
          <input
            v-model="form.name"
            required
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
          >
        </label>
        <label class="block text-sm font-medium">{{ t('org.slug') }}
          <input
            v-model="form.slug"
            required
            pattern="[a-z0-9]+(-[a-z0-9]+)*"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
          >
          <span class="text-xs font-normal text-slate-500">{{ t('org.slugHint') }}</span>
        </label>
        <label class="block text-sm font-medium">{{ t('org.country') }}
          <input
            v-model="form.country_code"
            required
            maxlength="2"
            class="mt-1 w-24 rounded-md border border-slate-300 px-3 py-2 uppercase"
          >
        </label>
        <button
          type="submit"
          class="rounded-md bg-brand-700 px-4 py-2 font-medium text-white disabled:opacity-50"
          :disabled="busy"
        >
          {{ t('common.create') }}
        </button>
      </form>
    </section>
  </div>
</template>

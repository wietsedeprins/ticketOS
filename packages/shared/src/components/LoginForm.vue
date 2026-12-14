<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ApiError } from '../api/errors'
import type { LoginPayload } from '../api/types'
import ErrorAlert from './ErrorAlert.vue'

const props = defineProps<{
  /** Performs the login; rejects with ApiError on failure. */
  submit: (payload: LoginPayload) => Promise<unknown>
}>()
const emit = defineEmits<{ success: [] }>()
const { t } = useI18n()

const email = ref('')
const password = ref('')
const mfaCode = ref('')
// The server decides when a second factor is required (401 mfa_required).
const needsMfa = ref(false)
const busy = ref(false)
const error = ref<unknown>(null)

async function onSubmit(): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await props.submit({
      email: email.value,
      password: password.value,
      ...(needsMfa.value ? { mfa_code: mfaCode.value } : {}),
    })
    password.value = ''
    mfaCode.value = ''
    emit('success')
  } catch (e) {
    if (e instanceof ApiError && e.code === 'mfa_required') {
      needsMfa.value = true
    } else {
      error.value = e
    }
    if (e instanceof ApiError && e.code === 'invalid_mfa_code') mfaCode.value = ''
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <form
    class="space-y-4"
    novalidate
    data-test="login-form"
    @submit.prevent="onSubmit"
  >
    <ErrorAlert :error="error" />
    <div v-if="!needsMfa">
      <label
        for="login-email"
        class="block text-sm font-medium"
      >{{ t('auth.email') }}</label>
      <input
        id="login-email"
        v-model="email"
        type="email"
        autocomplete="username"
        required
        class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
      >
    </div>
    <div v-if="!needsMfa">
      <label
        for="login-password"
        class="block text-sm font-medium"
      >{{ t('auth.password') }}</label>
      <input
        id="login-password"
        v-model="password"
        type="password"
        autocomplete="current-password"
        required
        class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
      >
    </div>
    <div v-else>
      <p
        class="mb-2 text-sm text-slate-600"
        data-test="mfa-hint"
      >
        {{ t('auth.mfaHint') }}
      </p>
      <label
        for="login-mfa"
        class="block text-sm font-medium"
      >{{ t('auth.mfaCode') }}</label>
      <input
        id="login-mfa"
        v-model="mfaCode"
        inputmode="numeric"
        autocomplete="one-time-code"
        required
        class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 tracking-widest"
        data-test="mfa-input"
      >
    </div>
    <button
      type="submit"
      class="w-full rounded-md bg-brand-700 px-4 py-2 font-medium text-white disabled:opacity-50"
      :disabled="busy"
    >
      {{ busy ? t('common.loading') : (needsMfa ? t('auth.verify') : t('auth.login')) }}
    </button>
  </form>
</template>

<script setup lang="ts">
import { ErrorAlert } from '@ticketos/shared'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { authApi } from '../api'

const { t } = useI18n()
const route = useRoute()

// The reset link carries only the token; the user types their address.
const token = typeof route.query.token === 'string' ? route.query.token : ''
const form = ref({ email: '', password: '', password_confirmation: '' })
const done = ref(false)
const busy = ref(false)
const error = ref<unknown>(null)

async function submit(): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await authApi.resetPassword({ token, ...form.value })
    done.value = true
  } catch (e) {
    error.value = e
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section class="mx-auto max-w-sm space-y-6">
    <h1 class="text-2xl font-bold">
      {{ t('auth.resetTitle') }}
    </h1>
    <p
      v-if="done"
      role="status"
      class="rounded-md bg-green-50 p-3 text-sm text-green-800"
    >
      {{ t('auth.resetDone') }}
    </p>
    <form
      v-else
      class="space-y-4"
      novalidate
      @submit.prevent="submit"
    >
      <ErrorAlert :error="error" />
      <label class="block text-sm font-medium">{{ t('auth.email') }}
        <input
          v-model="form.email"
          type="email"
          autocomplete="email"
          required
          class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
        >
      </label>
      <label class="block text-sm font-medium">{{ t('auth.password') }}
        <input
          v-model="form.password"
          type="password"
          autocomplete="new-password"
          minlength="12"
          required
          class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
        >
        <span class="text-xs font-normal text-slate-500">{{ t('auth.passwordHint') }}</span>
      </label>
      <label class="block text-sm font-medium">{{ t('auth.passwordConfirm') }}
        <input
          v-model="form.password_confirmation"
          type="password"
          autocomplete="new-password"
          required
          class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
        >
      </label>
      <button
        type="submit"
        class="w-full rounded-md bg-brand-700 px-4 py-2 font-medium text-white disabled:opacity-50"
        :disabled="busy || !token"
      >
        {{ t('auth.resetSubmit') }}
      </button>
    </form>
    <RouterLink
      :to="{ name: 'login' }"
      class="text-sm text-brand-700 hover:underline"
    >
      {{ t('auth.backToLogin') }}
    </RouterLink>
  </section>
</template>

<script setup lang="ts">
import { ErrorAlert } from '@ticketos/shared'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { authApi, session } from '../api'
import { safeRedirect } from '../router'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()

const form = ref({ name: '', email: '', password: '', password_confirmation: '' })
const busy = ref(false)
const error = ref<unknown>(null)

async function submit(): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await authApi.register({ ...form.value, locale: locale.value })
    // Registration signs the user in; the verification notice is shown on the next page.
    await session.load(true)
    await router.push(safeRedirect(route.query.redirect))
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
      {{ t('auth.registerTitle') }}
    </h1>
    <form
      class="space-y-4"
      novalidate
      @submit.prevent="submit"
    >
      <ErrorAlert :error="error" />
      <label class="block text-sm font-medium">{{ t('auth.name') }}
        <input
          v-model="form.name"
          autocomplete="name"
          required
          class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
        >
      </label>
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
        :disabled="busy"
      >
        {{ t('auth.register') }}
      </button>
    </form>
    <p class="text-sm">
      {{ t('auth.haveAccount') }}
      <RouterLink
        :to="{ name: 'login', query: route.query }"
        class="text-brand-700 hover:underline"
      >
        {{ t('auth.login') }}
      </RouterLink>
    </p>
  </section>
</template>

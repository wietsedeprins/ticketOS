<script setup lang="ts">
import { LoginForm } from '@ticketos/shared'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { session } from '../api'
import { safeRedirect } from '../router'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

async function done(): Promise<void> {
  await router.push(safeRedirect(route.query.redirect))
}
</script>

<template>
  <section class="mx-auto max-w-sm space-y-6">
    <h1 class="text-2xl font-bold">
      {{ t('auth.loginTitle') }}
    </h1>
    <LoginForm
      :submit="session.login"
      @success="done"
    />
    <div class="space-y-1 text-sm">
      <p>
        <RouterLink
          :to="{ name: 'forgot-password' }"
          class="text-brand-700 hover:underline"
        >
          {{ t('auth.forgotPassword') }}
        </RouterLink>
      </p>
      <p>
        {{ t('auth.noAccount') }}
        <RouterLink
          :to="{ name: 'register', query: route.query }"
          class="text-brand-700 hover:underline"
        >
          {{ t('auth.register') }}
        </RouterLink>
      </p>
    </div>
  </section>
</template>

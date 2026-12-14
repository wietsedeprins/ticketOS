<script setup lang="ts">
import { AppShell } from '@ticketos/shared'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { session } from './api'

const { t } = useI18n()
const router = useRouter()

async function logout(): Promise<void> {
  await session.logout()
  await router.push({ name: 'login' })
}
</script>

<template>
  <AppShell :title="t('app.organizer')">
    <template #actions>
      <template v-if="session.me.value">
        <RouterLink
          :to="{ name: 'organizations' }"
          class="text-sm text-slate-700 hover:underline"
        >
          {{ t('nav.organizations') }}
        </RouterLink>
        <span class="hidden text-sm text-slate-500 sm:inline">{{ t('auth.signedInAs', { name: session.me.value.user.attributes.name }) }}</span>
        <button
          type="button"
          class="text-sm font-medium text-brand-700 hover:underline"
          data-test="logout"
          @click="logout"
        >
          {{ t('auth.logout') }}
        </button>
      </template>
    </template>
    <RouterView />
  </AppShell>
</template>

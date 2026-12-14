<script setup lang="ts">
import { AppShell, SupportModeBanner } from '@ticketos/shared'
import { watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { endSupportSession, refreshSupportSessions, session, supportSessions } from './api'

const { t } = useI18n()
const router = useRouter()

// Load active support sessions whenever the signed-in user changes, so the
// banner is visible on every page while a session is running.
watch(() => session.me.value?.user.id, (id) => {
  if (id) void refreshSupportSessions().catch(() => null)
  else supportSessions.value = []
}, { immediate: true })

async function logout(): Promise<void> {
  await session.logout()
  supportSessions.value = []
  await router.push({ name: 'login' })
}
</script>

<template>
  <AppShell :title="t('app.platform')">
    <template #banner>
      <SupportModeBanner
        v-for="s in supportSessions"
        :key="s.id"
        :session="s"
        @end="endSupportSession"
        @expired="refreshSupportSessions"
      />
    </template>
    <template #actions>
      <template v-if="session.me.value">
        <RouterLink
          :to="{ name: 'dashboard' }"
          class="text-sm text-slate-700 hover:underline"
        >
          {{ t('nav.dashboard') }}
        </RouterLink>
        <button
          type="button"
          class="text-sm font-medium text-brand-700 hover:underline"
          @click="logout"
        >
          {{ t('auth.logout') }}
        </button>
      </template>
    </template>
    <RouterView />
  </AppShell>
</template>

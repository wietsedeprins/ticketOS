<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { session } from '../api'

const { t } = useI18n()
const route = useRoute()

const status = computed(() => {
  const value = route.query.status
  return value === 'verified' || value === 'already_verified' ? value : 'invalid'
})

// Refresh the cached profile so the verification notice disappears.
void session.load(true).catch(() => null)
</script>

<template>
  <section class="mx-auto max-w-sm space-y-4">
    <p
      role="status"
      class="rounded-md p-3 text-sm"
      :class="status === 'invalid' ? 'bg-red-50 text-red-800' : 'bg-green-50 text-green-800'"
      data-test="verify-status"
    >
      {{ t(`auth.emailVerified.${status}`) }}
    </p>
    <RouterLink
      :to="{ name: 'organizations' }"
      class="text-sm text-brand-700 hover:underline"
    >
      {{ t('nav.organizations') }}
    </RouterLink>
  </section>
</template>

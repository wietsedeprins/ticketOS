<script setup lang="ts">
import { AppShell } from '@ticketos/shared'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <AppShell :title="t('app.storefront')">
    <template #actions>
      <RouterLink
        :to="{ name: 'marketplace' }"
        class="text-sm text-slate-700 hover:underline"
      >
        {{ t('shop.backToMarketplace') }}
      </RouterLink>
    </template>
    <RouterView />
  </AppShell>
</template>

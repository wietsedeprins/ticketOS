<script setup lang="ts">
import { AppShell } from '@ticketos/shared'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <AppShell :title="t('app.storefront')">
    <RouterView />
  </AppShell>
</template>

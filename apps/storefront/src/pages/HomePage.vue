<script setup lang="ts">
import { ApiStatusCard } from '@ticketos/shared'
import { useI18n } from 'vue-i18n'
import { apiClient } from '../api'

const { t } = useI18n()
</script>

<template>
  <div class="space-y-6">
    <section>
      <h1 class="text-2xl font-bold">
        {{ t('app.storefront') }}
      </h1>
      <p class="text-slate-600">
        {{ t('app.tagline') }}
      </p>
      <p
        class="mt-2 text-sm text-slate-500"
        data-test="placeholder"
      >
        {{ t('placeholder.storefront') }}
      </p>
    </section>
    <ApiStatusCard :client="apiClient" />
  </div>
</template>

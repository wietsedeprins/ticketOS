<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { SUPPORTED_LOCALES } from '../i18n'

const { locale, t } = useI18n()

function onChange(event: Event) {
  locale.value = (event.target as HTMLSelectElement).value
  document.documentElement.lang = locale.value
}
</script>

<template>
  <label class="flex items-center gap-2 text-sm">
    <span>{{ t('common.language') }}</span>
    <select
      class="rounded border border-slate-300 bg-white px-2 py-1"
      :value="locale"
      data-test="locale-switcher"
      @change="onChange"
    >
      <option
        v-for="code in SUPPORTED_LOCALES"
        :key="code"
        :value="code"
      >
        {{ code.toUpperCase() }}
      </option>
    </select>
  </label>
</template>

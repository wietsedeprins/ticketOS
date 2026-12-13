<script setup lang="ts">
import LocaleSwitcher from './LocaleSwitcher.vue'

defineProps<{ title: string }>()
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-900">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3">
        <p class="text-lg font-semibold text-brand-700">
          {{ title }}
        </p>
        <LocaleSwitcher />
      </div>
    </header>
    <main
      id="main"
      class="mx-auto max-w-5xl px-4 py-8"
    >
      <slot />
    </main>
  </div>
</template>

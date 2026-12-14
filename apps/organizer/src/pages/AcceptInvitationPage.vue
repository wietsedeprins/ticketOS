<script setup lang="ts">
import { ErrorAlert } from '@ticketos/shared'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { organizerApi, session } from '../api'

const { t } = useI18n()
const route = useRoute()

const token = typeof route.query.token === 'string' ? route.query.token : ''
const joined = ref<{ id: string; name: string } | null>(null)
const busy = ref(false)
const error = ref<unknown>(null)

onMounted(async () => {
  if (!token) return
  busy.value = true
  try {
    const membership = await organizerApi.acceptInvitation(token)
    joined.value = membership.organization
    await session.load(true)
  } catch (e) {
    error.value = e
  } finally {
    busy.value = false
  }
})
</script>

<template>
  <section class="mx-auto max-w-md space-y-4">
    <h1 class="text-2xl font-bold">
      {{ t('invitations.acceptTitle') }}
    </h1>
    <p
      v-if="!token"
      role="alert"
      class="text-red-700"
    >
      {{ t('invitations.missingToken') }}
    </p>
    <p
      v-else-if="busy"
      role="status"
    >
      {{ t('invitations.accepting') }}
    </p>
    <ErrorAlert :error="error" />
    <div
      v-if="joined"
      role="status"
      class="space-y-2 rounded-md bg-green-50 p-3 text-green-800"
    >
      <p>{{ t('invitations.accepted', { name: joined.name }) }}</p>
      <RouterLink
        :to="{ name: 'organization', params: { id: joined.id } }"
        class="font-medium text-brand-700 hover:underline"
      >
        {{ t('invitations.open') }}
      </RouterLink>
    </div>
  </section>
</template>

<script setup lang="ts">
import { ErrorAlert, type OrganizationResource, type SupportAccessLevel } from '@ticketos/shared'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { endSupportSession, platformApi, refreshSupportSessions, session, supportSessions } from '../api'

const { t } = useI18n()
const router = useRouter()

const user = computed(() => session.me.value?.user.attributes)
const hasPlatformAccess = computed(() => (session.me.value?.platform_permissions.length ?? 0) > 0)
const canSupport = computed(() => session.canPlatform('platform.support.read'))
const canWrite = computed(() => session.canPlatform('platform.support.write'))

const organizations = ref<OrganizationResource[]>([])
const error = ref<unknown>(null)
const target = ref<OrganizationResource | null>(null)
const form = ref<{ reason: string; access_level: SupportAccessLevel; duration_minutes: number }>({ reason: '', access_level: 'read_only', duration_minutes: 30 })

onMounted(async () => {
  if (!hasPlatformAccess.value || !user.value?.mfa_enabled) return
  try {
    if (session.canPlatform('platform.organizations.view')) organizations.value = await platformApi.organizations()
    await refreshSupportSessions()
  } catch (e) {
    error.value = e
  }
})

async function start(): Promise<void> {
  if (!target.value) return
  error.value = null
  try {
    const started = await platformApi.startSupport({ organization_id: target.value.id, ...form.value })
    await refreshSupportSessions()
    target.value = null
    form.value.reason = ''
    await router.push({ name: 'support', params: { sessionId: started.id } })
  } catch (e) {
    error.value = e
  }
}
</script>

<template>
  <div class="space-y-8">
    <p
      v-if="!hasPlatformAccess"
      role="alert"
      class="rounded-md bg-red-50 p-3 text-red-800"
    >
      {{ t('platform.noAccess') }}
    </p>
    <p
      v-else-if="!user?.mfa_enabled"
      role="alert"
      class="rounded-md bg-amber-50 p-3 text-amber-900"
      data-test="mfa-required"
    >
      {{ t('platform.mfaRequired') }}
    </p>
    <template v-else>
      <ErrorAlert :error="error" />

      <section
        v-if="canSupport"
        class="space-y-2"
      >
        <h2 class="text-lg font-semibold">
          {{ t('platform.sessions') }}
        </h2>
        <p
          v-if="supportSessions.length === 0"
          class="text-sm text-slate-600"
        >
          {{ t('platform.noSessions') }}
        </p>
        <ul class="space-y-2">
          <li
            v-for="s in supportSessions"
            :key="s.id"
            class="flex items-center justify-between rounded-md border border-amber-300 bg-white px-4 py-2 text-sm"
          >
            <span>{{ s.attributes.organization?.name }} · {{ t(`support.level.${s.attributes.access_level}`) }}</span>
            <span class="space-x-3">
              <RouterLink
                :to="{ name: 'support', params: { sessionId: s.id } }"
                class="text-brand-700 hover:underline"
              >{{ t('platform.open') }}</RouterLink>
              <button
                type="button"
                class="text-red-700 hover:underline"
                @click="endSupportSession(s.id)"
              >{{ t('support.end') }}</button>
            </span>
          </li>
        </ul>
      </section>

      <section class="space-y-2">
        <h2 class="text-lg font-semibold">
          {{ t('platform.organizations') }}
        </h2>
        <ul class="divide-y divide-slate-200 rounded-md border border-slate-200 bg-white text-sm">
          <li
            v-for="o in organizations"
            :key="o.id"
            class="flex items-center justify-between px-4 py-2"
            data-test="platform-org"
          >
            <span>{{ o.attributes.name }} <span class="text-xs text-slate-500">· {{ t(`org.status.${o.attributes.status}`) }}</span></span>
            <button
              v-if="canSupport"
              type="button"
              class="text-brand-700 hover:underline"
              @click="target = o"
            >
              {{ t('platform.startSupport') }}
            </button>
          </li>
        </ul>
      </section>

      <form
        v-if="target"
        class="grid max-w-xl gap-3 rounded-md border border-amber-300 bg-white p-4"
        novalidate
        data-test="support-form"
        @submit.prevent="start"
      >
        <h2 class="font-semibold">
          {{ t('platform.startSupport') }}: {{ target.attributes.name }}
        </h2>
        <label class="text-sm font-medium">{{ t('support.reason') }}
          <textarea
            v-model="form.reason"
            required
            minlength="15"
            maxlength="500"
            rows="3"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
          />
          <span class="text-xs font-normal text-slate-500">{{ t('support.reasonHint') }}</span>
        </label>
        <label class="text-sm font-medium">{{ t('support.accessLevel') }}
          <select
            v-model="form.access_level"
            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
          >
            <option value="read_only">{{ t('support.level.read_only') }}</option>
            <option
              v-if="canWrite"
              value="read_write"
            >{{ t('support.level.read_write') }}</option>
          </select>
        </label>
        <label class="text-sm font-medium">{{ t('support.duration') }}
          <input
            v-model.number="form.duration_minutes"
            type="number"
            min="5"
            max="120"
            class="mt-1 w-28 rounded-md border border-slate-300 px-3 py-2"
          >
        </label>
        <div class="flex gap-3">
          <button
            type="submit"
            class="rounded-md bg-amber-700 px-4 py-2 font-medium text-white"
          >
            {{ t('support.start') }}
          </button>
          <button
            type="button"
            class="text-sm"
            @click="target = null"
          >
            {{ t('common.cancel') }}
          </button>
        </div>
      </form>
    </template>
  </div>
</template>

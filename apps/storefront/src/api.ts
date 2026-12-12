import { ApiClient } from '@ticketos/shared'
import { i18n } from './i18n'

/** Same-origin API client; the dev server and production Nginx proxy /api. */
export const apiClient = new ApiClient({
  baseUrl: '/api/v1',
  locale: () => i18n.global.locale.value,
})

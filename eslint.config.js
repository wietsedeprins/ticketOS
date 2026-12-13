import pluginVue from 'eslint-plugin-vue'
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript'

export default defineConfigWithVueTs(
  {
    name: 'ticketos/ignores',
    ignores: ['**/dist/**', '**/node_modules/**', 'backend/**', 'apps/mobile/**', '**/coverage/**'],
  },
  pluginVue.configs['flat/recommended'],
  vueTsConfigs.recommended,
  {
    name: 'ticketos/rules',
    rules: {
      // CLAUDE.md §11: no `any` unless justified (use an eslint-disable with a reason).
      '@typescript-eslint/no-explicit-any': 'error',
      'vue/multi-word-component-names': 'off',
    },
  },
)

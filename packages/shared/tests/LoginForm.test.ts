import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import LoginForm from '../src/components/LoginForm.vue'
import { ApiError } from '../src/api/errors'
import type { LoginPayload } from '../src/api/types'
import { createTicketosI18n } from '../src/i18n'

function mountForm(submit: (p: LoginPayload) => Promise<unknown>) {
  return mount(LoginForm, { props: { submit }, global: { plugins: [createTicketosI18n('en')] } })
}

describe('LoginForm', () => {
  it('asks for a second factor only after the server requires it', async () => {
    const submit = vi.fn<(p: LoginPayload) => Promise<unknown>>()
      .mockRejectedValueOnce(new ApiError('mfa_required', 'Code required', 401, 'c1'))
      .mockResolvedValueOnce({})
    const wrapper = mountForm(submit)

    await wrapper.find('#login-email').setValue('owner.a@example.test')
    await wrapper.find('#login-password').setValue('Synthetic-password-123')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(submit.mock.calls[0]![0]).toEqual({ email: 'owner.a@example.test', password: 'Synthetic-password-123' })
    expect(wrapper.find('[data-test="mfa-input"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="error-alert"]').exists()).toBe(false)

    await wrapper.find('[data-test="mfa-input"]').setValue('123456')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(submit.mock.calls[1]![0]).toMatchObject({ mfa_code: '123456' })
    expect(wrapper.emitted('success')).toHaveLength(1)
  })

  it('shows the localized server error with its reference', async () => {
    const submit = vi.fn<(p: LoginPayload) => Promise<unknown>>().mockRejectedValue(new ApiError('invalid_credentials', 'These credentials do not match.', 401, 'ref-42'))
    const wrapper = mountForm(submit)

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    const alert = wrapper.find('[data-test="error-alert"]')
    expect(alert.text()).toContain('These credentials do not match.')
    expect(alert.text()).toContain('ref-42')
    expect(wrapper.emitted('success')).toBeUndefined()
  })
})

import {mount} from '@vue/test-utils';
import {describe, expect, it, vi} from 'vitest';

vi.mock('pinia', async (importOriginal) => {
  const actual = await importOriginal();
  return {
    ...actual,
    mapState: () => ({
      frontendConfig: () => ({maintenanceMode: false, accountsRegistrationEnabled: false}),
    }),
  };
});

import LoginForm from '@/login/login-form.vue';

describe('LoginForm slots', () => {
  it('renders the default slot inside the centered form before the submit button', () => {
    const wrapper = mount(LoginForm, {
      props: {authenticating: false, error: false},
      slots: {default: '<div data-testid="mfa-code">Authentication code</div>'},
      global: {
        mocks: {$t: (text) => text},
        stubs: ['SuplaLogo', 'ButtonLoadingDots', 'ResendAccountActivationLink', 'MaintenanceWarning', 'router-link'],
        directives: {focus: () => {}},
      },
    });

    const mfaCode = wrapper.get('[data-testid="mfa-code"]');
    const submitButton = wrapper.get('button[type="submit"]');
    expect(wrapper.get('.centered-form.login-form').element.contains(mfaCode.element)).toBe(true);
    expect(mfaCode.element.compareDocumentPosition(submitButton.element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });
});

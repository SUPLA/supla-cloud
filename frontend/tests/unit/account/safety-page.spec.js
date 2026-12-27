import {flushPromises, mount} from '@vue/test-utils';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';

const {get, post} = vi.hoisted(() => ({get: vi.fn(), post: vi.fn()}));

vi.mock('@/api/api', () => ({api: {get, post}}));
vi.mock('@/stores/current-user-store.js', () => ({useCurrentUserStore: () => ({technicalAccess: false})}));
vi.mock('vue-i18n', () => ({useI18n: () => ({t: (text) => text})}));

import SafetyPage from '@/account/safety/safety-page.vue';

describe('MFA setup expiry', () => {
  beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(0));
    get.mockResolvedValue({body: {available: true, enabled: false}});
    post.mockReset();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('shows expiry and lets the user restart an expired setup', async () => {
    post.mockResolvedValueOnce({body: {secret: 'SECRET-ONE', expiresAt: 10}}).mockResolvedValueOnce({
      body: {secret: 'SECRET-TWO', expiresAt: 30},
    });
    const wrapper = mount(SafetyPage, {
      global: {stubs: {RouterLink: true, RouterView: true}},
    });
    await flushPromises();
    await wrapper.find('#mfa-password').setValue('correct password');
    await wrapper.get('button').trigger('click');
    expect(wrapper.text()).toContain('Setup expires at:');
    expect(wrapper.text()).toContain('SECRET-ONE');

    vi.setSystemTime(new Date(11_000));
    await vi.advanceTimersByTimeAsync(1000);
    expect(wrapper.text()).toContain('This setup has expired. Start a new setup to continue.');

    await wrapper.get('button').trigger('click');
    expect(post).toHaveBeenCalledTimes(2);
    expect(wrapper.text()).toContain('SECRET-TWO');
    expect(wrapper.text()).not.toContain('This setup has expired.');
  });
});

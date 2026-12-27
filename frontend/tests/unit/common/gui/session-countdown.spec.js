import {mount} from '@vue/test-utils';
import {afterEach, describe, expect, it, vi} from 'vitest';

const currentUserStore = vi.hoisted(() => ({
  username: 'user@example.com',
  tokenExpiration: '2099-01-01T00:00:00Z',
  authenticate: vi.fn(),
}));

vi.mock('pinia', () => ({
  mapStores: (useStore) => ({currentUserStore: () => useStore()}),
}));
vi.mock('@/stores/current-user-store', () => ({useCurrentUserStore: () => currentUserStore}));

import SessionCountdown from '@/common/gui/session-countdown.vue';

describe('SessionCountdown MFA extension', () => {
  afterEach(() => {
    currentUserStore.authenticate.mockReset();
  });

  it('keeps the modal open for the MFA step and closes it after token renewal', async () => {
    currentUserStore.authenticate.mockResolvedValueOnce({mfa_required: true, mfa_challenge: 'signed-challenge'}).mockResolvedValueOnce(undefined);
    const wrapper = mount(SessionCountdown, {
      global: {stubs: {Modal: true, ButtonLoadingDots: true, 'i18n-t': true}},
    });
    wrapper.vm.showDialog = true;
    wrapper.vm.password = 'password';

    await wrapper.vm.extendSession();
    await wrapper.vm.$nextTick();
    expect(wrapper.vm.showDialog).toBe(true);
    expect(wrapper.vm.mfaChallenge).toBe('signed-challenge');
    expect(wrapper.find('#extend-mfa-code').exists()).toBe(true);
    expect(currentUserStore.authenticate).toHaveBeenNthCalledWith(1, 'user@example.com', 'password', null, '');

    wrapper.vm.mfaCode = '123456';
    await wrapper.vm.extendSession();
    await wrapper.vm.$nextTick();
    expect(currentUserStore.authenticate).toHaveBeenNthCalledWith(2, 'user@example.com', 'password', 'signed-challenge', '123456');
    expect(wrapper.vm.showDialog).toBe(false);
    expect(wrapper.vm.mfaChallenge).toBeNull();
  });

  it('keeps an error visible and requests another code after a rejected MFA response', async () => {
    currentUserStore.authenticate.mockRejectedValueOnce({status: 401});
    const wrapper = mount(SessionCountdown, {
      global: {stubs: {Modal: true, ButtonLoadingDots: true, 'i18n-t': true}},
    });
    wrapper.vm.showDialog = true;
    wrapper.vm.password = 'password';
    wrapper.vm.mfaChallenge = 'signed-challenge';
    wrapper.vm.mfaCode = '000000';

    await wrapper.vm.extendSession();
    await wrapper.vm.$nextTick();

    expect(wrapper.vm.showDialog).toBe(true);
    expect(wrapper.vm.error).toBe(true);
    expect(wrapper.vm.mfaCode).toBe('');
    expect(wrapper.find('.alert-danger').text()).toContain('authentication code');
  });

  it('restarts authentication when the challenge has expired', async () => {
    currentUserStore.authenticate
      .mockRejectedValueOnce({status: 409, body: {error: 'mfa_challenge_expired'}})
      .mockResolvedValueOnce({mfa_required: true, mfa_challenge: 'fresh-challenge'});
    const wrapper = mount(SessionCountdown, {
      global: {stubs: {Modal: true, ButtonLoadingDots: true, 'i18n-t': true}},
    });
    wrapper.vm.showDialog = true;
    wrapper.vm.expirationTimestamp = Date.now() / 1000 + 20;
    wrapper.vm.secondsLeft = 20;
    wrapper.vm.password = 'password';
    wrapper.vm.mfaChallenge = 'expired-challenge';
    wrapper.vm.mfaCode = '123456';

    await wrapper.vm.extendSession();
    expect(wrapper.vm.showDialog).toBe(true);
    expect(wrapper.vm.mfaChallenge).toBeNull();
    expect(wrapper.vm.error).toBe('expired');
    await wrapper.vm.extendSession();
    expect(currentUserStore.authenticate).toHaveBeenNthCalledWith(2, 'user@example.com', 'password', null, '');
    expect(wrapper.vm.mfaChallenge).toBe('fresh-challenge');
  });
});

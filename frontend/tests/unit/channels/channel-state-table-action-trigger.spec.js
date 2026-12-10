import {describe, expect, it} from 'vitest';
import {mount} from '@vue/test-utils';
import ActionTriggerState from '@/channels/channel-state-table-action-trigger.vue';

describe('Action Trigger state', () => {
  const render = (state) => mount(ActionTriggerState, {props: {state}, global: {mocks: {$t: (key) => key}}});

  it.each([
    ['NOT_SET', false, 'Unlocked'],
    ['LOCKED', false, 'Locked'],
    ['LOCKED_TEMPORARY_UNLOCK_ALLOWED', false, 'Locked'],
    ['LOCKED_TEMPORARY_UNLOCK_ALLOWED', true, 'Temporarily unlocked'],
    ['UNKNOWN', false, 'Unknown'],
    ['FUTURE', false, 'Unknown'],
  ])('renders %s with unlock active %s', (buttonMode, temporaryUnlockActive, caption) => {
    const wrapper = render({buttonMode, temporaryUnlockActive, weeklyScheduleEnabled: false});
    expect(wrapper.text()).toContain(caption);
    expect(wrapper.text()).toContain('Inactive');
    if (buttonMode === 'LOCKED_TEMPORARY_UNLOCK_ALLOWED' && !temporaryUnlockActive) {
      expect(wrapper.text()).toContain('Available');
    }
  });

  it('updates both independent flags when refreshed', async () => {
    const wrapper = render({buttonMode: 'LOCKED_TEMPORARY_UNLOCK_ALLOWED', temporaryUnlockActive: true, weeklyScheduleEnabled: true});
    expect(wrapper.text()).toContain('Temporarily unlocked');
    expect(wrapper.text()).toContain('Active');
    await wrapper.setProps({state: {buttonMode: 'LOCKED_TEMPORARY_UNLOCK_ALLOWED', temporaryUnlockActive: false, weeklyScheduleEnabled: false}});
    expect(wrapper.text()).toContain('Locked');
    expect(wrapper.text()).toContain('Available');
    expect(wrapper.text()).toContain('Inactive');
    expect(wrapper.text()).not.toContain('Temporarily unlocked');
  });

  it('shows an active unlock flag independently of the mode', () => {
    const wrapper = render({buttonMode: 'LOCKED', temporaryUnlockActive: true});
    expect(wrapper.text()).toContain('Locked');
    expect(wrapper.text()).toContain('Temporary unlock');
    expect(wrapper.text()).toContain('Active');
    expect(wrapper.text()).not.toContain('Weekly schedule');
  });
});

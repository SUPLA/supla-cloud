import {afterEach, describe, expect, it, vi} from 'vitest';
import {shallowMount} from '@vue/test-utils';
import {createPinia, setActivePinia} from 'pinia';
import ChannelStateTable from '@/channels/channel-state-table.vue';
import ChannelActionExecutor from '@/channels/action/channel-action-executor.vue';
import ChannelFunctionAction from '@/common/enums/channel-function-action';
import {api} from '@/api/api.js';

describe('Action Trigger state lifecycle', () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vi.useRealTimers();
  });

  it('does not render a mode when disconnected or unavailable', async () => {
    setActivePinia(createPinia());
    const channel = {id: 1, type: {name: 'ACTION_TRIGGER'}, function: {name: 'ACTION_TRIGGER'}};
    const wrapper = shallowMount(ChannelStateTable, {props: {channel, state: {connected: true}}, global: {mocks: {$t: (key) => key}}});
    expect(wrapper.findComponent({name: 'ChannelStateTableActionTrigger'}).exists()).toBe(false);
    await wrapper.setProps({state: {connected: false, buttonMode: 'NOT_SET'}});
    expect(wrapper.findComponent({name: 'ChannelStateTableActionTrigger'}).exists()).toBe(false);
    expect(wrapper.text()).toContain('Disconnected');
  });

  it.each([ChannelFunctionAction.SET_AT_PARAMETERS, ChannelFunctionAction.SWITCH_TO_PROGRAM_MODE, ChannelFunctionAction.SWITCH_TO_MANUAL_MODE])(
    'refreshes real state after action %s',
    async (id) => {
      vi.useFakeTimers();
      vi.spyOn(api, 'patch').mockResolvedValue({});
      const fetchStates = vi.fn();
      const context = {
        isBusy: () => false,
        confirmExecution: () => true,
        executing: [],
        executed: [],
        subject: {id: 1},
        endpoint: 'channels',
        channelsStore: {fetchStates},
      };
      ChannelActionExecutor.methods.executeAction.call(context, {id});
      await Promise.resolve();
      await vi.advanceTimersByTimeAsync(1000);
      expect(fetchStates).toHaveBeenCalledOnce();
      expect(api.patch).toHaveBeenCalledWith('channels/1', {action: id});
    }
  );
});

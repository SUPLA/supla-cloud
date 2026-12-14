import {flushPromises, shallowMount} from '@vue/test-utils';
import {createTestingPinia} from '@pinia/testing';
import {nextTick} from 'vue';
import ChannelDetailsPage from '@/channels/channel-details-page.vue';
import {useChannelsStore} from '@/stores/channels-store';
import {api} from '@/api/api';
import {mergeChannelConfig} from '@/channels/merge-channel-config';
import EventBus from '@/common/event-bus';

describe('channel configuration synchronization', () => {
  const initial = {invertedLogic: false, sensitivity: 1};
  let wrapper;
  let store;

  async function mountPage() {
    const pinia = createTestingPinia();
    store = useChannelsStore(pinia);
    store.all = {1: {id: 1, config: {...initial}}};
    vi.spyOn(api, 'get').mockResolvedValue({
      body: {id: 1, iodeviceId: 1, function: {id: 1}, config: {...initial}},
    });
    wrapper = shallowMount(ChannelDetailsPage, {
      props: {id: 1},
      global: {
        plugins: [pinia],
        mocks: {$t: (text) => text},
        stubs: {PageContainer: {template: '<div />'}},
      },
    });
    await flushPromises();
  }

  async function updateStore(config) {
    store.all[1] = {id: 1, config};
    await nextTick();
  }

  afterEach(() => {
    wrapper?.unmount();
    wrapper = undefined;
    vi.restoreAllMocks();
  });

  it('updates the form and its baseline when a new field arrives', async () => {
    await mountPage();
    await updateStore({...initial, localAlarmIndication: true});
    expect(wrapper.vm.channel.config).toEqual({...initial, localAlarmIndication: true});
    expect(wrapper.vm.channel.configBefore).toEqual(wrapper.vm.channel.config);
    expect(wrapper.vm.configConflictDetected).toBe(false);
  });

  it('preserves local edits when different settings change externally', async () => {
    await mountPage();
    wrapper.vm.channel.config.sensitivity = 2;
    wrapper.vm.updateChannel();
    await updateStore({...initial, localAlarmIndication: true});
    expect(wrapper.vm.channel.config).toEqual({...initial, sensitivity: 2, localAlarmIndication: true});
    expect(wrapper.vm.channel.configBefore).toEqual({...initial, localAlarmIndication: true});
    expect(wrapper.vm.configConflictDetected).toBe(false);
  });

  it('updates cost settings after an assignment without losing unsaved changes', async () => {
    await mountPage();
    wrapper.vm.channel.config.sensitivity = 2;
    wrapper.vm.updateChannel();
    store.fetchChannel.mockImplementation(async () => {
      const channel = {id: 1, config: {...initial, simpleCostSettingsAvailable: false}};
      store.all[1] = channel;
      return channel;
    });

    EventBus.$emit('channel-cost-settings-changed', [1]);
    await flushPromises();

    expect(wrapper.vm.channel.config).toEqual({...initial, sensitivity: 2, simpleCostSettingsAvailable: false});
    expect(wrapper.vm.channel.configBefore).toEqual({...initial, simpleCostSettingsAvailable: false});
    expect(wrapper.vm.configConflictDetected).toBe(false);
  });

  it('shows a conflict without overwriting edits and refreshes only on request', async () => {
    await mountPage();
    wrapper.vm.channel.config.sensitivity = 2;
    wrapper.vm.updateChannel();
    const incoming = {...initial, sensitivity: 3};
    await updateStore(incoming);
    expect(wrapper.vm.configConflictDetected).toBe(true);
    expect(wrapper.vm.channel.config.sensitivity).toBe(2);
    await updateStore({...incoming, localAlarmIndication: true});
    expect(wrapper.vm.channel.config.localAlarmIndication).toBeUndefined();
    expect(wrapper.vm.configConflictDetected).toBe(true);
    store.fetchChannel.mockResolvedValue({config: incoming, configBefore: incoming});
    await wrapper.vm.refreshChannelConfig();
    await flushPromises();
    expect(wrapper.vm.channel.config.sensitivity).toBe(3);
    expect(wrapper.vm.configConflictDetected).toBe(false);
  });

  it('applies store updates that arrive while the page is loading', async () => {
    await mountPage();
    const listener = vi.fn();
    EventBus.$on('channel-updated', listener);
    wrapper.vm.loading = true;
    await nextTick();
    await updateStore({...initial, localAlarmIndication: true});
    expect(wrapper.vm.channel.config.localAlarmIndication).toBeUndefined();
    expect(listener).not.toHaveBeenCalled();
    wrapper.vm.loading = false;
    await nextTick();
    expect(wrapper.vm.channel.config.localAlarmIndication).toBe(true);
    expect(listener).toHaveBeenCalledOnce();
    EventBus.$off('channel-updated', listener);
  });

  it('notifies listeners when initialization completes without refetching in a loop', async () => {
    await mountPage();
    const listener = vi.fn();
    EventBus.$on('channel-updated', listener);
    await updateStore({waitingForConfigInit: true});
    listener.mockClear();
    await updateStore({weeklySchedule: [1, 2, 3]});
    expect(wrapper.vm.channel.config).toEqual({weeklySchedule: [1, 2, 3]});
    expect(listener).toHaveBeenCalledOnce();
    expect(store.fetchChannel).not.toHaveBeenCalled();
    await updateStore({weeklySchedule: [1, 2, 3]});
    expect(listener).toHaveBeenCalledOnce();
    EventBus.$off('channel-updated', listener);
  });

  it('still refreshes the store for channel-updated events from other sources', async () => {
    await mountPage();
    EventBus.$emit('channel-updated');
    expect(store.fetchChannel).toHaveBeenCalledWith(1);
  });

  it('merges equal edits and handles removal and nested settings atomically', () => {
    expect(mergeChannelConfig({a: 1}, {a: 2}, {a: 2})).toEqual({a: 2});
    expect(mergeChannelConfig({a: 1, b: 2}, {a: 1, b: 2}, {a: 1})).toEqual({a: 1});
    expect(mergeChannelConfig({a: {x: 1, y: 1}}, {a: {x: 2, y: 1}}, {a: {x: 1, y: 2}})).toBeUndefined();
  });
});

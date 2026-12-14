import {mount} from '@vue/test-utils';
import {createTestingPinia} from '@pinia/testing';
import {setActivePinia} from 'pinia';
import {reactive} from 'vue';
import ChannelParamsValveopenclose from '@/channels/params/channel-params-valveopenclose.vue';
import {useChannelsStore} from '@/stores/channels-store';
import {useDevicesStore} from '@/stores/devices-store';

describe('ChannelParamsValveopenclose', () => {
  beforeEach(() => {
    setActivePinia(createTestingPinia());
  });

  const mountEditor = (ids, channels) => {
    const channel = reactive({id: 1, iodeviceId: 2, config: {floodSensorChannelIds: ids}});
    useChannelsStore().all = channels;
    const wrapper = mount(ChannelParamsValveopenclose, {
      propsData: {channel},
      global: {
        stubs: {
          ChannelsDropdown: {name: 'ChannelsDropdown', props: ['params', 'filter'], template: '<button />'},
          SimpleDropdown: true,
          TransitionExpand: true,
          fa: true,
        },
      },
    });
    return {channel, wrapper};
  };

  it('shows a saved non-flood reference for removal but never adds it again', async () => {
    const legacy = {id: 21, iodeviceId: 2, caption: 'Door sensor', type: {name: 'SENSORNO'}, function: {name: 'OPENINGSENSOR_DOOR'}};
    const flood = {id: 22, iodeviceId: 2, caption: 'Flood sensor', type: {name: 'SENSORNO'}, function: {name: 'FLOOD_SENSOR'}};
    const {channel, wrapper} = mountEditor([21], {21: legacy, 22: flood});

    expect(wrapper.text()).toContain('Door sensor');
    expect(wrapper.find('[role="alert"]').exists()).toBe(true);

    const selector = wrapper.findComponent({name: 'ChannelsDropdown'});
    expect(selector.props('params')).toMatchObject({fnc: 'FLOOD_SENSOR', deviceIds: 2});
    await selector.vm.$emit('input', legacy);
    expect(channel.config.floodSensorChannelIds).toEqual([21]);

    await wrapper.find('a.text-default').trigger('click');
    expect(channel.config.floodSensorChannelIds).toEqual([]);
    await selector.vm.$emit('input', flood);
    expect(channel.config.floodSensorChannelIds).toEqual([22]);
    wrapper.unmount();
  });

  it('offers compatible remote flood sensors only with persisted flags on both devices', async () => {
    const flood = {
      id: 31,
      iodeviceId: 3,
      type: {name: 'SENSORNO'},
      function: {name: 'FLOOD_SENSOR', caption: 'Flood sensor'},
      connected: false,
      locationId: 99,
    };
    const smoke = {...flood, id: 32, function: {name: 'SMOKE_SENSOR', caption: 'Smoke sensor'}};
    const channels = useChannelsStore();
    const devices = useDevicesStore();
    channels.all = {31: flood, 32: smoke};
    devices.all[2] = {id: 2, flags: {suplanSupported: true}};
    devices.all[3] = {id: 3, flags: {suplanSupported: true}};
    const {channel, wrapper} = mountEditor([], channels.all);
    const selector = wrapper.findComponent({name: 'ChannelsDropdown'});

    expect(selector.props('params')).toMatchObject({fnc: 'FLOOD_SENSOR'});
    expect(selector.props('params')).not.toHaveProperty('deviceIds');
    expect(selector.props('filter')(flood)).toBe(true);
    expect(selector.props('filter')(smoke)).toBe(false);
    await selector.vm.$emit('input', flood);
    expect(channel.config.floodSensorChannelIds).toEqual([31]);
    await selector.vm.$emit('input', flood);
    expect(channel.config.floodSensorChannelIds).toEqual([31]);
    devices.all[3].flags.suplanSupported = false;
    expect(selector.props('filter')(flood)).toBe(false);
    wrapper.unmount();
  });

  it('keeps empty slots and order and rejects additions beyond twenty slots', async () => {
    const sensors = Array.from({length: 20}, (_, index) => (index === 1 ? null : index + 10));
    const {channel, wrapper} = mountEditor(sensors, {});
    const selector = wrapper.findComponent({name: 'ChannelsDropdown'});

    await selector.vm.$emit('input', {id: 99, iodeviceId: 2, type: {name: 'SENSORNO'}, function: {name: 'FLOOD_SENSOR'}});
    expect(channel.config.floodSensorChannelIds).toHaveLength(20);
    expect(channel.config.floodSensorChannelIds[1]).toBe(99);

    await selector.vm.$emit('input', {id: 100, iodeviceId: 2, type: {name: 'SENSORNO'}, function: {name: 'FLOOD_SENSOR'}});
    expect(channel.config.floodSensorChannelIds).toHaveLength(20);
    expect(channel.config.floodSensorChannelIds).not.toContain(100);
    wrapper.unmount();
  });
});

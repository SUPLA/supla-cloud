import {mount} from '@vue/test-utils';
import {createTestingPinia} from '@pinia/testing';
import {setActivePinia} from 'pinia';
import {reactive} from 'vue';
import ChannelParamsSepticTank from '@/channels/params/channel-params-septic-tank.vue';
import {useChannelsStore} from '@/stores/channels-store';
import ChannelFunction from '@/common/enums/channel-function';

describe('ChannelParamsSepticTank', () => {
  beforeEach(() => {
    setActivePinia(createTestingPinia());
  });

  const channelWith = (levelSensors) =>
    reactive({
      id: 1,
      iodeviceId: 2,
      config: {
        levelSensors,
        fillLevelReportingInFullRange: true,
        alarmAboveLevel: null,
        warningAboveLevel: null,
        warningBelowLevel: null,
        alarmBelowLevel: null,
      },
    });

  const mountEditor = (channel) =>
    mount(ChannelParamsSepticTank, {
      propsData: {channel},
      global: {
        stubs: {
          ChannelsDropdown: {name: 'ChannelsDropdown', props: ['disabled', 'params', 'filter'], template: '<button :disabled="disabled" />'},
          NumberInput: true,
          SimpleDropdown: true,
          Toggler: true,
        },
      },
    });

  it('allows replacing a deleted sensor at the ten-slot limit', async () => {
    const levelSensors = Array.from({length: 10}, (_, index) => ({channelId: index + 10, fillLevel: index + 1}));
    const channel = channelWith(levelSensors);
    const wrapper = mountEditor(channel);
    const dropdown = wrapper.findComponent({name: 'ChannelsDropdown'});

    expect(dropdown.props('disabled')).toBe(true);

    await wrapper.findAll('a.text-default')[4].trigger('click');
    expect(channel.config.levelSensors).toEqual(levelSensors.filter((_, index) => index !== 4));
    expect(wrapper.findAll('a.text-default')).toHaveLength(9);
    expect(wrapper.findComponent({name: 'ChannelsDropdown'}).props('disabled')).toBe(false);

    await wrapper.findComponent({name: 'ChannelsDropdown'}).vm.$emit('input', {id: 42});
    expect(channel.config.levelSensors[9]).toEqual({channelId: 42, fillLevel: 1});
    expect(channel.config.levelSensors).toHaveLength(10);
    expect(wrapper.findComponent({name: 'ChannelsDropdown'}).props('disabled')).toBe(true);
    wrapper.unmount();
  });

  it('reuses an unassigned sensor entry without losing its fill level or metadata', async () => {
    const metadata = {source: 'device'};
    const levelSensors = [
      {channelId: 10, fillLevel: 20},
      {channelId: null, fillLevel: 35, metadata},
      ...Array.from({length: 8}, (_, index) => ({channelId: index + 11, fillLevel: index + 40})),
    ];
    const channel = channelWith(levelSensors);
    const wrapper = mountEditor(channel);

    expect(wrapper.findComponent({name: 'ChannelsDropdown'}).props('disabled')).toBe(false);
    await wrapper.findComponent({name: 'ChannelsDropdown'}).vm.$emit('input', {id: 42});

    expect(channel.config.levelSensors[1]).toEqual({channelId: 42, fillLevel: 35, metadata});
    expect(channel.config.levelSensors).toHaveLength(10);
    wrapper.unmount();
  });

  it('recognizes active local binary sensors and offers compatible binary sensor functions', () => {
    const channel = channelWith([{channelId: 50, fillLevel: 35}]);
    useChannelsStore().all = {
      50: {
        id: 50,
        iodeviceId: channel.iodeviceId,
        functionId: ChannelFunction.FLOOD_SENSOR,
        type: {name: 'SENSORNO'},
        function: {name: 'FLOOD_SENSOR', caption: 'Flood sensor'},
      },
    };
    const wrapper = mountEditor(channel);
    const selector = wrapper.findComponent({name: 'ChannelsDropdown'});

    expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    expect(selector.props('params')).toMatchObject({type: 'SENSORNO', deviceIds: channel.iodeviceId});
    expect(
      selector.props('filter')({
        id: 51,
        iodeviceId: channel.iodeviceId,
        functionId: ChannelFunction.SMOKE_SENSOR,
        type: {name: 'SENSORNO'},
        function: {name: 'SMOKE_SENSOR'},
      })
    ).toBe(true);
    expect(
      selector.props('filter')({
        id: 52,
        iodeviceId: channel.iodeviceId,
        functionId: ChannelFunction.NONE,
        type: {name: 'SENSORNO'},
        function: {name: 'NONE'},
      })
    ).toBe(false);
    wrapper.unmount();
  });

  it('keeps malformed scalar slots diagnostic and removable without rendering an editor', async () => {
    const channel = channelWith(['legacy-invalid-slot']);
    const wrapper = mountEditor(channel);

    expect(wrapper.findAllComponents({name: 'NumberInput'})).toHaveLength(0);
    expect(wrapper.text()).toContain('legacy-invalid-slot');
    expect(wrapper.find('[role="alert"]').exists()).toBe(true);

    await wrapper.find('a.text-default').trigger('click');
    expect(channel.config.levelSensors).toEqual([]);
    expect(wrapper.find('a.text-default').exists()).toBe(false);
    wrapper.unmount();
  });

  it('clears alarms for a removed sensor fill level', async () => {
    const channel = channelWith([
      {channelId: 10, fillLevel: 20},
      {channelId: 11, fillLevel: 40},
    ]);
    channel.config.warningAboveLevel = 20;
    channel.config.alarmAboveLevel = 40;
    const wrapper = mountEditor(channel);

    await wrapper.find('a.text-default').trigger('click');

    expect(channel.config.levelSensors).toEqual([{channelId: 11, fillLevel: 40}]);
    expect(channel.config.warningAboveLevel).toBeNull();
    expect(channel.config.alarmAboveLevel).toBe(40);
    wrapper.unmount();
  });

  it('preserves malformed slots and reuses only an explicit empty slot', async () => {
    const levelSensors = ['legacy-invalid-slot', [], null];
    const channel = channelWith(levelSensors);
    const wrapper = mountEditor(channel);

    await wrapper.findComponent({name: 'ChannelsDropdown'}).vm.$emit('input', {id: 42});

    expect(channel.config.levelSensors).toEqual(['legacy-invalid-slot', [], {channelId: 42, fillLevel: 1}]);
    wrapper.unmount();
  });

  it('does not append beyond ten malformed diagnostic slots', async () => {
    const levelSensors = Array.from({length: 10}, (_, index) => `invalid-${index}`);
    const channel = channelWith(levelSensors);
    const wrapper = mountEditor(channel);
    const selector = wrapper.findComponent({name: 'ChannelsDropdown'});

    expect(selector.props('disabled')).toBe(true);
    await selector.vm.$emit('input', {id: 42});

    expect(channel.config.levelSensors).toEqual(levelSensors);
    expect(channel.config.levelSensors).toHaveLength(10);
    wrapper.unmount();
  });
});

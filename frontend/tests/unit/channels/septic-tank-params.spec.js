import {describe, expect, it, vi} from 'vitest';
import {flushPromises, mount} from '@vue/test-utils';
import {createPinia} from 'pinia';
import {useChannelsStore} from '@/stores/channels-store';
import {useDevicesStore} from '@/stores/devices-store';
import {useSubDevicesStore} from '@/stores/subdevices-store';
import ChannelParamsSepticTank from '@/channels/params/channel-params-septic-tank.vue';
import ChannelFunction from '@/common/enums/channel-function';

describe('container level sensor selection', () => {
  const createChannel = () => ({
    id: 10,
    iodeviceId: 2,
    config: {
      levelSensors: [
        {channelId: null, fillLevel: 37, label: 'spare slot'},
        {channelId: 20, fillLevel: 65},
      ],
      fillLevelReportingInFullRange: false,
      muteAlarmSoundWithoutAdditionalAuth: false,
    },
  });

  const mountParams = (channel, pinia) =>
    mount(ChannelParamsSepticTank, {
      props: {channel},
      global: {
        plugins: [pinia],
        stubs: {
          ChannelsDropdown: {
            name: 'ChannelsDropdown',
            props: ['params', 'filter', 'sort', 'disabled'],
            template: '<div />',
          },
          NumberInput: true,
          SimpleDropdown: true,
          Toggler: true,
        },
      },
    });

  it('offers compatible same-account remote sensors with local candidates first when both devices support SupLAN', async () => {
    const pinia = createPinia();
    const channel = createChannel();
    const channels = useChannelsStore(pinia);
    const devices = useDevicesStore(pinia);
    const localSensor = {id: 21, iodeviceId: 2, type: {name: 'SENSORNO'}, function: {name: 'CONTAINER_LEVEL_SENSOR'}, connected: false};
    const remoteSensor = {
      id: 22,
      iodeviceId: 3,
      locationId: 99,
      type: {name: 'SENSORNO'},
      function: {name: 'CONTAINER_LEVEL_SENSOR'},
      connected: false,
    };
    const otherRemoteSensor = {...remoteSensor, id: 23, iodeviceId: 4};
    channels.all = {21: localSensor, 22: remoteSensor, 23: otherRemoteSensor};
    channels.ids = [21, 22, 23];
    devices.all[2] = {id: 2, flags: {suplanSupported: true}};
    devices.all[3] = {id: 3, flags: {suplanSupported: true}};
    devices.all[4] = {id: 4, flags: {suplanSupported: false}};

    const wrapper = mountParams(channel, pinia);
    const selector = wrapper.findComponent({name: 'ChannelsDropdown'});

    expect(selector.props('params')).toEqual({skipIds: [null, 20], type: 'SENSORNO'});
    expect(selector.props('filter')(localSensor)).toBe(true);
    expect(selector.props('filter')(remoteSensor)).toBe(true);
    expect(selector.props('filter')(otherRemoteSensor)).toBe(false);
    expect(selector.props('sort')(localSensor, remoteSensor)).toBe(-1);
    await selector.vm.$emit('input', remoteSensor);
    expect(channel.config.levelSensors).toEqual([
      {channelId: 22, fillLevel: 37, label: 'spare slot'},
      {channelId: 20, fillLevel: 65},
    ]);
    expect(wrapper.emitted('change')).toHaveLength(1);
    wrapper.unmount();
  });

  it('keeps selection local-only when the configuring device does not support SupLAN', () => {
    const pinia = createPinia();
    const channel = createChannel();
    const channels = useChannelsStore(pinia);
    const devices = useDevicesStore(pinia);
    const localSensor = {id: 21, iodeviceId: 2, type: {name: 'SENSORNO'}, function: {name: 'CONTAINER_LEVEL_SENSOR'}};
    const remoteSensor = {...localSensor, id: 22, iodeviceId: 3};
    channels.all = {21: localSensor, 22: remoteSensor};
    channels.ids = [21, 22];
    devices.all[2] = {id: 2, flags: {suplanSupported: false}};
    devices.all[3] = {id: 3, flags: {suplanSupported: true}};

    const wrapper = mountParams(channel, pinia);
    const selector = wrapper.findComponent({name: 'ChannelsDropdown'});

    expect(selector.props('params')).toEqual({skipIds: [null, 20], deviceIds: 2, type: 'SENSORNO'});
    expect(selector.props('filter')(localSensor)).toBe(true);
    expect(selector.props('filter')(remoteSensor)).toBe(false);
    wrapper.unmount();
  });

  it('includes compatible binary functions through the real channel query and selector filter', async () => {
    const pinia = createPinia();
    const channel = createChannel();
    const channels = useChannelsStore(pinia);
    const devices = useDevicesStore(pinia);
    vi.spyOn(useSubDevicesStore(pinia), 'fetchAll').mockResolvedValue();
    const makeCandidate = (id, device, functionName) => ({
      id,
      iodeviceId: device,
      typeId: 1000,
      type: {name: 'SENSORNO'},
      functionId: ChannelFunction[functionName],
      function: {name: functionName, caption: functionName},
    });
    const localSensor = makeCandidate(31, 2, 'CONTAINER_LEVEL_SENSOR');
    const remoteSmokeSensor = makeCandidate(32, 3, 'SMOKE_SENSOR');
    const incompatibleRemoteSensor = makeCandidate(33, 3, 'NONE');
    channels.all = {31: localSensor, 32: remoteSmokeSensor, 33: incompatibleRemoteSensor};
    channels.ids = [32, 33, 31];
    devices.all[2] = {id: 2, flags: {suplanSupported: true}};
    devices.all[3] = {id: 3, flags: {suplanSupported: true}};

    const wrapper = mount(ChannelParamsSepticTank, {
      props: {channel},
      global: {
        plugins: [pinia],
        stubs: {
          SelectForSubjects: {name: 'SelectForSubjects', props: ['options'], template: '<div />'},
          NumberInput: true,
          SimpleDropdown: true,
          Toggler: true,
        },
      },
    });
    await flushPromises();
    const selector = wrapper.findComponent({name: 'SelectForSubjects'});
    const options = selector.props('options');

    expect(options.map(({id}) => id)).toEqual([31, 32]);
    wrapper.unmount();
  });

  it('disables adding sensors after ten occupied slots', () => {
    const pinia = createPinia();
    const channel = createChannel();
    const fullChannel = {
      ...channel,
      config: {
        ...channel.config,
        levelSensors: Array.from({length: 10}, (_, index) => ({channelId: index + 1, fillLevel: index + 1})),
      },
    };

    const wrapper = mountParams(fullChannel, pinia);

    expect(wrapper.findComponent({name: 'ChannelsDropdown'}).props('disabled')).toBe(true);
    wrapper.unmount();
  });
});

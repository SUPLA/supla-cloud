import {describe, expect, it} from 'vitest';
import {isSuplanReferenceCandidate} from '@/channels/suplan-reference-candidates';
import ChannelFunction from '@/common/enums/channel-function';
import {mount} from '@vue/test-utils';
import HvacParams from '@/channels/params/channel-params-hvac-thermostat.vue';
import {createPinia} from 'pinia';
import {useDevicesStore} from '@/stores/devices-store';

describe('SupLAN reference candidates', () => {
  const destination = {id: 10, iodeviceId: 2};
  const channel = (id, type, fn, device = 2) => ({
    id,
    iodeviceId: device,
    type: {name: type},
    functionId: ChannelFunction[fn],
    function: {name: fn},
  });

  it('uses the role type and function matrix without enabling remote references', () => {
    expect(isSuplanReferenceCandidate(destination, channel(11, 'THERMOMETER', 'THERMOMETER'), 'mainThermometerChannelId')).toBe(true);
    expect(isSuplanReferenceCandidate(destination, channel(11, 'THERMOMETERDS18B20', 'THERMOMETER'), 'mainThermometerChannelId')).toBe(false);
    expect(isSuplanReferenceCandidate(destination, channel(11, 'THERMOMETER', 'THERMOMETER', 3), 'mainThermometerChannelId')).toBe(false);
    expect(isSuplanReferenceCandidate(destination, channel(11, 'RELAY', 'PUMPSWITCH'), 'pumpSwitchChannelId')).toBe(true);
    expect(isSuplanReferenceCandidate(destination, channel(11, 'RELAY2XG5LA1A', 'PUMPSWITCH'), 'pumpSwitchChannelId')).toBe(false);
    expect(isSuplanReferenceCandidate(destination, channel(11, 'SENSORNO', 'NONE'), 'binarySensorChannelId')).toBe(false);
    expect(isSuplanReferenceCandidate(destination, channel(11, 'SENSORNO', 'SMOKE_SENSOR'), 'binarySensorChannelId')).toBe(true);
    expect(isSuplanReferenceCandidate(destination, channel(10, 'HVAC', 'HVAC_THERMOSTAT'), 'masterThermostatChannelId')).toBe(false);
  });

  it('allows supported remote HVAC references and source-first bindings only when both devices support SupLAN', () => {
    const remote = channel(11, 'THERMOMETER', 'THERMOMETER', 3);
    const devices = {2: {flags: {suplanSupported: true}}, 3: {flags: {suplanSupported: true}}};
    expect(isSuplanReferenceCandidate(destination, remote, 'mainThermometerChannelId', devices)).toBe(true);
    expect(isSuplanReferenceCandidate(destination, remote, 'auxThermometerChannelId', devices)).toBe(true);
    expect(isSuplanReferenceCandidate(destination, channel(12, 'SENSORNO', 'SMOKE_SENSOR', 3), 'binarySensorChannelId', devices)).toBe(true);
    expect(isSuplanReferenceCandidate(destination, channel(13, 'HVAC', 'HVAC_THERMOSTAT', 3), 'masterThermostatChannelId', devices)).toBe(true);
    expect(isSuplanReferenceCandidate(destination, channel(14, 'RELAY', 'PUMPSWITCH', 3), 'pumpSwitchChannelId', devices)).toBe(true);
    expect(isSuplanReferenceCandidate(destination, channel(15, 'RELAY', 'HEATORCOLDSOURCESWITCH', 3), 'heatOrColdSourceSwitchChannelId', devices)).toBe(true);
    expect(isSuplanReferenceCandidate(destination, remote, 'mainThermometerChannelId', {2: devices[2]})).toBe(false);
    expect(isSuplanReferenceCandidate(destination, channel(14, 'RELAY', 'PUMPSWITCH', 3), 'pumpSwitchChannelId', {2: devices[2]})).toBe(false);
  });

  it('allows only remote flood sensors when both devices support SupLAN', () => {
    const remoteFlood = channel(11, 'SENSORNO', 'FLOOD_SENSOR', 3);
    const devices = {2: {flags: {suplanSupported: true}}, 3: {flags: {suplanSupported: true}}};

    expect(isSuplanReferenceCandidate(destination, remoteFlood, 'floodSensorChannelIds', devices)).toBe(true);
    expect(isSuplanReferenceCandidate(destination, channel(12, 'SENSORNO', 'SMOKE_SENSOR', 3), 'floodSensorChannelIds', devices)).toBe(false);
    expect(isSuplanReferenceCandidate(destination, remoteFlood, 'floodSensorChannelIds', {2: devices[2]})).toBe(false);
    expect(isSuplanReferenceCandidate(destination, remoteFlood, 'floodSensorChannelIds', {})).toBe(false);
  });
});

it('allows remote candidates in the four HVAC read selectors', async () => {
  const channel = {
    id: 10,
    iodeviceId: 2,
    function: {name: 'HVAC_THERMOSTAT'},
    config: {
      subfunction: 'HEAT',
      temperatures: {freezeProtection: 5, heatProtection: 35},
      temperatureConstraints: {},
      availableAlgorithms: [],
      heatingModeAvailable: true,
      coolingModeAvailable: true,
      masterThermostatAvailable: true,
      pumpSwitchAvailable: true,
      heatOrColdSourceSwitchAvailable: true,
    },
  };
  const wrapper = mount(HvacParams, {
    props: {channel},
    global: {
      plugins: [createPinia()],
      stubs: {
        ChannelsIdDropdown: {name: 'ChannelsIdDropdown', props: ['value', 'params', 'filter'], template: '<div />'},
        AccordionRoot: {template: '<div><slot /></div>'},
        AccordionItem: {template: '<div><slot /></div>'},
        TransitionExpand: {template: '<div><slot /></div>'},
        SameDifferentThanMasterThermostat: true,
        SimpleDropdown: true,
        Toggler: true,
      },
    },
  });
  const selectors = wrapper.findAllComponents({name: 'ChannelsIdDropdown'});
  expect(selectors).toHaveLength(6);
  expect(selectors.filter((selector) => !selector.props('params').includes('deviceIds=2'))).toHaveLength(6);
  const main = selectors[1];
  expect(main.props('filter')({id: 20, iodeviceId: 2, type: {name: 'THERMOMETERDS18B20'}, function: {name: 'THERMOMETER'}})).toBe(false);
  await main.vm.$emit('input', 42);
  expect(channel.config.mainThermometerChannelId).toBe(42);
  expect(wrapper.emitted('change')).toHaveLength(1);
  wrapper.unmount();
});

it('queries account-visible relay candidates while preserving local-first selector order', async () => {
  const channel = {
    id: 10,
    iodeviceId: 2,
    function: {name: 'HVAC_THERMOSTAT'},
    config: {
      subfunction: 'HEAT',
      temperatures: {freezeProtection: 5, heatProtection: 35},
      temperatureConstraints: {},
      availableAlgorithms: [],
      heatingModeAvailable: true,
      coolingModeAvailable: true,
      pumpSwitchAvailable: true,
      heatOrColdSourceSwitchAvailable: true,
    },
  };
  const wrapper = mount(HvacParams, {
    props: {channel},
    global: {
      plugins: [createPinia()],
      stubs: {
        ChannelsIdDropdown: {name: 'ChannelsIdDropdown', props: ['value', 'params', 'filter', 'sort'], template: '<div />'},
        AccordionRoot: {template: '<div><slot /></div>'},
        AccordionItem: {template: '<div><slot /></div>'},
        TransitionExpand: {template: '<div><slot /></div>'},
        SameDifferentThanMasterThermostat: true,
        SimpleDropdown: true,
        Toggler: true,
      },
    },
  });
  const selectors = wrapper.findAllComponents({name: 'ChannelsIdDropdown'});
  const pump = selectors.find((selector) => selector.props('params').includes('PUMPSWITCH'));
  const hocs = selectors.find((selector) => selector.props('params').includes('HEATORCOLDSOURCESWITCH'));
  expect(pump.props('params')).not.toContain('deviceIds=2');
  expect(hocs.props('params')).not.toContain('deviceIds=2');
  expect(pump.props('sort')({iodeviceId: 3}, {iodeviceId: 2})).toBe(1);
  await pump.vm.$emit('input', 42);
  expect(channel.config.pumpSwitchChannelId).toBe(42);
  expect(wrapper.emitted('change')).toHaveLength(1);
  wrapper.unmount();
});

it('shows remote-only relay selectors for SupLAN HVAC while preserving selected values and read-only state', () => {
  const channel = {
    id: 10,
    iodeviceId: 2,
    function: {name: 'HVAC_THERMOSTAT'},
    config: {
      subfunction: 'HEAT',
      temperatures: {freezeProtection: 5, heatProtection: 35},
      temperatureConstraints: {},
      availableAlgorithms: [],
      heatingModeAvailable: true,
      coolingModeAvailable: true,
      pumpSwitchAvailable: false,
      heatOrColdSourceSwitchAvailable: false,
      pumpSwitchChannelId: 42,
      heatOrColdSourceSwitchChannelId: 43,
      readOnlyConfigFields: ['pumpSwitchChannelId', 'heatOrColdSourceSwitchChannelId'],
    },
  };
  const pinia = createPinia();
  useDevicesStore(pinia).all[2] = {id: 2, flags: {suplanSupported: true}};
  const wrapper = mount(HvacParams, {
    props: {channel},
    global: {
      plugins: [pinia],
      stubs: {
        ChannelsIdDropdown: {
          name: 'ChannelsIdDropdown',
          props: ['value', 'params', 'disabled'],
          template: '<div />',
        },
        AccordionRoot: {template: '<div><slot /></div>'},
        AccordionItem: {template: '<div><slot /></div>'},
        TransitionExpand: {template: '<div><slot /></div>'},
        SameDifferentThanMasterThermostat: true,
        SimpleDropdown: true,
        Toggler: true,
      },
    },
  });
  const selectors = wrapper.findAllComponents({name: 'ChannelsIdDropdown'});
  const pump = selectors.find((selector) => selector.props('params').includes('PUMPSWITCH'));
  const hocs = selectors.find((selector) => selector.props('params').includes('HEATORCOLDSOURCESWITCH'));
  expect(pump).toBeDefined();
  expect(hocs).toBeDefined();
  expect(pump.props('value')).toBe(42);
  expect(hocs.props('value')).toBe(43);
  expect(pump.props('disabled')).toBe(true);
  expect(hocs.props('disabled')).toBe(true);
  wrapper.unmount();
});

it('shows first-time remote relay selectors when local availability is false and no binding is selected', () => {
  const channel = {
    id: 10,
    iodeviceId: 2,
    function: {name: 'HVAC_THERMOSTAT'},
    config: {
      subfunction: 'HEAT',
      temperatures: {freezeProtection: 5, heatProtection: 35},
      temperatureConstraints: {},
      availableAlgorithms: [],
      heatingModeAvailable: true,
      coolingModeAvailable: true,
      pumpSwitchAvailable: false,
      heatOrColdSourceSwitchAvailable: false,
      pumpSwitchChannelId: null,
      heatOrColdSourceSwitchChannelId: null,
    },
  };
  const pinia = createPinia();
  useDevicesStore(pinia).all[2] = {id: 2, flags: {suplanSupported: true}};
  const wrapper = mount(HvacParams, {
    props: {channel},
    global: {
      plugins: [pinia],
      stubs: {
        ChannelsIdDropdown: {
          name: 'ChannelsIdDropdown',
          props: ['value', 'params'],
          template: '<div />',
        },
        AccordionRoot: {template: '<div><slot /></div>'},
        AccordionItem: {template: '<div><slot /></div>'},
        TransitionExpand: {template: '<div><slot /></div>'},
        SameDifferentThanMasterThermostat: true,
        SimpleDropdown: true,
        Toggler: true,
      },
    },
  });

  const selectors = wrapper.findAllComponents({name: 'ChannelsIdDropdown'});
  const pump = selectors.find((selector) => selector.props('params').includes('PUMPSWITCH'));
  const hocs = selectors.find((selector) => selector.props('params').includes('HEATORCOLDSOURCESWITCH'));
  expect(pump).toBeDefined();
  expect(hocs).toBeDefined();
  expect(pump.props('value')).toBeNull();
  expect(hocs.props('value')).toBeNull();
  wrapper.unmount();
});

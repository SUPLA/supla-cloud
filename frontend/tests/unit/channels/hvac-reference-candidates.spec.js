import {describe, expect, it} from 'vitest';
import {isHvacReferenceCandidate} from '@/channels/hvac/hvac-reference-candidates';
import {mount} from '@vue/test-utils';
import HvacParams from '@/channels/params/channel-params-hvac-thermostat.vue';
import {createPinia} from 'pinia';

describe('local HVAC reference candidates', () => {
  const destination = {id: 10, iodeviceId: 2};
  const channel = (id, type, fn, device = 2) => ({id, iodeviceId: device, type: {name: type}, function: {name: fn}});

  it('uses the role type and function matrix without enabling remote references', () => {
    expect(isHvacReferenceCandidate(destination, channel(11, 'THERMOMETER', 'THERMOMETER'), 'mainThermometerChannelId')).toBe(true);
    expect(isHvacReferenceCandidate(destination, channel(11, 'THERMOMETERDS18B20', 'THERMOMETER'), 'mainThermometerChannelId')).toBe(false);
    expect(isHvacReferenceCandidate(destination, channel(11, 'THERMOMETER', 'THERMOMETER', 3), 'mainThermometerChannelId')).toBe(false);
    expect(isHvacReferenceCandidate(destination, channel(11, 'RELAY', 'PUMPSWITCH'), 'pumpSwitchChannelId')).toBe(true);
    expect(isHvacReferenceCandidate(destination, channel(11, 'RELAY2XG5LA1A', 'PUMPSWITCH'), 'pumpSwitchChannelId')).toBe(false);
    expect(isHvacReferenceCandidate(destination, channel(11, 'SENSORNO', 'NONE'), 'binarySensorChannelId')).toBe(false);
    expect(isHvacReferenceCandidate(destination, channel(11, 'SENSORNO', 'SMOKE_SENSOR'), 'binarySensorChannelId')).toBe(true);
    expect(isHvacReferenceCandidate(destination, channel(10, 'HVAC', 'HVAC_THERMOSTAT'), 'masterThermostatChannelId')).toBe(false);
  });

  it('allows supported remote HVAC read references but not source-first bindings', () => {
    const remote = channel(11, 'THERMOMETER', 'THERMOMETER', 3);
    const devices = {2: {flags: {suplanSupported: true}}, 3: {flags: {suplanSupported: true}}};
    expect(isHvacReferenceCandidate(destination, remote, 'mainThermometerChannelId', devices)).toBe(true);
    expect(isHvacReferenceCandidate(destination, remote, 'auxThermometerChannelId', devices)).toBe(true);
    expect(isHvacReferenceCandidate(destination, channel(12, 'SENSORNO', 'SMOKE_SENSOR', 3), 'binarySensorChannelId', devices)).toBe(true);
    expect(isHvacReferenceCandidate(destination, channel(13, 'HVAC', 'HVAC_THERMOSTAT', 3), 'masterThermostatChannelId', devices)).toBe(true);
    expect(isHvacReferenceCandidate(destination, channel(14, 'RELAY', 'PUMPSWITCH', 3), 'pumpSwitchChannelId', devices)).toBe(false);
    expect(isHvacReferenceCandidate(destination, remote, 'mainThermometerChannelId', {2: devices[2]})).toBe(false);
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
  expect(selectors.filter((selector) => !selector.props('params').includes('deviceIds=2'))).toHaveLength(4);
  const main = selectors[1];
  expect(main.props('filter')({id: 20, iodeviceId: 2, type: {name: 'THERMOMETERDS18B20'}, function: {name: 'THERMOMETER'}})).toBe(false);
  await main.vm.$emit('input', 42);
  expect(channel.config.mainThermometerChannelId).toBe(42);
  expect(wrapper.emitted('change')).toHaveLength(1);
  wrapper.unmount();
});

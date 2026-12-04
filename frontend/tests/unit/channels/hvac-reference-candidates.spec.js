import {describe, expect, it} from 'vitest';
import {isHvacReferenceCandidate} from '@/channels/hvac/hvac-reference-candidates';
import {mount} from '@vue/test-utils';
import HvacParams from '@/channels/params/channel-params-hvac-thermostat.vue';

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
});

it('keeps the six selectors local and applies the role filter when editing', async () => {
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
  expect(selectors.every((selector) => selector.props('params').includes('deviceIds=2'))).toBe(true);
  const main = selectors[1];
  expect(main.props('filter')({id: 20, iodeviceId: 2, type: {name: 'THERMOMETERDS18B20'}, function: {name: 'THERMOMETER'}})).toBe(false);
  await main.vm.$emit('input', 42);
  expect(channel.config.mainThermometerChannelId).toBe(42);
  expect(wrapper.emitted('change')).toHaveLength(1);
  wrapper.unmount();
});

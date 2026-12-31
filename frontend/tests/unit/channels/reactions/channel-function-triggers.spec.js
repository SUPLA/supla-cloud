import ChannelFunction from '@/common/enums/channel-function';
import {findTriggerDefinition, getTriggerDefinitionsForChannel, reactionTriggerCaption} from '@/channels/reactions/channel-function-triggers';

describe('ChannelFunctionTriggers', () => {
  describe('channelFunctionTriggerCaption', () => {
    const tests = [
      ['When the temperature will be = 20°C', ChannelFunction.THERMOMETER, {on_change_to: {eq: 20, name: 'temperature'}}],
      ['When the humidity will be = 20%', ChannelFunction.HUMIDITY, {on_change_to: {eq: 20, name: 'humidity'}}],
      ['When the temperature will be ≠ 30°C', ChannelFunction.HUMIDITYANDTEMPERATURE, {on_change_to: {ne: 30, name: 'temperature'}}],
      ['When the humidity will be ≠ 30%', ChannelFunction.HUMIDITYANDTEMPERATURE, {on_change_to: {ne: 30, name: 'humidity'}}],
      ['When the temperature changes', ChannelFunction.THERMOMETER, {on_change: {name: 'temperature'}}],
      ['When the garage door will be opened', ChannelFunction.OPENINGSENSOR_GARAGEDOOR, {on_change_to: {eq: 'open'}}],
      ['When the garage door will be opened or closed', ChannelFunction.OPENINGSENSOR_GARAGEDOOR, {on_change: {}}],
      ['When the device is turned off', ChannelFunction.LIGHTSWITCH, {on_change_to: {eq: 'off'}}],
      ['When the voltage will be > 230V', ChannelFunction.ELECTRICITYMETER, {on_change_to: {gt: 230, name: 'voltage1'}}],
      ['When the text value will be = hello', ChannelFunction.GENERAL_PURPOSE_TEXT, {on_change_to: {eq: 'hello'}}],
      ['When the text value will be ≠ hello', ChannelFunction.GENERAL_PURPOSE_TEXT, {on_change_to: {ne: 'hello'}}],
      ['When the text value remains unchanged after a change (30 s)', ChannelFunction.GENERAL_PURPOSE_TEXT, {on_change: {duration_sec: 30}}],
      ['When the text value changes', ChannelFunction.GENERAL_PURPOSE_TEXT, {on_change: {duration_sec: 0}}],
      ['When the condition is met', ChannelFunction.HUMIDITY, {}],
    ];

    it.each(tests)('humanizes trigger to %p', (expectedText, functionId, trigger) => {
      const reaction = {
        owningChannel: {functionId, config: {}},
        trigger,
      };
      const humanized = reactionTriggerCaption(reaction, {
        $t: (t, p = {}) => {
          return t.replace('{field}', p.field).replace('{value}', p.value).replace('{operator}', p.operator);
        },
      });
      expect(humanized).toEqual(expectedText);
    });
  });

  it('handles missing channel data and empty or malformed container slots', () => {
    expect(reactionTriggerCaption({owningChannel: null, trigger: {on_change: {}}})).toBe('When the condition is met');
    const channel = {functionId: ChannelFunction.CONTAINER, config: {levelSensors: [null, {}, {fillLevel: 10}]}};
    expect(findTriggerDefinition(channel, {on_change_to: {eq: 'on', name: 'invalid_sensor_state'}})).toBeUndefined();
    expect(() =>
      reactionTriggerCaption({
        owningChannel: {
          functionId: ChannelFunction.CONTAINER,
          config: {levelSensors: [null, {}, {fillLevel: 10}]},
        },
        trigger: {on_change_to: {gt: 10}},
      })
    ).not.toThrow();
  });

  describe('getTriggerDefinitionsForChannel', () => {
    it('adds delayed no-change trigger for general purpose text', () => {
      const definitions = getTriggerDefinitionsForChannel({functionId: ChannelFunction.GENERAL_PURPOSE_TEXT, config: {}});
      const definition = definitions.find((trigger) => trigger.caption()?.includes('remains unchanged'));

      expect(definition).toBeDefined();
      expect(definition.def()).toEqual({on_change: {duration_sec: 10}});
      expect(definition.test({on_change: {duration_sec: 5}})).toBe(true);
      expect(definition.test({on_change: {duration_sec: 0}})).toBe(false);
      expect(definition.test({on_change: null})).toBe(false);
      expect(definition.test({on_change: {}})).toBe(false);

      const textComparison = definitions.find((trigger) => trigger.caption()?.includes('equal to a given value'));
      expect(textComparison.test({on_change_to: {ne: 'hello'}})).toBe(true);
    });
  });
});

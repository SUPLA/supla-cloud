import {describe, expect, it} from 'vitest';
import ChannelFunctionAction from '@/common/enums/channel-function-action';

describe('channel mode action parameters', () => {
  it('requires valid AT mode and temporary unlock duration', () => {
    const action = ChannelFunctionAction.SET_AT_PARAMETERS;
    expect(ChannelFunctionAction.requiresParams(action)).toBe(true);
    expect(ChannelFunctionAction.paramsValid(action, {})).toBe(false);
    expect(ChannelFunctionAction.paramsValid(action, {mode: 'CMD_TEMPORARY_UNLOCK', durationSec: 64800})).toBe(true);
    expect(ChannelFunctionAction.paramsValid(action, {mode: 'CMD_TEMPORARY_UNLOCK', durationSec: 64801})).toBe(false);
    expect(ChannelFunctionAction.paramsValid(action, {mode: 'LOCKED', durationSec: 0})).toBe(false);
    expect(ChannelFunctionAction.paramsValid(action, {mode: 'CMD_WEEKLY_SCHEDULE'})).toBe(false);
  });

  it('accepts relay modes but no duration or command mode', () => {
    const action = ChannelFunctionAction.SET_RELAY_PARAMETERS;
    expect(ChannelFunctionAction.requiresParams(action)).toBe(true);
    expect(ChannelFunctionAction.paramsValid(action, {mode: 'FORCED_ON'})).toBe(true);
    expect(ChannelFunctionAction.paramsValid(action, {mode: 'FORCED_ON', durationSec: 0})).toBe(false);
    expect(ChannelFunctionAction.paramsValid(action, {mode: 'CMD_SWITCH_TO_MANUAL'})).toBe(false);
  });
});

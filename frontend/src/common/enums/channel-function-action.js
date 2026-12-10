const ChannelFunctionAction = Object.freeze({
  READ: 1000,
  SET: 2000,
  EXECUTE: 3000,
  INTERRUPT: 3001,
  INTERRUPT_AND_EXECUTE: 3002,
  OPEN: 10,
  CLOSE: 20,
  SHUT: 30,
  REVEAL: 40,
  REVEAL_PARTIALLY: 50,
  SHUT_PARTIALLY: 51,
  TURN_ON: 60,
  TURN_OFF: 70,
  TURN_OFF_WITH_DURATION: 235,
  SET_RGBW_PARAMETERS: 80,
  OPEN_CLOSE: 90,
  STOP: 100,
  TOGGLE: 110,
  OPEN_PARTIALLY: 120,
  CLOSE_PARTIALLY: 130,
  UP_OR_STOP: 140,
  DOWN_OR_STOP: 150,
  STEP_BY_STEP: 160,
  ENABLE: 200,
  DISABLE: 210,
  SEND: 220,
  COPY: 10100,
  AT_FORWARD_OUTSIDE: 10000,
  AT_DISABLE_LOCAL_FUNCTION: 10200,

  SWITCH_TO_PROGRAM_MODE: 231,
  SWITCH_TO_MANUAL_MODE: 232,
  HVAC_SET_TEMPERATURES: 233,
  HVAC_SET_TEMPERATURE: 234,
  SET_AT_PARAMETERS: 236,
  SET_RELAY_PARAMETERS: 237,

  requiresParams(actionId) {
    return [
      ChannelFunctionAction.SET,
      ChannelFunctionAction.REVEAL_PARTIALLY,
      ChannelFunctionAction.SHUT_PARTIALLY,
      ChannelFunctionAction.SET_RGBW_PARAMETERS,
      ChannelFunctionAction.TURN_OFF_WITH_DURATION,
      ChannelFunctionAction.HVAC_SET_TEMPERATURE,
      ChannelFunctionAction.HVAC_SET_TEMPERATURES,
      ChannelFunctionAction.SET_AT_PARAMETERS,
      ChannelFunctionAction.SET_RELAY_PARAMETERS,
      ChannelFunctionAction.OPEN_PARTIALLY,
      ChannelFunctionAction.CLOSE_PARTIALLY,
      ChannelFunctionAction.COPY,
      ChannelFunctionAction.SEND,
    ].includes(actionId);
  },

  paramsValid(actionId, params) {
    if (!params && ChannelFunctionAction.requiresParams(actionId)) {
      return false;
    }
    switch (actionId) {
      case ChannelFunctionAction.SET:
        return params.transparent?.length > 0 || params.opaque?.length > 0;
      case ChannelFunctionAction.SET_RGBW_PARAMETERS:
        return !!(
          params.brightness >= 0 ||
          params.brightness <= 100 ||
          params.color ||
          params.color_brightness >= 0 ||
          params.color_brightness <= 100 ||
          params.white_temperature >= 0 ||
          params.white_temperature <= 100 ||
          (params.rgbw_command && params.rgbw_command !== 'NOT_SET')
        );
      case ChannelFunctionAction.REVEAL_PARTIALLY:
      case ChannelFunctionAction.SHUT_PARTIALLY:
      case ChannelFunctionAction.OPEN_PARTIALLY:
      case ChannelFunctionAction.CLOSE_PARTIALLY:
        return (params.percentage >= -100 && params.percentage <= 100) || (params.tilt >= -100 && params.tilt <= 100);
      case ChannelFunctionAction.COPY:
        return !!params.sourceChannelId;
      case ChannelFunctionAction.SEND:
        return !!(params.body && params.accessIds?.length > 0);
      case ChannelFunctionAction.HVAC_SET_TEMPERATURES:
        return Number.isFinite(params.temperatureHeat) || Number.isFinite(params.temperatureCool);
      case ChannelFunctionAction.HVAC_SET_TEMPERATURE:
        return Number.isFinite(params.temperature);
      case ChannelFunctionAction.SET_AT_PARAMETERS:
        return (
          ['NOT_SET', 'LOCKED', 'LOCKED_TEMPORARY_UNLOCK_ALLOWED', 'CMD_TEMPORARY_UNLOCK'].includes(params.mode) &&
          (params.durationSec === undefined ||
            (params.mode === 'CMD_TEMPORARY_UNLOCK' && Number.isInteger(params.durationSec) && params.durationSec >= 0 && params.durationSec <= 64800))
        );
      case ChannelFunctionAction.SET_RELAY_PARAMETERS:
        return ['NOT_SET', 'START_ON', 'START_OFF', 'FORCED_ON', 'FORCED_OFF', 'AUTOMATIC'].includes(params.mode) && params.durationSec === undefined;
      default:
        return true;
    }
  },

  availableInSchedules(actionId) {
    return ![
      ChannelFunctionAction.OPEN_CLOSE,
      ChannelFunctionAction.TOGGLE,
      ChannelFunctionAction.STOP,
      ChannelFunctionAction.UP_OR_STOP,
      ChannelFunctionAction.DOWN_OR_STOP,
      ChannelFunctionAction.STEP_BY_STEP,
      ChannelFunctionAction.SEND,
      ChannelFunctionAction.HVAC_SET_TEMPERATURE,
      ChannelFunctionAction.HVAC_SET_TEMPERATURES,
    ].includes(actionId);
  },
});

export default ChannelFunctionAction;

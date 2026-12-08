import ChannelFunction from '@/common/enums/channel-function';

const binaryFunctions = [
  ChannelFunction.OPENINGSENSOR_GATEWAY,
  ChannelFunction.OPENINGSENSOR_GATE,
  ChannelFunction.OPENINGSENSOR_GARAGEDOOR,
  ChannelFunction.OPENINGSENSOR_DOOR,
  ChannelFunction.NOLIQUIDSENSOR,
  ChannelFunction.OPENINGSENSOR_ROLLERSHUTTER,
  ChannelFunction.OPENINGSENSOR_ROOFWINDOW,
  ChannelFunction.OPENINGSENSOR_WINDOW,
  ChannelFunction.HOTELCARDSENSOR,
  ChannelFunction.ALARM_ARMAMENT_SENSOR,
  ChannelFunction.MAILSENSOR,
  ChannelFunction.CONTAINER_LEVEL_SENSOR,
  ChannelFunction.FLOOD_SENSOR,
  ChannelFunction.MOTION_SENSOR,
  ChannelFunction.BINARY_SENSOR,
  ChannelFunction.SMOKE_SENSOR,
  ChannelFunction.CARBON_MONOXIDE_SENSOR,
  ChannelFunction.GAS_SENSOR,
];

export function isSuplanReferenceCandidate(destination, candidate, role, devices = {}) {
  if (!candidate || candidate.id === destination.id) {
    return false;
  }
  if (candidate.iodeviceId !== destination.iodeviceId) {
    if (
      ![
        'mainThermometerChannelId',
        'auxThermometerChannelId',
        'binarySensorChannelId',
        'floodSensorChannelIds',
        'masterThermostatChannelId',
        'pumpSwitchChannelId',
        'heatOrColdSourceSwitchChannelId',
      ].includes(role) ||
      !devices[destination.iodeviceId]?.flags?.suplanSupported ||
      !devices[candidate.iodeviceId]?.flags?.suplanSupported ||
      devices[destination.iodeviceId]?.isVirtual ||
      devices[candidate.iodeviceId]?.isVirtual ||
      candidate.isVirtual
    ) {
      return false;
    }
  }
  const type = candidate.type?.name;
  const fn = candidate.function?.name;
  switch (role) {
    case 'mainThermometerChannelId':
    case 'auxThermometerChannelId':
      return ['THERMOMETER', 'HUMIDITYANDTEMPSENSOR'].includes(type) && ['THERMOMETER', 'HUMIDITYANDTEMPERATURE'].includes(fn);
    case 'binarySensorChannelId':
      return type === 'SENSORNO' && binaryFunctions.includes(candidate.functionId ?? ChannelFunction[fn]);
    case 'floodSensorChannelIds':
      return type === 'SENSORNO' && fn === 'FLOOD_SENSOR';
    case 'masterThermostatChannelId':
      return type === 'HVAC' && ['HVAC_THERMOSTAT', 'HVAC_THERMOSTAT_HEAT_COOL', 'HVAC_THERMOSTAT_DIFFERENTIAL', 'HVAC_DOMESTIC_HOT_WATER'].includes(fn);
    case 'pumpSwitchChannelId':
      return type === 'RELAY' && fn === 'PUMPSWITCH';
    case 'heatOrColdSourceSwitchChannelId':
      return type === 'RELAY' && fn === 'HEATORCOLDSOURCESWITCH';
    default:
      return false;
  }
}

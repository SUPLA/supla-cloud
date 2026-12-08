const binaryFunctions = [
  'OPENINGSENSOR_GATEWAY',
  'OPENINGSENSOR_GATE',
  'OPENINGSENSOR_GARAGEDOOR',
  'OPENINGSENSOR_DOOR',
  'NOLIQUIDSENSOR',
  'OPENINGSENSOR_ROLLERSHUTTER',
  'OPENINGSENSOR_ROOFWINDOW',
  'OPENINGSENSOR_WINDOW',
  'HOTELCARDSENSOR',
  'ALARM_ARMAMENT_SENSOR',
  'MAILSENSOR',
  'CONTAINER_LEVEL_SENSOR',
  'FLOOD_SENSOR',
  'MOTION_SENSOR',
  'BINARY_SENSOR',
  'SMOKE_SENSOR',
  'CARBON_MONOXIDE_SENSOR',
  'GAS_SENSOR',
];

export function isHvacReferenceCandidate(destination, candidate, role, devices = {}) {
  if (!candidate || candidate.id === destination.id) {
    return false;
  }
  if (candidate.iodeviceId !== destination.iodeviceId) {
    if (
      ![
        'mainThermometerChannelId',
        'auxThermometerChannelId',
        'binarySensorChannelId',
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
      return type === 'SENSORNO' && binaryFunctions.includes(fn);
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

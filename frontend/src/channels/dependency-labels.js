export const dependencyLabels = {
  masterThermostatChannelId_src: 'Master thermostat', // i18n
  masterThermostatChannelId_dest: 'Master thermostat for channel', // i18n
  mainThermometerChannelId_src: 'Main thermometer', // i18n
  mainThermometerChannelId_dest: 'Main thermometer for channel', // i18n
  auxThermometerChannelId_src: 'Aux thermometer', // i18n
  auxThermometerChannelId_dest: 'Aux thermometer for channel', // i18n
  binarySensorChannelId_src: 'Binary sensor', // i18n
  binarySensorChannelId_dest: 'Binary sensor for channel', // i18n
  pumpSwitchChannelId_src: 'Pump switch', // i18n
  pumpSwitchChannelId_dest: 'Pump switch for channel', // i18n
  openingSensorChannelId_src: 'Opening sensor', // i18n
  openingSensorChannelId_dest: 'Opening sensor for channel', // i18n
  openingSensorSecondaryChannelId_src: 'Partial opening sensor', // i18n
  openingSensorSecondaryChannelId_dest: 'Partially opened sensor for channel', // i18n
  heatOrColdSourceSwitchChannelId_src: 'Heat or cold source switch', // i18n
  heatOrColdSourceSwitchChannelId_dest: 'Heat or cold source switch for channel', // i18n
  relatedRelayChannelId_src: 'Associated measured channel', // i18n
  relatedRelayChannelId_dest: 'Associated measurement channel', // i18n
  relatedChannelId_src: 'Action trigger', // i18n
  relatedChannelId_dest: 'Action trigger for channel', // i18n
  floodSensorChannelIds_src: 'Flood sensor', // i18n
  floodSensorChannelIds_dest: 'Flood sensor for valve', // i18n
  levelSensorChannelIds_src: 'Level sensor', // i18n
  levelSensorChannelIds_dest: 'Level sensor for container', // i18n
};

export function configurationFieldLabel(key) {
  let role = key;
  if (/^floodSensor:\d+$/.test(key)) {
    role = 'floodSensorChannelIds';
  } else if (/^sensor:\d+$/.test(key)) {
    role = 'levelSensorChannelIds';
  }
  return dependencyLabels[`${role}_src`];
}

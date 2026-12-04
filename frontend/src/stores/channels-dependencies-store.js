import {defineStore} from 'pinia';
import {useChannelsStore} from '@/stores/channels-store';
import {computed} from 'vue';

const hiddenRelations = ['relatedMeterChannelId'];

export const useChannelsDependenciesStore = defineStore('channelsDependencies', () => {
  const channelsStore = useChannelsStore();

  const dependencies = computed(() => {
    return Object.values(
      channelsStore.list.reduce((acc, channel) => {
        const config = channel?.config || {};
        Object.keys(config)
          .filter((key) => key.endsWith('ChannelId'))
          .filter((key) => !hiddenRelations.includes(key))
          .filter((key) => Number.isInteger(config[key]) && config[key] > 0)
          .map((role) => ({
            id: `ch_${role}_${Math.min(config[role], channel.id)}_${Math.max(config[role], channel.id)}`,
            role,
            channel1Id: channel.id,
            channel2Id: config[role],
          }))
          .forEach((dep) => (acc[dep.id] = dep));
        Object.keys(config)
          .filter((key) => key.endsWith('ChannelIds'))
          .filter((key) => !hiddenRelations.includes(key))
          .filter((key) => Array.isArray(config[key]) && config[key].length > 0)
          .map((role) =>
            config[role]
              .filter((channelId) => Number.isInteger(channelId) && channelId > 0)
              .map((channelId) => ({
                id: `ch_${role}_${Math.min(channelId, channel.id)}_${Math.max(channelId, channel.id)}`,
                role,
                channel1Id: channel.id,
                channel2Id: channelId,
              }))
          )
          .forEach((depList) => depList.forEach((dep) => (acc[dep.id] = dep)));

        // Container sensors are entry-oriented so their canonical references
        // live in sensors[].channelId rather than a *ChannelIds array.
        if (Array.isArray(config.levelSensors)) {
          config.levelSensors.forEach((sensor) => {
            const channelId = sensor?.channelId;
            if (!Number.isInteger(channelId) || channelId <= 0) return;
            const role = 'levelSensorChannelIds';
            const dep = {
              id: `ch_${role}_${Math.min(channelId, channel.id)}_${Math.max(channelId, channel.id)}`,
              role,
              channel1Id: channel.id,
              channel2Id: channelId,
            };
            acc[dep.id] = dep;
          });
        }
        return acc;
      }, {})
    );
  });

  const forChannel = computed(
    () => (channelId) =>
      dependencies.value
        .filter((dep) => dep.channel1Id === channelId || dep.channel2Id === channelId)
        .map((dep) => ({
          id: dep.id,
          role: dep.role,
          channelId: dep.channel1Id === channelId ? dep.channel2Id : dep.channel1Id,
        }))
  );

  const $reset = () => {};

  return {dependencies, forChannel, $reset};
});

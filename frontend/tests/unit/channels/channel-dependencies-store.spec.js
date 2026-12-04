import {beforeEach, describe, expect, it} from 'vitest';
import {createPinia, setActivePinia} from 'pinia';
import {useChannelsStore} from '@/stores/channels-store';
import {useChannelsDependenciesStore} from '@/stores/channels-dependencies-store';

describe('channel dependencies', () => {
  beforeEach(() => setActivePinia(createPinia()));

  it('collects canonical container sensor references and ignores empty or invalid slots', () => {
    const channels = useChannelsStore();
    channels.all = {
      10: {
        id: 10,
        config: {
          levelSensors: [null, {channelId: null}, {channelId: 0}, {channelId: -1}, {channelId: 21}, {channelId: '22'}],
        },
      },
    };
    channels.ids = [10];

    const dependencies = useChannelsDependenciesStore();
    expect(dependencies.forChannel(10)).toEqual([{id: 'ch_levelSensorChannelIds_10_21', role: 'levelSensorChannelIds', channelId: 21}]);
    expect(dependencies.forChannel(21)).toEqual([{id: 'ch_levelSensorChannelIds_10_21', role: 'levelSensorChannelIds', channelId: 10}]);
  });
});

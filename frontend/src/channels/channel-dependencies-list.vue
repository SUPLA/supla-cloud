<template>
  <div v-if="dependencies.length > 0" class="details-page-block">
    <h3 class="text-center">{{ $t('Dependencies') }}</h3>
    <div class="pt-3">
      <ul class="list-group m-0">
        <li v-for="dep in dependencies" :key="dep.id" class="list-group-item">
          <div class="small text-muted">{{ $t(dependencyLabel(dep)) }}</div>
          <router-link v-if="channels[dep.channelId]" :to="{name: 'channel', params: {id: dep.channelId}}">
            {{ channelTitle(channels[dep.channelId]) }}
          </router-link>
          <span v-else>{{ $t('Unavailable channel (ID{id})', {id: dep.channelId}) }}</span>
        </li>
      </ul>
    </div>
  </div>
</template>

<script setup>
  import {useChannelsStore} from '@/stores/channels-store';
  import {computed} from 'vue';
  import {channelTitle} from '@/common/filters';
  import {useChannelsDependenciesStore} from '@/stores/channels-dependencies-store';
  import {storeToRefs} from 'pinia';
  import ChannelType from '@/common/enums/channel-type';
  import {dependencyLabels} from '@/channels/dependency-labels';

  const props = defineProps({
    channel: Object,
  });

  defineOptions({compatConfig: {MODE: 3}});

  const depsStore = useChannelsDependenciesStore();
  const {all: channels} = storeToRefs(useChannelsStore());
  const dependencies = computed(() => depsStore.forChannel(props.channel.id));

  const dependencyLabel = (dep) => {
    let dir = 'src';
    if ([ChannelType.SENSORNO, ChannelType.THERMOMETER, ChannelType.HUMIDITYANDTEMPSENSOR, ChannelType.ACTION_TRIGGER].includes(props.channel.typeId)) {
      dir = 'dest';
    }
    if (
      ['masterThermostatChannelId', 'pumpSwitchChannelId', 'heatOrColdSourceSwitchChannelId'].includes(dep.role) &&
      props.channel.config[dep.role] !== dep.channelId
    ) {
      dir = 'dest';
    }
    if ('relatedRelayChannelId' === dep.role && [ChannelType.RELAY, ChannelType.RELAY2XG5LA1A].includes(props.channel.typeId)) {
      dir = 'dest';
    }
    return dependencyLabels[`${dep.role}_${dir}`] || dependencyLabels[dep.role] || '';
  };
</script>

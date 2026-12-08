<template>
  <div>
    <dl v-if="supportFloodSensors">
      <dd class="valign-top">{{ $t('Flood sensors') }}</dd>
      <dt>
        <div class="mb-3">
          <div v-for="slot in floodSensorSlots" :key="slot.index" class="d-flex align-items-center bottom-border py-2">
            <div class="flex-grow-1">
              <h5 class="my-1">
                {{ slot.channel ? channelTitle(slot.channel) : slot.id === null ? $t('Empty slot') : `ID${slot.id}` }}
              </h5>
              <span v-if="slot.id !== null && (!slot.channel || !isFloodSensor(slot.channel))" role="alert" class="small text-warning">
                {{
                  slot.channel
                    ? $t('This saved channel is not a flood sensor and can only be removed.')
                    : $t('This saved channel is unavailable and can only be removed.')
                }}
              </span>
            </div>
            <div class="pl-3">
              <a class="text-default" @click="handleRemoveSensor(slot.index)">
                <fa icon="trash" />
              </a>
            </div>
          </div>
        </div>
        <span class="small">{{ $t('Choose many') }}</span>
        <ChannelsDropdown :hide-none="true" :params="floodSensorParams" :filter="isFloodSensorCandidate" @input="handleNewSensor" />
      </dt>
    </dl>
    <dl v-if="channel.config.closeValveOnFloodType">
      <dd class="valign-top">
        {{ $t('Auto-close on flood') }}
        <a @click="closeValveOnFloodTypeHelpShown = !closeValveOnFloodTypeHelpShown"><i class="pe-7s-help1"></i></a>
      </dd>
      <dt>
        <!-- i18n: ['closeValveOnFloodType_ALWAYS', 'closeValveOnFloodType_ON_CHANGE'] -->
        <SimpleDropdown v-slot="{value}" v-model="channel.config.closeValveOnFloodType" :options="['ALWAYS', 'ON_CHANGE']" @input="$emit('change')">
          {{ $t(`closeValveOnFloodType_${value}`) }}
        </SimpleDropdown>
        <transition-expand>
          <div v-if="closeValveOnFloodTypeHelpShown" class="well small text-muted p-2 mt-2 display-newlines">
            {{ $t('closeValveOnFloodType_help') }}
          </div>
        </transition-expand>
      </dt>
    </dl>
  </div>
</template>

<script setup>
  import {computed, ref} from 'vue';
  import {useChannelsStore} from '@/stores/channels-store';
  import {useDevicesStore} from '@/stores/devices-store';
  import ChannelsDropdown from '@/devices/channels-dropdown.vue';
  import {channelTitle} from '@/common/filters';
  import TransitionExpand from '@/common/gui/transition-expand.vue';
  import SimpleDropdown from '@/common/gui/simple-dropdown.vue';
  import {isSuplanReferenceCandidate} from '@/channels/suplan-reference-candidates';

  defineOptions({compatConfig: {MODE: 3}});

  const props = defineProps({channel: Object});
  const emit = defineEmits('change');

  const closeValveOnFloodTypeHelpShown = ref(false);

  const channelsStore = useChannelsStore();
  const devicesStore = useDevicesStore();

  const supportFloodSensors = computed(() => props.channel.config.floodSensorChannelIds !== undefined);
  const floodSensorsIds = computed(() => props.channel.config.floodSensorChannelIds || []);
  const floodSensorSlots = computed(() => floodSensorsIds.value.map((id, index) => ({id, index, channel: channelsStore.all[id]})));
  const floodSensorParams = computed(() => ({
    skipIds: floodSensorsIds.value,
    ...(!devicesStore.all[props.channel.iodeviceId]?.flags?.suplanSupported ? {deviceIds: props.channel.iodeviceId} : {}),
    fnc: 'FLOOD_SENSOR',
  }));

  function isFloodSensorCandidate(sensor) {
    return isSuplanReferenceCandidate(props.channel, sensor, 'floodSensorChannelIds', devicesStore.all);
  }

  function handleNewSensor(newSensor) {
    if (!isFloodSensorCandidate(newSensor) || floodSensorsIds.value.includes(newSensor.id)) return;
    const emptySlot = floodSensorsIds.value.indexOf(null);
    if (emptySlot >= 0) {
      props.channel.config.floodSensorChannelIds[emptySlot] = newSensor.id;
    } else if (floodSensorsIds.value.length >= 20) {
      return;
    } else {
      props.channel.config.floodSensorChannelIds = [...floodSensorsIds.value, newSensor.id];
    }
    emit('change');
  }

  function isFloodSensor(sensor) {
    return sensor?.type?.name === 'SENSORNO' && sensor?.function?.name === 'FLOOD_SENSOR';
  }

  function handleRemoveSensor(index) {
    props.channel.config.floodSensorChannelIds.splice(index, 1);
    emit('change');
  }
</script>

<style lang="scss" scoped>
  @use '../../styles/variables' as *;

  .bottom-border {
    border-bottom: 1px solid $supla-grey-light;
    &:last-child {
      border: 0;
    }
  }
</style>

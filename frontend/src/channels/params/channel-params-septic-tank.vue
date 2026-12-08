<template>
  <div>
    <dl>
      <dd class="valign-top">{{ $t('Level sensors') }}</dd>
      <dt>
        <div v-if="levelSensorsDef.length > 0" class="mb-3">
          <div v-for="(lvl, slot) in levelSensorsDef" :key="slot" class="d-flex align-items-center bottom-border py-2">
            <div class="flex-grow-1">
              <h5 class="my-1">
                {{ sensorTitle(lvl) || $t('None') }}
                <small v-if="isMalformedSensorSlot(lvl)" class="text-warning" role="alert">
                  {{ $t('Invalid sensor slot data') }}<template v-if="sensorDiagnostic(lvl)"> ({{ sensorDiagnostic(lvl) }})</template>
                </small>
                <small v-if="sensorId(lvl) && !validSensor(sensorId(lvl))" class="text-warning" role="alert">
                  {{ $t('Selected channel is unavailable or incompatible. Remove it and choose another channel.') }} (ID{{ sensorId(lvl) }})
                </small>
              </h5>
              <dl v-if="isSensorEntry(lvl)">
                <dt>{{ $t('Fill level') }}</dt>
                <dd>
                  <NumberInput v-model="lvl.fillLevel" :min="1" :max="100" suffix=" %" @update:modelValue="levelChanged()" required />
                </dd>
              </dl>
            </div>
            <div class="pl-3">
              <a class="text-default" @click="handleRemoveSensor(slot)">
                <fa icon="trash" />
              </a>
            </div>
          </div>
        </div>
        <span class="small">{{ $t('Choose many') }}</span>
        <ChannelsDropdown
          :hide-none="true"
          :params="levelSensorParams"
          :filter="onlyFreeSensors"
          :sort="(a, b) => (a.iodeviceId !== channel.iodeviceId) - (b.iodeviceId !== channel.iodeviceId)"
          :disabled="!canAddSensor"
          @input="handleNewSensor"
        />
      </dt>
    </dl>
    <!-- i18n: ['tank_alarm_warningAboveLevel', 'tank_alarm_alarmAboveLevel', 'tank_alarm_warningBelowLevel', 'tank_alarm_alarmBelowLevel'] -->
    <!-- i18n: ['tank_alarm_fullRange_warningAboveLevel', 'tank_alarm_fullRange_alarmAboveLevel', 'tank_alarm_fullRange_warningBelowLevel', 'tank_alarm_fullRange_alarmBelowLevel'] -->
    <dl v-for="alarm in availableAlarms" :key="alarm">
      <dd v-if="fillLevelInFullRange">{{ $t(`tank_alarm_fullRange_${alarm}`) }}</dd>
      <dd v-else>{{ $t(`tank_alarm_${alarm}`) }}</dd>
      <dt>
        <div v-if="fillLevelInFullRange" class="d-flex align-items-center ml-2">
          <label class="checkbox2 checkbox2-grey">
            <input
              type="checkbox"
              :checked="channel.config[alarm] !== null"
              @change="
                channel.config[alarm] = channel.config[alarm] === null ? 0 : null;
                emit('change');
              "
            />
          </label>
          <NumberInput
            v-if="channel.config[alarm] !== null"
            v-model="channel.config[alarm]"
            :min="0"
            :max="100"
            suffix=" %"
            @update:modelValue="$emit('change')"
            required
          />
          <input v-else type="text" class="form-control text-center" disabled :placeholder="$t('Disabled')" />
        </div>
        <SimpleDropdown
          v-else-if="availableFillLevelsPerAlarm[alarm].length > 0"
          v-model="channel.config[alarm]"
          :options="[null, ...availableFillLevelsPerAlarm[alarm]]"
          @input="$emit('change')"
        >
          <template #button="{value}">
            <span v-if="value != null">{{ rangeLabel(value, alarm) }}</span>
            <span v-else>{{ $t('Disabled') }}</span>
          </template>
          <template #default="{value}">
            <span v-if="value != null">{{ rangeLabel(value, alarm) }}</span>
            <span v-else>{{ $t('Disabled') }}</span>
          </template>
        </SimpleDropdown>
        <button v-else class="btn btn-default disabled btn-block btn-wrapped" type="button" disabled>{{ $t('Disabled') }}</button>
      </dt>
    </dl>
    <dl>
      <dd>{{ $t('Mute alarm sound without additional auth') }}</dd>
      <dt class="text-center">
        <Toggler v-model="channel.config.muteAlarmSoundWithoutAdditionalAuth" @update:model-value="$emit('change')" />
      </dt>
    </dl>
  </div>
</template>

<script setup>
  import {computed} from 'vue';
  import {useChannelsStore} from '@/stores/channels-store';
  import ChannelsDropdown from '@/devices/channels-dropdown.vue';
  import {channelTitle} from '@/common/filters';
  import NumberInput from '@/common/number-input.vue';
  import {uniq} from 'lodash';
  import Toggler from '../../common/gui/toggler.vue';
  import {useChannelsDependenciesStore} from '@/stores/channels-dependencies-store';
  import {useDevicesStore} from '@/stores/devices-store';
  import SimpleDropdown from '@/common/gui/simple-dropdown.vue';
  import {isSuplanReferenceCandidate} from '@/channels/suplan-reference-candidates';

  defineOptions({compatConfig: {MODE: 3}});

  const props = defineProps({channel: Object});
  const emit = defineEmits('change');

  const channelsStore = useChannelsStore();
  const devicesStore = useDevicesStore();
  const dependenciesStore = useChannelsDependenciesStore();
  const validSensor = (id) => {
    const sensor = channelsStore.all[id];
    return isSuplanReferenceCandidate(props.channel, sensor, 'binarySensorChannelId', devicesStore.all);
  };
  const sensorId = (sensor) => sensor?.channelId;
  const isSensorEntry = (sensor) => sensor !== null && typeof sensor === 'object' && !Array.isArray(sensor);
  const isMalformedSensorSlot = (sensor) => sensor != null && !isSensorEntry(sensor);
  const sensorDiagnostic = (sensor) => (['string', 'number', 'boolean'].includes(typeof sensor) ? String(sensor) : '');
  const isReusableSensorSlot = (sensor) => sensor === null || (isSensorEntry(sensor) && Object.hasOwn(sensor, 'channelId') && sensor.channelId === null);
  const sensorTitle = (sensor) => {
    const channel = channelsStore.all[sensorId(sensor)];
    return channel ? channelTitle(channel) : null;
  };

  const levelSensorsIds = computed(() => props.channel.config.levelSensors?.map(sensorId) || []);
  const levelSensorParams = computed(() => ({
    skipIds: levelSensorsIds.value,
    ...(!devicesStore.all[props.channel.iodeviceId]?.flags?.suplanSupported ? {deviceIds: props.channel.iodeviceId} : {}),
    type: 'SENSORNO',
  }));
  const occupiedLevelSensors = computed(() => levelSensorsDef.value.filter((sensor) => sensor?.channelId != null).length);
  const canAddSensor = computed(
    () => occupiedLevelSensors.value < 10 && (levelSensorsDef.value.length < 10 || levelSensorsDef.value.some(isReusableSensorSlot))
  );
  const levelSensorsDef = computed({
    get() {
      return props.channel.config.levelSensors || [];
    },
    set(value) {
      props.channel.config.levelSensors = value;
      emit('change');
    },
  });
  const availableFillLevels = computed(() =>
    uniq([0, ...levelSensorsDef.value.map((def) => Number(def?.fillLevel)).filter(Number.isFinite)]).sort((a, b) => a - b)
  );
  const fillLevelInFullRange = computed(() => props.channel.config.fillLevelReportingInFullRange);

  const availableFillLevelsPerAlarm = computed(() => ({
    alarmAboveLevel: availableFillLevels.value.filter(
      (fl) => fl > (props.channel.config.warningAboveLevel || props.channel.config.warningBelowLevel || props.channel.config.alarmBelowLevel || 0)
    ),
    warningAboveLevel: availableFillLevels.value.filter(
      (fl) => fl > (props.channel.config.warningBelowLevel || props.channel.config.alarmBelowLevel || 0) && fl < (props.channel.config.alarmAboveLevel || 101)
    ),
    warningBelowLevel: availableFillLevels.value
      .filter(
        (fl) =>
          fl !== props.channel.config.alarmBelowLevel &&
          fl > (props.channel.config.alarmBelowLevel || -1) &&
          fl <
            (props.channel.config.warningAboveLevel || props.channel.config.alarmAboveLevel || availableFillLevels.value[availableFillLevels.value.length - 1])
      )
      .reverse(),
    alarmBelowLevel: availableFillLevels.value
      .filter(
        (fl) =>
          fl !== props.channel.config.warningBelowLevel &&
          fl <
            (props.channel.config.warningBelowLevel ||
              props.channel.config.warningAboveLevel ||
              props.channel.config.alarmAboveLevel ||
              availableFillLevels.value[availableFillLevels.value.length - 1])
      )
      .reverse(),
  }));

  const availableAlarms = ['alarmAboveLevel', 'warningAboveLevel', 'warningBelowLevel', 'alarmBelowLevel'];

  function levelChanged() {
    availableAlarms.forEach((alarm) => {
      if (props.channel.config[alarm] != null && !availableFillLevels.value.includes(props.channel.config[alarm])) {
        props.channel.config[alarm] = null;
      }
    });
    emit('change');
  }

  function handleNewSensor(newSensor) {
    if (!newSensor || !canAddSensor.value) return;
    const emptySlot = levelSensorsDef.value.findIndex(isReusableSensorSlot);
    if (emptySlot >= 0) {
      const currentSensor = levelSensorsDef.value[emptySlot] || {};
      const updatedSensors = [...levelSensorsDef.value];
      updatedSensors[emptySlot] = {
        ...currentSensor,
        channelId: newSensor.id,
        fillLevel: Object.hasOwn(currentSensor, 'fillLevel') ? currentSensor.fillLevel : 1,
      };
      levelSensorsDef.value = updatedSensors;
    } else if (levelSensorsDef.value.length < 10) {
      levelSensorsDef.value = [...levelSensorsDef.value, {channelId: newSensor.id, fillLevel: 1}];
    }
  }

  function handleRemoveSensor(slot) {
    levelSensorsDef.value = levelSensorsDef.value.filter((sensor, index) => index !== slot);
    levelChanged();
  }

  function onlyFreeSensors(sensor) {
    return (
      isSuplanReferenceCandidate(props.channel, sensor, 'binarySensorChannelId', devicesStore.all) &&
      dependenciesStore.forChannel(sensor.id).filter((dep) => dep.role === 'levelSensorChannelIds').length === 0
    );
  }

  function rangeLabel(range, alarm) {
    if (range === 100) {
      return `${range}%`;
    }
    if (alarm.indexOf('Above') > 0) {
      return `${range}% - 100%`;
    } else {
      const rangeIndex = availableFillLevels.value.indexOf(range);
      const nextRange = availableFillLevels.value.length > rangeIndex + 1 ? availableFillLevels.value[rangeIndex + 1] - 1 : 100;
      return nextRange === 0 ? '0%' : `${nextRange}% - 0%`;
    }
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

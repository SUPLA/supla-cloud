<template>
  <div v-if="currentState" class="channel-state-table">
    <dl v-if="currentState.temperature !== undefined">
      <dd>{{ $t('Temperature') }}</dd>
      <dt v-if="currentState.temperature > -272">{{ currentState.temperature }}&deg;C</dt>
      <dt v-else>?&deg;C</dt>
    </dl>
    <dl v-if="currentState.humidity !== undefined">
      <dd>{{ $t('Humidity') }}</dd>
      <dt>{{ currentState.humidity }}%</dt>
    </dl>
    <dl v-if="currentState.depth !== undefined">
      <dd>{{ $t('Depth') }}</dd>
      <dt>
        <span v-if="currentState.depth === null">---</span>
        <span v-else>{{ currentState.depth }} m</span>
      </dt>
    </dl>
    <dl v-if="currentState.distance !== undefined">
      <dd>{{ $t('Distance') }}</dd>
      <dt>
        <span v-if="currentState.distance === null">---</span>
        <span v-else>{{ currentState.distance }} m</span>
      </dt>
    </dl>
    <dl v-if="currentState.color_brightness !== undefined">
      <dd>{{ $t('Color brightness') }}</dd>
      <dt>{{ currentState.color_brightness }}%</dt>
      <dd>{{ $t('Color') }}</dd>
      <dt>
        <ChannelStateColorPreview :color="currentState.color" />
      </dt>
    </dl>
    <dl v-if="currentState.brightness !== undefined">
      <dd>{{ $t('White brightness') }}</dd>
      <dt>{{ currentState.brightness }}%</dt>
    </dl>
    <dl v-if="currentState.white_temperature !== undefined">
      <dd>{{ $t('White temperature') }}</dd>
      <dt>
        <ChannelStateWhiteTemperature :temperature="currentState.white_temperature" />
      </dt>
    </dl>
    <dl v-if="currentState.isCalibrating">
      <dd>{{ $t('Calibration') }}</dd>
      <dt></dt>
    </dl>
    <dl v-else-if="currentState.notCalibrated">
      <dd>{{ $t('Not calibrated') }}</dd>
      <dt></dt>
    </dl>
    <div v-if="!currentState.isCalibrating && !currentState.notCalibrated">
      <dl v-if="currentState.shut > -1">
        <dd v-if="channel.functionId === ChannelFunction.TERRACE_AWNING">{{ $t('Percentage of extension') }}</dd>
        <dd v-else-if="channel.functionId === ChannelFunction.PROJECTOR_SCREEN">{{ $t('Extension') }}</dd>
        <dd v-else>{{ $t('Percentage of closing') }}</dd>
        <dt>{{ currentState.shut }}%</dt>
      </dl>
      <div v-if="currentState.tiltPercent > -1">
        <dl>
          <dd>{{ $t('Tilt percent') }}</dd>
          <dt>{{ currentState.tiltPercent }}%</dt>
        </dl>
        <dl v-if="currentState.tiltAngle > -1">
          <dd>{{ $t('Tilt angle') }}</dd>
          <dt v-if="channel.config.tiltingTimeS > 0">{{ currentState.tiltAngle }}&deg;</dt>
          <dt v-else>{{ $t('configuration missing') }}</dt>
        </dl>
      </div>
      <dl v-else-if="currentState.tiltPercent === -1">
        <dd>{{ $t('Not calibrated') }}</dd>
        <dt></dt>
      </dl>
    </div>
    <dl v-if="currentState.closed !== undefined && channel.function.name === 'VALVEPERCENTAGE'">
      <dd>{{ $t('Percentage of closing') }}</dd>
      <dt>{{ currentState.closed }}%</dt>
    </dl>
    <dl v-if="currentState.fillLevel !== undefined">
      <dd>{{ $t('Fill level') }}</dd>
      <dt v-if="currentState.fillLevel === null">---</dt>
      <dt v-else>{{ currentState.fillLevel }}%</dt>
    </dl>
    <dl v-if="currentState.calculatedValue !== undefined">
      <dd>{{ $t('Meter value') }}</dd>
      <dt>{{ roundToDecimals(currentState.calculatedValue) }} {{ currentState.unit || '' }}</dt>
    </dl>
    <dl v-if="currentState.phases && currentState.phases[0].totalForwardActiveEnergy !== undefined">
      <dd>{{ $t('Forward active energy') }}</dd>
      <dt>
        {{
          roundToDecimals(
            currentState.phases[0].totalForwardActiveEnergy + currentState.phases[1].totalForwardActiveEnergy + currentState.phases[2].totalForwardActiveEnergy
          )
        }}
        kWh
      </dt>
    </dl>
    <ChannelStateTableActionTrigger v-if="currentState.connected && currentState.buttonMode !== undefined" :state="currentState" />
    <ChannelStateTableHvac v-if="currentState.connected && isHvac" :channel="channel" :state="currentState" />
    <strong v-if="currentState.value !== undefined">
      <span v-if="currentState.value === null">---</span>
      <span v-else-if="channel.function.name === 'WEIGHTSENSOR'">
        <span v-if="currentState.value >= 2000"> {{ roundToDecimals(currentState.value / 1000, 4) }} kg </span>
        <span v-else> {{ currentState.value }} g </span>
      </span>
      <span v-else-if="channel.function.name === 'RAINSENSOR'"> {{ roundToDecimals(currentState.value / 1000, 4) }} mm </span>
      <span v-else-if="channel.function.name === 'PRESSURESENSOR'"> {{ currentState.value }} hPa </span>
      <span v-else-if="channel.function.name === 'WINDSENSOR'"> {{ currentState.value }} m/s </span>
      <span v-else-if="['GENERAL_PURPOSE_MEASUREMENT', 'GENERAL_PURPOSE_METER'].includes(channel.function.name)">
        {{ formatGpmValue(currentState.value, channel.config) }}
      </span>
      <span v-else>
        {{ currentState.value }}
      </span>
    </strong>
    <div class="channel-state-labels">
      <div v-if="currentState.flooding === true">
        <span class="label label-danger">{{ $t('Flooding') }}</span>
      </div>
      <div v-if="currentState.manuallyClosed === true">
        <span class="label label-warning">{{ $t('Manually closed') }}</span>
      </div>
      <div v-if="currentState.motorProblem === true">
        <span class="label label-warning">{{ $t('Motor problem') }}</span>
      </div>
      <div v-if="currentState.connected === false">
        <span class="label label-danger">{{ $t('Disconnected') }}</span>
      </div>
      <div v-if="currentState.connectedCode === 'CONNECTED_NOT_AVAILABLE'">
        <span class="label label-warning">{{ $t('Not available') }}</span>
      </div>
      <div v-if="currentState.connectedCode === 'FIRMWARE_UPDATE_ONGOING'">
        <span class="label label-info">{{ $t('Updating...') }}</span>
      </div>
      <div v-if="currentState.currentOverload === true">
        <span class="label label-danger">{{ $t('Current Overload') }}</span>
      </div>
      <div v-if="currentState.clockError === true">
        <span class="label label-warning">{{ $t('Clock error') }}</span>
      </div>
      <div v-if="currentState.thermometerError === true">
        <span class="label label-danger">{{ $t('Thermometer error') }}</span>
      </div>
      <div v-if="currentState.batteryCoverOpen === true">
        <span class="label label-danger">{{ $t('Battery cover open') }}</span>
      </div>
      <div v-if="currentState.forcedOffBySensor === true">
        <span class="label label-info">{{ $t('Forced off by sensor') }}</span>
      </div>
      <div v-if="currentState.warningLevel === true">
        <span class="label label-warning">{{ $t('Warning level') }}</span>
      </div>
      <div v-if="currentState.alarmLevel === true">
        <span class="label label-danger">{{ $t('Alarm level') }}</span>
      </div>
      <div v-if="currentState.invalidSensorState === true">
        <span class="label label-danger">{{ $t('Invalid sensor state') }}</span>
      </div>
      <div v-if="currentState.soundAlarmOn === true">
        <span class="label label-info">{{ $t('Sound alarm on') }}</span>
      </div>
      <div v-if="currentState.calibrationError === true">
        <span class="label label-danger">{{ $t('Calibration error') }}</span>
      </div>
      <div v-if="currentState.calibrationLost === true">
        <span class="label label-danger">{{ $t('Calibration lost') }}</span>
      </div>
    </div>
  </div>
</template>

<script setup>
  import ChannelStateTableHvac from '@/channels/channel-state-table-hvac.vue';
  import ChannelStateTableActionTrigger from '@/channels/channel-state-table-action-trigger.vue';
  import {useChannelsStore} from '@/stores/channels-store';
  import {formatGpmValue, roundToDecimals} from '@/common/filters.js';
  import ChannelFunction from '@/common/enums/channel-function.js';
  import {computed} from 'vue';
  import ChannelStateWhiteTemperature from '@/channels/state/ChannelStateWhiteTemperature.vue';
  import ChannelStateColorPreview from '@/channels/state/ChannelStateColorPreview.vue';

  const props = defineProps({
    channel: Object,
    state: Object,
  });

  const channelsStore = useChannelsStore();
  const stateFromStore = computed(() => channelsStore.all[props.channel.id]?.state);
  const currentState = computed(() => props.state || stateFromStore.value);
  const isHvac = computed(() => ['HVAC', 'THERMOSTATHEATPOLHOMEPLUS'].includes(props.channel.type.name));
</script>

<style lang="scss">
  .channel-state-table {
    dl {
      margin-bottom: 0;
      dd,
      dt {
        display: inline;
      }
      dt:after {
        display: block;
        content: '';
      }
    }

    .rgb-color-preview {
      display: inline-block;
      height: 10px;
      width: 40px;
      border-radius: 5px;
    }

    .channel-state-labels .label {
      display: inline-block;
      margin-top: 5px;
    }

    .channel-state-icons {
      > span {
        display: inline-block;
        padding: 0 5px;
        font-size: 1.3em;
      }
    }
  }
</style>

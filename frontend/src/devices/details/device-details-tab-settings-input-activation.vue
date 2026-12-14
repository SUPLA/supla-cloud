<template>
  <div class="form-group">
    <label for="input-activation">{{ $t('Input activation mode') }}</label>
    <select id="input-activation" v-model="newConfig.inputActivation" class="form-control">
      <option v-if="!available.includes(newConfig.inputActivation)" :value="newConfig.inputActivation" disabled>
        {{ $t('Current mode is not available') }}: {{ newConfig.inputActivation }}
      </option>
      <option v-for="mode in available" :key="mode" :value="mode">{{ mode.replaceAll('_OR_', ` ${$t('or')} `) }}</option>
    </select>
  </div>
</template>

<script setup>
  defineOptions({compatConfig: {MODE: 3}});

  import {computed} from 'vue';
  import {useDeviceSettingsForm} from '@/devices/details/device-details-helpers';

  const props = defineProps({device: Object});
  const emit = defineEmits(['change']);
  const available = computed(() => props.device.config.inputActivationAvailable);
  const {newConfig} = useDeviceSettingsForm(props.device.id, emit, (device) => ({
    inputActivation: device.config.inputActivation,
  }));
</script>

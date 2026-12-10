<template>
  <div>
    <div class="form-group">
      <label class="checkbox2 checkbox2-grey">
        <input v-model="newConfig.thermalProtection.enabled" type="checkbox" :disabled="!constraints.disableAllowed" />
        {{ $t('Enable thermal protection') }}
      </label>
    </div>
    <div class="form-group">
      <label for="thermal-protection-threshold">{{ $t('Thermal protection threshold') }} (°C)</label>
      <input
        id="thermal-protection-threshold"
        v-model.number="newConfig.thermalProtection.threshold"
        class="form-control"
        type="number"
        :min="constraints.minThreshold"
        :max="constraints.maxThreshold"
        step="0.1"
        required
        :disabled="!newConfig.thermalProtection.enabled"
      />
      <small>{{ constraints.minThreshold }} – {{ constraints.maxThreshold }} °C</small>
    </div>
  </div>
</template>

<script setup>
  defineOptions({compatConfig: {MODE: 3}});

  import {computed} from 'vue';
  import {useDeviceSettingsForm} from '@/devices/details/device-details-helpers';

  const props = defineProps({device: Object});
  const emit = defineEmits(['change']);
  const constraints = computed(() => props.device.config.thermalProtectionConstraints);
  const {newConfig} = useDeviceSettingsForm(props.device.id, emit, (device) => ({
    thermalProtection: {...device.config.thermalProtection},
  }));
</script>
